<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * One tier of the talent edit form. A tier is defined by its description: an empty one removes the tier.
 */
final class TalentTierData
{
    public function __construct(
        #[Assert\PositiveOrZero(message: 'Le seuil ne peut pas être négatif.')]
        public ?int $requiredPoints = null,
        public string $description = '',
    ) {
    }

    public function isDefined(): bool
    {
        return '' !== trim($this->description);
    }

    #[Assert\Callback]
    public function validateCompleteness(ExecutionContextInterface $context): void
    {
        if ($this->isDefined() && null === $this->requiredPoints) {
            $context->buildViolation('Indiquez le seuil du palier.')->atPath('requiredPoints')->addViolation();
        }
        // A threshold alone is most likely a forgotten description: refuse it rather than drop it silently.
        if (!$this->isDefined() && null !== $this->requiredPoints) {
            $context->buildViolation('Décrivez le palier, ou videz son seuil pour le retirer.')->atPath('description')->addViolation();
        }
    }
}
