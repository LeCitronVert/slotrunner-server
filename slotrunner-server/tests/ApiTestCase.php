<?php

namespace App\Tests;

use App\Entity\Player;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\HttpFoundation\Request;

/** Sends real requests through the kernel, on a fresh SQLite database made by the migrations. */
abstract class ApiTestCase extends KernelTestCase
{
    protected int $status = 0;
    protected array $headers = [];

    protected function setUp(): void
    {
        self::bootKernel();
        // Any database of config: DATABASE_URL=postgresql://... phpunit
        $this->console('doctrine:schema:drop', ['--full-database' => true, '--force' => true]);
        self::getContainer()->get('cache.global_clearer')->clearPool('cache.rate_limiter');
        $this->console('doctrine:migrations:migrate', ['--no-interaction' => true]);
    }

    protected function console(string $command, array $input = []): string
    {
        $application = new Application(self::$kernel);
        $application->setAutoExit(false);
        $tester = new ApplicationTester($application);
        $code = $tester->run(['command' => $command] + $input);
        self::assertSame(0, $code, $tester->getDisplay());

        return $tester->getDisplay();
    }

    protected function call(string $method, string $path, mixed $body = null, ?string $token = null, string $ip = '203.0.113.1', ?string $raw = null, string $type = 'application/json'): ?array
    {
        $content = $raw ?? (null === $body ? '' : json_encode($body, \JSON_PRESERVE_ZERO_FRACTION));
        $request = Request::create('/api/v1/'.$path, $method, [], [], [], ['REMOTE_ADDR' => $ip, 'CONTENT_TYPE' => $type] + ($token ? ['HTTP_AUTHORIZATION' => 'Bearer '.$token] : []), $content);
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $response = self::$kernel->handle($request);
        $this->status = $response->getStatusCode();
        $this->headers = $response->headers->all();

        return json_decode((string) $response->getContent(), true);
    }

    /** @return array{player_id: string, friend_code: string, token: string} */
    protected function player(string $name, array $profile = []): array
    {
        static $n = 0;
        $account = $this->call('POST', 'players', [], ip: '198.51.'.intdiv(++$n, 250).'.'.($n % 250));
        self::assertSame(201, $this->status, json_encode($account));
        $this->call('PUT', 'me/profile', $profile + self::profile($name), $account['token']);
        self::assertSame(200, $this->status);

        return $account;
    }

    protected static function profile(string $name = 'Shion'): array
    {
        return ['name' => $name, 'bio' => 'Lost it all on a duck.', 'avatar' => 'icon:app', 'favourite_game' => 'slots', 'hated_game' => 'ws:123456:my_mod_dice', 'losses' => 12345.5, 'stats' => ['best_run' => 10]];
    }

    protected function entity(string $id): Player
    {
        return self::getContainer()->get(EntityManagerInterface::class)->find(Player::class, \Symfony\Component\Uid\Uuid::fromString($id));
    }
}
