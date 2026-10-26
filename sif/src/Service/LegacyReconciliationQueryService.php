<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\LegacyReconciliationStore;

/** Queries do not require loading either unmerged comparator dependency. */
final class LegacyReconciliationQueryService
{
    public function __construct(private LegacyReconciliationStore $store) {}

    public function status(string $uuid, array $actor): array
    {
        LegacyReconciliationBatchService::authorize($actor, false);
        if (!preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid)) {
            throw new \InvalidArgumentException('Invalid run UUID');
        }
        $result = $this->store->read($uuid, $actor);
        if (($result['summary']['environment'] ?? '') !== $actor['environment']) {
            throw new \DomainException('UC082_ACTOR_ENVIRONMENT_MISMATCH');
        }
        return $result;
    }

    public function page(int $afterId, int $limit, array $actor): array
    {
        LegacyReconciliationBatchService::authorize($actor, false);
        if ($afterId < 0 || $limit < 1 || $limit > 100) {
            throw new \InvalidArgumentException('Invalid UC082 page');
        }
        return $this->store->page($afterId, $limit, $actor);
    }
}
