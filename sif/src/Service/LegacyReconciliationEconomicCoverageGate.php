<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use DateTimeImmutable;
use Prisma\Sif\Domain\DecimalAmount;

/**
 * UC-082: pure, fail-closed COVERAGE gate for existing UC-053 economic previews.
 *
 * This adapter NEVER upgrades the frozen UC-082 identity lot, certifies the
 * SIF+WEB sources, marks the economic sentinel RESOLVED or writes to a DB.
 * It only detects missing/foreign/duplicated enrollment previews and lets an
 * operator decide what evidence needs durable, separately authorized review.
 */
final class LegacyReconciliationEconomicCoverageGate
{
    public function assess(array $run, array $scopeIds, array $proofs): array
    {
        if (($run['status'] ?? null) !== 'COMPLETED'
            || ($run['diagnostic_only'] ?? null) !== true
            || ($run['financially_verified'] ?? null) !== false
            || ($run['uc082_complete'] ?? null) !== false
            || !is_array($run['summary'] ?? null)
            || !is_array($run['items'] ?? null)) {
            return self::review('UC082_ECONOMIC_RUN_NOT_COMPLETE');
        }
        $meta = $run['summary'];
        $environment = $meta['environment'] ?? null;
        if (!in_array($environment, ['development', 'preproduction'], true)
            || ($meta['rule_version'] ?? null) !== 'UC082-IDENTITY-V2'
            || ($meta['inventory_mode'] ?? null) !== 'FULL'
            || ($meta['coverage'] ?? null) !== 'IDENTITY_ONLY'
            || ($meta['financially_verified'] ?? null) !== false
            || ($meta['uc082_complete'] ?? null) !== false
            || !is_int($meta['expected_items'] ?? null)
            || count($run['items']) !== $meta['expected_items']) {
            return self::review('UC082_ECONOMIC_RUN_PROVENANCE_INVALID');
        }
        $sentinels = array_filter($run['items'], static fn(mixed $item): bool =>
            is_array($item) && ($item['DIFFERENCE_CODE'] ?? null) === 'ECONOMIC_SCOPE_NOT_VERIFIED'
        );
        if (count($sentinels) !== 1 || (current($sentinels)['RESOLUTION_STATUS'] ?? null) !== 'PENDING') {
            return self::review('UC082_ECONOMIC_SENTINEL_NOT_FROZEN');
        }
        $scope = self::scope($scopeIds);
        if ($scope === null) return self::review('UC082_ECONOMIC_SCOPE_IDS_INVALID');
        $scopeKey = $environment . ':INSCRIPCIO:'
            . hash('sha256', json_encode($scope, JSON_THROW_ON_ERROR));
        $scopeHash = hash('sha256', $scopeKey);
        $storedHash = $meta['scope_hash'] ?? null;
        if (!is_string($storedHash) || !preg_match('/^[a-f0-9]{64}$/D', $storedHash)
            || !hash_equals($storedHash, $scopeHash)) {
            return self::review('UC082_ECONOMIC_SCOPE_HASH_MISMATCH');
        }
        $sourceTimes = $meta['source_evidence'] ?? null;
        if (!is_array($sourceTimes) || count($sourceTimes) !== 2
            || !array_key_exists('SIF', $sourceTimes)
            || !array_key_exists('WEB', $sourceTimes)) {
            return self::review('UC082_ECONOMIC_SOURCE_EVIDENCE_MISSING');
        }
        $latestIdentityFinish = null;
        foreach (['SIF', 'WEB'] as $name) {
            $data = $sourceTimes[$name];
            if (!is_array($data) || ($data['scope_complete_as_declared'] ?? null) !== true) {
                return self::review('UC082_ECONOMIC_SOURCE_INCOMPLETE');
            }
            $capturedAt = self::instant($data['captured_at'] ?? null);
            if ($capturedAt === null) return self::review('UC082_ECONOMIC_SOURCE_TIME_INVALID');
            // read_finished_at comes from the immutable source bytes, linked by
            // their frozen SHA-256 in #992. A start timestamp is not an end.
            $finishedAt = self::instant($data['read_finished_at'] ?? null);
            if ($finishedAt === null) {
                return self::review('UC082_ECONOMIC_SOURCE_FINISH_MISSING_OR_INVALID');
            }
            if ($finishedAt < $capturedAt) {
                return self::review('UC082_ECONOMIC_SOURCE_TIME_INVALID');
            }
            if ($latestIdentityFinish === null || $finishedAt > $latestIdentityFinish) {
                $latestIdentityFinish = $finishedAt;
            }
        }
        if (!array_is_list($proofs) || $proofs === [] || count($proofs) > 1000) {
            return self::review('UC082_ECONOMIC_PROOF_SET_EMPTY_OR_UNBOUNDED');
        }
        $ids = array_fill_keys($scope, true);
        $covered = [];
        $seenIdpag = [];
        $paymentTotal = 0;
        $summaries = [];
        foreach ($proofs as $proof) {
            if (!is_array($proof) || ($proof['read_only'] ?? null) !== true
                || ($proof['diagnostic_only'] ?? null) !== true
                || ($proof['writes_any_database'] ?? null) !== false
                || ($proof['cross_host_atomicity_verified'] ?? null) !== false
                || ($proof['financially_verified_globally'] ?? null) !== false
                || ($proof['uc082_complete'] ?? null) !== false
                || ($proof['status'] ?? null) !== 'EVIDENCE_CONSISTENT'
                || ($proof['code'] ?? null) !== 'UC082_SHARED_EXACT_ORDERED_MATCH'
                || !in_array($proof['source_type'] ?? null, ['PACK', 'GRUP'], true)
                || !self::id($proof['idpag'] ?? null)) {
                return self::review('UC082_ECONOMIC_PROOF_UNSUPPORTED_OR_UNVERIFIED');
            }
            $idpag = (string) $proof['idpag'];
            if (isset($seenIdpag[$idpag])) {
                return self::review('UC082_ECONOMIC_DUPLICATE_FAMILY');
            }
            $seenIdpag[$idpag] = true;
            $start = self::instant($proof['read_started_at'] ?? null);
            $finish = self::instant($proof['read_finished_at'] ?? null);
            if ($start === null || $finish === null || $finish < $start
                || $start <= $latestIdentityFinish) {
                return self::review('UC082_ECONOMIC_PROOF_NOT_POSTERIOR');
            }
            $rows = $proof['enrollments'] ?? null;
            if (!is_array($rows) || !array_is_list($rows) || $rows === [] || count($rows) > 500) {
                return self::review('UC082_ECONOMIC_FAMILY_ROWS_INVALID');
            }
            $lastId = 0;
            $totalInProof = 0;
            foreach ($rows as $row) {
                if (!is_array($row) || !self::id($row['id_insc'] ?? null)) {
                    return self::review('UC082_ECONOMIC_ENROLLMENT_ID_INVALID');
                }
                $id = (int) $row['id_insc'];
                if ($id <= $lastId || !isset($ids[(string)$id]) || isset($covered[(string)$id])) {
                    return self::review('UC082_ECONOMIC_FOREIGN_DUPLICATE_OR_UNORDERED');
                }
                $lastId = $id;
                $covered[(string)$id] = true;
                try {
                    $due = self::cents($row['a_pagar'] ?? null);
                    $sif = self::cents($row['sif_paid'] ?? null);
                    $web = self::cents($row['web_paid'] ?? null);
                    $pending = self::cents($row['pending'] ?? null);
                } catch (\InvalidArgumentException) {
                    return self::review('UC082_ECONOMIC_PROOF_DECIMAL_INVALID');
                }
                if ($sif !== $web || $sif > $due || $due - $sif !== $pending
                    || $totalInProof > PHP_INT_MAX - $sif) {
                    return self::review('UC082_ECONOMIC_PROOF_AMOUNTS_CONFLICT');
                }
                $totalInProof += $sif;
            }
            try {
                $declaredTotal = self::cents($proof['paid_total'] ?? null);
            } catch (\InvalidArgumentException) {
                return self::review('UC082_ECONOMIC_PROOF_DECIMAL_INVALID');
            }
            if ($declaredTotal !== $totalInProof
                || !is_int($proof['reconciled_payments'] ?? null)
                || $proof['reconciled_payments'] < 1
                || $paymentTotal > PHP_INT_MAX - $declaredTotal) {
                return self::review('UC082_ECONOMIC_PROOF_TOTAL_CONFLICT');
            }
            $paymentTotal += $declaredTotal;
            $summaries[] = [
                'idpag' => (int)$idpag,
                'source_type' => $proof['source_type'],
                'enrollment_count' => count($rows),
                'paid_total' => $proof['paid_total'],
                'read_finished_at' => $proof['read_finished_at'],
            ];
        }
        if (count($covered) !== count($scope)) {
            return self::review('UC082_ECONOMIC_SCOPE_NOT_FULLY_COVERED', count($covered), count($scope));
        }
        usort($summaries, static fn(array $a, array $b): int => $a['idpag'] <=> $b['idpag']);
        return [
            'status' => 'COVERAGE_PRESENT_FOR_SUPERVISED_REVIEW',
            'code' => 'UC082_ECONOMIC_ALL_SCOPED_IDS_HAVE_PREVIEW',
            'scope_hash' => $scopeHash,
            'covered_enrollments' => count($covered),
            'scoped_enrollments' => count($scope),
            'family_count' => count($summaries),
            'claimed_paid_total' => self::money($paymentTotal),
            'families' => $summaries,
        ] + self::safety();
    }

    private static function scope(array $raw): ?array
    {
        if (!array_is_list($raw) || $raw === [] || count($raw) > 1000) return null;
        $ids = [];
        foreach ($raw as $id) {
            if (!self::id($id) || isset($ids[(string)$id])) return null;
            $ids[(string)$id] = (string)$id;
        }
        uksort($ids, static fn(string $a, string $b): int => (int)$a <=> (int)$b);
        // The batch capture stores canonical numeric strings and uses this
        // exact ordered representation in scope_key and scope_hash.
        if (array_values($ids) !== $raw) return null;
        return array_values($ids);
    }

    private static function id(mixed $value): bool
    {
        return (is_int($value) || is_string($value))
            && preg_match('/^[1-9][0-9]{0,9}$/D', (string)$value) === 1
            && (int)$value <= 2147483647;
    }

    private static function cents(mixed $value): int
    {
        if (!is_string($value) || preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw new \InvalidArgumentException('UC082 requires exact EUR cent strings');
        }
        return DecimalAmount::cents($value);
    }

    private static function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string)($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function instant(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || preg_match(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})$/D', $value
        ) !== 1) return null;
        try {
            $date = new DateTimeImmutable($value);
            $errors = DateTimeImmutable::getLastErrors();
            if (is_array($errors) && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
                return null;
            }
            return $date;
        } catch (\Throwable) {
            return null;
        }
    }

    private static function review(string $code, int $covered = 0, int $scoped = 0): array
    {
        return ['status' => 'REVIEW_REQUIRED', 'code' => $code,
            'covered_enrollments' => $covered,
            'scoped_enrollments' => $scoped] + self::safety();
    }

    private static function safety(): array
    {
        return [
            'diagnostic_only' => true,
            'read_only' => true,
            'writes_any_database' => false,
            'evidence_level' => 'UNATTESTED_ADVISORY_COMPARISON',
            'proof_source_authenticated' => false,
            'financially_verified_globally' => false,
            'can_resolve_economic_sentinel' => false,
            'uc082_complete' => false,
        ];
    }
}
