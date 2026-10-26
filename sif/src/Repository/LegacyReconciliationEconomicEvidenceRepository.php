<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Service\LegacyReconciliationBatchService;

/** Append-only technical audit for a UC-082 run; never resolves its sentinel. */
final class LegacyReconciliationEconomicEvidenceRepository
{
    public function __construct(private PDO $db, private UuidGenerator $uuids) {}

    public function record(string $uuidRun, array $readRun, array $view,
        array $evidence, array $actor): array
    {
        LegacyReconciliationBatchService::authorize($actor);
        if ($this->db->inTransaction() || !$this->db->beginTransaction()) {
            throw new \RuntimeException('UC082_ECONOMIC_TRANSACTION_NOT_OWNED');
        }
        try {
            $row = $this->one(
                'SELECT UUID_RUN,RECONCILIATION_TYPE,SOURCE_SYSTEM,INPUT_HASH,STATUS,SUMMARY_JSON
                 FROM reconciliation_run WHERE UUID_RUN=? FOR UPDATE', [$uuidRun]
            );
            $meta = is_array($row) ? json_decode((string)$row['SUMMARY_JSON'], true, 64, JSON_THROW_ON_ERROR) : null;
            if (!is_array($meta) || (string)$row['UUID_RUN'] !== $uuidRun
                || ($row['RECONCILIATION_TYPE'] ?? '') !== 'SIF_LEGACY_IDENTITY'
                || ($row['SOURCE_SYSTEM'] ?? '') !== 'SIF_WEB'
                || ($row['STATUS'] ?? '') !== 'COMPLETED'
                || ($readRun['uuid_run'] ?? null) !== $uuidRun
                || ($readRun['status'] ?? null) !== 'COMPLETED'
                || ($meta['environment'] ?? null) !== ($actor['environment'] ?? null)
                || ($meta['plan_hash'] ?? null) !== ($readRun['summary']['plan_hash'] ?? null)
                || ($meta['scope_hash'] ?? null) !== ($readRun['summary']['scope_hash'] ?? null)
                || ($meta['source_evidence'] ?? null) !== ($readRun['summary']['source_evidence'] ?? null)
                || ($meta['rule_version'] ?? null) !== 'UC082-IDENTITY-V2'
                || ($meta['inventory_mode'] ?? null) !== 'FULL'
                || ($meta['coverage'] ?? null) !== 'IDENTITY_ONLY'
                || ($meta['financially_verified'] ?? null) !== false
                || ($meta['uc082_complete'] ?? null) !== false
                || ($evidence['uuid_run'] ?? null) !== $uuidRun
                || ($evidence['scope_hash'] ?? null) !== $meta['scope_hash']
                || ($evidence['plan_hash'] ?? null) !== $meta['plan_hash']
                || ($evidence['source_sha256']['SIF'] ?? null) !== ($meta['source_evidence']['SIF']['sha256'] ?? null)
                || ($evidence['source_sha256']['WEB'] ?? null) !== ($meta['source_evidence']['WEB']['sha256'] ?? null)) {
                throw new \DomainException('UC082_ECONOMIC_RUN_BINDING_CONFLICT');
            }
            $sentinels = $this->rows(
                "SELECT RESOLUTION_STATUS FROM reconciliation_item
                 WHERE UUID_RUN=? AND DIFFERENCE_CODE='ECONOMIC_SCOPE_NOT_VERIFIED' FOR UPDATE",
                [$uuidRun]
            );
            if (count($sentinels) !== 1 || $sentinels[0]['RESOLUTION_STATUS'] !== 'PENDING') {
                throw new \DomainException('UC082_ECONOMIC_SENTINEL_NOT_PENDING');
            }
            $status = $view['status'] ?? '';
            $code = $view['code'] ?? '';
            if (!in_array($status, ['COVERAGE_PRESENT_FOR_SUPERVISED_REVIEW','REVIEW_REQUIRED'], true)
                || !is_string($code) || strlen($code) > 80
                || !preg_match('/^UC082_[A-Z0-9_]{1,74}$/D',$code)
                || ($view['uc082_complete'] ?? null) !== false
                || ($view['financially_verified_globally'] ?? null) !== false
                || ($view['can_resolve_economic_sentinel'] ?? null) !== false
                || ($view['proof_source_authenticated'] ?? null) !== false) {
                throw new \DomainException('UC082_ECONOMIC_STATUS_NOT_ADVISORY');
            }
            // Direct callers must not pair an unrelated status with a valid
            // proof hash, or inject arbitrary plaintext into the audit payload.
            if (($evidence['version'] ?? null) !== 'UC082-ECONOMIC-REVIEW-V1'
                || !is_array($evidence['view'] ?? null)
                || ($evidence['view']['status'] ?? null) !== $status
                || ($evidence['view']['code'] ?? null) !== $code
                || ($evidence['view']['covered_enrollments'] ?? null) !== ($view['covered_enrollments'] ?? 0)
                || !is_int($evidence['view']['scoped_enrollments'] ?? null)
                || ($evidence['view']['scoped_enrollments'] ?? -1) < 0
                || !is_array($evidence['proofs'] ?? null)
                || !array_is_list($evidence['proofs'])
                || count($evidence['proofs']) > 500) {
                throw new \DomainException('UC082_ECONOMIC_EVIDENCE_INVALID');
            }
            $seenFamily = [];
            foreach ($evidence['proofs'] as $proof) {
                if (!is_array($proof)
                    || !is_int($proof['idpag'] ?? null) || $proof['idpag'] < 1
                    || isset($seenFamily[$proof['idpag']])
                    || !in_array($proof['source_type'] ?? null, ['GRUP', 'PACK'], true)
                    || !self::uuid($proof['uuid_operation'] ?? null)
                    || !self::uuid($proof['required_uuid_payment'] ?? null)
                    || !self::digest($proof['sha256'] ?? null)) {
                    throw new \DomainException('UC082_ECONOMIC_EVIDENCE_INVALID');
                }
                $seenFamily[$proof['idpag']] = true;
            }
            // Digest includes run identity + exact proof bytes; do not persist
            // raw WEB rows, PII, payment payloads or the unverified proofs.
            $digest = hash('sha256', json_encode($evidence, JSON_THROW_ON_ERROR));
            // A digest is not sufficient to trust previously persisted audit
            // metadata. Reject duplicated identical evidence rather than
            // silently choosing the most recent copy.
            $existing = $this->rows("SELECT UUID_EVENT,BEFORE_HASH,AFTER_HASH,CHANGESET_JSON,REASON_CODE
                FROM sif_audit_event
                WHERE ACTION='UC082_ECONOMIC_REVIEW' AND RESULT='RECORDED'
                  AND RESOURCE_TYPE='RECONCILIATION_RUN' AND RESOURCE_ID=? AND AFTER_HASH=?
                ORDER BY ID DESC LIMIT 2 FOR UPDATE", [$uuidRun, $digest]);
            if (count($existing) > 1) {
                throw new \DomainException('UC082_ECONOMIC_EXISTING_EVIDENCE_CONFLICT');
            }
            $old = $existing[0] ?? null;
            if ($old !== null) {
                // Same digest is not enough if the stored append-only event
                // was corrupted or belongs to a different plan/capture.
                $change = json_decode((string)($old['CHANGESET_JSON'] ?? ''), true, 64, JSON_THROW_ON_ERROR);
                if (!self::eventMatches($old, $change, $uuidRun, $meta, $digest)
                    || ($old['REASON_CODE'] ?? null) !== $code
                    || ($change['status'] ?? null) !== $status
                    || ($change['code'] ?? null) !== $code
                    || ($change['preview_count'] ?? null) !== count($evidence['proofs'])
                    || ($change['identity_input_hash'] ?? null) !== (string)$row['INPUT_HASH']) {
                    throw new \DomainException('UC082_ECONOMIC_EXISTING_EVIDENCE_CONFLICT');
                }
                if (!$this->db->commit()) throw new \RuntimeException('UC082_ECONOMIC_AUDIT_COMMIT_FAILED');
                return ['uuid_run'=>$uuidRun, 'uuid_event'=>$old['UUID_EVENT'],
                    'recorded'=>true, 'reused'=>true];
            }
            $event = $this->uuids->generate();
            $change = [
                'version'=>'UC082-ECONOMIC-REVIEW-V1', 'uuid_run'=>$uuidRun,
                'identity_input_hash'=>(string)$row['INPUT_HASH'],
                'identity_plan_hash'=>$meta['plan_hash'], 'scope_hash'=>$meta['scope_hash'],
                'source_sha256'=>$evidence['source_sha256'],
                'proofs_sha256'=>$digest, 'preview_count'=>count($evidence['proofs'] ?? []),
                'status'=>$status, 'code'=>$code,
                'covered_enrollments'=>$view['covered_enrollments'] ?? 0,
                'scoped_enrollments'=>$view['scoped_enrollments'] ?? 0,
                'can_resolve_economic_sentinel'=>false,
                'proof_source_authenticated'=>false,
                'financially_verified_globally'=>false,
                'uc082_complete'=>false,
            ];
            $stmt = $this->db->prepare("INSERT INTO sif_audit_event
                (UUID_EVENT,REQUEST_ID,CORRELATION_ID,ACTION,RESULT,RESOURCE_TYPE,RESOURCE_ID,
                 SOURCE_ENVIRONMENT,SOURCE_CHANNEL,ACTOR_TYPE,ACTOR_ID,ACTOR_ROLE,REASON_CODE,
                 BEFORE_HASH,AFTER_HASH,CHANGESET_JSON,OCCURRED_AT)
                VALUES (?,?,?,'UC082_ECONOMIC_REVIEW','RECORDED','RECONCILIATION_RUN',?,?,?,
                        'PROCESS',?,?,?,?,?,?,NOW(6))");
            if ($stmt === false || !$stmt->execute([
                $event, $actor['request_id'], $actor['correlation_id'], $uuidRun,
                $actor['environment'], $actor['source_channel'] ?? 'CLI',
                $actor['actor_id'], $actor['role'], $code,
                $meta['plan_hash'], $digest, json_encode($change, JSON_THROW_ON_ERROR),
            ])) {
                throw new \RuntimeException('UC082_ECONOMIC_AUDIT_INSERT_FAILED');
            }
            if (!$this->db->commit()) throw new \RuntimeException('UC082_ECONOMIC_AUDIT_COMMIT_FAILED');
            return ['uuid_run'=>$uuidRun,'uuid_event'=>$event,'recorded'=>true,'reused'=>false];
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    /** Read the bounded append-only audit history for the same frozen run. */
    public function history(string $uuidRun, array $frozenSummary, string $frozenInputHash): array
    {
        // Unlike a plan hash, the INPUT_HASH is in reconciliation_run, not
        // SUMMARY_JSON. Revalidate the identity binding on every readback.
        if (!self::digest($frozenInputHash)) {
            throw new \DomainException('UC082_ECONOMIC_HISTORY_CORRUPTED');
        }
        $events = $this->rows("SELECT UUID_EVENT,BEFORE_HASH,AFTER_HASH,CHANGESET_JSON,REASON_CODE,RESULT
            FROM sif_audit_event
            WHERE ACTION='UC082_ECONOMIC_REVIEW' AND RESULT='RECORDED'
              AND RESOURCE_TYPE='RECONCILIATION_RUN' AND RESOURCE_ID=?
            ORDER BY RECORDED_AT DESC,ID DESC LIMIT 21", [$uuidRun]);
        $more = count($events) > 20;
        if ($more) array_pop($events);
        $result = [];
        foreach ($events as $event) {
            $change = json_decode((string)$event['CHANGESET_JSON'], true, 64, JSON_THROW_ON_ERROR);
            if (!is_array($change)
                || !self::eventMatches($event, $change, $uuidRun, $frozenSummary,
                    (string)($event['AFTER_HASH'] ?? ''))
                || ($change['identity_input_hash'] ?? null) !== $frozenInputHash
                || ($event['REASON_CODE'] ?? null) !== ($change['code'] ?? null)
                || ($event['RESULT'] ?? null) !== 'RECORDED') {
                throw new \DomainException('UC082_ECONOMIC_HISTORY_CORRUPTED');
            }
            $result[] = ['uuid_event'=>$event['UUID_EVENT'],
                'proofs_sha256'=>$event['AFTER_HASH'],
                'status'=>$change['status'], 'code'=>$change['code'],
                'covered_enrollments'=>$change['covered_enrollments'],
                'scoped_enrollments'=>$change['scoped_enrollments'],
                'can_resolve_economic_sentinel'=>false,
                'financially_verified_globally'=>false];
        }
        return ['reviews'=>$result,'more'=>$more];
    }

    private static function digest(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[0-9a-f]{64}$/D', $value) === 1;
    }

    private static function uuid(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', strtolower($value)) === 1;
    }

    /** Strict audit membership: a reused or read-back event must match the
     *  immutable run, source captures, plan and permanent NO-GO semantics. */
    private static function eventMatches(array $event, array $change,
        string $run, array $summary, string $digest): bool
    {
        return self::digest($digest)
            && ($change['version'] ?? null) === 'UC082-ECONOMIC-REVIEW-V1'
            && ($change['uuid_run'] ?? null) === $run
            && ($change['identity_plan_hash'] ?? null) === ($summary['plan_hash'] ?? null)
            && ($change['scope_hash'] ?? null) === ($summary['scope_hash'] ?? null)
            && ($change['source_sha256']['SIF'] ?? null)
                === ($summary['source_evidence']['SIF']['sha256'] ?? null)
            && ($change['source_sha256']['WEB'] ?? null)
                === ($summary['source_evidence']['WEB']['sha256'] ?? null)
            && ($event['BEFORE_HASH'] ?? null) === ($summary['plan_hash'] ?? null)
            && ($event['AFTER_HASH'] ?? null) === $digest
            && ($change['proofs_sha256'] ?? null) === $digest
            && is_int($change['preview_count'] ?? null)
            && $change['preview_count'] >= 0 && $change['preview_count'] <= 500
            && in_array($change['status'] ?? null, [
                'REVIEW_REQUIRED','COVERAGE_PRESENT_FOR_SUPERVISED_REVIEW'
            ], true)
            && is_string($change['code'] ?? null)
            && strlen($change['code']) <= 80
            && preg_match('/^UC082_[A-Z0-9_]{1,74}$/D', $change['code']) === 1
            && is_int($change['covered_enrollments'] ?? null)
            && is_int($change['scoped_enrollments'] ?? null)
            && $change['covered_enrollments'] >= 0
            && $change['scoped_enrollments'] >= 0
            && ($change['can_resolve_economic_sentinel'] ?? null) === false
            && ($change['proof_source_authenticated'] ?? null) === false
            && ($change['financially_verified_globally'] ?? null) === false
            && ($change['uc082_complete'] ?? null) === false;
    }

    private function one(string $sql,array $args): ?array
    {
        $stmt=$this->db->prepare($sql);
        if($stmt===false||!$stmt->execute($args)) throw new \RuntimeException('UC082_ECONOMIC_SQL_FAILED');
        $row=$stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row)?$row:null;
    }

    private function rows(string $sql,array $args): array
    {
        $stmt=$this->db->prepare($sql);
        if($stmt===false||!$stmt->execute($args))throw new \RuntimeException('UC082_ECONOMIC_SQL_FAILED');
        $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
        if(!is_array($rows))throw new \RuntimeException('UC082_ECONOMIC_SQL_INVALID');
        return $rows;
    }
}
