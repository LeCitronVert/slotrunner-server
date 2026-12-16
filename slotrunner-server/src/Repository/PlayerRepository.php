<?php

namespace App\Repository;

use App\Entity\Friendship;
use App\Entity\Player;
use App\Moderation\TextPolicy;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/** @extends ServiceEntityRepository<Player> */
final class PlayerRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Player::class);
    }

    /** Everybody who can be shown to other players. */
    private function visible(): QueryBuilder
    {
        return $this->createQueryBuilder('p')->where('p.published = true AND p.bannedAt IS NULL');
    }

    public function findVisible(Uuid $id): ?Player
    {
        return $this->visible()->andWhere('p.id = :id')->setParameter('id', $id, 'uuid')->getQuery()->getOneOrNullResult();
    }

    /** @return Player[] */
    public function search(string $text, int $limit = 20): array
    {
        // % and _ typed by the player are plain characters.
        $prefix = addcslashes(TextPolicy::searchKey($text), '\\%_').'%';

        return $this->visible()->andWhere("p.nameKey LIKE :prefix ESCAPE '\\'")->setParameter('prefix', $prefix)
            ->orderBy('p.nameKey')->addOrderBy('p.id')->setMaxResults($limit)->getQuery()->getResult();
    }

    /** @return Player[] distinct, without $except */
    public function random(int $count, Player $except): array
    {
        $found = [];
        // Ids are random: the few after a random point are random players. Wraps around at the end.
        foreach ([Uuid::v4(), Uuid::fromString('00000000-0000-0000-0000-000000000000')] as $from) {
            if (count($found) >= $count) {
                break;
            }
            $query = $this->visible()->andWhere('p.id > :from AND p.id <> :me')->setParameter('from', $from, 'uuid')->setParameter('me', $except->id, 'uuid');
            foreach ($query->orderBy('p.id')->setMaxResults($count)->getQuery()->getResult() as $p) {
                $found[$p->getUserIdentifier()] = $p;
            }
        }
        $found = array_slice($found, 0, $count);
        shuffle($found);

        return $found;
    }

    /** @return Player[] */
    public function friendsOf(Player $player): array
    {
        return $this->visible()->innerJoin(Friendship::class, 'f', 'WITH', 'f.friend = p')->andWhere('f.player = :me')->setParameter('me', $player->id, 'uuid')
            ->orderBy('p.nameKey')->setMaxResults(200)->getQuery()->getResult();
    }

    /** @param string[] $steamIds @return Player[] */
    public function withSteamIds(array $steamIds): array
    {
        return [] === $steamIds ? [] : $this->visible()->andWhere('p.steamId IN (:ids)')->setParameter('ids', $steamIds)->setMaxResults(200)->getQuery()->getResult();
    }
}
