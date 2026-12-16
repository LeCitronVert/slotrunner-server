<?php

namespace App\Security;

use App\Entity\Player;
use App\Http\ApiError;
use App\Http\Limits;
use App\Repository\PlayerRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

final class TokenHandler implements AccessTokenHandlerInterface
{
    public function __construct(private readonly PlayerRepository $players, private readonly EntityManagerInterface $em, private readonly Limits $limits, private readonly RequestStack $requests)
    {
    }

    /** Tokens are 256 random bits: a plain fast hash is enough, there's nothing to guess. */
    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
    {
        $player = strlen($accessToken) <= 200 ? $this->players->findOneBy(['tokenHash' => self::hash($accessToken)]) : null;
        if (!$player instanceof Player) {
            if ($request = $this->requests->getCurrentRequest()) {
                $this->limits->address('bad_token', $request);
            }
            throw new BadCredentialsException();
        }
        if ($player->isBanned()) {
            throw new ApiError('banned', 403);
        }
        $today = new \DateTimeImmutable('today');
        if ($player->seenAt < $today) {
            $player->seenAt = $today;
            $this->em->flush();
        }

        return new UserBadge($player->getUserIdentifier(), static fn () => $player);
    }
}
