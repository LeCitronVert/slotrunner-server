<?php

namespace App\Command;

use App\Entity\Report;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:reports', 'Shows the reports waiting for a decision, most reported first')]
final class ReportsCommand
{
    public function __construct(private readonly Moderation $moderation)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Option('How many to show')] int $limit = 10): int
    {
        $groups = $this->moderation->em->createQuery('SELECT r.kind, r.targetId, COUNT(r.id) AS total, MAX(r.id) AS latest FROM '.Report::class.' r WHERE r.resolved = false GROUP BY r.kind, r.targetId ORDER BY total DESC')->setMaxResults($limit)->getResult();
        foreach ($groups as $g) {
            $report = $this->moderation->em->find(Report::class, $g['latest']);
            $io->section(sprintf('%s %s: %d report(s), last one for "%s"', $g['kind'], $g['targetId'], $g['total'], $report->reason));
            $io->writeln('By player '.$report->accused->getUserIdentifier().' ('.Moderation::safe($report->accused->name).')');
            foreach (['name', 'bio', 'text'] as $field) {
                if (isset($report->snapshot[$field])) {
                    $io->writeln(sprintf('%s: %s', $field, Moderation::safe($report->snapshot[$field])));
                }
            }
            if (str_starts_with($report->snapshot['avatar'] ?? '', 'draw:')) {
                Moderation::draw($io, substr($report->snapshot['avatar'], 5));
            }
        }
        $io->success([] === $groups ? 'Nothing to look at.' : 'Decide with app:ban <player>, app:reset-profile <player>, app:message <message> --hide or --restore, or app:dismiss <id>.');

        return Command::SUCCESS;
    }
}
