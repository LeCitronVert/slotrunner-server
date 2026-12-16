<?php

namespace App\Command;

use App\Entity\CafeMessage;
use App\Entity\Player;
use App\Entity\Report;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:purge', 'Deletes old messages, closed reports and abandoned accounts. Run it daily')]
final class PurgeCommand
{
    public function __construct(private readonly Moderation $moderation)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Option('Days a message lives')] int $messages = 90, #[Option('Months before an unused account goes')] int $accounts = 18): int
    {
        $run = fn (string $dql, string $since) => $this->moderation->em->createQuery($dql)->setParameter('since', new \DateTimeImmutable($since))->execute();
        $io->success(sprintf('Deleted %d message(s), %d report(s), %d account(s).',
            $run('DELETE '.CafeMessage::class.' m WHERE m.createdAt < :since', "-$messages days"),
            $run('DELETE '.Report::class.' r WHERE r.resolved = true AND r.createdAt < :since', '-90 days'),
            // Bans stay: otherwise waiting would be enough.
            $run('DELETE '.Player::class.' p WHERE p.bannedAt IS NULL AND p.seenAt < :since', "-$accounts months")));

        return Command::SUCCESS;
    }
}
