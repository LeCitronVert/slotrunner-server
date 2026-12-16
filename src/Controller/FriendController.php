<?php

namespace App\Controller;

use App\Entity\Friendship;
use App\Entity\Player;
use App\Http\ApiError;
use App\Http\Limits;
use App\Input\SteamFriendsInput;
use App\Input\SteamInput;
use App\Repository\PlayerRepository;
use App\Steam\SteamTickets;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Uid\Uuid;

final class FriendController
{
    private const MAX_FRIENDS = 200;

    public function __construct(private readonly EntityManagerInterface $em, private readonly PlayerRepository $players, private readonly Limits $limits)
    {
    }

    #[Route('/friends', methods: 'GET')]
    public function index(#[CurrentUser] Player $me): JsonResponse
    {
        $this->limits->player('read', $me);

        return PlayerController::list($this->players->friendsOf($me));
    }

    #[Route('/friends/{code}', requirements: ['code' => '[0-9A-Za-z]{4}-?[0-9A-Za-z]{4}'], methods: 'PUT')]
    public function add(string $code, #[CurrentUser] Player $me): JsonResponse
    {
        // The "search" limit: codes must not be guessable by trying them all.
        $this->limits->player('search', $me);
        $code = strtoupper(str_replace('-', '', $code));
        $code = substr($code, 0, 4).'-'.substr($code, 4);
        if ($code === $me->friendCode) {
            throw new ApiError('own_friend_code', 422);
        }

        return $this->follow($me, $this->players->findOneBy(['friendCode' => $code, 'published' => true, 'bannedAt' => null]) ?? throw new ApiError('unknown_friend_code', 404));
    }

    /** Somebody found with a search: no code needed. */
    #[Route('/friends/{id}', requirements: ['id' => Requirement::UUID], methods: 'PUT')]
    public function addById(Uuid $id, #[CurrentUser] Player $me): JsonResponse
    {
        $this->limits->player('write', $me);
        $friend = $this->players->findVisible($id);
        if (!$friend || $friend === $me) {
            throw new ApiError('not_found', 404);
        }

        return $this->follow($me, $friend);
    }

    private function follow(Player $me, Player $friend): JsonResponse
    {
        $repository = $this->em->getRepository(Friendship::class);
        if (!$repository->findOneBy(['player' => $me, 'friend' => $friend])) {
            if ($repository->count(['player' => $me]) >= self::MAX_FRIENDS) {
                throw new ApiError('quota_exceeded', 409);
            }
            $this->em->persist(new Friendship($me, $friend));
            $this->em->flush();
        }

        return new JsonResponse($friend->toPublicArray());
    }

    #[Route('/friends/{id}', methods: 'DELETE')]
    public function remove(Uuid $id, #[CurrentUser] Player $me): Response
    {
        $this->limits->player('write', $me);
        $this->em->createQuery('DELETE '.Friendship::class.' f WHERE f.player = :me AND f.friend = :friend')
            ->setParameter('me', $me->id, 'uuid')->setParameter('friend', $id, 'uuid')->execute();

        return new Response(status: 204);
    }

    #[Route('/me/steam', methods: 'PUT')]
    public function linkSteam(#[MapRequestPayload] SteamInput $input, #[CurrentUser] Player $me, SteamTickets $steam): Response
    {
        $this->limits->player('steam', $me);
        $steamId = $steam->verify($input->ticket);
        $other = $this->players->findOneBy(['steamId' => $steamId]);
        if ($other && $other !== $me) {
            if ($other->isBanned()) {
                // New account, same Steam user: the ban follows.
                $me->bannedAt = $other->bannedAt;
                $me->banReason = 'Same Steam account as '.$other->getUserIdentifier();
                $this->em->flush();
                throw new ApiError('banned', 403);
            }
            // Reinstalled game: the newest account keeps the link.
            $other->steamId = null;
            $this->em->flush();
        }
        $me->steamId = $steamId;
        $this->em->flush();

        return new Response(status: 204);
    }

    /** The list is used to look players up, and forgotten. Only for players who proved their own Steam account. */
    #[Route('/friends/steam', methods: 'POST')]
    public function steamFriends(#[MapRequestPayload] SteamFriendsInput $input, #[CurrentUser] Player $me): JsonResponse
    {
        $this->limits->player('search', $me);
        if (null === $me->steamId) {
            throw new ApiError('steam_unavailable', 403);
        }

        return PlayerController::list($this->players->withSteamIds($input->ids));
    }
}
