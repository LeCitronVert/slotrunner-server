<?php

namespace App\Controller;

use App\Entity\CafeMessage;
use App\Entity\Player;
use App\Entity\Report;
use App\Http\ApiError;
use App\Http\Limits;
use App\Input\ReportInput;
use App\Repository\PlayerRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Uid\Uuid;

final class ReportController
{
    /** Reports from different players that hide a message until somebody looks at it. Profiles always wait for a human. */
    private const HIDE_AFTER = 3;

    public function __construct(private readonly EntityManagerInterface $em, private readonly PlayerRepository $players, private readonly Limits $limits)
    {
    }

    #[Route('/reports', methods: 'POST')]
    public function __invoke(#[MapRequestPayload] ReportInput $input, #[CurrentUser] Player $me): Response
    {
        $this->limits->player('report', $me);
        $id = Uuid::fromString($input->id);
        $message = 'message' === $input->kind ? $this->em->find(CafeMessage::class, $id) : null;
        $accused = 'message' === $input->kind ? $message?->author : $this->players->findVisible($id);
        if (!$accused || $accused === $me) {
            throw new ApiError('not_found', 404);
        }
        $repository = $this->em->getRepository(Report::class);
        $same = ['kind' => $input->kind, 'targetId' => $id->toRfc4122()];
        if ($repository->findOneBy(['reporter' => $me] + $same)) {
            return new Response(status: 204);
        }
        $this->em->persist(new Report($me, $accused, $input->kind, $id->toRfc4122(), $input->reason, $message ? ['text' => $message->text] : $accused->toPublicArray()));
        $this->em->flush();
        if ($message && $repository->count($same + ['resolved' => false]) >= self::HIDE_AFTER) {
            $message->hidden = true;
            $this->em->flush();
        }

        return new Response(status: 201);
    }
}
