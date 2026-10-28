<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** A case-authorized human verifies provider evidence. No SMTP transport is constructed. */
final class LateDiscountNotificationReconciliationService
{
    private const ACTION = 'UC090_NOTIFICATION_ACCEPTANCE_RECONCILED';

    public function __construct(
        private \PDO $db,
        private DiscountEvidencePrivateStorage $storage,
        private array $roles
    ) {
        if ($roles === [] || !array_is_list($roles)) throw new \LogicException('UC090 recovery roles not configured.');
    }

    public function run(array $actor, array $input): array
    {
        $p = LateDiscountNotificationRecoveryInput::parse(json_encode($input, JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION));
        if ($this->db->inTransaction()) throw new \LogicException('UC090 notification recovery owns its transaction.');
        $located = (new LateDiscountPayerContext())->locate($this->db, $p['case_id']);
        $commitAttempted = false;
        try {
            if ($this->db->beginTransaction() !== true || !$this->db->inTransaction()) {
                throw new \RuntimeException('UC090 notification recovery BEGIN unknown.');
            }
            (new EnrollmentPaymentFlowLockRepository())->lockInscription($this->db, $located['id_insc']);
            $context = (new LateDiscountPayerContext())->locked($this->db, $p['case_id']);
            if ($context !== $located) throw new \DomainException('UC090 recovery case changed.');
            $request = self::one($this->db,
                'SELECT UUID_PAYMENT FROM uc090_postpayment_request WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE',
                [$context['intake_request_id']]);
            if ($request === null) throw new \DomainException('UC090 notification intake missing.');
            $intake = (new LateDiscountPostpaymentRequestEvidenceReader())->inspect($this->db,
                $context['intake_request_id'], $context['id_insc'], $request['UUID_PAYMENT']);
            (new LateDiscountPostpaymentCaseAccess($this->roles, 'UC090_RECONCILE_NOTIFICATION'))->allowed(
                $this->db, (string)($actor['actor_id'] ?? ''), (array)($actor['roles'] ?? []), $intake);
            // Same order as the delivery journal: choice, optional terminal, outbox.
            if (self::one($this->db, 'SELECT CASE_ID FROM uc090_late_discount_choice WHERE CASE_ID=? LIMIT 2 FOR UPDATE', [$p['case_id']]) === null) {
                throw new \DomainException('UC090 recovery choice source missing.');
            }
            if ($p['event_type'] === 'SETTLEMENT_VERIFIED') {
                if (self::one($this->db, 'SELECT CASE_ID FROM uc090_canonical_outcome WHERE CASE_ID=? LIMIT 2 FOR UPDATE', [$p['case_id']]) === null) {
                    throw new \DomainException('UC090 terminal notification has no outcome.');
                }
            }
            $event = hash('sha256', 'UC090|NOTIFY|'.$p['case_id'].'|'.$p['event_type']);
            $row = self::one($this->db,
                'SELECT EVENT_KEY,CASE_ID,EVENT_TYPE,EVIDENCE_HASH,STATUS,ATTEMPTS,LEASE_TOKEN,LEASE_UNTIL,'
                . 'DELIVERY_LEASE_HASH,RECIPIENT_HASH,AUTHORIZATION_HASH,PROVIDER_ACK_HASH,'
                . '(LEASE_UNTIL IS NOT NULL AND LEASE_UNTIL<=DATE_SUB(UTC_TIMESTAMP(6),INTERVAL 120 SECOND)) AS STALE_FOR_REVIEW '
                . 'FROM uc090_notification_outbox WHERE EVENT_KEY=? LIMIT 2 FOR UPDATE', [$event]);
            if ($row === null || $row['EVENT_KEY'] !== $event || $row['CASE_ID'] !== $p['case_id']
                || $row['EVENT_TYPE'] !== $p['event_type']) throw new \DomainException('UC090 recovery outbox absent.');
            $safe = ['case_id'=>$p['case_id'],'event_type'=>$p['event_type'],'event_key'=>$event,
                'status'=>$row['STATUS'],'sent_another_email'=>false,'financial_effect_authorized'=>false];
            if ($p['action'] === 'inspect') {
                $this->rollback();
                return $safe;
            }
            $this->storage->verifyPrivate($p['evidence_ref'], $p['evidence_hash'], $p['evidence_size']);
            $binding = [
                'version'=>'UC090_SMTP_RECOVERY_V1','case_id'=>$p['case_id'],'event_key'=>$event,
                'event_type'=>$p['event_type'],'request_id'=>$p['request_id'],
                'actor_id'=>$actor['actor_id'],'provider_ref_hash'=>hash('sha256',$p['provider_ref']),
                'evidence_ref'=>$p['evidence_ref'],'evidence_hash'=>$p['evidence_hash'],'evidence_size'=>$p['evidence_size'],
                'source_hash'=>$row['EVIDENCE_HASH'],'recipient_hash'=>$row['RECIPIENT_HASH'],
                'authorization_hash'=>$row['AUTHORIZATION_HASH'],'lease_hash'=>$row['DELIVERY_LEASE_HASH'],
            ];
            $fingerprint = hash('sha256', json_encode($binding, JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
            $ackHash = hash('sha256', implode('|', [$event,$row['RECIPIENT_HASH'],$row['AUTHORIZATION_HASH'],$p['provider_ref']]));
            $audit = self::one($this->db,
                'SELECT REQUEST_ID,ACTOR_ID,RESULT,CHANGESET_JSON FROM sif_audit_event '
                . 'WHERE ACTION=? AND RESOURCE_ID=? ORDER BY UUID_EVENT LIMIT 2 FOR UPDATE', [self::ACTION,$event]);
            if ($audit !== null) {
                $saved = json_decode((string)$audit['CHANGESET_JSON'], true, 16, JSON_THROW_ON_ERROR);
                if ($row['STATUS'] !== 'SENT' || $audit['RESULT'] !== 'SUCCEEDED'
                    || $audit['REQUEST_ID'] !== $p['request_id'] || $audit['ACTOR_ID'] !== $actor['actor_id']
                    || ($saved['reconciliation_fingerprint'] ?? null) !== $fingerprint
                    || $row['PROVIDER_ACK_HASH'] !== $ackHash) {
                    throw new \DomainException('UC090 recovery replay differs from the recorded evidence.');
                }
                $this->rollback();
                return $safe + ['reused'=>true,'reconciled_from_provider_evidence'=>true];
            }
            if ($row['STATUS'] !== 'SENDING' || (string)$row['ATTEMPTS'] !== '1'
                || (string)$row['STALE_FOR_REVIEW'] !== '1' || $row['PROVIDER_ACK_HASH'] !== null
                || !is_string($row['LEASE_TOKEN']) || preg_match('/^[a-f0-9]{32}$/D',$row['LEASE_TOKEN']) !== 1
                || !LateDiscountNotificationRecoveryInput::hash($row['DELIVERY_LEASE_HASH'])
                || !hash_equals($row['DELIVERY_LEASE_HASH'],hash('sha256',$row['LEASE_TOKEN']))
                || !LateDiscountNotificationRecoveryInput::hash($row['RECIPIENT_HASH'])
                || !LateDiscountNotificationRecoveryInput::hash($row['AUTHORIZATION_HASH'])) {
                throw new \DomainException('UC090 notification is not a stale ambiguous one-shot attempt.');
            }
            if ($p['action'] === 'preview') {
                $this->rollback();
                return $safe + ['preview_fingerprint'=>$fingerprint,'recovery_ready'=>true];
            }
            if (!hash_equals($fingerprint, $p['expected_fingerprint'])) {
                throw new \DomainException('UC090 notification recovery preview changed.');
            }
            $journal = new LateDiscountNotificationDeliveryJournal(
                static fn(): never => throw new \LogicException('Recovery cannot authorize another send.'),
                static fn(\PDO $db, array $source): array => $source + [
                    'provider_accepted'=>true,'provider_idempotency_key'=>$event,'provider_ack_hash'=>$ackHash,
                ]
            );
            $ack = $journal->acknowledge($this->db,$p['case_id'],$p['event_type'],$row['LEASE_TOKEN']);
            if (($ack['status'] ?? null) !== 'SENT' || ($ack['should_send'] ?? null) !== false) {
                throw new \DomainException('UC090 recovery did not confirm the original attempt.');
            }
            (new SifAuditEventRepository())->append($this->db, [
                'request_id'=>$p['request_id'],'correlation_id'=>$p['case_id'],
                'action'=>self::ACTION,'result'=>'SUCCEEDED','resource_type'=>'NOTIFICATION','resource_id'=>$event,
                'source_environment'=>'DEVELOPMENT','source_channel'=>'INTERNAL_API','actor_type'=>'INTERNAL_USER',
                'actor_id'=>$actor['actor_id'],'actor_role'=>array_values(array_intersect($actor['roles'],$this->roles))[0],
                'reason_code'=>'MANUAL_VERIFIED_PROVIDER_ACCEPTANCE','before_hash'=>$fingerprint,'after_hash'=>$ackHash,
                'changeset'=>$binding+['reconciliation_fingerprint'=>$fingerprint,'provider_ack_hash'=>$ackHash],
            ]);
            $commitAttempted = true;
            if ($this->db->commit() !== true || $this->db->inTransaction()) {
                throw new \RuntimeException('UC090 recovery COMMIT unknown; inspect the same event.');
            }
            $safe['status'] = 'SENT';
            return $safe + ['reused'=>false,'reconciled_from_provider_evidence'=>true];
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) {
                try { $this->rollback(); }
                catch (\Throwable) { throw new \RuntimeException('UC090 recovery rollback unknown; discard connection.',0,$error); }
            }
            if ($commitAttempted) throw new \RuntimeException('UC090 recovery commit ACK unknown; inspect original event before retry.',0,$error);
            throw $error;
        }
    }

    private function rollback(): void
    {
        if ($this->db->rollBack() !== true || $this->db->inTransaction()) throw new \RuntimeException('UC090 recovery rollback unacknowledged.');
    }

    private static function one(\PDO $db,string $sql,array $params): ?array
    {
        $q=$db->prepare($sql);
        if (!$q instanceof \PDOStatement || $q->execute($params)!==true) throw new \RuntimeException('UC090 recovery evidence query failed.');
        $rows=$q->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows)>1) throw new \DomainException('UC090 recovery evidence ambiguous.');
        return $rows[0]??null;
    }
}
