<?php

namespace App\Command;

use App\Entity\Player;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:unban', 'Lifts a ban')]
final class UnbanCommand
{
    public function __construct(private readonly Moderation $moderation)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Player id')] string $player): int
    {
        return $this->moderation->onPlayer($io, $player, function (Player $p): string {
            $p->bannedAt = null;

            return 'Unbanned.';
        });
    }
}
