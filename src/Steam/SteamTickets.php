<?php

namespace App\Steam;

use App\Http\ApiError;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Checks with Steam that a player is who they say: the game sends a one-time ticket, only Steam can tell whose it is. */
final class SteamTickets
{
    /** Must be what the game asks its ticket for (OtherLosersScreen). */
    private const IDENTITY = 'slotrunner-funpak';

    public function __construct(private readonly HttpClientInterface $http, private readonly string $steamKey, private readonly string $steamAppId)
    {
    }

    public function isEnabled(): bool
    {
        return '' !== $this->steamKey;
    }

    /** @return string the owner's SteamID64 */
    public function verify(string $ticket): string
    {
        if (!$this->isEnabled()) {
            throw new ApiError('steam_unavailable', 404);
        }
        try {
            $data = $this->http->request('GET', 'https://partner.steam-api.com/ISteamUserAuth/AuthenticateUserTicket/v1/', [
                'query' => ['key' => $this->steamKey, 'appid' => $this->steamAppId, 'ticket' => $ticket, 'identity' => self::IDENTITY],
            ])->toArray();
        } catch (ExceptionInterface) {
            throw new ApiError('steam_unavailable', 503);
        }
        $params = $data['response']['params'] ?? [];
        if ('OK' !== ($params['result'] ?? null) || !preg_match('/^\d{17}$/D', (string) ($params['steamid'] ?? '')) || ($params['publisherbanned'] ?? false)) {
            throw new ApiError('steam_refused', 403);
        }

        return $params['steamid'];
    }
}
