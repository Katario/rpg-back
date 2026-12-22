<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller\Web;

use App\Controller\CharacterController;
use App\Entity\BeingItem;
use App\Entity\Character;
use App\Entity\Game;
use App\Entity\TalentLevel;
use App\Entity\User;
use App\Enum\DamageTypeEnum;
use App\Enum\ElementEnum;
use App\Enum\TierEnum;
use App\Fixtures\DataFixtures\Factory\BeingTalentFactory;
use App\Fixtures\DataFixtures\Factory\CharacterClassFactory;
use App\Fixtures\DataFixtures\Factory\CharacterFactory;
use App\Fixtures\DataFixtures\Factory\GameFactory;
use App\Fixtures\DataFixtures\Factory\ItemFactory;
use App\Fixtures\DataFixtures\Factory\KindFactory;
use App\Fixtures\DataFixtures\Factory\KindTalentBonusFactory;
use App\Fixtures\DataFixtures\Factory\SpellFactory;
use App\Fixtures\DataFixtures\Factory\TalentFactory;
use App\Fixtures\DataFixtures\Factory\UserFactory;
use App\Fixtures\DataFixtures\Factory\WeaponFactory;
use App\Repository\CharacterRepository;
use App\Twig\CharacterSheetExtension;
use App\Twig\Components\Molecule\CharacterSheet;
use App\ValueObject\DamageLine;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

#[CoversClass(CharacterController::class)]
#[CoversClass(CharacterSheet::class)]
#[CoversClass(CharacterSheetExtension::class)]
class CharacterSheetTest extends WebTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private KernelBrowser $client;
    private User $gameMaster;
    private Game $game;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->gameMaster = UserFactory::createOne(['email' => 'gm@example.com'])->_real();
        $this->game = GameFactory::createOne(['name' => 'Les Terres Brûlées', 'gameMaster' => $this->gameMaster])->_real();
    }

    public function testTheGameMasterReadsTheWholeSheet(): void
    {
        $character = $this->createFullCharacter();

        $this->client->loginUser($this->gameMaster);
        $this->client->request('GET', $this->sheetUrl($character));

        self::assertResponseIsSuccessful();
        // Identity, with the race bonus and the player.
        self::assertSelectorTextContains('main', 'Aelys');
        self::assertSelectorTextContains('main', 'Niveau 4');
        self::assertSelectorTextContains('main', 'Classe : Rôdeuse · Race : Elfe');
        self::assertSelectorTextContains('main', 'Bonus de race : Archerie +2');
        self::assertSelectorTextContains('main', 'Joueur : Léa');
        // Characteristics; the load counts the weapon (1.5 kg) and 3 ropes (0.2 kg each).
        self::assertSelectorTextContains('main', 'PV (Vie) 12 / 20');
        self::assertSelectorTextContains('main', 'CH (Charge) 2,1 / 30,0 kg');
        // Talents: the primary one is marked; only the unlocked tier is listed.
        self::assertSelectorExists('[title="Talent primaire"]');
        self::assertSelectorTextContains('main', 'Archerie Novice 12 pts');
        self::assertSelectorTextContains('main', 'Tire à l’arc.');
        self::assertSelectorTextNotContains('main', 'Tire deux flèches.');
        // Spell, weapon and inventory.
        self::assertSelectorTextContains('main', 'Flèche de feu MA 5 PA 40 Dégâts 1d6+2 (feu)');
        self::assertSelectorTextContains('main', 'Arc long Équipé Poids : 1,5 kg');
        self::assertSelectorTextContains('main', 'Corde 3 0,2 kg 0,6 kg');
        self::assertSelectorTextContains('main', 'Doit une faveur au roi.');
        // The breadcrumb leads back to the game.
        self::assertSelectorExists(sprintf('nav a[href="/games/%d"]', $this->game->getId()));
    }

    /**
     * Imported sheets have no class, and no player until one claims them.
     */
    public function testASheetWithoutClassNorPlayerIsDisplayed(): void
    {
        $character = CharacterFactory::createOne(['game' => $this->game, 'name' => 'Nip'])->_real();

        $this->client->loginUser($this->gameMaster);
        $this->client->request('GET', $this->sheetUrl($character));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Classe : — · Race : —');
        self::assertSelectorTextContains('main', 'Joueur : Sans joueur');
        self::assertSelectorTextContains('main', 'Aucun sort.');
    }

    public function testTheOwnerReadsTheirSheetButNotTheOtherPlayers(): void
    {
        $owner = UserFactory::createOne()->_real();
        $character = CharacterFactory::createOne(['game' => $this->game, 'user' => $owner])->_real();

        $this->client->loginUser($owner);
        $this->client->request('GET', $this->sheetUrl($character));
        self::assertResponseIsSuccessful();
        // The owner does not manage the game: no link to its page.
        self::assertSelectorNotExists(sprintf('nav a[href="/games/%d"]', $this->game->getId()));

        $this->client->loginUser(UserFactory::createOne()->_real());
        $this->client->request('GET', $this->sheetUrl($character));
        self::assertResponseStatusCodeSame(403);
    }

    /**
     * The page polls the live component: each refresh reads the database again, so a change made from the
     * player front (here written straight to the database) shows up.
     */
    public function testTheSheetFollowsTheChangesSavedInTheDatabase(): void
    {
        $character = CharacterFactory::createOne([
            'game' => $this->game,
            'currentHealthPoints' => 12,
            'maxHealthPoints' => 20,
        ])->_real();

        $sheet = $this->createLiveComponent('Molecule:CharacterSheet', ['character' => $character], $this->client)
            ->actingAs($this->gameMaster);
        self::assertStringContainsString('12 / 20', (string) $sheet->render());

        $repository = self::getContainer()->get(CharacterRepository::class);
        $saved = $repository->find($character->getId());
        self::assertInstanceOf(Character::class, $saved);
        $repository->save($saved->setCurrentHealthPoints(4));

        self::assertStringContainsString('4 / 20', (string) $sheet->refresh()->render());
    }

    public function testARefreshChecksTheAccessAgain(): void
    {
        $character = CharacterFactory::createOne(['game' => $this->game])->_real();

        $sheet = $this->createLiveComponent('Molecule:CharacterSheet', ['character' => $character], $this->client)
            ->actingAs(UserFactory::createOne()->_real());

        $this->expectException(AccessDeniedException::class);
        $sheet->render();
    }

    private function createFullCharacter(): Character
    {
        $archery = TalentFactory::createOne(['name' => 'Archerie'])->_real();
        $archery
            ->addTalentLevel(new TalentLevel()->setTier(TierEnum::NOVICE)->setRequiredPoints(10)->setDescription('Tire à l’arc.'))
            ->addTalentLevel(new TalentLevel()->setTier(TierEnum::ADEPT)->setRequiredPoints(50)->setDescription('Tire deux flèches.'));

        $kind = KindFactory::createOne(['name' => 'Elfe']);
        KindTalentBonusFactory::createOne(['kind' => $kind, 'talent' => $archery, 'value' => 2]);

        $character = CharacterFactory::createOne([
            'game' => $this->game,
            'user' => UserFactory::createOne(['username' => 'Léa']),
            'name' => 'Aelys',
            'lastName' => null,
            'level' => 4,
            'kind' => $kind,
            'characterClass' => CharacterClassFactory::createOne(['name' => 'Rôdeuse']),
            'currentHealthPoints' => 12,
            'maxHealthPoints' => 20,
            'maxLoadPoints' => 30000,
            'note' => 'Doit une faveur au roi.',
            'spells' => [SpellFactory::createOne([
                'name' => 'Flèche de feu',
                'manaCost' => 5,
                'actionPointCost' => 40,
                'damageLines' => [new DamageLine(1, 6, 2, DamageTypeEnum::MAGICAL, ElementEnum::FIRE)],
            ])],
        ])->_real();

        BeingTalentFactory::createOne(['being' => $character, 'talent' => $archery, 'value' => 12]);
        WeaponFactory::createOne([
            'game' => $this->game,
            'being' => $character,
            'name' => 'Arc long',
            'weight' => 1500,
            'isEquipped' => true,
        ]);

        $character->addPrimaryTalent($archery);

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $rope = ItemFactory::createOne(['name' => 'Corde', 'weight' => 200, 'description' => ''])->_real();
        $entityManager->persist(new BeingItem()->setBeing($character)->setItem($rope)->setQuantity(3));
        $entityManager->flush();

        return $character;
    }

    private function sheetUrl(Character $character): string
    {
        return sprintf('/games/%d/characters/%d', $this->game->getId(), $character->getId());
    }
}
