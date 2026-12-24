<?php

namespace App\Services\Ai;

/**
 * Human-like reply timing: a pause to "read" the message, then typing time per bubble
 * based on its length, with small random variation so it never feels mechanical.
 */
class Timing
{
    /** Seconds to wait after the visitor's last message before replying (lets them finish typing). */
    public static function readDelay(string $visitorText, bool $first = false): float
    {
        $read = mb_strlen($visitorText) / 30;           // ~30 characters read per second
        $base = $first ? 3.0 : 2.5;

        return round(min(9.0, $base + $read + self::jitter(0.0, 1.5)), 2);
    }

    /** Seconds it takes to type a bubble of this length. */
    public static function typing(string $text): float
    {
        $chars = mb_strlen($text);

        return round(min(14.0, max(1.6, $chars / 6.5) + self::jitter(-0.4, 0.8)), 2); // ~6.5 chars/sec
    }

    /** Short gap between two bubbles sent back to back. */
    public static function gap(): float
    {
        return round(self::jitter(0.6, 1.6), 2);
    }

    /**
     * Offsets (seconds from now) at which each bubble appears.
     *
     * @param  string[]  $bubbles
     * @return float[]
     */
    public static function schedule(array $bubbles): array
    {
        $t = 0.0;
        $out = [];
        foreach (array_values($bubbles) as $i => $b) {
            $t += ($i > 0 ? self::gap() : 0) + self::typing($b);
            $out[] = round($t, 2);
        }

        return $out;
    }

    private static function jitter(float $min, float $max): float
    {
        return $min + (mt_rand() / mt_getrandmax()) * ($max - $min);
    }
}
