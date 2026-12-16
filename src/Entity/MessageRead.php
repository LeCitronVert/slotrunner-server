<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** A message a player already got, so they don't get it twice. */
#[ORM\Entity]
#[ORM\Table(name: 'message_read')]
class MessageRead
{
    public function __construct(
        #[ORM\Id, ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public readonly Player $player,
        #[ORM\Id, ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public readonly CafeMessage $message,
    ) {
    }
}
