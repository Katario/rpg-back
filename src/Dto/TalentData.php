<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\Talent;
use App\Entity\TalentLevel;
use App\Enum\TierEnum;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Data of the back office talent edit form: the talent and its five tiers, keyed by tier value.
 * The talent is only changed by applyTo(), once the form is valid.
 */
final class TalentData
{
    #[Assert\NotBlank(message: 'Le nom est obligatoire.')]
    #[Assert\Length(max: 255)]
    public ?string $name = null;

    public string $description = '';

    public string $note = '';

    /** @var array<string, TalentTierData> */
    #[Assert\Valid]
    public array $tiers = [];

    public static function fromTalent(Talent $talent): self
    {
        $data = new self();
        $data->name = $talent->getName();
        $data->description = $talent->getDescription();
        $data->note = $talent->getNote();
        foreach (TierEnum::cases() as $tier) {
            $level = $talent->getTalentLevel($tier);
            $data->tiers[$tier->value] = new TalentTierData($level?->getRequiredPoints(), $level?->getDescription() ?? '');
        }

        return $data;
    }

    public function applyTo(Talent $talent): void
    {
        $talent
            ->setName(trim((string) $this->name))
            ->setDescription($this->description)
            ->setNote($this->note);

        foreach (TierEnum::cases() as $tier) {
            $tierData = $this->tiers[$tier->value] ?? new TalentTierData();
            $level = $talent->getTalentLevel($tier);

            if (!$tierData->isDefined()) {
                // The collection removes orphans: the level is deleted on flush.
                if (null !== $level) {
                    $talent->removeTalentLevel($level);
                }

                continue;
            }

            if (null === $level) {
                $level = new TalentLevel()->setTier($tier);
                $talent->addTalentLevel($level);
            }
            $level->setRequiredPoints((int) $tierData->requiredPoints)->setDescription($tierData->description);
        }
    }

    /**
     * The defined tiers need increasing thresholds, in progression order: the sheets show the last tier reached.
     */
    #[Assert\Callback]
    public function validateThresholds(ExecutionContextInterface $context): void
    {
        $previous = null;
        foreach (TierEnum::cases() as $tier) {
            $tierData = $this->tiers[$tier->value] ?? null;
            if (null === $tierData || !$tierData->isDefined() || null === $tierData->requiredPoints) {
                continue;
            }

            if (null !== $previous && $tierData->requiredPoints <= $previous[1]) {
                $context
                    ->buildViolation(sprintf('Le seuil doit dépasser celui du palier %s (%d pts).', $previous[0]->label(), $previous[1]))
                    ->atPath(sprintf('tiers[%s].requiredPoints', $tier->value))
                    ->addViolation();
            }
            $previous = [$tier, $tierData->requiredPoints];
        }
    }
}
