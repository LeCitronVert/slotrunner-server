<?php

namespace App\Command;

use App\Entity\Player;
use App\Entity\Report;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Uid\Uuid;

/** What the app:* commands share. Moderation happens in the terminal of the server: no admin page, so nothing to break into. */
final class Moderation
{
    /** Same palette as the game's drawings (Avatar.cs). */
    private const PALETTE = ['ffffff', '101010', '7f7f7f', 'c3c3c3', 'c42b1c', 'f2a33a', 'ffe14d', '3a9a3a', '9be06a', '245edb', '7ec8f5', '7b3fc4', 'ff8ec7', '8a5a2b', 'f3c9a0', '0b3d3d'];

    public function __construct(public readonly EntityManagerInterface $em)
    {
    }

    public function onPlayer(SymfonyStyle $io, string $id, callable $action): int
    {
        $player = Uuid::isValid($id) ? $this->em->find(Player::class, Uuid::fromString($id)) : null;
        if (!$player) {
            $io->error('No such player.');

            return Command::FAILURE;
        }
        $message = $action($player);
        $this->em->flush();
        $io->success($message);

        return Command::SUCCESS;
    }

    public function resolve(string $field, Player $player): void
    {
        $this->em->createQuery('UPDATE '.Report::class." r SET r.resolved = true WHERE r.$field = :player")->setParameter('player', $player->id, 'uuid')->execute();
    }

    public function dismissTarget(string $target): int
    {
        return $this->em->createQuery('UPDATE '.Report::class.' r SET r.resolved = true WHERE r.targetId = :t AND r.resolved = false')->setParameter('t', strtolower($target))->execute();
    }

    /** Player text in a terminal: no console tags, and control characters never got in the database. */
    public static function safe(string $text): string
    {
        return OutputFormatter::escape($text);
    }

    /** The drawing, two pixels per character. */
    public static function draw(OutputInterface $io, string $pixels): void
    {
        for ($y = 0; $y < 32; $y += 2) {
            $line = '';
            for ($x = 0; $x < 32; ++$x) {
                $line .= sprintf('<fg=#%s;bg=#%s>▀</>', self::PALETTE[hexdec($pixels[$y * 32 + $x])], self::PALETTE[hexdec($pixels[($y + 1) * 32 + $x])]);
            }
            $io->writeln($line);
        }
    }
}
