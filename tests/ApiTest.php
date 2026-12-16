<?php

namespace App\Tests;

use App\Steam\SteamTickets;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ApiTest extends ApiTestCase
{
    public function testInfoIsPublicAndEverythingElseNeedsAToken(): void
    {
        $info = $this->call('GET', 'info');
        self::assertSame(1, $info['api']);
        self::assertSame('A Slotrunner community server', $info['name'], 'not the name PHP gives to the host');
        foreach ([['GET', 'me'], ['GET', 'players?search=ab'], ['GET', 'friends'], ['POST', 'messages'], ['GET', 'messages/random'], ['PUT', 'mods/m/data/k'], ['POST', 'reports'], ['DELETE', 'me']] as [$method, $path]) {
            self::assertSame(['error' => 'unauthorized'], $this->call($method, $path, [] === [] ? null : []), $path);
            self::assertSame(401, $this->status);
            $this->call($method, $path, null, 'made-up-token');
            self::assertSame(401, $this->status);
        }
    }

    public function testProfileRoundTripHidesPrivateThings(): void
    {
        $a = $this->player('Shion');
        $b = $this->player('Bill');
        $seen = $this->call('GET', 'players/'.$a['player_id'], null, $b['token']);
        self::assertSame(['id', 'name', 'bio', 'avatar', 'favourite_game', 'hated_game', 'losses', 'stats'], array_keys($seen));
        self::assertSame('Shion', $seen['name']);
        self::assertStringNotContainsString($a['token'], json_encode($this->entity($a['player_id'])->tokenHash));
        self::assertSame('no-store, private', $this->headers['cache-control'][0]);
    }

    /** @dataProvider badProfiles */
    #[\PHPUnit\Framework\Attributes\DataProvider('badProfiles')]
    public function testBadProfilesAreRefused(array $change): void
    {
        $a = $this->player('Shion');
        $this->call('PUT', 'me/profile', $change + self::profile(), $a['token']);
        self::assertSame(422, $this->status, json_encode($change));
    }

    public static function badProfiles(): iterable
    {
        yield [['name' => '']];
        yield [['name' => "\u{200B}\u{202E}  "]];
        yield [['name' => ['array']]];
        yield [['name' => 'visit evil.com now']];
        yield [['bio' => str_repeat('a', 1001)]];
        yield [['avatar' => 'http://evil.test/a.png']];
        yield [['avatar' => 'draw:'.str_repeat('g', 1024)]];
        yield [['avatar' => 'draw:'.str_repeat('0', 1023)]];
        yield [['avatar' => "icon:app\n"]];
        yield [['favourite_game' => '../../etc/passwd']];
        yield [['favourite_game' => "slots' OR 1=1"]];
        yield [['losses' => -1]];
        yield [['losses' => 1e300]];
        yield [['losses' => 'lots']];
        yield [['stats' => ['Bad Key' => 1]]];
        yield [['stats' => ['key' => 'text']]];
        yield [['stats' => ['key' => ['nested' => 1]]]];
        yield [['stats' => array_fill_keys(array_map(static fn ($i) => "k$i", range(1, 41)), 1)]];
    }

    public function testTextIsCleaned(): void
    {
        $a = $this->player('Shion');
        $saved = $this->call('PUT', 'me/profile', ['name' => "  Sh\u{202E}i\u{200B}on\n\t the   Great", 'bio' => 'e'.str_repeat("\u{0301}", 40).' <script>alert(1)</script> [url=x]y[/url]'] + self::profile(), $a['token']);
        self::assertSame(200, $this->status);
        self::assertSame('Shion the Great', $saved['name']);
        self::assertLessThan(5, preg_match_all('/\p{M}/u', $saved['bio']));
        $saved = $this->call('PUT', 'me/profile', ['name' => str_repeat('é', 60), 'bio' => str_repeat('👨‍👩‍👧', 90)] + self::profile(), $a['token']);
        self::assertSame(24, mb_strlen($saved['name']));
        self::assertLessThanOrEqual(180, mb_strlen($saved['bio']));
    }

    public function testBlocklistSeesThroughTheUsualTricks(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'bl');
        file_put_contents($file, "# comment\nscunthorp\nplonk*\n");
        $policy = new \App\Moderation\TextPolicy([$file]);
        foreach (['scunthorp', 'SCÜNTHORP', 'scunth0rp', 'you s.c.u.n.t.h.o.r.p', 's c u n t h o r p', 'scuuuunthorp', 'plonker'] as $bad) {
            try {
                $policy->check($bad);
                self::fail("$bad went through");
            } catch (\App\Http\ApiError $e) {
                self::assertSame('text_rejected', $e->errorCode);
            }
        }
        $policy->check('Scunthorpe United, 3-0! I a m fine.');
        $policy->check('perdi tudo no pato... tô liso');
        $this->addToAssertionCount(2);
    }

    public function testTheDefaultBlocklistLeavesOrdinaryTextAlone(): void
    {
        $policy = new \App\Moderation\TextPolicy([\dirname(__DIR__).'/config/blocklist.txt']);
        foreach ([
            // Swearing is fine, and so is being yourself.
            'Fuck this fucking duck, what a cunt', 'putain de merde, quel connard ce canard', 'caralho, que merda de pato, porra', 'enby, twink, dyke, queer and proud',
            // Innocent words that look like slurs, in all three languages and a few names.
            'Je suis en retard, c\'est râpé', 'Un fagot et un pédalo', 'ele pede mais uma ficha', 'kkkkkkk perdi tudo kkk', 'um homem negro e um gato preto', 'My Maine Coon is called Shota',
            'raccoon snigger Nigeria Niger spice suspicious Japan Pakistan', 'therapist grape drape', 'mettre du fromage râpé', 'violet violon', 'Travelodge', 'Scunthorpe', 'finger flagged stagger',
            'Heilbronn', 'Amazing grazing', 'pedestrian pédagogue pedal', 'I a m s p i n n i n g',
        ] as $text) {
            $policy->check($text);
        }
        foreach (['n1gg3r', 'N.i.g.g.a', 'niiiigger', 'FAGGOTS', 'bougnoule', 'Bougnoulé', 'néonazi', 'Hitl3r', 'pédophile', 'pedófilo', 'traveco', 'k i k e'] as $text) {
            try {
                $policy->check($text);
                self::fail("$text went through");
            } catch (\App\Http\ApiError $e) {
                self::assertSame('text_rejected', $e->errorCode);
            }
        }
    }

    public function testSearchIsAPrefixAndTakesWildcardsLiterally(): void
    {
        $me = $this->player('Searcher');
        $this->player('Élodie');
        $this->player('100%_Broke');
        self::assertSame('Élodie', $this->call('GET', 'players?search=elo', null, $me['token'])['players'][0]['name']);
        self::assertSame([], $this->call('GET', 'players?search=%25%25', null, $me['token'])['players']);
        self::assertSame([], $this->call('GET', 'players?search=__', null, $me['token'])['players']);
        self::assertCount(1, $this->call('GET', 'players?search=100%25_', null, $me['token'])['players']);
        $this->call('GET', 'players?search=e', null, $me['token']);
        self::assertSame(422, $this->status);
    }

    public function testRandomPlayersNeverIncludeMeOrUnpublished(): void
    {
        $me = $this->player('Me');
        $names = [];
        foreach (['A1', 'B2', 'C3'] as $n) {
            $this->player($n);
        }
        $this->call('POST', 'players', [], ip: '192.0.2.200'); // registered, no profile
        for ($i = 0; $i < 6; ++$i) {
            $names = array_merge($names, array_column($this->call('GET', 'players/random?count=99', null, $me['token'])['players'], 'name'));
        }
        sort($names);
        self::assertSame(['A1', 'B2', 'C3'], array_values(array_unique($names)));
        self::assertCount(18, $names);
    }

    public function testFriends(): void
    {
        $a = $this->player('A');
        $b = $this->player('B');
        $this->call('PUT', 'friends/'.strtolower(str_replace('-', '', $b['friend_code'])), null, $a['token']);
        self::assertSame(200, $this->status);
        $this->call('PUT', 'friends/'.$b['friend_code'], null, $a['token']); // twice is fine
        self::assertSame(['B'], array_column($this->call('GET', 'friends', null, $a['token'])['players'], 'name'));
        self::assertSame([], $this->call('GET', 'friends', null, $b['token'])['players']);
        self::assertSame('own_friend_code', $this->call('PUT', 'friends/'.$a['friend_code'], null, $a['token'])['error']);
        self::assertSame('unknown_friend_code', $this->call('PUT', 'friends/ZZZZ-ZZZZ', null, $a['token'])['error']);
        $this->call('DELETE', 'friends/'.$b['player_id'], null, $a['token']);
        self::assertSame([], $this->call('GET', 'friends', null, $a['token'])['players']);
        self::assertSame('B', $this->call('PUT', 'friends/'.$b['player_id'], null, $a['token'])['name']);
        self::assertSame(['B'], array_column($this->call('GET', 'friends', null, $a['token'])['players'], 'name'));
        $this->call('PUT', 'friends/'.$a['player_id'], null, $a['token']);
        self::assertSame(404, $this->status);
        $this->call('DELETE', 'friends/'.$b['player_id'], null, $a['token']);
        self::assertSame([], $this->call('GET', 'friends', null, $a['token'])['players']);
    }

    public function testMessagesAreReadOnceAndNeverByTheirAuthor(): void
    {
        $a = $this->player('A');
        $b = $this->player('B');
        foreach (['one', 'two', 'three'] as $text) {
            $this->call('POST', 'messages', ['text' => $text], $a['token']);
            self::assertSame(201, $this->status);
        }
        $this->call('GET', 'messages/random', null, $a['token']);
        self::assertSame(204, $this->status);
        $texts = [];
        for ($i = 0; $i < 3; ++$i) {
            $m = $this->call('GET', 'messages/random', null, $b['token']);
            self::assertSame('A', $m['author']['name']);
            $texts[] = $m['text'];
        }
        sort($texts);
        self::assertSame(['one', 'three', 'two'], $texts);
        $this->call('GET', 'messages/random', null, $b['token']);
        self::assertSame(204, $this->status);
        self::assertSame('text_rejected', $this->call('POST', 'messages', ['text' => 'free money at https://scam.example'], $a['token'])['error']);
    }

    public function testThreeReportsHideAMessageUntilRestored(): void
    {
        $author = $this->player('Author');
        $this->call('POST', 'messages', ['text' => 'something awful'], $author['token']);
        $id = null;
        foreach (['R1', 'R2', 'R3'] as $name) {
            $r = $this->player($name);
            $id = $this->call('GET', 'messages/random', null, $r['token'])['id'];
            $this->call('POST', 'reports', ['kind' => 'message', 'id' => $id, 'reason' => 'hate'], $r['token']);
            self::assertSame(201, $this->status);
            $this->call('POST', 'reports', ['kind' => 'message', 'id' => $id, 'reason' => 'spam'], $r['token']);
            self::assertSame(204, $this->status, 'a second report from the same player counts for nothing');
        }
        $late = $this->player('Late');
        $this->call('GET', 'messages/random', null, $late['token']);
        self::assertSame(204, $this->status);
        self::assertStringContainsString('something awful', $this->console('app:reports'));
        $this->console('app:message', ['message' => $id, '--restore' => true]);
        self::assertSame('something awful', $this->call('GET', 'messages/random', null, $late['token'])['text']);
    }

    public function testBan(): void
    {
        $bad = $this->player('Bad', ['avatar' => 'draw:'.str_repeat('4', 1024)]);
        $me = $this->player('Me');
        $this->call('POST', 'messages', ['text' => 'hello'], $bad['token']);
        $this->call('POST', 'reports', ['kind' => 'player', 'id' => $bad['player_id'], 'reason' => 'sexual'], $me['token']);
        self::assertStringContainsString('▀', $this->console('app:reports', ['--ansi' => true]));
        $this->console('app:ban', ['player' => $bad['player_id'], 'reason' => 'drawings']);
        self::assertSame(['error' => 'banned'], $this->call('GET', 'me', null, $bad['token']));
        self::assertSame(403, $this->status);
        self::assertSame([], $this->call('GET', 'players?search=bad', null, $me['token'])['players']);
        $this->call('GET', 'messages/random', null, $me['token']);
        self::assertSame(204, $this->status);
        self::assertStringContainsString('Nothing to look at', $this->console('app:reports'));
        $this->console('app:unban', ['player' => $bad['player_id']]);
        $this->call('GET', 'me', null, $bad['token']);
        self::assertSame(200, $this->status);
    }

    public function testModData(): void
    {
        $a = $this->player('A');
        $b = $this->player('B');
        $value = ['score' => 1.0, 'name' => 'é', 'list' => [], 'map' => new \stdClass(), 'big' => 12];
        $this->call('PUT', 'mods/my_mod/data/best', ['value' => $value], $a['token']);
        self::assertSame(204, $this->status);
        self::assertSame(['score' => 1.0, 'name' => 'é', 'list' => [], 'map' => [], 'big' => 12], $this->call('GET', 'mods/my_mod/data/best', null, $a['token'])['value']);
        $this->call('GET', 'mods/my_mod/data/best', null, $b['token']);
        self::assertSame(404, $this->status, 'own values only');
        $shared = $this->call('GET', 'mods/my_mod/shared/best', null, $b['token'])['values'];
        self::assertSame('A', $shared[0]['player']['name']);
        self::assertSame([], $this->call('GET', 'mods/other_mod/shared/best', null, $b['token'])['values']);
        $this->call('DELETE', 'mods/my_mod/data/best', null, $b['token']);
        $this->call('GET', 'mods/my_mod/data/best', null, $a['token']);
        self::assertSame(200, $this->status, 'nobody deletes somebody else\'s');
    }

    public function testModDataQuotas(): void
    {
        $a = $this->player('A');
        self::assertSame('quota_exceeded', $this->call('PUT', 'mods/m/data/big', ['value' => str_repeat('x', 4096)], $a['token'])['error']);
        $this->call('PUT', 'mods/m/data/ok', ['value' => str_repeat('x', 4094)], $a['token']);
        self::assertSame(204, $this->status);
        foreach (['{"value":'.str_repeat('[', 9).str_repeat(']', 9).'}', '{"value":1', '[1]', '{}', '{"value":NaN}'] as $raw) {
            $this->call('PUT', 'mods/m/data/deep', null, $a['token'], raw: $raw);
            self::assertSame(422, $this->status, $raw);
        }
        foreach (['mods/Bad-Mod/data/k', 'mods/m/data/..%2Fk', 'mods/m/data/'.str_repeat('k', 65)] as $path) {
            $this->call('PUT', $path, ['value' => 1], $a['token']);
            self::assertSame(404, $this->status, $path);
        }
        $clear = fn () => self::getContainer()->get('cache.global_clearer')->clearPool('cache.rate_limiter');
        for ($i = 1; $i < 16; ++$i) {
            $clear();
            $this->call('PUT', "mods/m/data/k$i", ['value' => $i], $a['token']);
            self::assertSame(204, $this->status, "key $i");
        }
        self::assertSame('quota_exceeded', $this->call('PUT', 'mods/m/data/k17', ['value' => 1], $a['token'])['error']);
        $this->call('PUT', 'mods/m/data/k1', ['value' => 'still editable'], $a['token']);
        self::assertSame(204, $this->status);
    }

    public function testOneAccountCantFillTheDiskWithMadeUpMods(): void
    {
        $a = $this->player('A');
        $db = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->call('PUT', 'mods/m1/data/k', ['value' => 1], $a['token']);
        $db->executeStatement('UPDATE mod_value SET bytes = 999990');
        self::assertSame('quota_exceeded', $this->call('PUT', 'mods/m2/data/k', ['value' => str_repeat('x', 50)], $a['token'])['error']);
        $this->call('PUT', 'mods/m1/data/k', ['value' => 2], $a['token']);
        self::assertSame(204, $this->status);
    }

    public function testRateLimits(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            $this->call('POST', 'players', [], ip: '192.0.2.50');
            self::assertSame(201, $this->status);
        }
        self::assertSame(['error' => 'too_many_requests'], $this->call('POST', 'players', [], ip: '192.0.2.50'));
        self::assertSame(429, $this->status);
        self::assertGreaterThan(0, (int) $this->headers['retry-after'][0]);
        for ($i = 0; $i < 5; ++$i) { // same home, other addresses
            $this->call('POST', 'players', [], ip: "2001:db8:1:2::$i");
        }
        $this->call('POST', 'players', [], ip: '2001:db8:1:2:ffff::9');
        self::assertSame(429, $this->status);
        $a = $this->player('A');
        for ($i = 0; $i < 5; ++$i) {
            $this->call('POST', 'messages', ['text' => "m$i"], $a['token']);
        }
        $this->call('POST', 'messages', ['text' => 'one too many'], $a['token']);
        self::assertSame(429, $this->status);
        $statuses = [];
        for ($i = 0; $i < 245; ++$i) {
            $this->call('GET', 'info', ip: '192.0.2.77');
            $statuses[] = $this->status;
        }
        self::assertSame(429, end($statuses));
    }

    public function testOddRequests(): void
    {
        $a = $this->player('A');
        $this->call('PUT', 'me/profile', null, $a['token'], raw: str_repeat(' ', 33 * 1024));
        self::assertSame(413, $this->status);
        $this->call('PUT', 'me/profile', null, $a['token'], raw: 'name=x', type: 'application/x-www-form-urlencoded');
        self::assertSame(415, $this->status);
        $this->call('PUT', 'me/profile', null, $a['token'], raw: '{"name": "x"');
        self::assertContains($this->status, [400, 422]);
        $this->call('PUT', 'me/profile', null, $a['token'], raw: "{\"name\": \"\xff\xfe\"}");
        self::assertContains($this->status, [400, 422]);
        $this->call('GET', 'players/not-a-uuid', null, $a['token']);
        self::assertSame(404, $this->status);
        self::assertSame(['error' => 'not_found'], $this->call('GET', 'nowhere', null, $a['token']));
    }

    public function testSteam(): void
    {
        $answers = ['76561198000000001', '76561198000000002', '76561198000000001'];
        $http = new MockHttpClient(function () use (&$answers) {
            return new MockResponse(json_encode(['response' => ['params' => ['result' => 'OK', 'steamid' => array_shift($answers), 'publisherbanned' => false]]]));
        });
        self::getContainer()->set(SteamTickets::class, new SteamTickets($http, 'key', '1'));
        $a = $this->player('A');
        $b = $this->player('B');
        $ticket = ['ticket' => str_repeat('ab', 100)];
        self::assertSame('steam_unavailable', $this->call('POST', 'friends/steam', ['ids' => ['76561198000000002']], $a['token'])['error']);
        $this->call('PUT', 'me/steam', $ticket, $a['token']);
        self::assertSame(204, $this->status);
        $this->call('PUT', 'me/steam', $ticket, $b['token']);
        self::assertSame(['B'], array_column($this->call('POST', 'friends/steam', ['ids' => ['76561198000000002', '76561198000000009']], $a['token'])['players'], 'name'));
        // The ban follows the Steam account to a new Fun Pak account.
        $this->console('app:ban', ['player' => $a['player_id']]);
        $c = $this->player('C');
        self::assertSame('banned', $this->call('PUT', 'me/steam', $ticket, $c['token'])['error']);
        self::assertSame('banned', $this->call('GET', 'me', null, $c['token'])['error']);
    }

    public function testDeletingAnAccountDeletesEverything(): void
    {
        $a = $this->player('A');
        $b = $this->player('B');
        $this->call('PUT', 'friends/'.$a['friend_code'], null, $b['token']);
        $this->call('POST', 'messages', ['text' => 'bye'], $a['token']);
        $this->call('PUT', 'mods/m/data/k', ['value' => 1], $a['token']);
        $this->call('POST', 'reports', ['kind' => 'player', 'id' => $a['player_id'], 'reason' => 'spam'], $b['token']);
        $this->call('DELETE', 'me', null, $a['token']);
        self::assertSame(204, $this->status);
        $db = self::getContainer()->get('doctrine.dbal.default_connection');
        foreach (['friendship', 'cafe_message', 'mod_value', 'report'] as $table) {
            self::assertSame(0, (int) $db->fetchOne("SELECT COUNT(*) FROM $table"), $table);
        }
        $this->call('GET', 'me', null, $a['token']);
        self::assertSame(401, $this->status);
    }

    public function testPurgeAndSchema(): void
    {
        $this->player('A');
        self::assertStringContainsString('Deleted 0 message(s), 0 report(s), 0 account(s)', preg_replace('/\s+/', ' ', $this->console('app:purge')));
        $this->console('doctrine:schema:validate');
    }
}
