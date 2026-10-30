<?php
declare(strict_types=1);

namespace Prisma\Sif\Database;

/** SELECT-only qualification of the additive UC090 action-code capacity fix. */
final class Uc090ReviewerActionCapacityMigrationGuard
{
    public const MIGRATION = '2026_10_30_000001_widen_uc090_reviewer_action_code.sql';
    private const SOURCE_SHA256 = 'e40fe65af1e689937f9ccf2dd93c77e8c92b82680276163fe5b6937564de7089';

    public static function supports(string $name): bool
    {
        return $name === self::MIGRATION;
    }

    public function executionSql(\PDO $db, string $file, array $selectedOriginalNames = []): string
    {
        $sql = $this->source($file);
        $state = $this->state($db, $selectedOriginalNames);
        return $state['action_width'] === 64 ? 'DO 0;' : $sql;
    }

    public function executionStatements(\PDO $db, string $file, array $selectedOriginalNames = []): array
    {
        $sql = $this->source($file);
        $state = $this->state($db, $selectedOriginalNames, true);
        return $state['action_width'] === 64 ? [] : [$sql];
    }

    public function assertAfter(\PDO $db, string $file, array $selectedOriginalNames = []): void
    {
        $this->source($file);
        $state = $this->state($db, $selectedOriginalNames, true);
        if ($state['action_width'] !== 64) {
            throw new \RuntimeException('PRISMA_UC090_CAPACITY_REVIEW_REQUIRED: action capacity is not the exact successor');
        }
    }

    private function state(\PDO $db, array $selected, bool $forExecution = false): array
    {
        if (!array_is_list($selected) || !in_array(count($selected), [89,90], true)
            || ($selected[88] ?? null) !== self::MIGRATION
            || (count($selected) === 90
                && ($selected[89] ?? null) !== SifBaselineCheckReconciliationGuard::MIGRATION)) {
            throw new \RuntimeException('PRISMA_UC090_CAPACITY_REVIEW_REQUIRED: complete selected prefix is required');
        }
        Uc010GovernancePrefixRecoveryGuard::assertOriginalSelectedPrefix($selected);
        // The shared checker verifies the complete table, exact enforced CHECK,
        // parent/FK, indexes, triggers, existing data and contiguous canonical
        // ledger. A wider field alone never proves that the migration ran.
        $state = (new StructureCheckTransitionGuard())->assertUc090ReviewerTable($db, $selected);
        if (($state['registered_prefix_count'] ?? 89) < 88) {
            if ($forExecution) {
                throw new \RuntimeException('PRISMA_UC090_CAPACITY_REVIEW_REQUIRED: canonical predecessors must complete before capacity DDL');
            }
            // Read-only whole-prefix preview only. The shared checker has
            // qualified the currently registered producer. It may forecast an
            // absent future table, but executionStatements/assertAfter require
            // the real contiguous88 predecessor and final15-action CHECK.
            return $state;
        }
        if (($state['present'] ?? null) !== true
            || ($state['action_count'] ?? null) !== 15
            || !in_array($state['action_width'] ?? null, [30, 64], true)
            || !is_int($state['registered_prefix_count'] ?? null)
            || $state['registered_prefix_count'] < 88
            || $state['registered_prefix_count'] > count($selected)) {
            throw new \RuntimeException('PRISMA_UC090_CAPACITY_REVIEW_REQUIRED: incomplete canonical predecessor or divergent schema');
        }
        return $state;
    }

    private function source(string $file): string
    {
        $sql = is_file($file) ? file_get_contents($file) : false;
        if (basename($file) !== self::MIGRATION || !is_string($sql)
            || !hash_equals(self::SOURCE_SHA256, hash('sha256', $sql))) {
            throw new \RuntimeException('PRISMA_UC090_CAPACITY_REVIEW_REQUIRED: canonical source identity or SHA changed');
        }
        return $sql;
    }
}
