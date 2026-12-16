<?php

namespace App\Controller;

use App\Entity\Player;
use App\Http\ApiError;
use App\Http\Limits;
use App\Input\ProfileInput;
use App\Moderation\TextPolicy;
use App\Repository\PlayerRepository;
use App\Security\TokenHandler;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Uid\Uuid;

final class PlayerController
{
    /** No 0/O, 1/I/L: friend codes get read out loud. */
    private const CODE_LETTERS = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public function __construct(private readonly EntityManagerInterface $em, private readonly PlayerRepository $players, private readonly Limits $limits)
    {
    }

    #[Route('/players', methods: 'POST')]
    public function register(Request $request, string $registration): JsonResponse
    {
        if ('open' !== $registration) {
            throw new ApiError('registration_closed', 403);
        }
        $this->limits->address('register', $request);
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        do {
            $code = '';
            for ($i = 0; $i < 8; ++$i) {
                $code .= (4 === $i ? '-' : '').self::CODE_LETTERS[random_int(0, strlen(self::CODE_LETTERS) - 1)];
            }
        } while ($this->players->findOneBy(['friendCode' => $code]));
        $player = new Player(TokenHandler::hash($token), $code);
        $this->em->persist($player);
        $this->em->flush();

        return new JsonResponse(['player_id' => $player->getUserIdentifier(), 'friend_code' => $code, 'token' => $token], 201);
    }

    #[Route('/me', methods: 'GET')]
    public function me(#[CurrentUser] Player $me): JsonResponse
    {
        $this->limits->player('read', $me);

        return new JsonResponse($me->toPublicArray() + ['friend_code' => $me->friendCode, 'steam' => null !== $me->steamId]);
    }

    #[Route('/me/profile', methods: 'PUT')]
    public function update(#[MapRequestPayload] ProfileInput $input, #[CurrentUser] Player $me, TextPolicy $policy): JsonResponse
    {
        $this->limits->player('write', $me);
        $name = TextPolicy::clean($input->name, 24);
        $bio = TextPolicy::clean($input->bio, 180);
        if ('' === $name) {
            throw new ApiError('invalid', 422);
        }
        $policy->check($name);
        $policy->check($bio);

        $me->name = $name;
        $me->nameKey = TextPolicy::searchKey($name);
        $me->bio = $bio;
        $me->avatar = $input->avatar;
        $me->favouriteGame = $input->favouriteGame;
        $me->hatedGame = $input->hatedGame;
        $me->losses = $input->losses;
        $me->stats = $input->stats;
        $me->published = true;
        $this->em->flush();

        return new JsonResponse($me->toPublicArray());
    }

    /** Everything goes with the account (foreign keys cascade): friends, messages, mod data, reports. */
    #[Route('/me', methods: 'DELETE')]
    public function delete(#[CurrentUser] Player $me): Response
    {
        $this->limits->player('write', $me);
        $this->em->remove($me);
        $this->em->flush();

        return new Response(status: 204);
    }

    #[Route('/players', methods: 'GET')]
    public function search(Request $request, #[CurrentUser] Player $me): JsonResponse
    {
        $this->limits->player('search', $me);
        $text = TextPolicy::clean($request->query->getString('search'), 24);
        if (mb_strlen($text) < 2) {
            throw new ApiError('invalid', 422);
        }

        return self::list($this->players->search($text));
    }

    #[Route('/players/random', methods: 'GET', priority: 1)]
    public function random(Request $request, #[CurrentUser] Player $me): JsonResponse
    {
        $this->limits->player('read', $me);

        return self::list($this->players->random(min(10, max(1, $request->query->getInt('count', 5))), $me));
    }

    #[Route('/players/{id}', methods: 'GET')]
    public function show(Uuid $id, #[CurrentUser] Player $me): JsonResponse
    {
        $this->limits->player('read', $me);

        return new JsonResponse(($this->players->findVisible($id) ?? throw new ApiError('not_found', 404))->toPublicArray());
    }

    /** @param Player[] $players */
    public static function list(array $players): JsonResponse
    {
        return new JsonResponse(['players' => array_map(static fn (Player $p) => $p->toPublicArray(), array_values($players))]);
    }
}
