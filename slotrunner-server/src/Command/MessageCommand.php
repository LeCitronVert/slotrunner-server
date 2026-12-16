<?php

namespace App\Command;

use App\Entity\CafeMessage;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Uid\Uuid;

#[AsCommand('app:message', 'Hides or restores a café message')]
final class MessageCommand
{
    public function __construct(private readonly Moderation $moderation)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Message id')] string $message, #[Option] bool $hide = false, #[Option] bool $restore = false): int
    {
        $m = Uuid::isValid($message) ? $this->moderation->em->find(CafeMessage::class, Uuid::fromString($message)) : null;
        if (!$m || $hide === $restore) {
            $io->error($m ? 'Pick --hide or --restore.' : 'No such message.');

            return Command::FAILURE;
        }
        $m->hidden = $hide;
        $this->moderation->em->flush();
        $this->moderation->dismissTarget($message);
        $io->success($hide ? 'Hidden.' : 'Restored.');

        return Command::SUCCESS;
    }
}
