<?php

namespace App\Command;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:dismiss', 'Closes the reports about a player or message without doing anything')]
final class DismissCommand
{
    public function __construct(private readonly Moderation $moderation)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Player or message id')] string $target): int
    {
        $io->success($this->moderation->dismissTarget($target).' report(s) closed.');

        return Command::SUCCESS;
    }
}
