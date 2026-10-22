<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\LegacyReconciliationStore;

final class LegacyReconciliationBatchService
{
    public function __construct(
        private LegacyReconciliationBatchPlan $planner,
        private LegacyReconciliationStore $store
    ) {}

    /** Actor is supplied by the trusted CLI/backend, never snapshot metadata. */
    public function run(array $manifest, string $sif, string $web, array $actor): array
    {
        self::authorize($actor);
        $plan = $this->planner->prepare($manifest, $sif, $web);
        if (json_decode($sif, true, 64, JSON_THROW_ON_ERROR)['environment'] !== $actor['environment']) {
            throw new \DomainException('UC082_ACTOR_ENVIRONMENT_MISMATCH');
        }
        $run = $this->store->open($plan, $actor);
        $uuid = $run['uuid_run'];
        try {
            // Always verify existing items, including on a completed replay.
            // append MUST NOT overwrite UC-053 resolution state.
            foreach ($plan['items'] as $item) $this->store->append($uuid, $plan, $item, $actor);
            return $this->store->complete($uuid, $plan, $actor);
        } catch (\Throwable $error) {
            try { $this->store->recordFailure($uuid, $plan, $actor); }
            catch (\Throwable) { /* Original failure remains visible; no false success. */ }
            throw $error;
        }
    }

    public function status(string $uuid, array $actor): array
    {
        return (new LegacyReconciliationQueryService($this->store))->status($uuid, $actor);
    }

    /** Record a fresh, later inventory without overwriting the earlier lot. */
    public function revalidate(string $previous, array $manifest, string $sif, string $web, array $actor): array
    {
        self::authorize($actor);
        $before = $this->status($previous, $actor);
        // Only a fully materialized previous inventory can be revalidated.
        // A RUNNING lot may contain a subset of its frozen items.
        if (($before['status'] ?? null) !== 'COMPLETED') {
            throw new \DomainException('UC082_RECHECK_PREVIOUS_INCOMPLETE');
        }
        $plan = $this->planner->prepare($manifest, $sif, $web);
        if ($before['summary']['scope_hash'] !== $plan['scope_hash']
            || !self::compatibleRecheckRules($before['summary']['rule_version'],$plan['rule_version'])) {
            throw new \DomainException('UC082_RECHECK_SCOPE_CONFLICT');
        }
        // Both new source reads must begin after BOTH previous reads finish.
        // Per-source comparisons could allow new SIF to overlap old WEB.
        $latestPreviousFinish = null;
        foreach (['SIF', 'WEB'] as $source) {
            $old = new \DateTimeImmutable(
                $before['summary']['source_evidence'][$source]['read_finished_at']
                    ?? $before['summary']['source_evidence'][$source]['captured_at']
            );
            if ($latestPreviousFinish === null || $old > $latestPreviousFinish) {
                $latestPreviousFinish = $old;
            }
        }
        foreach (['SIF', 'WEB'] as $source) {
            $new = new \DateTimeImmutable($plan['source_evidence'][$source]['captured_at']);
            if ($new <= $latestPreviousFinish) {
                throw new \DomainException('UC082_RECHECK_REQUIRES_LATER_CAPTURES');
            }
        }
        $current = $this->run($manifest, $sif, $web, $actor);
        $link = $this->store->linkRevalidation($previous, $current['uuid_run'], $actor);
        return ['revalidation' => $link, 'current' => $current,
            'repairs_executed' => false, 'can_close_incident' => false];
    }

    public static function compatibleRecheckRules(string $previous, string $current): bool
    {
        return $previous === $current
            || ($previous === 'UC082-IDENTITY-V1' && $current === 'UC082-IDENTITY-V2');
    }

    public static function authorize(array $actor, bool $write = true): void
    {
        foreach (['actor_id', 'request_id', 'correlation_id', 'environment'] as $field) {
            if (!is_string($actor[$field] ?? null)
                || !preg_match('/^[A-Za-z0-9:_.@\/-]{1,120}$/D', $actor[$field])) {
                throw new \InvalidArgumentException('Missing trusted actor context');
            }
        }
        $roles = $write ? ['TECHNICAL_RECONCILER'] : ['TECHNICAL_RECONCILER','RECONCILIATION_READER'];
        if (!in_array($actor['role'] ?? '', $roles, true)) {
            throw new \DomainException('UC082_FORBIDDEN');
        }
        if (!in_array($actor['environment'], ['development','preproduction'], true)) {
            throw new \DomainException('UC082_ENVIRONMENT_NOT_ALLOWED');
        }
        if (!in_array($actor['source_channel'] ?? 'CLI', ['CLI','SIF_PANEL','INTERNAL_API'], true)) {
            throw new \DomainException('UC082_CHANNEL_NOT_ALLOWED');
        }
    }
}
