<?php

namespace App\Services\Ai;

use App\Models\Brand;
use Carbon\Carbon;

/**
 * The promotion Emily pitches, the way the team's reps do it: a named promo of the day or season,
 * plans shown as "today's price instead of the regular price", and a real slot count.
 *
 * Slots are real: booked = wins in chat during this promotion + sales the team made elsewhere
 * (entered in the brand editor). Emily never makes the numbers up.
 */
class Promo
{
    public function __construct(
        public ?string $fixedName,     // set in the brand editor; else Emily picks one of $themes
        public array $themes,
        public ?int $slots,            // null = no slot counts
        public int $booked,
        public Carbon $ends,           // end of the promotion (brand's local time)
        public bool $setEnd,           // true if the owner set the end date
        public int $maxOff = 0,        // biggest % off across the plans
        public ?string $fixedCoupon = null,
    ) {}

    public static function for(Brand $brand): self
    {
        $p = $brand->profile ?? [];
        $tz = $brand->region->timezone;
        $now = Carbon::now($tz);

        $setEnd = ! empty($p['promo_ends']) && strtotime((string) $p['promo_ends']);
        $ends = $setEnd ? Carbon::parse((string) $p['promo_ends'], $tz)->endOfDay() : $now->copy()->endOfMonth();
        if ($ends->isPast()) {
            $ends = $now->copy()->endOfMonth(); // an old date rolls into the monthly promotion
            $setEnd = false;
        }
        $starts = $setEnd && ! empty($p['promo_starts']) && strtotime((string) $p['promo_starts'])
            ? Carbon::parse((string) $p['promo_starts'], $tz)->startOfDay()
            : $now->copy()->startOfMonth();

        $slots = (int) ($p['promo_slots'] ?? 0) ?: null;
        $won = $brand->conversations()->where('status', 'won')->where('closed_at', '>=', $starts->copy()->utc())->count();
        $booked = (int) ($p['promo_booked'] ?? 0) + $won;

        $name = trim((string) ($p['promo_name'] ?? '')) ?: null;

        $off = (int) $brand->plans->filter(fn ($pl) => $pl->regular_price > $pl->price)
            ->map(fn ($pl) => (int) round(100 - $pl->price * 100 / $pl->regular_price))->max();
        $coupon = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($p['promo_coupon'] ?? ''))) ?: null;

        return new self($name, self::themes($now, $brand->region->code), $slots, $booked, $ends, (bool) $setEnd, $off, $coupon);
    }

    /** Promo names the reps use for this day: the day, the season's holiday, month-end. */
    public static function themes(Carbon $d, string $region = 'US'): array
    {
        $md = (int) $d->format('md');
        $t = ["Happy {$d->format('l')} promotion"];
        $seasons = match ($region) {
            'UK' => [
                [1226, 1231, 'Boxing Day promotion'], [1226, 1231, 'New Year promotion'], [101, 110, 'New Year promotion'],
                [201, 214, 'Valentine\'s promotion'], [301, 317, 'St. Patrick\'s Day promotion'],
                [520, 531, 'Bank Holiday promotion'], [601, 620, 'Summer promotion'], [820, 831, 'Bank Holiday promotion'],
                [1015, 1031, 'Halloween promotion'], [1101, 1105, 'Bonfire Night promotion'], [1106, 1126, 'Pre-Black Friday promotion'],
                [1127, 1203, 'Black Friday promotion'], [1201, 1225, 'Christmas promotion'],
            ],
            'AU' => [
                [1226, 1231, 'Boxing Day promotion'], [1226, 1231, 'New Year promotion'], [101, 110, 'New Year promotion'],
                [118, 126, 'Australia Day promotion'], [201, 214, 'Valentine\'s promotion'], [615, 630, 'End of Financial Year promotion'],
                [901, 907, 'Father\'s Day promotion'], [1015, 1031, 'Halloween promotion'], [1101, 1126, 'Pre-Black Friday promotion'],
                [1127, 1203, 'Black Friday promotion'], [1201, 1225, 'Pre-Christmas promotion'],
            ],
            default => self::US,
        };
        foreach ($seasons as [$from, $to, $name]) {
            if ($md >= $from && $md <= $to) {
                $t[] = $name;
            }
        }
        if ($d->daysInMonth - $d->day < 7) {
            $t[] = 'Month-end promotion';
        }

        return array_values(array_unique($t));
    }

    private const US = [
            [1226, 1231, 'New Year promotion'], [101, 110, 'New Year promotion'],
            [201, 214, 'Valentine\'s promotion'], [301, 317, 'St. Patrick\'s Day promotion'],
            [515, 531, 'Memorial Day promotion'], [620, 703, 'Pre-Independence promotion'], [704, 715, 'Independence Day promotion'],
            [825, 907, 'Labor Day promotion'], [1001, 1014, 'Columbus Day promotion'], [1015, 1031, 'Halloween promotion'],
            [1101, 1126, 'Pre-Black Friday promotion'], [1127, 1203, 'Black Friday promotion'], [1204, 1215, 'Post-Black Friday promotion'],
            [1201, 1225, 'Christmas promotion'],
    ];

    /** The name Emily leads with when she hasn't named one yet: the season's promo, else the day's. */
    public function defaultName(): string
    {
        return $this->fixedName ?: (count($this->themes) > 1 ? $this->themes[1] : $this->themes[0]);
    }

    /** "New Year promotion" -> "NEWYEAR67". The owner's own code wins. */
    public function coupon(?string $name = null): string
    {
        if ($this->fixedCoupon) {
            return $this->fixedCoupon;
        }
        $base = preg_replace('/\bpromotion\b/i', '', $name ?: $this->defaultName());

        return strtoupper(preg_replace('/[^A-Za-z]/', '', $base)).($this->maxOff ?: '');
    }

    /** The promotion this chat already named (so the coupon matches), else the default one. */
    public function nameIn(string $transcript): string
    {
        foreach (array_unique([...($this->fixedName ? [$this->fixedName] : []), ...array_reverse($this->themes)]) as $n) {
            if (stripos($transcript, $n) !== false || stripos($transcript, trim(preg_replace('/\bpromotion\b/i', '', $n))) !== false) {
                return $n;
            }
        }

        return $this->defaultName();
    }

    public function left(): ?int
    {
        return $this->slots === null ? null : max(0, $this->slots - $this->booked);
    }

    /** The PROMOTION block of the agent's instructions. */
    public function prompt(): string
    {
        $pairs = fn (array $names) => implode(', ', array_map(fn ($x) => "\"{$x}\" (coupon {$this->coupon($x)})", $names));
        $name = $this->fixedName
            ? 'Use this promotion: '.$pairs([$this->fixedName]).'.'
            : 'Pick the promotion that fits today, like the reps do: '.$pairs($this->themes).'. If the chat already named a promotion, keep that one and its coupon. Keep the same promotion and coupon for the whole chat.';
        $end = $this->setEnd
            ? "It ends on {$this->ends->format('l, F j')}. After that the prices go back to regular."
            : "It runs until the end of the month ({$this->ends->format('F j')}). After that the prices go back to regular.";
        $slots = match (true) {
            $this->slots === null => 'No slot count: do not mention slots or how many are booked.',
            $this->left() === 0 => 'All slots are booked: do not mention slots.',
            default => "Real slot count: {$this->slots} slots, {$this->booked} booked, {$this->left()} left. You may say e.g. \"we have {$this->slots} slots for this promotion and {$this->booked} are already booked\". Use these exact numbers, never others.",
        };

        return "{$name}\n- {$end}\n- {$slots}";
    }
}
