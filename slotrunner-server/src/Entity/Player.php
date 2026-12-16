<?php

namespace App\Entity;

use App\Repository\PlayerRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

/**
 * An anonymous account: no e-mail, no password, no IP address. The game keeps a random token, the database only its hash.
 */
#[ORM\Entity(repositoryClass: PlayerRepository::class)]
#[ORM\Table(name: 'player')]
#[ORM\Index(name: 'player_name', columns: ['published', 'name_key'])]
#[ORM\Index(name: 'player_seen', columns: ['seen_at'])]
class Player implements UserInterface
{
    #[ORM\Id, ORM\Column(type: 'uuid')]
    public Uuid $id;

    #[ORM\Column(length: 64, unique: true)]
    public readonly string $tokenHash;

    #[ORM\Column(length: 12, unique: true)]
    public readonly string $friendCode;

    #[ORM\Column(length: 24)]
    public string $name = '';

    /** Name in lowercase without accents, for searches. */
    #[ORM\Column(length: 48)]
    public string $nameKey = '';

    #[ORM\Column(length: 180)]
    public string $bio = '';

    #[ORM\Column(length: 1040)]
    public string $avatar = 'icon:app';

    #[ORM\Column(length: 100)]
    public string $favouriteGame = '';

    #[ORM\Column(length: 100)]
    public string $hatedGame = '';

    /** Sent by the game: shown, never trusted. */
    #[ORM\Column(type: Types::FLOAT)]
    public float $losses = 0;

    /** @var array<string, float> */
    #[ORM\Column(type: Types::JSON)]
    public array $stats = [];

    /** Others only see players who saved a profile. */
    #[ORM\Column]
    public bool $published = false;

    #[ORM\Column(length: 20, unique: true, nullable: true)]
    public ?string $steamId = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?\DateTimeImmutable $bannedAt = null;

    #[ORM\Column(length: 200)]
    public string $banReason = '';

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public readonly \DateTimeImmutable $createdAt;

    /** Day of the last visit: no need to know more. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    public \DateTimeImmutable $seenAt;

    public function __construct(string $tokenHash, string $friendCode)
    {
        $this->id = Uuid::v4();
        $this->tokenHash = $tokenHash;
        $this->friendCode = $friendCode;
        $this->createdAt = new \DateTimeImmutable();
        $this->seenAt = new \DateTimeImmutable('today');
    }

    public function isBanned(): bool
    {
        return null !== $this->bannedAt;
    }

    public function getRoles(): array
    {
        return ['ROLE_PLAYER'];
    }

    public function eraseCredentials(): void
    {
    }

    public function getUserIdentifier(): string
    {
        return $this->id->toRfc4122();
    }

    /** What other players get. Never add the friend code, the Steam id or anything about moderation here. */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id->toRfc4122(),
            'name' => $this->name,
            'bio' => $this->bio,
            'avatar' => $this->avatar,
            'favourite_game' => $this->favouriteGame,
            'hated_game' => $this->hatedGame,
            'losses' => $this->losses,
            'stats' => (object) $this->stats,
        ];
    }
}
