<?php

namespace App\Command;

use App\Entity\Player;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:ban', 'Bans a player: they disappear for everybody and can\'t use the server anymore')]
final class BanCommand
{
    public function __construct(private readonly Moderation $moderation)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Player id')] string $player, #[Argument('For your records')] string $reason = ''): int
    {
        return $this->moderation->onPlayer($io, $player, function (Player $p) use ($reason): string {
            $p->bannedAt = new \DateTimeImmutable();
            $p->banReason = mb_substr($reason, 0, 200);
            $this->moderation->resolve('accused', $p);

            return 'Banned.';
        });
    }
}
