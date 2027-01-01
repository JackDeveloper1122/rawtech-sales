<?php

namespace App\Support;

/**
 * Default plans for every book brand, as the team's reps quote them in chat
 * ("Standard Publishing Plan $359 instead of $999 (65% OFF)"). Used when a new book brand is
 * created without plans; edit any brand's prices afterwards in the brand editor.
 * US and AU come from the past chats. UK has no chats yet, so it mirrors the US numbers in £.
 * Every region gets a ghostwriting plan (AU's is the US plan converted to A$).
 */
class BookLadder
{
    private const BASE = ['Complete comprehensive editing', 'Proofreading', 'Typesetting', 'Formatting (all 3 formats: ebook, paperback, hardcover)', 'Author Central account', 'Auto royalties deposit setup', 'Dedicated project manager', '100% ownership rights', '100% royalties to the author', '100% money-back guarantee'];

    private const GHOST = ['Dedicated professional ghostwriter', 'One-on-one consultation and project discussion', 'Book concept and story development', 'Chapter outline and structure', 'Professional manuscript writing', 'Unlimited rounds of revisions', 'Proofreading and quality review', 'Dedicated project manager', 'Regular progress updates', '100% manuscript ownership and rights'];

    /** @return array<int, array{name: string, price: int, regular_price: int, floor: int, features: array}> cents */
    public static function for(string $region): array
    {
        // [today, regular, lowest] per plan, in cents
        $prices = match ($region) {
            // AU ghostwriting: the US plan in A$ (about 1.6x), until the team sets its own numbers.
            'AU' => ['std' => [99900, 199900, 85000], 'legacy' => [199900, 399900, 149900], 'ext' => [499900, 999900, 299900], 'ghost' => [149900, 299900, 129900]],
            default => ['std' => [35900, 99900, 19900], 'legacy' => [99900, 299900, 69900], 'ext' => [149900, 449900, 119900], 'ghost' => [89900, 189800, 79900]],
        };

        $plans = [
            ['Standard Publishing Plan', $prices['std'], ['Publishing on Amazon & Kindle', ...self::BASE]],
            ['Legacy Publishing Plan: Publishing on TOP 05 Global Platforms', $prices['legacy'], ['Publishing on TOP 05 global platforms', 'ISBN & barcode', 'Social media page setup', ...self::BASE]],
            ['Extensive Publishing Plan: Publishing on TOP 10 Global Platforms', $prices['ext'], ['Publishing on TOP 10 global platforms', 'ISBN & barcode', 'Social media page setup', ...self::BASE]],
        ];
        if ($prices['ghost']) {
            $plans[] = ['Standard Ghostwriting Plan', $prices['ghost'], self::GHOST];
        }

        return array_map(fn ($p) => ['name' => $p[0], 'price' => $p[1][0], 'regular_price' => $p[1][1], 'floor' => $p[1][2], 'features' => $p[2]], $plans);
    }
}
