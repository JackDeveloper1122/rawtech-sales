<?php

namespace App\Services;

use App\Models\AgentPersona;
use App\Models\Brand;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Works out who serves a brand's visitors: the AI persona for its category and region,
 * and the reps whose shift (in Karachi time) covers right now.
 */
class AgentResolver
{
    public const SHIFT_TZ = 'Asia/Karachi';

    public function persona(Brand $brand): AgentPersona
    {
        return AgentPersona::where('category_id', $brand->category_id)
            ->where('region_id', $brand->region_id)
            ->firstOrFail();
    }

    /** Active reps for this brand's category and region who are on shift at $at. */
    public function repsOnShift(Brand $brand, ?CarbonInterface $at = null): Collection
    {
        $at = ($at ?? Carbon::now())->copy()->setTimezone(self::SHIFT_TZ);

        return User::query()
            ->where('status', 'active')
            ->where('category_id', $brand->category_id)
            ->where('region_id', $brand->region_id)
            ->whereNotNull('shift_start')
            ->whereNotNull('shift_end')
            ->get()
            ->filter(fn (User $rep) => self::onShift($rep->shift_start, $rep->shift_end, $at))
            ->values();
    }

    /** First on-shift rep who is online, else first on-shift rep, else null (AI handles it alone). */
    public function coveringRep(Brand $brand, ?CarbonInterface $at = null): ?User
    {
        $reps = $this->repsOnShift($brand, $at);

        return $reps->firstWhere('presence', 'online') ?? $reps->first();
    }

    /** Handles normal (13:00–22:00) and overnight (18:00–03:00) shifts. End time is exclusive. */
    public static function onShift(string $start, string $end, CarbonInterface $at): bool
    {
        $now = $at->copy()->setTimezone(self::SHIFT_TZ)->format('H:i');
        $start = substr($start, 0, 5);
        $end = substr($end, 0, 5);

        if ($start === $end) {
            return true; // 24h cover
        }

        return $start < $end
            ? $now >= $start && $now < $end
            : $now >= $start || $now < $end;
    }
}
