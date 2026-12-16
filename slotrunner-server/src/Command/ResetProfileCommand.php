<?php

namespace App\Command;

use App\Entity\Player;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:reset-profile', 'Replaces a player\'s name, bio and avatar, without banning them')]
final class ResetProfileCommand
{
    public function __construct(private readonly Moderation $moderation)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Player id')] string $player): int
    {
        return $this->moderation->onPlayer($io, $player, function (Player $p): string {
            $p->name = 'Loser '.random_int(1000, 9999);
            $p->nameKey = mb_strtolower($p->name);
            $p->bio = '';
            $p->avatar = 'icon:app';
            $this->moderation->resolve('accused', $p);

            return 'Profile reset.';
        });
    }
}
