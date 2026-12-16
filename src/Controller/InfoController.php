<?php

namespace App\Controller;

use App\Steam\SteamTickets;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class InfoController
{
    #[Route('/info', methods: 'GET')]
    public function __invoke(SteamTickets $steam, string $serverName, string $serverMotd): JsonResponse
    {
        return new JsonResponse(['name' => $serverName, 'motd' => $serverMotd, 'api' => 1, 'steam_login' => $steam->isEnabled()]);
    }
}
