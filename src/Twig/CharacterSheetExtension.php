<?php

declare(strict_types=1);

namespace App\Twig;

use App\Enum\TierEnum;
use Twig\Attribute\AsTwigFilter;

/**
 * Display helpers of the back office character sheet. They follow the player front
 * (rpg-front: `utils/damage.ts`, `utils/weight.ts`) so both sheets read the same.
 */
final class CharacterSheetExtension
{
    private const array ELEMENT_LABELS = [
        'fire' => 'feu',
        'ice' => 'glace',
        'thunder' => 'foudre',
    ];

    /**
     * Damage lines as serialized by CharacterSerializer → "2d6+1 + 1d4 (feu)"; no line → "".
     *
     * @param list<array{diceCount: int, diceFaces: int, fixedAmount: int, element: ?string}> $lines
     */
    #[AsTwigFilter('damage_lines')]
    public static function formatDamageLines(array $lines): string
    {
        return implode(' + ', array_map(self::formatDamageLine(...), $lines));
    }

    /**
     * Weights are stored in grams: 90010 → "90,0" (kilograms, the unit is left to the template).
     */
    #[AsTwigFilter('weight_kg')]
    public static function formatWeight(int $grams): string
    {
        return number_format($grams / 1000, 1, ',', ' ');
    }

    /**
     * Tiers are serialized by value: "companion" → "Compagnon"; an unknown value is shown as is.
     */
    #[AsTwigFilter('tier_label')]
    public static function formatTier(string $tier): string
    {
        return TierEnum::tryFrom($tier)?->label() ?? $tier;
    }

    /**
     * @param array{diceCount: int, diceFaces: int, fixedAmount: int, element: ?string} $line
     */
    private static function formatDamageLine(array $line): string
    {
        $dice = $line['diceCount'] > 0 && $line['diceFaces'] > 0 ? $line['diceCount'].'d'.$line['diceFaces'] : '';
        $fixedAmount = $line['fixedAmount'];

        // With dice, the modifier is appended with its sign (+3 or -1). Without dice, the modifier is shown
        // alone as is (3 or -1). An empty line reads "0".
        if ('' !== $dice) {
            $core = $dice.($fixedAmount > 0 ? '+'.$fixedAmount : ($fixedAmount < 0 ? (string) $fixedAmount : ''));
        } else {
            $core = (string) $fixedAmount;
        }

        $element = $line['element'];

        return null === $element ? $core : $core.' ('.(self::ELEMENT_LABELS[$element] ?? $element).')';
    }
}
