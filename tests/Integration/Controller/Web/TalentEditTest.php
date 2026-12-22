<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller\Web;

use App\Controller\EncyclopediaController;
use App\Dto\TalentData;
use App\Dto\TalentTierData;
use App\Entity\Talent;
use App\Entity\TalentLevel;
use App\Entity\User;
use App\Enum\TierEnum;
use App\Fixtures\DataFixtures\Factory\TalentFactory;
use App\Fixtures\DataFixtures\Factory\UserFactory;
use App\FormType\TalentEditType;
use App\FormType\TalentTierType;
use App\Repository\TalentRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

#[CoversClass(EncyclopediaController::class)]
#[CoversClass(TalentData::class)]
#[CoversClass(TalentTierData::class)]
#[CoversClass(TalentEditType::class)]
#[CoversClass(TalentTierType::class)]
class TalentEditTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;
    private User $admin;
    private Talent $talent;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->admin = UserFactory::createOne(['email' => 'admin@example.com', 'roles' => ['ROLE_ADMIN']])->_real();
        $this->talent = TalentFactory::createOne([
            'name' => 'Alchimie',
            'description' => 'Prépare des potions.',
            'note' => '',
        ])->_real();
        $this->talent
            ->addTalentLevel($this->level(TierEnum::NOVICE, 20, 'Reconnaît un ingrédient.'))
            ->addTalentLevel($this->level(TierEnum::ADEPT, 50, 'Avantage sur les potions.'))
            ->addTalentLevel($this->level(TierEnum::EXPERT, 75, 'Reconnaît trois ingrédients.'));
        self::getContainer()->get(EntityManagerInterface::class)->flush();
    }

    public function testAnAdminEditsTheTalentAndItsTiers(): void
    {
        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', $this->talentUrl());
        $crawler = $this->client->click($crawler->selectLink('Modifier')->link());
        self::assertResponseIsSuccessful();
        // The form starts from the current talent.
        self::assertInputValueSame('talent_edit[name]', 'Alchimie');
        self::assertInputValueSame('talent_edit[tiers][adept][requiredPoints]', '50');

        $this->client->submit($crawler->selectButton('Enregistrer')->form(), [
            'talent_edit[name]' => 'Alchimie avancée',
            'talent_edit[note]' => 'Revue en séance.',
            // Changed, added, removed; the expert tier is kept as is.
            'talent_edit[tiers][novice][requiredPoints]' => '25',
            'talent_edit[tiers][novice][description]' => 'Reconnaît deux ingrédients.',
            'talent_edit[tiers][companion][requiredPoints]' => '35',
            'talent_edit[tiers][companion][description]' => 'Prépare des onguents.',
            'talent_edit[tiers][adept][requiredPoints]' => '',
            'talent_edit[tiers][adept][description]' => '',
        ]);

        self::assertResponseRedirects($this->talentUrl(), 303);
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextSame('[role="status"]', 'Talent enregistré.');
        self::assertSelectorTextSame('h1', 'Alchimie avancée');
        self::assertSelectorTextContains('main', 'Revue en séance.');
        self::assertSame(
            [
                'Novice 25 pts Reconnaît deux ingrédients.',
                'Compagnon 35 pts Prépare des onguents.',
                'Adepte Non défini',
                'Expert 75 pts Reconnaît trois ingrédients.',
                'Légendaire Non défini',
            ],
            $crawler->filter('ol li')->each(fn (Crawler $tier): string => $this->text($tier)),
        );
        self::assertSame(3, self::getContainer()->get(EntityManagerInterface::class)->getRepository(TalentLevel::class)->count());
    }

    public function testIncompleteOrUnorderedTiersAreRefused(): void
    {
        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', $this->editUrl());

        $this->client->submit($crawler->selectButton('Enregistrer')->form(), [
            'talent_edit[name]' => '',
            // A description without threshold, a threshold without description, a threshold below the previous tier.
            'talent_edit[tiers][companion][description]' => 'Prépare des onguents.',
            'talent_edit[tiers][legendary][requiredPoints]' => '100',
            'talent_edit[tiers][expert][requiredPoints]' => '40',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Le nom est obligatoire.');
        self::assertSelectorTextContains('main', 'Indiquez le seuil du palier.');
        self::assertSelectorTextContains('main', 'Décrivez le palier, ou videz son seuil pour le retirer.');
        self::assertSelectorTextContains('main', 'Le seuil doit dépasser celui du palier Adepte (50 pts).');
        $this->assertTheTalentIsUnchanged();
    }

    public function testARenameCannotTakeTheNameOfAnotherTalent(): void
    {
        TalentFactory::createOne(['name' => 'Parade']);

        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', $this->editUrl());
        $this->client->submit($crawler->selectButton('Enregistrer')->form(), ['talent_edit[name]' => 'Parade']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Un autre talent porte déjà ce nom.');
        $this->assertTheTalentIsUnchanged();
    }

    /**
     * Duplicates left by old imports must stay editable: keeping their name is not a rename.
     */
    public function testADuplicateKeepsItsNameWhenEdited(): void
    {
        TalentFactory::createOne(['name' => 'Alchimie']);

        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', $this->editUrl());
        $this->client->submit($crawler->selectButton('Enregistrer')->form(), ['talent_edit[description]' => 'Distille.']);

        self::assertResponseRedirects($this->talentUrl(), 303);
    }

    public function testOnlyAnAdminEditsATalent(): void
    {
        $this->client->loginUser(UserFactory::createOne()->_real());

        $this->client->request('GET', $this->talentUrl());
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists(sprintf('a[href="%s"]', $this->editUrl()));

        $this->client->request('GET', $this->editUrl());
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', $this->editUrl(), ['talent_edit' => ['name' => 'Piraté']]);
        self::assertResponseStatusCodeSame(403);
        $this->assertTheTalentIsUnchanged();
    }

    public function testAnUnknownTalentIsNotFound(): void
    {
        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/encyclopedia/talents/999999/edit');

        self::assertResponseStatusCodeSame(404);
    }

    private function assertTheTalentIsUnchanged(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $talent = self::getContainer()->get(TalentRepository::class)->find($this->talent->getId());

        self::assertInstanceOf(Talent::class, $talent);
        self::assertSame('Alchimie', $talent->getName());
        $thresholds = array_map(static fn (TalentLevel $level): int => $level->getRequiredPoints(), $talent->getTalentLevels()->toArray());
        sort($thresholds);
        self::assertSame([20, 50, 75], $thresholds);
    }

    private function level(TierEnum $tier, int $requiredPoints, string $description): TalentLevel
    {
        return new TalentLevel()->setTier($tier)->setRequiredPoints($requiredPoints)->setDescription($description);
    }

    private function talentUrl(): string
    {
        return sprintf('/encyclopedia/talents/%d', $this->talent->getId());
    }

    private function editUrl(): string
    {
        return $this->talentUrl().'/edit';
    }

    /**
     * The node text with its whitespace collapsed.
     */
    private function text(Crawler $node): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $node->text()));
    }
}
