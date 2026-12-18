<?php

namespace App\Services;

use App\Models\AddOn;
use App\Models\Brand;
use App\Models\Plan;
use App\Models\PricingRule;
use InvalidArgumentException;

/**
 * Prices a custom package (plan + add-ons + discount) and decides whether the AI may
 * offer it on its own or a rep has to approve it first.
 */
class PricingService
{
    /**
     * @param  array<int, array{id:int, qty?:int}>  $addOns
     * @return array{amount:int, formatted:string, lines:array<int,array{label:string,amount:int}>, breakdown:string, needs_approval:bool, reason:?string, rule:?string}
     */
    public function quote(Brand $brand, int $planId, array $addOns = [], int $discountPct = 0): array
    {
        $brand->loadMissing('region', 'category');
        $region = $brand->region;

        $plan = Plan::where('brand_id', $brand->id)->findOrFail($planId);
        $lines = [['label' => $plan->name.' plan', 'amount' => $plan->price]];

        foreach ($addOns as $item) {
            $addOn = AddOn::where('brand_id', $brand->id)->find($item['id'] ?? 0);
            if (! $addOn) {
                throw new InvalidArgumentException('Unknown add-on for this brand.');
            }
            $qty = max(1, (int) ($item['qty'] ?? 1));
            $lines[] = [
                'label' => $addOn->unit === 'flat' ? $addOn->name : "+{$qty} {$addOn->name}",
                'amount' => $addOn->price * ($addOn->unit === 'flat' ? 1 : $qty),
            ];
        }

        $subtotal = array_sum(array_column($lines, 'amount'));
        $discountPct = max(0, min(100, $discountPct));
        $amount = (int) round($subtotal * (100 - $discountPct) / 100);

        $rule = PricingRule::where('region_id', $brand->region_id)
            ->where('category_id', $brand->category_id)->first();

        $reason = null;
        if ($rule && $discountPct > $rule->max_discount_pct) {
            $reason = "Discount {$discountPct}% is over the {$rule->max_discount_pct}% limit.";
        } elseif ($rule && $amount > $rule->approval_over) {
            $reason = 'Total is over '.$region->money($rule->approval_over).'.';
        }

        $parts = array_map(fn ($l) => $l['label'].' '.$region->money($l['amount']), $lines);
        if ($discountPct > 0) {
            $parts[] = "{$discountPct}% off";
        }

        return [
            'amount' => $amount,
            'formatted' => $region->money($amount),
            'lines' => $lines,
            'breakdown' => implode(' + ', $parts),
            'needs_approval' => $reason !== null,
            'reason' => $reason,
            'rule' => $rule?->description(),
        ];
    }
}
