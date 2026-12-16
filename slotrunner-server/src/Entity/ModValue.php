<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** A value a mod saved for a player. Kept as the JSON text that was checked, never interpreted by the server. */
#[ORM\Entity]
#[ORM\Table(name: 'mod_value')]
#[ORM\Index(name: 'mod_value_recent', columns: ['mod_id', 'name', 'updated_at'])]
class ModValue
{
    #[ORM\Column(type: Types::TEXT)]
    public string $json = 'null';

    #[ORM\Column]
    public int $bytes = 0;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public \DateTimeImmutable $updatedAt;

    public function __construct(
        #[ORM\Id, ORM\Column(length: 64)]
        public readonly string $modId,
        #[ORM\Id, ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public readonly Player $player,
        #[ORM\Id, ORM\Column(length: 64)]
        public readonly string $name,
    ) {
    }
}
