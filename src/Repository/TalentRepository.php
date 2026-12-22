<?php

namespace App\Repository;

use App\Entity\BeingTalent;
use App\Entity\Character;
use App\Entity\Talent;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Talent>
 */
class TalentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Talent::class);
    }

    public function findOneByName(string $name): ?Talent
    {
        return $this->findOneBy(['name' => $name]);
    }

    /**
     * Every talent sorted by name, its levels loaded in the same query.
     *
     * Sorted in PHP: the database collation may compare bytes ("Éloquence" after "Volonté", lowercase after
     * uppercase), whereas the French collation sorts like a dictionary. Same names keep their creation order.
     *
     * @return list<Talent>
     */
    public function findAllWithLevelsOrderedByName(): array
    {
        /** @var list<Talent> $talents */
        $talents = $this->createQueryBuilder('talent')
            ->leftJoin('talent.talentLevels', 'talentLevel')
            ->addSelect('talentLevel')
            ->orderBy('talent.id', 'ASC')
            ->getQuery()
            ->getResult();

        $collator = new \Collator('fr_FR');
        usort($talents, static fn (Talent $a, Talent $b): int => (int) $collator->compare($a->getName(), $b->getName()));

        return $talents;
    }

    /**
     * Number of characters (monsters and NPCs left out) having each talent.
     *
     * @return array<int, int> talent id => number of characters; unused talents are absent
     */
    public function countCharactersPerTalent(): array
    {
        /** @var list<array{talentId: int|string, characters: int|string}> $rows */
        $rows = $this->getEntityManager()->createQueryBuilder()
            ->select('IDENTITY(beingTalent.talent) AS talentId', 'COUNT(being.id) AS characters')
            ->from(BeingTalent::class, 'beingTalent')
            ->join('beingTalent.being', 'being')
            ->where(sprintf('being INSTANCE OF %s', Character::class))
            ->groupBy('beingTalent.talent')
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row['talentId']] = (int) $row['characters'];
        }

        return $counts;
    }

    public function delete(Talent $talent): void
    {
        $this->getEntityManager()->remove($talent);
        $this->getEntityManager()->flush();
    }

    public function save(Talent $talent): void
    {
        $this->getEntityManager()->persist($talent);
        $this->getEntityManager()->flush();
    }
}
