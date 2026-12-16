<?php

namespace App\Http;

use App\Entity\Player;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/** The rate limits of config/packages/framework.yaml. */
final class Limits
{
    /** @var array<string, RateLimiterFactoryInterface> */
    private readonly array $factories;

    public function __construct(
        #[Target('ip.limiter')] RateLimiterFactoryInterface $ip,
        #[Target('register.limiter')] RateLimiterFactoryInterface $register,
        #[Target('bad_token.limiter')] RateLimiterFactoryInterface $badToken,
        #[Target('read.limiter')] RateLimiterFactoryInterface $read,
        #[Target('write.limiter')] RateLimiterFactoryInterface $write,
        #[Target('search.limiter')] RateLimiterFactoryInterface $search,
        #[Target('message.limiter')] RateLimiterFactoryInterface $message,
        #[Target('report.limiter')] RateLimiterFactoryInterface $report,
        #[Target('mod_write.limiter')] RateLimiterFactoryInterface $modWrite,
        #[Target('mod_total.limiter')] RateLimiterFactoryInterface $modTotal,
        #[Target('steam.limiter')] RateLimiterFactoryInterface $steam,
    ) {
        $this->factories = [
            'ip' => $ip, 'register' => $register, 'bad_token' => $badToken, 'read' => $read, 'write' => $write, 'search' => $search,
            'message' => $message, 'report' => $report, 'mod_write' => $modWrite, 'mod_total' => $modTotal, 'steam' => $steam,
        ];
    }

    public function player(string $limit, Player $player): void
    {
        $this->consume($limit, $player->getUserIdentifier());
    }

    public function key(string $limit, string $key): void
    {
        $this->consume($limit, $key);
    }

    /** Addresses are only kept hashed, in the cache, for as long as the limit lasts. IPv6: whole /64, what one home gets. */
    public function address(string $limit, Request $request, int $tokens = 1): void
    {
        $ip = $request->getClientIp() ?? 'unknown';
        $this->consume($limit, hash('xxh128', str_contains($ip, ':') ? IpUtils::anonymize($ip) : $ip), $tokens);
    }

    private function consume(string $limit, string $key, int $tokens = 1): void
    {
        $result = $this->factories[$limit]->create($key)->consume($tokens);
        if (!$result->isAccepted()) {
            throw new ApiError('too_many_requests', 429, ['Retry-After' => max(1, $result->getRetryAfter()->getTimestamp() - time())]);
        }
    }
}
