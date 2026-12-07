<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/**
 * Private UC090 SMTP dispatcher. One committed claim precedes ANY external send.
 * No automatic requeue or resend after an ambiguous SMTP/DB outcome.
 * The real transport is the existing SIF NotificationPhpMailerTransport.
 */
final class LateDiscountNotificationWorker
{
    private ?string $receipt = null;

    public function __construct(
        private \PDO $db,
        private DiscountEvidencePrivateStorage $storage,
        private ?NotificationMailTransportInterface $transport = null
    ) {}

    public function process(string $caseId, string $eventType, bool $sendReal = false): array
    {
        LateDiscountPayerContext::token($caseId, 100);
        if (!in_array($eventType, ['CHOICE_REQUESTED','CHOICE_RECORDED','SETTLEMENT_VERIFIED'], true)) {
            throw new \InvalidArgumentException('UC090 unknown notification event.');
        }
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || getenv('SIF_UC090_NOTIFICATION_WORKER_DEV_ENABLED') !== '1') {
            throw new \LogicException('UC090 notification delivery disabled.');
        }
        if ($sendReal && $this->transport === null) {
            throw new \LogicException('UC090 real SMTP transport not configured.');
        }
        if ($this->db->inTransaction()) {
            throw new \LogicException('UC090 notification worker owns SIF transactions.');
        }
        $this->receipt = null;
        // Locating the enrollment before BEGIN is only a mutex locator. It
        // is re-read and checked after the enrollment lock is acquired.
        $located = (new LateDiscountPayerContext())->locate($this->db, $caseId);
        // UC102 principal resolution requires NO active transaction. Only
        // discover the intended binding here; the live mandate, identity and
        // revocation are checked again under the enrollment/identity locks.
        $identity = $this->preflightIdentity($caseId);
        $token = bin2hex(random_bytes(16));
        $recipient = null;
        $claim = null;
        $journal = new LateDiscountNotificationDeliveryJournal(
            static function(\PDO $db, array $source) use (&$recipient, $caseId, $eventType): array {
                if (!is_array($recipient)
                    || $source['case_id'] !== $caseId
                    || $source['event_type'] !== $eventType
                    || $source['payer_party_key'] !== $recipient['payer_party_key']
                    || !is_string($source['source_fingerprint'] ?? null)
                    || preg_match('/^[a-f0-9]{64}$/D', $source['source_fingerprint']) !== 1) {
                    throw new \DomainException('UC090 delivery source/recipient changed.');
                }
                $evidence = [
                    'verified' => true,
                    'delivery_authorized' => true,
                    'case_id' => $caseId,
                    'event_type' => $eventType,
                    'event_key' => $source['event_key'],
                    'source_fingerprint' => $source['source_fingerprint'],
                    'payer_party_key' => $recipient['payer_party_key'],
                    'principal_type' => $recipient['principal_type'],
                    'channel' => 'SMTP',
                    'recipient_hash' => $recipient['recipient_hash'],
                    'authorization_hash' => hash('sha256', implode('|', [
                        $source['event_key'], $source['source_fingerprint'],
                        $recipient['mandate_hash'], $recipient['identity_hash'],
                        $recipient['recipient_hash'],
                    ])),
                ];
                return $evidence;
            },
            function(\PDO $db, array $source): array {
                if (!is_string($this->receipt) || $this->receipt === ''
                    || strlen($this->receipt) > 120) {
                    throw new \DomainException('UC090 no acknowledged SMTP transport receipt.');
                }
                return $source + [
                    'provider_accepted' => true,
                    'provider_idempotency_key' => $source['event_key'],
                    'provider_ack_hash' => hash('sha256',
                        implode('|', [$source['event_key'], $source['recipient_hash'],
                            $source['authorization_hash'], $this->receipt])),
                ];
            }
        );
        $this->begin();
        try {
            (new EnrollmentPaymentFlowLockRepository())->lockInscription($this->db, $located['id_insc']);
            $locked = (new LateDiscountPayerContext())->locked($this->db, $caseId);
            if ($locked !== $located) {
                throw new \DomainException('UC090 notification enrollment context changed.');
            }
            $recipient = $this->recipient($locked, $identity);
            $claim = $journal->claim($this->db, $caseId, $eventType, $token);
            if (($claim['should_send'] ?? null) !== true) {
                if ($sendReal) $this->commit();
                else $this->rollback();
                return [
                    'case_id'=>$caseId, 'event_type'=>$eventType,
                    'status'=>$claim['status'], 'reason'=>$claim['reason'],
                    'sent'=>false, 'dry_run'=>!$sendReal,
                ];
            }
            if (($claim['status'] ?? null) !== 'SENDING'
                || ($claim['recipient_hash'] ?? null) !== $recipient['recipient_hash']) {
                throw new \DomainException('UC090 SMTP claim/recipient mismatch.');
            }
            if (!$sendReal) {
                $this->rollback();
                return ['case_id'=>$caseId, 'event_type'=>$eventType,
                    'status'=>'READY_DRY_RUN', 'sent'=>false, 'dry_run'=>true];
            }
            // A successfully committed SENDING row is the only authorization
            // to send once. Lost commit ACK => NEVER call SMTP.
            $this->commit();
        } catch (\Throwable $e) {
            $this->abort($e);
        }

        $message = LateDiscountNotificationMessage::compose($eventType, $recipient['email']);
        try {
            $this->receipt = $this->transport->send($message, $claim['provider_idempotency_key']);
            if (!is_string($this->receipt) || $this->receipt === '' || strlen($this->receipt) > 120) {
                throw new \RuntimeException('UC090 SMTP receipt is not an acceptance ACK.');
            }
        } catch (\Throwable) {
            // SMTP might have accepted the message before a timeout. SENDING
            // remains durable and must be reconciled by an operator, not retried.
            return ['case_id'=>$caseId, 'event_type'=>$eventType,
                'status'=>'SENDING_REVIEW_REQUIRED', 'sent'=>null,
                'reason'=>'SMTP_OUTCOME_AMBIGUOUS_NO_AUTOMATIC_RETRY'];
        }

        try {
            $this->begin();
            (new EnrollmentPaymentFlowLockRepository())->lockInscription($this->db, $located['id_insc']);
            $now = (new LateDiscountPayerContext())->locked($this->db, $caseId);
            if ($now !== $located) {
                throw new \DomainException('UC090 notification context changed after SMTP acceptance.');
            }
            $ack = $journal->acknowledge($this->db, $caseId, $eventType, $token);
            if (($ack['status'] ?? null) !== 'SENT') {
                throw new \DomainException('UC090 SMTP ACK not persisted.');
            }
            $this->commit();
            return ['case_id'=>$caseId, 'event_type'=>$eventType,
                'status'=>'SENT', 'sent'=>true, 'dry_run'=>false];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                try {$this->rollback();} catch (\Throwable) {}
            }
            return ['case_id'=>$caseId, 'event_type'=>$eventType,
                'status'=>'SENDING_REVIEW_REQUIRED', 'sent'=>null,
                'reason'=>'SMTP_ACCEPTED_ACK_AMBIGUOUS_NO_AUTOMATIC_RETRY'];
        } finally {
            $this->receipt = null;
        }
    }

    /** Resolve one verified fiscal principal before opening any SIF transaction. */
    private function preflightIdentity(string $caseId): LateDiscountPayerIdentity
    {
        if ($this->db->inTransaction()) {
            throw new \LogicException('UC090 identity preflight must occur outside transaction.');
        }
        $rows = $this->rows(
            "SELECT IDENTITY_BINDING_ID FROM uc090_payer_mandate "
            . "WHERE CASE_ID=? AND STATUS='ACTIVE' AND REVOKED_AT IS NULL "
            . "AND EXPIRES_AT>UTC_TIMESTAMP(6) LIMIT 2", [$caseId]);
        if (count($rows)!==1 || !is_string($rows[0]['IDENTITY_BINDING_ID']??null)) {
            throw new \DomainException('UC090 customer notification identity not uniquely bound.');
        }
        return LateDiscountPayerIdentity::forAdministration(
            $this->db, $rows[0]['IDENTITY_BINDING_ID']);
    }

    /** Evidence must come from the live, lock-verified SIF mandate; no user POST. */
    private function recipient(array $context, LateDiscountPayerIdentity $identity): array
    {
        // Preserve UC090 payer authority lock order: FLOW -> CONTEXT ->
        // VERIFIED IDENTITY -> MANDATE -> OUTBOX. Never invert identity/mandate.
        $principal=$identity->lockCurrent($this->db);
        $identity->assertControlsPayerKey($context['payer_party_key']);
        $rows = $this->rows(
            "SELECT * FROM uc090_payer_mandate WHERE CASE_ID=? AND STATUS='ACTIVE' "
            . "AND REVOKED_AT IS NULL AND EXPIRES_AT>UTC_TIMESTAMP(6) "
            . 'ORDER BY MANDATE_ID LIMIT 2 FOR UPDATE', [$context['case_id']]);
        if (count($rows) !== 1) {
            throw new \DomainException('UC090 notification needs exactly one active payer mandate.');
        }
        $m = $rows[0];
        // Recheck the unlocked preflight identity with the live mandate
        // BEFORE the message can be claimed. A concurrent replacement or
        // revocation must fail closed, never inherit another payer's address.
        if (($m['IDENTITY_BINDING_ID']??null)!==$identity->bindingId()) {
            throw new \DomainException('UC090 SMTP payer identity changed after preflight.');
        }
        if (($m['IDENTITY_HASH'] ?? null) !== $identity->fingerprint()) {
            throw new \DomainException('UC090 SMTP mandate no longer belongs to verified principal.');
        }
        LateDiscountPayerAuthority::assertBinding($m, $context);
        $this->storage->verifyPrivate($m['EVIDENCE_REF'], $m['EVIDENCE_HASH'], (int)$m['EVIDENCE_SIZE']);
        $email=LateDiscountPayerAuthority::email($m['RECIPIENT_EMAIL']);
        return [
            'email'=>$email,
            'recipient_hash'=>hash('sha256',$email),
            'payer_party_key'=>$context['payer_party_key'],
            'mandate_hash'=>$m['SNAPSHOT_HASH'],
            'identity_hash'=>$m['IDENTITY_HASH'],
            'principal_type'=>($principal['subject_type'] ?? null)==='ENTITY_REPRESENTATIVE'
                ? 'VERIFIED_REPRESENTATIVE' : 'PAYER',
        ];
    }

    private function begin(): void
    {
        if ($this->db->inTransaction() || $this->db->beginTransaction() !== true || !$this->db->inTransaction()) {
            throw new \RuntimeException('UC090 notification transaction BEGIN not confirmed.');
        }
    }
    private function commit(): void
    {
        if ($this->db->commit() !== true || $this->db->inTransaction()) {
            throw new \RuntimeException('UC090 notification COMMIT ACK unknown.');
        }
    }
    private function rollback(): void
    {
        if ($this->db->rollBack() !== true || $this->db->inTransaction()) {
            throw new \RuntimeException('UC090 notification rollback ACK unknown.');
        }
    }
    private function abort(\Throwable $e): never
    {
        if ($this->db->inTransaction()) {
            try {$this->rollback();}
            catch (\Throwable $error) {throw new \RuntimeException('UC090 notification rollback unknown.',0,$error);}
        }
        throw $e;
    }
    private function rows(string $sql,array $params): array
    {
        $q=$this->db->prepare($sql);
        if (!$q instanceof \PDOStatement || !$q->execute($params)) {
            throw new \RuntimeException('UC090 SMTP authorized source query failed.');
        }
        $rows=$q->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows)>2) {
            throw new \DomainException('UC090 SMTP authorized source ambiguous.');
        }
        return $rows;
    }
}
