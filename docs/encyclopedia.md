# Encyclopedia

## Status

**Not yet fully implemented.** The encyclopedia pattern exists in the codebase but the backoffice management UI for it is incomplete:
only the talents can be consulted and edited (see below). The other entries cannot be edited yet (`TODO.md`, project 3).

## Concept

`Encyclopedia` (`src/Entity/Encyclopedia.php`) is a `MappedSuperclass` for shared game-reference content. Entities extending it are **global** — shared across all games and characters:

- `Skill`
- `Talent`
- `Spell`
- `Item`
- `EquipmentTemplate`
- `MonsterTemplate`
- `CharacterTemplate`
- `NonPlayableCharacterTemplate`

## Implication

When an entity references an encyclopedia entry (e.g. attaching a `Skill` to a weapon), the entry is **looked up by name** and reused if it exists. Entries are never duplicated. A `Skill` named "Tir" reused for the next weapon with the same attack.

This means editing an encyclopedia entry (e.g. changing a Skill's damage) affects **all characters** that reference it.

## Back office

Browsing is open to every signed-in user; creating, editing and deleting entries requires `ROLE_ADMIN` (see `docs/auth.md`).

- **`/encyclopedia`** — one line per entry type with its number of entries (and an "Ajouter" link for admins).
  **Skills and monster templates are left out**: their pages are broken (`exhaustCost` no longer exists on `Skill`,
  a `Specie` printed as a string). Their routes still exist; add them back once their pages are reworked.
- **`/encyclopedia/talents`** — every talent sorted by name with the French collation (`TalentRepository::findAllWithLevelsOrderedByName()`,
  sorted in PHP since the database collation may compare bytes), one mark per tier (greyed out when the talent does not define it)
  and the number of **characters** having it (monsters and NPCs left out; `countCharactersPerTalent()`). Three queries, whatever the number of talents.
  Duplicates show up here: the unused copies have no tier and no character (see "Unicité des noms" in `TODO.md`).
- **`/encyclopedia/talents/{id}`** — description, notes and **always the five tiers** in progression order
  (`TierEnum` declaration order, `Talent::getTalentLevel(TierEnum)`), the missing ones greyed out as "Non défini". `404` for an unknown id.
  Admins get a "Modifier" link.
- **`/encyclopedia/talents/{id}/edit`** (`ROLE_ADMIN`) — name, description, notes and the five tiers (threshold + description).
  The form edits a DTO (`App\Dto\TalentData` / `TalentTierData`, form `TalentEditType`) applied to the talent only once valid:
  - a tier is **defined by its description**: emptying both its description and its threshold removes the tier (the level row
    is deleted); a description without threshold, or a threshold without description, is refused;
  - the thresholds of the defined tiers must **increase** in progression order (the sheets show the last tier reached);
  - a **rename** cannot take the name of another talent (entries are looked up by name); a duplicate keeping its own name stays editable;
  - the page warns that the talent is shared: the change applies to every sheet that has it (the API, the front and the back office sheet
    read the talent levels live);
  - invalid form → `422` (Turbo only renders a submitted form again from an error status); saved → `303` to the talent page with a flash.

### Tiers

`TierEnum` (novice, companion, adept, expert, legendary) is declared in progression order and stored by value; `TierEnum::label()`
gives the French label (Novice, Compagnon, Adepte, Expert, Légendaire). The back office character sheet receives the serialized value
and uses the `tier_label` Twig filter. The API still returns the raw value (`talents[].talentLevels[].tier`).
