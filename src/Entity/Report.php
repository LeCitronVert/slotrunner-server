<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'report')]
#[ORM\UniqueConstraint(name: 'report_once', columns: ['reporter_id', 'kind', 'target_id'])]
#[ORM\Index(name: 'report_queue', columns: ['resolved', 'created_at'])]
class Report
{
    public const KINDS = ['player', 'message'];
    public const REASONS = ['hate', 'sexual', 'spam', 'other'];

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public readonly \DateTimeImmutable $createdAt;

    #[ORM\Column]
    public bool $resolved = false;

    /** @param array<string, mixed> $snapshot what was reported, as it was then: profiles get edited */
    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public readonly Player $reporter,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public readonly Player $accused,
        #[ORM\Column(length: 10)]
        public readonly string $kind,
        #[ORM\Column(length: 36)]
        public readonly string $targetId,
        #[ORM\Column(length: 10)]
        public readonly string $reason,
        #[ORM\Column(type: Types::JSON)]
        public readonly array $snapshot,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }
}
