<?php

declare(strict_types=1);

namespace App\Twig\Components\Molecule;

use App\Entity\Character;
use App\Security\Voter\CharacterVoter;
use App\Serializer\CharacterSerializer;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\Attribute\PostHydrate;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Read-only character sheet of the back office. Its template polls the server, so changes made from the
 * player front (stats, equipment, items…) show up without reloading the page.
 */
#[AsLiveComponent]
class CharacterSheet
{
    use DefaultActionTrait;

    #[LiveProp]
    public Character $character;

    public function __construct(
        private readonly CharacterSerializer $characterSerializer,
        private readonly Security $security,
    ) {
    }

    /**
     * Every refresh goes through the live component route: check the access again, as the page does.
     */
    #[PostHydrate]
    public function denyAccessUnlessGranted(): void
    {
        if (!$this->security->isGranted(CharacterVoter::VIEW, $this->character)) {
            throw new AccessDeniedException();
        }
    }

    /**
     * Same read model as the player front (GET /api/characters/{token}). The avatar URL stays relative: the back
     * office is served by the host that stores the uploads.
     *
     * @return array<string, mixed>
     */
    public function getSheet(): array
    {
        return $this->characterSerializer->serialize($this->character, '');
    }
}
