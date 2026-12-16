<?php

namespace App\Controller;

use App\Steam\SteamTickets;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class InfoController
{
    #[Route('/info', methods: 'GET')]
    public function __invoke(SteamTickets $steam, Connection $db, string $serverName, string $serverMotd): JsonResponse
    {
        // Also the health check of deploy/: fails when the database or its tables aren't there.
        $db->fetchOne('SELECT 1 FROM player LIMIT 1');

        return new JsonResponse(['name' => $serverName, 'motd' => $serverMotd, 'api' => 1, 'steam_login' => $steam->isEnabled()]);
    }
}
