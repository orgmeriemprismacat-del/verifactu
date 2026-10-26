<?php
declare(strict_types=1);
namespace Prisma\Sif\Http;

use Prisma\Sif\Service\LegacyReconciliationBatchService;
use Prisma\Sif\Service\LegacyReconciliationQueryService;

/** Transport-neutral read actions. No capture/run/repair/resolve operation. */
final class LegacyReconciliationReadController
{
    public function __construct(private LegacyReconciliationQueryService $queries) {}

    public static function actor(array $authenticated, array $allowedRoles, string $environment,
        string $channel, string $request): array
    {
        if (!in_array($channel, ['INTERNAL_API','SIF_PANEL'], true)) throw new \DomainException('UC082_FORBIDDEN');
        $normalize = static fn(array $roles): array => array_values(array_filter(array_map(
            static fn($r): string => is_string($r) ? strtoupper(trim($r)) : '', $roles)));
        $allowed = $normalize($allowedRoles);
        if ($allowed === [] || array_intersect($normalize((array)($authenticated['roles'] ?? [])), $allowed) === []) {
            throw new \DomainException('UC082_FORBIDDEN');
        }
        $actor = ['actor_id' => $authenticated['actor_id'] ?? null, 'role' => 'RECONCILIATION_READER',
            'environment' => $environment, 'source_channel' => $channel,
            'request_id' => $request, 'correlation_id' => $request];
        LegacyReconciliationBatchService::authorize($actor, false);
        return $actor;
    }

    public function handle(array $payload, array $actor): array
    {
        $action = $payload['action'] ?? null;
        $allowed = $action === 'list' ? ['action','after_id','limit']
            : ($action === 'status' ? ['action','uuid_run'] : []);
        if ($allowed === [] || array_diff(array_keys($payload), $allowed) !== []) {
            throw new \InvalidArgumentException('UC082_READ_ACTION_ONLY');
        }
        if ($action === 'status') {
            if (!is_string($payload['uuid_run'] ?? null)) throw new \InvalidArgumentException('UC082_INVALID_UUID');
            return ['ok' => true] + $this->queries->status($payload['uuid_run'], $actor);
        }
        $after = $payload['after_id'] ?? 0;
        $limit = $payload['limit'] ?? 25;
        if (!is_int($after) || !is_int($limit)) throw new \InvalidArgumentException('UC082_INVALID_PAGE');
        return ['ok' => true] + $this->queries->page($after, $limit, $actor);
    }
}
