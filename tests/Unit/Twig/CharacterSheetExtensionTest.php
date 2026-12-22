<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use App\Enum\TierEnum;
use App\Twig\CharacterSheetExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Same cases as the player front (rpg-front: utils/damage.test.ts), so both sheets read the same.
 */
#[CoversClass(CharacterSheetExtension::class)]
#[CoversClass(TierEnum::class)]
class CharacterSheetExtensionTest extends TestCase
{
    /**
     * @param list<array{diceCount: int, diceFaces: int, fixedAmount: int, element: ?string}> $lines
     */
    #[DataProvider('damageLines')]
    public function testFormatsDamageLinesLikeTheFront(array $lines, string $expected): void
    {
        self::assertSame($expected, CharacterSheetExtension::formatDamageLines($lines));
    }

    /**
     * @return iterable<string, array{list<array{diceCount: int, diceFaces: int, fixedAmount: int, element: ?string}>, string}>
     */
    public static function damageLines(): iterable
    {
        yield 'no line' => [[], ''];
        yield 'dice only' => [[self::line(2, 6)], '2d6'];
        yield 'dice and a bonus' => [[self::line(2, 6, 3)], '2d6+3'];
        yield 'dice and a malus' => [[self::line(1, 4, -1)], '1d4-1'];
        yield 'fixed amount only' => [[self::line(0, 0, 3)], '3'];
        yield 'negative fixed amount only' => [[self::line(0, 0, -2)], '-2'];
        yield 'empty line' => [[self::line()], '0'];
        yield 'fire' => [[self::line(1, 8, 0, 'fire')], '1d8 (feu)'];
        yield 'ice' => [[self::line(1, 8, 0, 'ice')], '1d8 (glace)'];
        yield 'thunder' => [[self::line(1, 8, 0, 'thunder')], '1d8 (foudre)'];
        yield 'several lines' => [[self::line(2, 6, 1), self::line(1, 4, 0, 'fire')], '2d6+1 + 1d4 (feu)'];
    }

    public function testFormatsGramsAsKilograms(): void
    {
        self::assertSame('0,0', CharacterSheetExtension::formatWeight(0));
        self::assertSame('1,5', CharacterSheetExtension::formatWeight(1500));
        self::assertSame('90,0', CharacterSheetExtension::formatWeight(90010));
        self::assertSame('1 250,0', CharacterSheetExtension::formatWeight(1250000));
    }

    public function testLabelsTheTiersInFrench(): void
    {
        self::assertSame(
            ['Novice', 'Compagnon', 'Adepte', 'Expert', 'Légendaire'],
            array_map(static fn (TierEnum $tier): string => CharacterSheetExtension::formatTier($tier->value), TierEnum::cases()),
        );
        self::assertSame('mythic', CharacterSheetExtension::formatTier('mythic'));
    }

    /**
     * @return array{diceCount: int, diceFaces: int, fixedAmount: int, element: ?string}
     */
    private static function line(int $diceCount = 0, int $diceFaces = 0, int $fixedAmount = 0, ?string $element = null): array
    {
        return ['diceCount' => $diceCount, 'diceFaces' => $diceFaces, 'fixedAmount' => $fixedAmount, 'element' => $element];
    }
}
