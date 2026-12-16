<?php

namespace App\Controller;

use App\Entity\ModValue;
use App\Entity\Player;
use App\Http\ApiError;
use App\Http\Limits;
use App\Service\ModQuotas;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * A few KB per player and mod. Players only ever write under their own name: nobody can touch a mod's data as a whole, so it
 * doesn't matter that a mod id can be claimed by anyone.
 */
#[Route('/mods/{mod}', requirements: ['mod' => '[a-z0-9_]{1,64}', 'key' => '[a-z0-9_]{1,64}'])]
final class ModDataController
{
    private const MAX_DEPTH = 8;

    public function __construct(private readonly EntityManagerInterface $em, private readonly Limits $limits, private readonly ModQuotas $quotas)
    {
    }

    #[Route('/data/{key}', methods: 'GET')]
    public function get(string $mod, string $key, #[CurrentUser] Player $me): Response
    {
        $this->quotas->for($mod);
        $this->limits->player('read', $me);

        return self::value($this->find($mod, $key, $me) ?? throw new ApiError('not_found', 404));
    }

    #[Route('/data/{key}', methods: 'PUT')]
    public function put(string $mod, string $key, Request $request, #[CurrentUser] Player $me): Response
    {
        $quota = $this->quotas->for($mod);
        if (!$me->published) {
            throw new ApiError('invalid', 422);
        }
        $this->limits->player('mod_write', $me);
        $this->limits->key('mod_total', $mod);

        $body = $request->getContent();
        // One extra level for the {"value": ...} around it.
        if (!json_validate($body, self::MAX_DEPTH + 1)) {
            throw new ApiError('invalid', 422);
        }
        $data = json_decode($body, false, self::MAX_DEPTH + 1, \JSON_BIGINT_AS_STRING);
        if (!$data instanceof \stdClass || !property_exists($data, 'value')) {
            throw new ApiError('invalid', 422);
        }
        // Encoded again: what's stored is compact, valid, and the size that counts.
        $json = json_encode($data->value, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRESERVE_ZERO_FRACTION);
        if (false === $json || strlen($json) > $quota['value_bytes']) {
            throw new ApiError('quota_exceeded', 413);
        }

        $this->em->wrapInTransaction(function () use ($mod, $key, $me, $json, $quota): void {
            // Two writes at once from the same player wait for each other: quotas can't be raced.
            $this->em->lock($me, LockMode::PESSIMISTIC_WRITE);
            $value = $this->find($mod, $key, $me);
            if (!$value) {
                if ($this->em->getRepository(ModValue::class)->count(['modId' => $mod, 'player' => $me]) >= $quota['keys']) {
                    throw new ApiError('quota_exceeded', 409);
                }
                $value = new ModValue($mod, $me, $key);
                $this->em->persist($value);
            }
            $sum = fn (string $where) => $this->em->createQuery('SELECT COALESCE(SUM(v.bytes), 0) FROM '.ModValue::class." v WHERE $where");
            $added = strlen($json) - $value->bytes;
            $modTotal = (int) $sum('v.modId = :mod')->setParameter('mod', $mod)->getSingleScalarResult();
            $playerTotal = (int) $sum('v.player = :me')->setParameter('me', $me->id, 'uuid')->getSingleScalarResult();
            // Making a value smaller always works, even over the limit.
            if ($added > 0 && ($modTotal + $added > $quota['total_bytes'] || $playerTotal + $added > $this->quotas->modPlayerBytes)) {
                throw new ApiError('quota_exceeded', 409);
            }
            $value->json = $json;
            $value->bytes = strlen($json);
            $value->updatedAt = new \DateTimeImmutable();
        });

        return new Response(status: 204);
    }

    #[Route('/data/{key}', methods: 'DELETE')]
    public function delete(string $mod, string $key, #[CurrentUser] Player $me): Response
    {
        $this->quotas->for($mod);
        $this->limits->player('mod_write', $me);
        if ($value = $this->find($mod, $key, $me)) {
            $this->em->remove($value);
            $this->em->flush();
        }

        return new Response(status: 204);
    }

    /** The latest values of the other players, with their profiles. */
    #[Route('/shared/{key}', methods: 'GET')]
    public function shared(string $mod, string $key, #[CurrentUser] Player $me): Response
    {
        $this->quotas->for($mod);
        $this->limits->player('read', $me);
        /** @var ModValue[] $values */
        $values = $this->em->createQuery('SELECT v, p FROM '.ModValue::class.' v JOIN v.player p WHERE v.modId = :mod AND v.name = :name AND v.player <> :me AND p.published = true AND p.bannedAt IS NULL ORDER BY v.updatedAt DESC')
            ->setParameters(new \Doctrine\Common\Collections\ArrayCollection([
                new \Doctrine\ORM\Query\Parameter('mod', $mod), new \Doctrine\ORM\Query\Parameter('name', $key), new \Doctrine\ORM\Query\Parameter('me', $me->id, 'uuid'),
            ]))->setMaxResults(20)->getResult();

        return JsonResponse::fromJsonString('{"values":['.implode(',', array_map(
            static fn (ModValue $v) => '{"player":'.json_encode($v->player->toPublicArray()).',"value":'.$v->json.'}', $values)).']}');
    }

    private function find(string $mod, string $key, Player $me): ?ModValue
    {
        return $this->em->getRepository(ModValue::class)->findOneBy(['modId' => $mod, 'player' => $me, 'name' => $key]);
    }

    private static function value(ModValue $value): Response
    {
        return JsonResponse::fromJsonString('{"value":'.$value->json.'}');
    }
}
