<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** $player follows $friend. One way: adding somebody by code doesn't show anything to them. */
#[ORM\Entity]
#[ORM\Table(name: 'friendship')]
class Friendship
{
    public function __construct(
        #[ORM\Id, ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public readonly Player $player,
        #[ORM\Id, ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public readonly Player $friend,
    ) {
    }
}
