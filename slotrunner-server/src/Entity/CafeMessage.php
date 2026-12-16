<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'cafe_message')]
#[ORM\Index(name: 'cafe_message_pick', columns: ['hidden', 'id'])]
#[ORM\Index(name: 'cafe_message_created', columns: ['created_at'])]
class CafeMessage
{
    /** Random (v4): picking a random message is picking the next id after a random one. */
    #[ORM\Id, ORM\Column(type: 'uuid')]
    public Uuid $id;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public readonly \DateTimeImmutable $createdAt;

    #[ORM\Column]
    public bool $hidden = false;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public readonly Player $author,
        #[ORM\Column(length: 140)]
        public readonly string $text,
    ) {
        $this->id = Uuid::v4();
        $this->createdAt = new \DateTimeImmutable();
    }
}
