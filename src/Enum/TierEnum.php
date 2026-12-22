<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Talent tiers, declared in progression order.
 */
enum TierEnum: string
{
    case NOVICE = 'novice';
    case COMPANION = 'companion';
    case ADEPT = 'adept';
    case EXPERT = 'expert';
    case LEGENDARY = 'legendary';

    public function label(): string
    {
        return match ($this) {
            self::NOVICE => 'Novice',
            self::COMPANION => 'Compagnon',
            self::ADEPT => 'Adepte',
            self::EXPERT => 'Expert',
            self::LEGENDARY => 'Légendaire',
        };
    }
}
