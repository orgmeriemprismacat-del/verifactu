<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Repository\Uc023FrozenFiscalApprovalRepository;

/**
 * SIF-owned fiscal acceptance recorder. Does not issue invoices or charge.
 * Preview and confirmation independently re-read WEB/INTRANET fiscal sources.
 * No record can be created from an arbitrary SIF_FROZEN_APPROVED JSON payload.
 */
final class Uc023FiscalApprovalRecorder
{
    public function preview(
        PDO $sif, PDO $web, PDO $intranet, array $proposal, array $actor
    ): array {
        if (getenv('SIF_UC023_FISCAL_APPROVAL_PREVIEW_ENABLED') !== '1'
            || (!in_array(getenv('SIF_ENV'), ['development','test','preproduction'], true)&&!(ManualLinkedRuntime::active('UC023',true)||ManualLinkedRuntime::active('LATER',true)))) {
            throw SifException::unavailable('UC023 fiscal preview not authorized');
        }
        $prepared = Uc023FiscalApprovalProposal::fromServerSources(
            $sif, $web, $intranet, $proposal, $actor
        );
        $fiscal = $prepared->snapshot();
        return [
            'ok'=>true, 'status'=>'SIF_FISCAL_PREVIEW_ONLY',
            'fingerprint'=>$prepared->fingerprint(),
            'uuid_operation'=>$fiscal['uuid_operation'],
            'inscription_id'=>$fiscal['inscription_id'], 'idpag'=>$fiscal['idpag'],
            'receipt_amount'=>$fiscal['receipt_amount'],
            'billing'=>$fiscal['billing'], 'product'=>$fiscal['product'],
            'tax'=>$fiscal['tax'], 'fiscal_approval_recorded'=>false,
            'creates_invoice'=>false, 'creates_payment'=>false,
        ];
    }

    public function confirm(
        PDO $sif, PDO $web, PDO $intranet, array $proposal,
        array $actor, string $expectedFingerprint, string $requestId,
        ?Uc023ManualCommercialSnapshotProducer $producer=null
    ): array {
        if (getenv('SIF_UC023_FISCAL_APPROVAL_WRITE_ENABLED') !== '1'
            || (!in_array(getenv('SIF_ENV'), ['development','test','preproduction'], true)&&!(ManualLinkedRuntime::active('UC023',true)||ManualLinkedRuntime::active('LATER',true)))) {
            throw SifException::unavailable('UC023 fiscal approval writer disabled');
        }
        if (($proposal['confirmed_fiscal_snapshot'] ?? null) !== true
            || preg_match('/^[a-f0-9]{64}$/D', $expectedFingerprint) !== 1
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $requestId) !== 1
            || $sif->inTransaction()) {
            throw SifException::validation('UC023 approval requires a new signed explicit confirmation');
        }
        (new ManualFirstFractionRuntimeDatabaseGuard())->assertSafeTarget(
            $sif, (string) getenv('SIF_ENV')
        );
        $commitAttempted = false;
        if (!$sif->beginTransaction()) {
            throw SifException::unavailable('UC023 could not begin fiscal approval transaction');
        }
        try {
            $producer?->assertOriginalDispatch($sif,$requestId,$actor['actor_id']);
            $producer?->assertSourceUnchanged($sif,$web);
            $prepared = Uc023FiscalApprovalProposal::fromServerSources(
                $sif, $web, $intranet, $proposal, $actor,$producer
            );
            $fiscal = $prepared->snapshot();
            $digest = $prepared->fingerprint();
            if (!hash_equals($digest, $expectedFingerprint)) {
                throw SifException::conflict('UC023 fiscal preview changed before explicit acceptance');
            }
            $uuid = $fiscal['uuid_operation'];
            $lookup = $sif->prepare(
                'SELECT SNAPSHOT_HASH, ACTOR_ID, ACTOR_ROLE, REQUEST_ID
                   FROM uc023_fiscal_approval
                  WHERE UUID_OPERATION = ? LIMIT 2 FOR UPDATE'
            );
            if (!$lookup || !$lookup->execute([$uuid])) {
                throw SifException::unavailable('UC023 fiscal approval ledger unavailable');
            }
            $prior = $lookup->fetchAll(PDO::FETCH_ASSOC);
            if (!is_array($prior) || count($prior) > 1) {
                throw SifException::conflict('UC023 fiscal approval is ambiguous');
            }
            if ($prior !== []) {
                $row = $prior[0];
                if (!hash_equals((string) ($row['SNAPSHOT_HASH'] ?? ''), $digest)
                    || ($row['ACTOR_ID'] ?? null) !== $fiscal['created_by']
                    || ($row['ACTOR_ROLE'] ?? null) !== $prepared->actorRole()
                    || ($row['REQUEST_ID'] ?? null) !== $requestId) {
                    throw SifException::conflict('UC023 existing fiscal approval is different; reconcile');
                }
                (new Uc023FrozenFiscalApprovalRepository())->assertApprovedLocked(
                    $sif,
                    ['uuid_operation'=>$uuid,'inscription_id'=>$fiscal['inscription_id'],
                     'idpag'=>$fiscal['idpag']],
                    ['amount'=>$fiscal['receipt_amount']], $fiscal
                );
                $result = [
                    'ok'=>true, 'status'=>'FISCAL_APPROVAL_REUSED',
                    'uuid_operation'=>$uuid,'fingerprint'=>$digest,
                    'idempotency_reused'=>true,
                    'creates_invoice'=>false,'creates_payment'=>false
                ];
            } else {
                $json = json_encode($fiscal, JSON_THROW_ON_ERROR
                    | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                    | JSON_PRESERVE_ZERO_FRACTION);
                $insert = $sif->prepare(
                    'INSERT INTO uc023_fiscal_approval (
                        UUID_OPERATION, ID_INSC, IDPAG, RECEIPT_AMOUNT, STATUS,
                        SNAPSHOT_JSON, SNAPSHOT_HASH, ACTOR_ID, ACTOR_ROLE,
                        APPROVAL_SOURCE, REQUEST_ID, APPROVED_AT
                     ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(6))'
                );
                if (!$insert || !$insert->execute([
                    $uuid, $fiscal['inscription_id'], $fiscal['idpag'],
                    $fiscal['receipt_amount'], 'APPROVED', $json, $digest,
                    $fiscal['created_by'], $prepared->actorRole(),
                    'SIF_VERIFIED_INTRANET_FISCAL', $requestId
                ])) {
                    throw SifException::unavailable('UC023 could not persist fiscal approval');
                }
                (new SifAuditEventRepository())->append($sif, [
                    'request_id'=>$requestId,'correlation_id'=>$requestId,
                    'action'=>'CONFIRM_UC023_FISCAL_RECEIVER','result'=>'SUCCEEDED',
                    'resource_type'=>'UC023_FISCAL_APPROVAL','resource_id'=>$uuid,
                    'source_environment'=>strtoupper((string) getenv('SIF_ENV')),
                    'source_channel'=>'INTRANET','actor_type'=>'HUMAN',
                    'actor_id'=>$fiscal['created_by'],'actor_role'=>$prepared->actorRole(),
                    'reason_code'=>'UC023_FISCAL_RECIPIENT_CONFIRMED',
                    'after_hash'=>$digest,
                    'changeset'=>[
                        'operation_uuid'=>$uuid,
                        'inscription_id'=>$fiscal['inscription_id'],
                        'idpag'=>$fiscal['idpag'],
                        'fingerprint'=>$digest,
                        'recipient_nif_sha256'=>hash('sha256', $fiscal['billing']['nif']),
                        'confirmation_kind'=>'AUTHORIZED_INTRANET_OPERATOR'
                    ]
                ]);
                (new Uc023FrozenFiscalApprovalRepository())->assertApprovedLocked(
                    $sif,
                    ['uuid_operation'=>$uuid,'inscription_id'=>$fiscal['inscription_id'],
                     'idpag'=>$fiscal['idpag']],
                    ['amount'=>$fiscal['receipt_amount']], $fiscal
                );
                $result = [
                    'ok'=>true,'status'=>'FISCAL_APPROVAL_RECORDED',
                    'uuid_operation'=>$uuid,'fingerprint'=>$digest,
                    'idempotency_reused'=>false,
                    'creates_invoice'=>false,'creates_payment'=>false
                ];
            }
            // WEB and INTRANET are separate read-only connections. A SIF
            // transaction cannot lock both databases atomically; narrow the
            // drift window by refreshing all three sources before COMMIT.
            $producer?->assertSourceUnchanged($sif,$web);
            $latest = Uc023FiscalApprovalProposal::fromServerSources(
                $sif, $web, $intranet, $proposal, $actor,$producer
            );
            if (!hash_equals($digest, $latest->fingerprint())) {
                throw SifException::conflict(
                    'UC023 fiscal recipient or course changed before approval commit'
                );
            }
            $commitAttempted = true;
            if (!$sif->commit()) {
                throw new \RuntimeException('UC023 fiscal approval commit returned false');
            }
            return $result;
        } catch (\Throwable $error) {
            try { if ($sif->inTransaction()) $sif->rollBack(); }
            catch (\Throwable) {
                throw SifException::unavailable(
                    'UC023 fiscal approval rollback uncertain; reconcile immutable request'
                );
            }
            if ($commitAttempted) {
                throw SifException::unavailable(
                    'UC023 fiscal approval commit acknowledgement ambiguous; reconcile original request'
                );
            }
            throw $error;
        }
    }
}

