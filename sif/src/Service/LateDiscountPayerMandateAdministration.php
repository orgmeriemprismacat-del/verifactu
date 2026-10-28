<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/** Payer-authority review binds ONE verified identity to ONE verified direct fund owner. */
final class LateDiscountPayerMandateAdministration
{
    public function __construct(
        private \PDO $db,
        private DiscountEvidencePrivateStorage $storage,
        private array $adminRoles,
        private array $caseRoles,
        private string $privateStagingRoot,
        private int $maximumTtlSeconds = 604800
    ) {
        if ($adminRoles === [] || $caseRoles === []
            || in_array('EXTERNAL_CAMPUS', $adminRoles, true)
            || $maximumTtlSeconds < 60 || $maximumTtlSeconds > 2592000) {
            throw new \LogicException('UC090 payer administration policy not configured.');
        }
        $root = realpath($privateStagingRoot);
        if ($root === false || is_link($privateStagingRoot) || !is_dir($root)
            || !is_writable($root) || (fileperms($root) & 0077) !== 0) {
            throw new \LogicException('UC090 private staging unavailable.');
        }
        $this->privateStagingRoot = $root;
    }

    /** Reviewed private PDF/image must be stored durably before activation. */
    public function authorize(
        array $actor, array $input, LateDiscountPostFiscalReconciliation $reconciliation
    ): array {
        $this->operator($actor);
        $id = LateDiscountPayerContext::uuid($input['mandate_id'] ?? null);
        $case = $input['case_id'] ?? null;
        if (!is_string($case)) throw new \InvalidArgumentException('UC090 mandate case missing.');
        LateDiscountPayerContext::token($case, 100);
        $binding = $input['identity_binding_id'] ?? null;
        $statement = $input['review_statement'] ?? null;
        $ttl = $input['ttl_seconds'] ?? null;
        $email = $input['verified_contact_email'] ?? null;
        $encoded = $input['evidence_base64'] ?? null;
        if (!is_string($binding) || !is_string($email)
            || !is_string($statement) || strlen(trim($statement)) < 30
            || strlen($statement) > 2000
            || !is_int($ttl) || $ttl < 60 || $ttl > $this->maximumTtlSeconds
            || !is_string($encoded) || strlen($encoded) > 2796204) {
            throw new \InvalidArgumentException('UC090 mandate review, TTL or evidence malformed.');
        }
        $email = LateDiscountPayerAuthority::email($email);
        $bytes = base64_decode($encoded, true);
        if (!is_string($bytes) || strlen($bytes) < 1 || strlen($bytes) > 2097152) {
            throw new \InvalidArgumentException('UC090 private proof file is invalid.');
        }
        $identity = LateDiscountPayerIdentity::forAdministration($this->db, $binding);
        $context = (new LateDiscountPayerContext())->locate($this->db, $case);
        // An existing fiscal-document identity is not bank-payer ownership.
        $identity->assertControlsPayerKey($context['payer_party_key']);
        $hash = hash('sha256', $bytes);
        $ref = 'discount-evidence/' . $id . '.bin';
        $proposal = [
            'MANDATE_ID'=>$id,'CASE_ID'=>$case,'IDENTITY_BINDING_ID'=>$binding,
            'IDENTITY_HASH'=>$identity->fingerprint(),
            'PAYER_PARTY_KEY'=>$context['payer_party_key'],
            'SOURCE_FINGERPRINT'=>$context['source_fingerprint'],
            'AVAILABLE_SURPLUS_CENTS'=>$context['amount_cents'],
            'RECIPIENT_EMAIL'=>$email,
            'RECIPIENT_HASH'=>hash('sha256', $email),
            'EVIDENCE_REF'=>$ref,'EVIDENCE_HASH'=>$hash,
            'EVIDENCE_SIZE'=>strlen($bytes),
            'REVIEWED_BY'=>$actor['actor_id'],
            'REVIEW_STATEMENT'=>trim($statement),'TTL_SECONDS'=>$ttl,
        ];
        $row = $this->transaction(function() use (
            $actor, $context, $identity, $proposal, $reconciliation, $case
        ): array {
            $locked = $this->adminCase($actor, $context);
            $identity->lockCurrent($this->db);
            $this->reconcile($reconciliation, $locked);
            $old = LateDiscountPayerContext::one($this->db,
                'SELECT * FROM uc090_payer_mandate WHERE MANDATE_ID=? LIMIT 2 FOR UPDATE',
                [$proposal['MANDATE_ID']]);
            if ($old !== null) {
                LateDiscountPayerAuthority::assertBinding($old, $locked);
                foreach ($proposal as $key=>$value) {
                    if ((string)($old[$key] ?? '') !== (string)$value) {
                        throw new \DomainException('UC090 mandate ID reused with different review.');
                    }
                }
                if (!in_array($old['STATUS'] ?? null, ['PREPARED','ACTIVE'], true)
                    || $old['REVOKED_AT'] !== null) {
                    throw new \DomainException('UC090 revoked mandate cannot be reactivated.');
                }
                return $old;
            }
            $clock = LateDiscountPayerContext::one($this->db,
                'SELECT UTC_TIMESTAMP(6) AS NOW_UTC', []);
            $now = \DateTimeImmutable::createFromFormat(
                '!Y-m-d H:i:s.u', (string)($clock['NOW_UTC'] ?? ''),
                new \DateTimeZone('UTC')
            );
            if (!$now) throw new \RuntimeException('UC090 database clock unavailable.');
            $row = $proposal + [
                'AUTHORIZED_AT'=>$now->format('Y-m-d H:i:s.u'),
                'EXPIRES_AT'=>$now->modify('+' . $proposal['TTL_SECONDS'] . ' seconds')
                    ->format('Y-m-d H:i:s.u'),
            ];
            $row['SNAPSHOT_HASH'] = LateDiscountPayerAuthority::snapshotHash($row);
            $fields = array_keys($row);
            LateDiscountPayerContext::write($this->db,
                'INSERT INTO uc090_payer_mandate ('.implode(',', $fields).',STATUS) VALUES ('
                . implode(',',array_fill(0,count($fields),'?')) . ",'PREPARED')",
                array_values($row));
            return $row + ['STATUS'=>'PREPARED','REVOKED_AT'=>null];
        });

        // PREPARED is durable before the private file. Failure cannot activate.
        $temp = tempnam($this->privateStagingRoot,'.uc090-mandate-');
        if ($temp === false) throw new \RuntimeException('UC090 private staging allocation failed.');
        try {
            if (!chmod($temp,0600)
                || file_put_contents($temp,$bytes,LOCK_EX) !== strlen($bytes)) {
                throw new \RuntimeException('UC090 private staging write failed.');
            }
            $this->storage->putVerified($temp,$ref,$hash,strlen($bytes));
        } finally {
            @unlink($temp);
        }

        return $this->transaction(function() use (
            $actor,$context,$identity,$row,$reconciliation
        ): array {
            $locked = $this->adminCase($actor,$context);
            $identity->lockCurrent($this->db);
            $this->reconcile($reconciliation,$locked);
            $stored = LateDiscountPayerContext::one($this->db,
                'SELECT * FROM uc090_payer_mandate WHERE MANDATE_ID=? '
                . 'AND EXPIRES_AT>UTC_TIMESTAMP(6) LIMIT 2 FOR UPDATE',
                [$row['MANDATE_ID']]);
            if ($stored === null || ($stored['SNAPSHOT_HASH'] ?? null) !== $row['SNAPSHOT_HASH']
                || $stored['REVOKED_AT'] !== null
                || !in_array($stored['STATUS'] ?? null,['PREPARED','ACTIVE'],true)) {
                throw new \DomainException('UC090 prepared mandate expired or changed before activation.');
            }
            LateDiscountPayerAuthority::assertBinding($stored,$locked);
            $this->storage->verifyPrivate(
                $stored['EVIDENCE_REF'],$stored['EVIDENCE_HASH'],(int)$stored['EVIDENCE_SIZE']
            );
            $other = LateDiscountPayerContext::one($this->db,
                "SELECT MANDATE_ID FROM uc090_payer_mandate "
                . "WHERE CASE_ID=? AND STATUS='ACTIVE' "
                . "AND REVOKED_AT IS NULL AND EXPIRES_AT>UTC_TIMESTAMP(6) "
                . 'LIMIT 2 FOR UPDATE',[$locked['case_id']]);
            if ($other !== null && ($other['MANDATE_ID'] ?? null) !== $stored['MANDATE_ID']) {
                throw new \DomainException('UC090 case already has another active payer mandate.');
            }
            $reused = $stored['STATUS'] === 'ACTIVE';
            if (!$reused) {
                LateDiscountPayerContext::write($this->db,
                    "UPDATE uc090_payer_mandate SET STATUS='ACTIVE' "
                    . "WHERE MANDATE_ID=? AND STATUS='PREPARED' AND REVOKED_AT IS NULL",
                    [$stored['MANDATE_ID']]);
            }
            return [
                'case_id'=>$locked['case_id'],'mandate_id'=>$stored['MANDATE_ID'],
                'status'=>'PAYER_MANDATE_ACTIVE',
                'identity_binding_id'=>$identity->bindingId(),
                'expires_at'=>$stored['EXPIRES_AT'],'reused'=>$reused,
                'customer_consent_verified'=>false,'financial_effect_authorized'=>false,
            ];
        });
    }

    public function revoke(array $actor,string $case,string $mandate):array
    {
        $this->operator($actor);
        LateDiscountPayerContext::uuid($mandate);
        $context = (new LateDiscountPayerContext())->locate($this->db,$case);
        return $this->transaction(function() use ($actor,$context,$mandate):array {
            $this->adminCase($actor,$context);
            $row = LateDiscountPayerContext::one($this->db,
                'SELECT * FROM uc090_payer_mandate WHERE MANDATE_ID=? LIMIT 2 FOR UPDATE',
                [$mandate]);
            if ($row === null) throw new \DomainException('UC090 payer mandate unavailable.');
            LateDiscountPayerAuthority::assertBinding($row,$context);
            $reused = ($row['STATUS'] ?? null) === 'REVOKED';
            if (!$reused) {
                LateDiscountPayerContext::write($this->db,
                    "UPDATE uc090_payer_mandate SET STATUS='REVOKED', "
                    . "REVOKED_AT=UTC_TIMESTAMP(6),REVOKED_BY=? "
                    . "WHERE MANDATE_ID=? AND STATUS IN ('PREPARED','ACTIVE') "
                    . "AND REVOKED_AT IS NULL",
                    [$actor['actor_id'],$mandate]);
            }
            return [
                'case_id'=>$context['case_id'],'mandate_id'=>$mandate,
                'status'=>'PAYER_MANDATE_REVOKED','reused'=>$reused,
                'financial_effect_authorized'=>false,
            ];
        });
    }

    public function status(array $actor,string $case,string $mandate):array
    {
        $this->operator($actor);
        LateDiscountPayerContext::uuid($mandate);
        $context = (new LateDiscountPayerContext())->locate($this->db,$case);
        return $this->transaction(function() use ($actor,$context,$mandate):array {
            $this->adminCase($actor,$context);
            $row = LateDiscountPayerContext::one($this->db,
                'SELECT * FROM uc090_payer_mandate WHERE MANDATE_ID=? LIMIT 2 FOR UPDATE',
                [$mandate]);
            if ($row === null) {
                return [
                    'case_id'=>$context['case_id'],'mandate_id'=>$mandate,
                    'status'=>'NOT_RECORDED','financial_effect_authorized'=>false,
                ];
            }
            LateDiscountPayerAuthority::assertBinding($row,$context);
            return [
                'case_id'=>$context['case_id'],'mandate_id'=>$mandate,
                'status'=>$row['STATUS'],
                'identity_binding_id'=>$row['IDENTITY_BINDING_ID'],
                'expires_at'=>$row['EXPIRES_AT'],
                'revoked'=>$row['REVOKED_AT'] !== null,
                'financial_effect_authorized'=>false,
            ];
        });
    }

    private function adminCase(array $actor,array $located):array
    {
        (new EnrollmentPaymentFlowLockRepository())->lockInscription(
            $this->db,$located['id_insc']
        );
        $context=(new LateDiscountPayerContext())->locked($this->db,$located['case_id']);
        if ($context !== $located) throw new \DomainException('UC090 mandate changed during locking.');
        $raw = LateDiscountPayerContext::one($this->db,
            'SELECT UUID_PAYMENT FROM uc090_postpayment_request WHERE REQUEST_ID=? '
            . 'LIMIT 2 FOR UPDATE', [$context['intake_request_id']]);
        if ($raw === null) throw new \DomainException('UC090 intake unavailable.');
        $intake = (new LateDiscountPostpaymentRequestEvidenceReader())->inspect(
            $this->db,$context['intake_request_id'],$context['id_insc'],$raw['UUID_PAYMENT']
        );
        if ((new LateDiscountPostpaymentCaseAccess(
            $this->caseRoles,'UC090_AUTHORIZE_PAYER'
        ))->allowed($this->db,$actor['actor_id'],$actor['roles'],$intake) !== true) {
            throw new \DomainException('UC090 payer mandate administration denied.');
        }
        return $context;
    }

    private function reconcile(LateDiscountPostFiscalReconciliation $reader,array $context):void
    {
        $verified = $reader->inspect($context['case_id'],$context['invoice_uuid']);
        if (($verified['status'] ?? null) !== 'POST_FISCAL_RECONCILED'
            || ($verified['reconciliation_complete'] ?? null) !== true
            || ($verified['source_fingerprint'] ?? null) !== $context['source_fingerprint']
            || ($verified['payer_party_key'] ?? null) !== $context['payer_party_key']
            || ($verified['available_surplus_cents'] ?? null) !== $context['amount_cents']
            || ($verified['payer_ownership_verified'] ?? null) !== true) {
            throw new \DomainException('UC090 mandate requires a current verified payer/surplus.');
        }
    }

    private function operator(array $actor):void
    {
        if (!is_string($actor['actor_id'] ?? null)
            || preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D',$actor['actor_id']) !== 1
            || !is_array($actor['roles'] ?? null)
            || array_intersect($this->adminRoles,$actor['roles']) === []
            || in_array('EXTERNAL_CAMPUS',$actor['roles'],true)) {
            throw new \DomainException('UC090 payer administrator is not authorized.');
        }
    }

    private function transaction(callable $job):array
    {
        if ($this->db->inTransaction()) {
            throw new \LogicException('UC090 payer administration owns its transaction.');
        }
        try {
            if (!$this->db->beginTransaction() || !$this->db->inTransaction()) {
                throw new \RuntimeException('UC090 mandate BEGIN not confirmed.');
            }
            $result=$job();
            if (!$this->db->commit() || $this->db->inTransaction()) {
                throw new \RuntimeException('UC090 mandate commit ACK unknown; retry same mandate.');
            }
            return $result;
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()
                && (!$this->db->rollBack() || $this->db->inTransaction())) {
                throw new \RuntimeException('UC090 mandate rollback ACK unknown.',0,$error);
            }
            throw $error;
        }
    }
}
