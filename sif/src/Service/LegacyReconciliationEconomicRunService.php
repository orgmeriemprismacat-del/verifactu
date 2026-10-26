<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Closure;

/**
 * UC-082 server-originated economic evidence bridge. No fiscal or WEB mutation.
 * Dependencies #918 and #1027 remain fail-closed until installed together.
 * Never promotes a V2 identity run to financial verification.
 */
final class LegacyReconciliationEconomicRunService
{
    private Closure $reader;
    private Closure $recorder;

    public function __construct(
        private LegacyReconciliationQueryService $queries,
        callable $readAndVerify,
        callable $recordAudit
    ) {
        $this->reader = Closure::fromCallable($readAndVerify);
        $this->recorder = Closure::fromCallable($recordAudit);
    }

    /**
     * @param list<string> $scopeIds canonical ID ASC copied from frozen capture
     * @param list<array<string,mixed>> $families server-authorized operation scopes
     */
    public function review(string $uuidRun, array $scopeIds, array $families, array $actor): array
    {
        LegacyReconciliationBatchService::authorize($actor);
        if (preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $uuidRun) !== 1) {
            throw new \InvalidArgumentException('UC082_INVALID_RUN_ID');
        }
        // No fallback to a second implementation when dependencies are absent.
        if (!class_exists(LegacyReconciliationEconomicCoverageGate::class)
            || !class_exists(LegacySharedEnrollmentEconomicVerifier::class)
            || !class_exists(PdoLegacySharedEnrollmentEconomicSource::class)) {
            throw new \DomainException('UC082_ECONOMIC_DEPENDENCIES_NOT_INTEGRATED');
        }
        if (LegacyReconciliationSnapshotCapture::scope($scopeIds) !== $scopeIds) {
            throw new \InvalidArgumentException('UC082_SCOPE_IDS_MUST_BE_CANONICAL');
        }
        $run = $this->queries->status($uuidRun, $actor);
        if (($run['uuid_run'] ?? null) !== $uuidRun || ($run['status'] ?? null) !== 'COMPLETED') {
            throw new \DomainException('UC082_RUN_NOT_COMPLETED');
        }
        $meta = $run['summary'] ?? [];
        $scopeKey = $actor['environment'] . ':INSCRIPCIO:'
            . hash('sha256', json_encode($scopeIds, JSON_THROW_ON_ERROR));
        $scopeHash = hash('sha256', $scopeKey);
        if (!is_string($meta['scope_hash'] ?? null)
            || !hash_equals($meta['scope_hash'], $scopeHash)
            || ($meta['rule_version'] ?? null) !== 'UC082-IDENTITY-V2'
            || ($meta['inventory_mode'] ?? null) !== 'FULL'
            || ($meta['coverage'] ?? null) !== 'IDENTITY_ONLY') {
            throw new \DomainException('UC082_FROZEN_SCOPE_MISMATCH');
        }
        if (!array_is_list($families) || $families === [] || count($families) > 500) {
            throw new \InvalidArgumentException('UC082_INVALID_FAMILY_SET');
        }
        $prepared = [];
        $seenIdpags = [];
        foreach ($families as $family) {
            if (!is_array($family) || count($family) !== 4
                || array_diff(array_keys($family), [
                    'source_type', 'idpag', 'uuid_operation', 'required_uuid_payment'
                ]) !== [] || !in_array($family['source_type'] ?? null, ['GRUP', 'PACK'], true)
                || !self::positiveId($family['idpag'] ?? null)
                || !self::uuid($family['uuid_operation'] ?? null)
                || !self::uuid($family['required_uuid_payment'] ?? null)) {
                throw new \InvalidArgumentException('UC082_INVALID_FAMILY_SCOPE');
            }
            $idpag = (string) $family['idpag'];
            if (isset($seenIdpags[$idpag])) {
                throw new \InvalidArgumentException('UC082_DUPLICATED_IDPAG');
            }
            $seenIdpags[$idpag] = true;
            $prepared[] = [
                'source_type' => $family['source_type'], 'idpag' => (int) $idpag,
                'uuid_operation' => strtolower($family['uuid_operation']),
                'required_uuid_payment' => strtolower($family['required_uuid_payment']),
            ];
        }
        usort($prepared, static fn (array $a, array $b): int => $a['idpag'] <=> $b['idpag']);
        $proofs = [];
        $proofDigests = [];
        foreach ($prepared as $family) {
            // The only accepted proof is produced IN THIS PROCESS by the
            // authorized #918 read-only reader, never supplied by a caller.
            $proof = ($this->reader)($family, $actor);
            if (!is_array($proof) || array_is_list($proof)) {
                throw new \DomainException('UC082_ECONOMIC_READER_INVALID');
            }
            $proofs[] = $proof;
            $proofDigests[] = [
                'idpag' => $family['idpag'], 'source_type' => $family['source_type'],
                'uuid_operation' => $family['uuid_operation'],
                'required_uuid_payment' => $family['required_uuid_payment'],
                'sha256' => hash('sha256', json_encode($proof, JSON_THROW_ON_ERROR)),
            ];
        }
        $view = (new LegacyReconciliationEconomicCoverageGate())->assess($run, $scopeIds, $proofs);
        if (($view['can_resolve_economic_sentinel'] ?? null) !== false
            || ($view['financially_verified_globally'] ?? null) !== false
            || ($view['proof_source_authenticated'] ?? null) !== false
            || ($view['uc082_complete'] ?? null) !== false
            || ($view['writes_any_database'] ?? null) !== false
            || !in_array($view['status'] ?? '', [
                'REVIEW_REQUIRED', 'COVERAGE_PRESENT_FOR_SUPERVISED_REVIEW'
            ], true)) {
            throw new \DomainException('UC082_ECONOMIC_GATE_UNTRUSTED');
        }
        $evidence = [
            'version' => 'UC082-ECONOMIC-REVIEW-V1',
            'uuid_run' => $uuidRun,
            'scope_hash' => $scopeHash,
            'plan_hash' => $meta['plan_hash'] ?? null,
            'source_sha256' => [
                'SIF' => $meta['source_evidence']['SIF']['sha256'] ?? null,
                'WEB' => $meta['source_evidence']['WEB']['sha256'] ?? null,
            ],
            'view' => [
                'status' => $view['status'], 'code' => $view['code'],
                'covered_enrollments' => $view['covered_enrollments'] ?? 0,
                'scoped_enrollments' => $view['scoped_enrollments'] ?? count($scopeIds),
                'claimed_paid_total' => $view['claimed_paid_total'] ?? null,
            ],
            'proofs' => $proofDigests,
        ];
        $recorded = ($this->recorder)($uuidRun, $run, $view, $evidence, $actor);
        if (!is_array($recorded) || !self::uuid($recorded['uuid_event'] ?? null)
            || ($recorded['uuid_run'] ?? null) !== $uuidRun
            || ($recorded['recorded'] ?? null) !== true) {
            throw new \DomainException('UC082_ECONOMIC_AUDIT_NOT_CONFIRMED');
        }
        return [
            'uuid_run' => $uuidRun,
            'evidence_event' => $recorded['uuid_event'],
            'evidence_reused' => $recorded['reused'] ?? false,
            'server_side_preview' => true,
            'audit_recorded' => true,
            'financially_verified_globally' => false,
            'can_resolve_economic_sentinel' => false,
            'uc082_complete' => false,
            'diagnostic_only' => true,
            'coverage' => $view,
        ];
    }

    private static function positiveId(mixed $value): bool
    {
        return (is_int($value) || is_string($value))
            && preg_match('/^[1-9][0-9]{0,9}$/D', (string) $value) === 1
            && (int) $value <= 2147483647;
    }

    private static function uuid(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/^[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}$/D', $value) === 1;
    }
}
