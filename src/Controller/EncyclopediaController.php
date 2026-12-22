<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\TalentData;
use App\Entity\CharacterTemplate;
use App\Entity\EquipmentTemplate;
use App\Entity\Item;
use App\Entity\MonsterTemplate;
use App\Entity\NonPlayableCharacterTemplate;
use App\Entity\Skill;
use App\Entity\Spell;
use App\Entity\Talent;
use App\FormType\ArmamentTemplateType;
use App\FormType\CharacterTemplateType;
use App\FormType\ItemType;
use App\FormType\MonsterTemplateType;
use App\FormType\NonPlayableCharacterTemplateType;
use App\FormType\SkillType;
use App\FormType\SpellType;
use App\FormType\TalentEditType;
use App\FormType\TalentType;
use App\Repository\CharacterTemplateRepository;
use App\Repository\EquipmentTemplateRepository;
use App\Repository\ItemRepository;
use App\Repository\MonsterTemplateRepository;
use App\Repository\NonPlayableCharacterTemplateRepository;
use App\Repository\SkillRepository;
use App\Repository\SpellRepository;
use App\Repository\TalentRepository;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

#[AsController]
readonly class EncyclopediaController
{
    public function __construct(
        private RouterInterface $router,
        private FormFactoryInterface $formFactory,
        private Environment $twig,
        private ItemRepository $itemRepository,
        private SkillRepository $skillRepository,
        private SpellRepository $spellRepository,
    ) {
    }

    /**
     * Skills and monster templates are left out for now: their pages are broken (see TODO.md).
     */
    #[Route('/encyclopedia', name: 'show_encyclopedia', methods: ['GET'])]
    public function showEncyclopedia(
        SpellRepository $spellRepository,
        TalentRepository $talentRepository,
        ItemRepository $itemRepository,
        EquipmentTemplateRepository $armamentTemplateRepository,
        NonPlayableCharacterTemplateRepository $nonPlayableCharacterTemplateRepository,
        CharacterTemplateRepository $characterTemplateRepository,
    ): Response {
        return new Response(
            $this->twig->render('encyclopedia/show_encyclopedia.html.twig', [
                'counts' => [
                    'talents' => $talentRepository->count(),
                    'spells' => $spellRepository->count(),
                    'items' => $itemRepository->count(),
                    'armamentTemplates' => $armamentTemplateRepository->count(),
                    'nonPlayableCharacterTemplates' => $nonPlayableCharacterTemplateRepository->count(),
                    'characterTemplates' => $characterTemplateRepository->count(),
                ],
            ])
        );
    }

    #[Route('/encyclopedia/create-spell',
        name: 'encyclopedia_create_spell',
        methods: ['GET', 'POST']
    )]
    #[IsGranted('ROLE_ADMIN')]
    public function createSpell(
        Request $request,
        SpellRepository $spellRepository,
    ): Response|RedirectResponse {
        $form = $this->formFactory->create(SpellType::class);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var Spell $spell */
            $spell = $form->getData();

            $spellRepository->save($spell);

            return new RedirectResponse($this->router->generate('show_encyclopedia'));
        }

        return new Response(
            $this->twig->render('encyclopedia/spell/create.html.twig', [
                'form' => $form->createView(),
            ])
        );
    }

    #[Route('/encyclopedia/spells', name: 'encyclopedia_show_spells', methods: ['GET'])]
    public function showSpells(SpellRepository $spellRepository): Response
    {
        $spells = $spellRepository->findAll();

        return new Response(
            $this->twig->render('encyclopedia/spell/list.html.twig', [
                'spells' => $spells,
            ])
        );
    }

    #[Route('/encyclopedia/spells/{id}', name: 'encyclopedia_show_spell', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function showSpell(
        SpellRepository $spellRepository,
        int $id,
    ): Response {
        $spell = $spellRepository->find($id);

        return new Response(
            $this->twig->render('encyclopedia/spell/show.html.twig', [
                'spell' => $spell,
            ])
        );
    }

    // @TODO: should be updated to use DELETE HTTP method, but must use AJAX in front to do so
    #[Route('/encyclopedia/spells/{id}/delete',
        name: 'encyclopedia_delete_spell',
        requirements: ['id' => '\d+'],
        methods: ['GET']
    )]
    #[IsGranted('ROLE_ADMIN')]
    public function deleteSpell(
        int $id,
        SpellRepository $spellRepository,
    ): Response {
        $spell = $spellRepository->find($id);

        if ($spell) {
            $spellRepository->delete($spell);
        }

        return new RedirectResponse($this->router->generate('encyclopedia_show_spells'));
    }

    #[Route('/encyclopedia/create-talent',
        name: 'encyclopedia_create_talent',
        methods: ['GET', 'POST']
    )]
    #[IsGranted('ROLE_ADMIN')]
    public function createTalent(
        Request $request,
        TalentRepository $talentRepository,
    ): Response|RedirectResponse {
        $form = $this->formFactory->create(TalentType::class);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var Talent $talent */
            $talent = $form->getData();

            $talentRepository->save($talent);

            return new RedirectResponse($this->router->generate('show_encyclopedia'));
        }

        return new Response(
            $this->twig->render('encyclopedia/talent/create.html.twig', [
                'form' => $form->createView(),
            ])
        );
    }

    #[Route('/encyclopedia/talents', name: 'encyclopedia_show_talents', methods: ['GET'])]
    public function showTalents(TalentRepository $talentRepository): Response
    {
        return new Response(
            $this->twig->render('encyclopedia/talent/list.html.twig', [
                'talents' => $talentRepository->findAllWithLevelsOrderedByName(),
                'characterCounts' => $talentRepository->countCharactersPerTalent(),
            ])
        );
    }

    #[Route('/encyclopedia/talents/{id}', name: 'encyclopedia_show_talent', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function showTalent(
        #[MapEntity(id: 'id')] Talent $talent,
    ): Response {
        return new Response(
            $this->twig->render('encyclopedia/talent/show.html.twig', [
                'talent' => $talent,
            ])
        );
    }

    /**
     * A talent is shared by every game: the change applies to every sheet that has it.
     */
    #[Route('/encyclopedia/talents/{id}/edit',
        name: 'encyclopedia_edit_talent',
        requirements: ['id' => '\d+'],
        methods: ['GET', 'POST']
    )]
    #[IsGranted('ROLE_ADMIN')]
    public function editTalent(
        Request $request,
        #[MapEntity(id: 'id')] Talent $talent,
        TalentRepository $talentRepository,
    ): Response {
        $data = TalentData::fromTalent($talent);
        $form = $this->formFactory->create(TalentEditType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Talents are looked up by name (import, commands): a rename must not create a duplicate.
            $name = trim((string) $data->name);
            if ($name !== $talent->getName() && null !== $talentRepository->findOneByName($name)) {
                $form->get('name')->addError(new FormError('Un autre talent porte déjà ce nom.'));
            } else {
                $data->applyTo($talent);
                $talentRepository->save($talent);

                $session = $request->getSession();
                if ($session instanceof FlashBagAwareSessionInterface) {
                    $session->getFlashBag()->add('success', 'Talent enregistré.');
                }

                return new RedirectResponse(
                    $this->router->generate('encyclopedia_show_talent', ['id' => $talent->getId()]),
                    Response::HTTP_SEE_OTHER,
                );
            }
        }

        return new Response(
            $this->twig->render('encyclopedia/talent/edit.html.twig', [
                'talent' => $talent,
                'form' => $form->createView(),
                'characterCount' => $talentRepository->countCharactersPerTalent()[(int) $talent->getId()] ?? 0,
            ]),
            // Turbo only renders a submitted form again from an error status.
            $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
        );
    }

    // @TODO: should be updated to use DELETE HTTP method, but must use AJAX in front to do so
    #[Route('/encyclopedia/talents/{id}/delete',
        name: 'encyclopedia_delete_talent',
        requirements: ['id' => '\d+'],
        methods: ['GET']
    )]
    #[IsGranted('ROLE_ADMIN')]
    public function deleteTalent(
        int $id,
        TalentRepository $talentRepository,
    ): Response {
        $talent = $talentRepository->find($id);

        if ($talent) {
            $talentRepository->delete($talent);
        }

        return new RedirectResponse($this->router->generate('encyclopedia_show_talents'));
    }

    #[Route('/encyclopedia/items/create',
        name: 'encyclopedia_create_item',
        methods: ['GET', 'POST']
    )]
    #[IsGranted('ROLE_ADMIN')]
    public function createItem(
        Request $request,
    ): Response|RedirectResponse {
        $form = $this->formFactory->create(ItemType::class);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var Item $spell */
            $item = $form->getData();

            $this->itemRepository->save($item);

            return new RedirectResponse($this->router->generate('show_encyclopedia'));
        }

        return new Response(
            $this->twig->render('encyclopedia/item/create.html.twig', [
                'form' => $form->createView(),
            ])
        );
    }

    #[Route('/encyclopedia/items', name: 'encyclopedia_show_items', methods: ['GET'])]
    public function showItems(ItemRepository $itemRepository): Response
    {
        $items = $itemRepository->findAll();

        return new Response(
            $this->twig->render('encyclopedia/item/list.html.twig', [
                'items' => $items,
            ])
        );
    }

    #[Route('/encyclopedia/items/{id}', name: 'encyclopedia_show_item', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function showItem(
        ItemRepository $itemRepository,
        int $id,
    ): Response {
        $item = $itemRepository->find($id);

        return new Response(
            $this->twig->render('encyclopedia/item/show.html.twig', [
                'item' => $item,
            ])
        );
    }

    // @TODO: should be updated to use DELETE HTTP method, but must use AJAX in front to do so
    #[Route('/encyclopedia/items/{id}/delete',
        name: 'encyclopedia_delete_item',
        requirements: ['id' => '\d+'],
        methods: ['GET']
    )]
    #[IsGranted('ROLE_ADMIN')]
    public function deleteItem(
        int $id,
        ItemRepository $itemRepository,
    ): Response {
        $item = $itemRepository->find($id);

        if ($item) {
            $itemRepository->delete($item);
        }

        return new RedirectResponse($this->router->generate('encyclopedia_show_items'));
    }

    #[Route('/encyclopedia/create-skill',
        name: 'encyclopedia_create_skill',
        methods: ['GET', 'POST']
    )]
    #[IsGranted('ROLE_ADMIN')]
    public function createSkill(
        Request $request,
        SkillRepository $skillRepository,
    ): Response|RedirectResponse {
        $form = $this->formFactory->create(SkillType::class);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var Skill $spell */
            $skill = $form->getData();

            $skillRepository->save($skill);

            return new RedirectResponse($this->router->generate('show_encyclopedia'));
        }

        return new Response(
            $this->twig->render('encyclopedia/skill/create.html.twig', [
                'form' => $form->createView(),
            ])
        );
    }

    #[Route('/encyclopedia/skills', name: 'encyclopedia_show_skills', methods: ['GET'])]
    public function showSkills(SkillRepository $skillRepository): Response
    {
        $skills = $skillRepository->findAll();

        return new Response(
            $this->twig->render('encyclopedia/skill/list.html.twig', [
                'skills' => $skills,
            ])
        );
    }

    #[Route('/encyclopedia/skills/{id}', name: 'encyclopedia_show_skill', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function showSkill(
        SkillRepository $skillRepository,
        int $id,
    ): Response {
        $skill = $skillRepository->find($id);

        return new Response(
            $this->twig->render('encyclopedia/skill/show.html.twig', [
                'skill' => $skill,
            ])
        );
    }

    // @TODO: should be updated to use DELETE HTTP method, but must use AJAX in front to do so
    #[Route('/encyclopedia/skills/{id}/delete',
        name: 'encyclopedia_delete_skill',
        requirements: ['id' => '\d+'],
        methods: ['GET']
    )]
    #[IsGranted('ROLE_ADMIN')]
    public function deleteSkill(
        int $id,
        SkillRepository $skillRepository,
    ): Response {
        $skill = $skillRepository->find($id);

        if ($skill) {
            $skillRepository->delete($skill);
        }

        return new RedirectResponse($this->router->generate('encyclopedia_show_skills'));
    }

    #[Route('/encyclopedia/create-armament',
        name: 'encyclopedia_create_armament_template',
        methods: ['GET', 'POST']
    )]
    #[IsGranted('ROLE_ADMIN')]
    public function createArmamentTemplate(
        Request $request,
        EquipmentTemplateRepository $armamentTemplateRepository,
    ): Response|RedirectResponse {
        $form = $this->formFactory->create(ArmamentTemplateType::class);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var EquipmentTemplate $armamentTemplate */
            $armamentTemplate = $form->getData();

            $armamentTemplateRepository->save($armamentTemplate);

            return new RedirectResponse($this->router->generate('show_encyclopedia'));
        }

        return new Response(
            $this->twig->render('encyclopedia/armament_template/create.html.twig', [
                'form' => $form->createView(),
            ])
        );
    }

    #[Route('/encyclopedia/armaments', name: 'encyclopedia_show_armament_templates', methods: ['GET'])]
    public function showArmamentTemplates(EquipmentTemplateRepository $armamentTemplateRepository): Response
    {
        $armamentTemplates = $armamentTemplateRepository->findAll();

        return new Response(
            $this->twig->render('encyclopedia/armament_template/list.html.twig', [
                'armamentTemplates' => $armamentTemplates,
            ])
        );
    }

    #[Route('/encyclopedia/armaments/{id}', name: 'encyclopedia_show_armament_template', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function showArmamentTemplate(
        EquipmentTemplateRepository $armamentTemplateRepository,
        int $id,
    ): Response {
        $armamentTemplate = $armamentTemplateRepository->find($id);

        return new Response(
            $this->twig->render('encyclopedia/armament_template/show.html.twig', [
                'armamentTemplate' => $armamentTemplate,
            ])
        );
    }

    // @TODO: should be updated to use DELETE HTTP method, but must use AJAX in front to do so
    #[Route('/encyclopedia/armament/{id}/delete',
        name: 'encyclopedia_delete_armament_template',
        requirements: ['id' => '\d+'],
        methods: ['GET']
    )]
    #[IsGranted('ROLE_ADMIN')]
    public function deleteArmamentTemplate(
        int $id,
        EquipmentTemplateRepository $armamentTemplateRepository,
    ): Response {
        $armamentTemplate = $armamentTemplateRepository->find($id);

        if ($armamentTemplate) {
            $armamentTemplateRepository->delete($armamentTemplate);
        }

        return new RedirectResponse($this->router->generate('encyclopedia_show_armament_templates'));
    }

    #[Route('/encyclopedia/create-monster',
        name: 'encyclopedia_create_monster_template',
        methods: ['GET', 'POST']
    )]
    #[IsGranted('ROLE_ADMIN')]
    public function createMonsterTemplate(
        Request $request,
        MonsterTemplateRepository $monsterTemplateRepository,
    ): Response|RedirectResponse {
        $form = $this->formFactory->create(MonsterTemplateType::class);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var MonsterTemplate $monsterTemplate */
            $monsterTemplate = $form->getData();

            $monsterTemplateRepository->save($monsterTemplate);

            return new RedirectResponse($this->router->generate('show_encyclopedia'));
        }

        return new Response(
            $this->twig->render('encyclopedia/monster_template/create.html.twig', [
                'form' => $form->createView(),
            ])
        );
    }

    #[Route('/encyclopedia/monsters', name: 'encyclopedia_show_monster_templates', methods: ['GET'])]
    public function showMonsterTemplates(MonsterTemplateRepository $monsterTemplateRepository): Response
    {
        $monsterTemplates = $monsterTemplateRepository->findAll();

        return new Response(
            $this->twig->render('encyclopedia/monster_template/list.html.twig', [
                'monsterTemplates' => $monsterTemplates,
            ])
        );
    }

    #[Route('/encyclopedia/monsters/{id}', name: 'encyclopedia_show_monster_template', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function showMonsterTemplate(
        MonsterTemplateRepository $monsterTemplateRepository,
        int $id,
    ): Response {
        $monsterTemplate = $monsterTemplateRepository->find($id);

        return new Response(
            $this->twig->render('encyclopedia/monster_template/show.html.twig', [
                'monsterTemplate' => $monsterTemplate,
            ])
        );
    }

    // @TODO: should be updated to use DELETE HTTP method, but must use AJAX in front to do so
    #[Route('/encyclopedia/monster/{id}/delete',
        name: 'encyclopedia_delete_monster_template',
        requirements: ['id' => '\d+'],
        methods: ['GET']
    )]
    #[IsGranted('ROLE_ADMIN')]
    public function deleteMonsterTemplate(
        int $id,
        MonsterTemplateRepository $monsterTemplateRepository,
    ): Response {
        $monsterTemplate = $monsterTemplateRepository->find($id);

        if ($monsterTemplate) {
            $monsterTemplateRepository->delete($monsterTemplate);
        }

        return new RedirectResponse($this->router->generate('encyclopedia_show_monster_templates'));
    }

    #[Route('/encyclopedia/create-non-playable-character',
        name: 'encyclopedia_create_non_playable_character_template',
        methods: ['GET', 'POST']
    )]
    #[IsGranted('ROLE_ADMIN')]
    public function createNonPlayableCharacterTemplate(
        Request $request,
        NonPlayableCharacterTemplateRepository $nonPlayableCharacterTemplateRepository,
    ): Response|RedirectResponse {
        $form = $this->formFactory->create(NonPlayableCharacterTemplateType::class);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var NonPlayableCharacterTemplate $nonPlayableCharacterTemplate */
            $nonPlayableCharacterTemplate = $form->getData();

            $nonPlayableCharacterTemplateRepository->save($nonPlayableCharacterTemplate);

            return new RedirectResponse($this->router->generate('show_encyclopedia'));
        }

        return new Response(
            $this->twig->render('encyclopedia/npc_template/create.html.twig', [
                'form' => $form->createView(),
            ])
        );
    }

    #[Route('/encyclopedia/nonPlayableCharacters', name: 'encyclopedia_show_non_playable_character_templates', methods: ['GET'])]
    public function showNonPlayableCharacterTemplates(NonPlayableCharacterTemplateRepository $nonPlayableCharacterTemplateRepository): Response
    {
        $nonPlayableCharacterTemplates = $nonPlayableCharacterTemplateRepository->findAll();

        return new Response(
            $this->twig->render('encyclopedia/npc_template/list.html.twig', [
                'nonPlayableCharacterTemplates' => $nonPlayableCharacterTemplates,
            ])
        );
    }

    #[Route('/encyclopedia/nonPlayableCharacters/{id}', name: 'encyclopedia_show_non_playable_character_template', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function showNonPlayableCharacterTemplate(
        NonPlayableCharacterTemplateRepository $nonPlayableCharacterTemplateRepository,
        int $id,
    ): Response {
        $nonPlayableCharacterTemplate = $nonPlayableCharacterTemplateRepository->find($id);

        return new Response(
            $this->twig->render('encyclopedia/npc_template/show.html.twig', [
                'nonPlayableCharacterTemplate' => $nonPlayableCharacterTemplate,
            ])
        );
    }

    // @TODO: should be updated to use DELETE HTTP method, but must use AJAX in front to do so
    #[Route('/encyclopedia/nonPlayableCharacter/{id}/delete',
        name: 'encyclopedia_delete_non_playable_character_template',
        requirements: ['id' => '\d+'],
        methods: ['GET']
    )]
    #[IsGranted('ROLE_ADMIN')]
    public function deleteNonPlayableCharacterTemplate(
        int $id,
        NonPlayableCharacterTemplateRepository $nonPlayableCharacterTemplateRepository,
    ): Response {
        $nonPlayableCharacterTemplate = $nonPlayableCharacterTemplateRepository->find($id);

        if ($nonPlayableCharacterTemplate) {
            $nonPlayableCharacterTemplateRepository->delete($nonPlayableCharacterTemplate);
        }

        return new RedirectResponse($this->router->generate('encyclopedia_show_non_playable_character_templates'));
    }

    #[Route('/encyclopedia/create-character',
        name: 'encyclopedia_create_character_template',
        methods: ['GET', 'POST']
    )]
    #[IsGranted('ROLE_ADMIN')]
    public function createCharacterTemplate(
        Request $request,
        CharacterTemplateRepository $characterTemplateRepository,
    ): Response|RedirectResponse {
        $form = $this->formFactory->create(CharacterTemplateType::class);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var CharacterTemplate $characterTemplate */
            $characterTemplate = $form->getData();

            $characterTemplateRepository->save($characterTemplate);

            return new RedirectResponse($this->router->generate('show_encyclopedia'));
        }

        return new Response(
            $this->twig->render('encyclopedia/character_template/create.html.twig', [
                'form' => $form->createView(),
            ])
        );
    }

    #[Route('/encyclopedia/characters', name: 'encyclopedia_show_character_templates', methods: ['GET'])]
    public function showCharacterTemplates(CharacterTemplateRepository $characterTemplateRepository): Response
    {
        $characterTemplates = $characterTemplateRepository->findAll();

        return new Response(
            $this->twig->render('encyclopedia/character_template/list.html.twig', [
                'characterTemplates' => $characterTemplates,
            ])
        );
    }

    #[Route('/encyclopedia/characters/{id}', name: 'encyclopedia_show_character_template', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function showCharacterTemplate(
        CharacterTemplateRepository $characterTemplateRepository,
        int $id,
    ): Response {
        $characterTemplate = $characterTemplateRepository->find($id);

        return new Response(
            $this->twig->render('encyclopedia/character_template/show.html.twig', [
                'characterTemplate' => $characterTemplate,
            ])
        );
    }

    // @TODO: should be updated to use DELETE HTTP method, but must use AJAX in front to do so
    #[Route('/encyclopedia/character/{id}/delete',
        name: 'encyclopedia_delete_character_template',
        requirements: ['id' => '\d+'],
        methods: ['GET']
    )]
    #[IsGranted('ROLE_ADMIN')]
    public function deleteCharacterTemplate(
        int $id,
        CharacterTemplateRepository $characterTemplateRepository,
    ): Response {
        $characterTemplate = $characterTemplateRepository->find($id);

        if ($characterTemplate) {
            $characterTemplateRepository->delete($characterTemplate);
        }

        return new RedirectResponse($this->router->generate('encyclopedia_show_character_templates'));
    }
}
