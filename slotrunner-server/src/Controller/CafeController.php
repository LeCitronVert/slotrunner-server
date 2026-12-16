<?php

namespace App\Controller;

use App\Entity\CafeMessage;
use App\Entity\MessageRead;
use App\Entity\Player;
use App\Http\ApiError;
use App\Http\Limits;
use App\Input\MessageInput;
use App\Moderation\TextPolicy;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Uid\Uuid;

final class CafeController
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly Limits $limits)
    {
    }

    #[Route('/messages', methods: 'POST')]
    public function send(#[MapRequestPayload] MessageInput $input, #[CurrentUser] Player $me, TextPolicy $policy): Response
    {
        if (!$me->published) {
            throw new ApiError('invalid', 422);
        }
        $this->limits->player('message', $me);
        $text = TextPolicy::clean($input->text, 140);
        if ('' === $text) {
            throw new ApiError('invalid', 422);
        }
        $policy->check($text);
        $this->em->persist(new CafeMessage($me, $text));
        $this->em->flush();

        return new Response(status: 201);
    }

    /** A message from somebody else that the player hasn't had yet, or 204 when there is none. */
    #[Route('/messages/random', methods: 'GET')]
    public function random(#[CurrentUser] Player $me): Response
    {
        $this->limits->player('read', $me);
        foreach ([Uuid::v4(), Uuid::fromString('00000000-0000-0000-0000-000000000000')] as $from) {
            $message = $this->em->createQuery(
                'SELECT m, a FROM '.CafeMessage::class.' m JOIN m.author a
                 WHERE m.hidden = false AND a.bannedAt IS NULL AND m.author <> :me AND m.id > :from
                 AND NOT EXISTS (SELECT 1 FROM '.MessageRead::class.' r WHERE r.message = m AND r.player = :me) ORDER BY m.id')
                ->setParameter('me', $me->id, 'uuid')->setParameter('from', $from, 'uuid')->setMaxResults(1)->getOneOrNullResult();
            if ($message instanceof CafeMessage) {
                $this->em->persist(new MessageRead($me, $message));
                $this->em->flush();

                return new JsonResponse(['id' => $message->id->toRfc4122(), 'text' => $message->text, 'author' => $message->author->toPublicArray()]);
            }
        }

        return new Response(status: 204);
    }
}
