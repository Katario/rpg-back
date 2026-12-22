<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller\Web;

use App\Controller\EncyclopediaController;
use App\Controller\GameController;
use App\Entity\Talent;
use App\Entity\TalentLevel;
use App\Entity\User;
use App\Enum\TierEnum;
use App\Fixtures\DataFixtures\Factory\BeingTalentFactory;
use App\Fixtures\DataFixtures\Factory\CharacterFactory;
use App\Fixtures\DataFixtures\Factory\GameFactory;
use App\Fixtures\DataFixtures\Factory\MonsterFactory;
use App\Fixtures\DataFixtures\Factory\TalentFactory;
use App\Fixtures\DataFixtures\Factory\UserFactory;
use App\Repository\TalentRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

#[CoversClass(EncyclopediaController::class)]
#[CoversClass(GameController::class)]
#[CoversClass(TalentRepository::class)]
#[CoversClass(Talent::class)]
class EncyclopediaTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;
    private User $gameMaster;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // Browsing the encyclopedia needs no role: any signed-in user, here a game master.
        $this->gameMaster = UserFactory::createOne(['email' => 'gm@example.com'])->_real();
        $this->client->loginUser($this->gameMaster);
    }

    public function testTheHomeListsTheBrowsableSections(): void
    {
        $this->createTalent('Parade');
        $this->createTalent('Alchimie');

        $crawler = $this->client->request('GET', '/encyclopedia');

        self::assertResponseIsSuccessful();
        self::assertSame('Talents 2', $this->text($crawler->filter('main li')->first()));
        // Their pages are broken: left out until they are reworked.
        self::assertSelectorNotExists('a[href="/encyclopedia/skills"]');
        self::assertSelectorNotExists('a[href="/encyclopedia/monsters"]');
    }

    public function testTheGamePageLeadsToTheEncyclopedia(): void
    {
        $game = GameFactory::createOne(['gameMaster' => $this->gameMaster]);

        $crawler = $this->client->request('GET', sprintf('/games/%d', $game->getId()));
        self::assertResponseIsSuccessful();

        $this->client->click($crawler->selectLink('Consulter l’encyclopédie')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Encyclopédie');
    }

    public function testTheTalentsAreSortedByNameWithTheirTiersAndCharacters(): void
    {
        $parade = $this->createTalent('Parade', [
            TierEnum::NOVICE->value => 20,
            TierEnum::ADEPT->value => 50,
        ]);
        $this->createTalent('Alchimie');
        // Sorted like a dictionary: accents and case do not push a name to the end.
        $this->createTalent('Éloquence');
        $this->createTalent('marchandage');
        BeingTalentFactory::createOne(['being' => CharacterFactory::createOne(), 'talent' => $parade, 'value' => 25]);
        BeingTalentFactory::createOne(['being' => CharacterFactory::createOne(), 'talent' => $parade, 'value' => 60]);
        // Monsters and NPCs are not characters.
        BeingTalentFactory::createOne(['being' => MonsterFactory::createOne(), 'talent' => $parade, 'value' => 10]);

        $crawler = $this->client->request('GET', '/encyclopedia/talents');

        self::assertResponseIsSuccessful();
        self::assertSame(
            [['Alchimie', '0'], ['Éloquence', '0'], ['marchandage', '0'], ['Parade', '2']],
            $crawler->filter('tbody tr')->each(fn (Crawler $row): array => [
                $this->text($row->filter('td')->first()),
                $this->text($row->filter('td')->eq(2)),
            ]),
        );
        // One mark per tier: the defined ones give their threshold, the others are greyed out.
        $marks = $crawler->filter('tbody tr')->eq(3)->filter('span[title]');
        self::assertSame(['N', 'C', 'A', 'E', 'L'], $marks->each(fn (Crawler $mark): string => $this->text($mark)));
        self::assertSame(
            ['Novice — 20 pts', 'Compagnon — non défini', 'Adepte — 50 pts', 'Expert — non défini', 'Légendaire — non défini'],
            $marks->each(fn (Crawler $mark): string => (string) $mark->attr('title')),
        );
        self::assertSelectorExists(sprintf('a[href="/encyclopedia/talents/%d"]', $parade->getId()));
    }

    public function testATalentShowsItsFiveTiersInProgressionOrder(): void
    {
        // Created out of order: the page follows the tiers, not the creation order.
        $talent = $this->createTalent('Alchimie', [
            TierEnum::EXPERT->value => 75,
            TierEnum::NOVICE->value => 20,
        ]);

        $crawler = $this->client->request('GET', sprintf('/encyclopedia/talents/%d', $talent->getId()));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Alchimie');
        self::assertSelectorTextContains('main', 'Reconnaît les plantes.');
        self::assertSame(
            [
                'Novice 20 pts Palier novice de Alchimie.',
                'Compagnon Non défini',
                'Adepte Non défini',
                'Expert 75 pts Palier expert de Alchimie.',
                'Légendaire Non défini',
            ],
            $crawler->filter('ol li')->each(fn (Crawler $tier): string => $this->text($tier)),
        );
        self::assertSelectorExists('nav a[href="/encyclopedia/talents"]');
    }

    public function testAnUnknownTalentIsNotFound(): void
    {
        $this->client->request('GET', '/encyclopedia/talents/999999');

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @param array<string, int> $levels tier value => required points
     */
    private function createTalent(string $name, array $levels = []): Talent
    {
        $talent = TalentFactory::createOne(['name' => $name, 'description' => 'Reconnaît les plantes.'])->_real();
        foreach ($levels as $tier => $requiredPoints) {
            $talent->addTalentLevel(new TalentLevel()
                ->setTier(TierEnum::from($tier))
                ->setRequiredPoints($requiredPoints)
                ->setDescription(sprintf('Palier %s de %s.', $tier, $name)));
        }
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        return $talent;
    }

    /**
     * The node text with its whitespace collapsed.
     */
    private function text(Crawler $node): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $node->text()));
    }
}
