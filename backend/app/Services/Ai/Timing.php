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
        $read = mb_strlen($visitorText) / 40;           // ~40 characters read per second
        $base = $first ? 2.5 : 2.0;

        return round(min(7.0, $base + $read + self::jitter(0.0, 2.0)), 2);
    }

    /** Seconds it takes to type a bubble of this length. */
    public static function typing(string $text): float
    {
        $chars = mb_strlen($text);

        return round(self::typingEstimate($text) + self::jitter(0.0, 0.8), 2); // never shorter than the estimate, so "typing…" shows from the start
    }

    /** Typing time without randomness (~8 characters a second, like a quick rep), used to show "typing…" at the right moment. */
    public static function typingEstimate(string $text): float
    {
        return min(10.0, max(2.0, mb_strlen($text) / 8));
    }

    /** Short gap between two bubbles sent back to back. */
    public static function gap(): float
    {
        return round(self::jitter(1.5, 3.0), 2); // a real pause, "typing…" disappears in between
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
