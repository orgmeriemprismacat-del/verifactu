<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-090 draft SIF-only durable payer-choice journal; NEVER moves funds.
 * The two callbacks MUST be wired to server-owned readers: a locked,
 * reconciled source (payments/allocations/invoices/adjustments/payer) and
 * an authorization verifier for the actual payer or their representative.
 * Opening is wired only through LateDiscountPostFiscalChoiceApplication.
 * choose() still requires a separate authenticated payer-consent source;
 * never expose that method with browser-supplied reconciliation/identity.
 */
final class LateDiscountChoiceJournal
{
    /**
     * @param \Closure(\PDO,string,string,string):array $readLockedReconciledCase
     *   Expected trusted fields: case_id, source_ref, payer_party_key,
     *   reconciliation_complete=true, source_fingerprint (SHA-256 hex),
     *   available_surplus_cents (positive int).
     * @param \Closure(\PDO,string,string,string):array $authorizePayer Trusted server-owned evidence verifier
     */
    public function __construct(
        private \Closure $readLockedReconciledCase,
        private \Closure $authorizePayer,
        private LateDiscountCustomerChoicePolicy $policy,
        private LateDiscountPayerConsentProofPolicy $consent
    ) {}

    /**
     * Caller owns transaction and its locks; this does not create a financial entitlement.
     * @return array{case_id:string,status:string,available_surplus_cents:int,reused:bool}
     */
    public function openCase(\PDO $db, string $caseId, string $sourceRef, string $payerKey): array
    {
        $this->transaction($db);
        self::token($caseId, 100, 'case');
        self::token($sourceRef, 120, 'source');
        self::token($payerKey, 100, 'payer');
        $verified = $this->attest($db, $caseId, $sourceRef, $payerKey);
        if ($verified['amount'] === 0) {
            throw new \DomainException('UC090 case has no available payer surplus.');
        }
        $existing = $this->fetch($db, $caseId);
        if ($existing !== null) {
            $this->assertSameSource($existing, $sourceRef, $payerKey, $verified);
            return [
                'case_id'=>$caseId,
                'status'=>(string)$existing['STATUS'],
                'available_surplus_cents'=>$verified['amount'],
                'reused'=>true,
            ];
        }
        $stmt = $db->prepare('INSERT INTO uc090_late_discount_choice '
            . '(CASE_ID,SOURCE_REF,PAYER_PARTY_KEY,SOURCE_FINGERPRINT,AVAILABLE_SURPLUS_CENTS,STATUS) '
            . "VALUES (?,?,?,?,?,'AWAITING_CHOICE')");
        if ($stmt === false || !$stmt->execute([$caseId,$sourceRef,$payerKey,$verified['fingerprint'],$verified['amount']])) {
            throw new \RuntimeException('UC090 journal insert failed.');
        }
        return ['case_id'=>$caseId,'status'=>'AWAITING_CHOICE',
            'available_surplus_cents'=>$verified['amount'],'reused'=>false];
    }

    /**
     * Registers one authenticated choice, not a refund or an activated credit.
     * Caller owns transaction to bind this commit to its audit event/outbox.
     * @return array{case_id:string,status:string,choice:string,reused:bool,financial_effect_authorized:bool}
     */
    public function choose(
        \PDO $db, string $caseId, string $requestId, string $actorId, string $payerKey, string $choice
    ): array {
        $this->transaction($db);
        self::token($caseId, 100, 'case');
        self::token($requestId, 120, 'request');
        self::token($actorId, 100, 'actor');
        self::token($payerKey, 100, 'payer');
        $existing = $this->fetch($db, $caseId);
        if ($existing === null || !hash_equals((string)$existing['PAYER_PARTY_KEY'], $payerKey)) {
            throw new \DomainException('UC090 case missing or payer mismatch.');
        }
        $sourceRef = (string)$existing['SOURCE_REF'];
        $verified = $this->attest($db, $caseId, $sourceRef, $payerKey);
        $this->assertSameSource($existing,$sourceRef,$payerKey,$verified);
        $proof = ($this->authorizePayer)($db,$caseId,$actorId,$payerKey);
        if (!is_array($proof)) {
            throw new \DomainException('UC090 payer decision requires verified private consent evidence.');
        }
        $consent = $this->consent->assertBound($proof, [
            'case_id'=>$caseId,
            'request_id'=>$requestId,
            'actor_id'=>$actorId,
            'payer_party_key'=>$payerKey,
            'choice'=>$choice,
            'source_fingerprint'=>$verified['fingerprint'],
            'available_surplus_cents'=>$verified['amount'],
        ]);
        $plan = $this->policy->plan($verified['amount'],$choice,true);
        if ($plan['status'] !== 'CHOICE_RECORDED_PENDING_SETTLEMENT') {
            throw new \DomainException('UC090 choice cannot be committed in this state.');
        }
        $payload = json_encode([
            'case'=>$caseId,'source'=>$sourceRef,'payer'=>$payerKey,
            'source_hash'=>$verified['fingerprint'],'amount_cents'=>$verified['amount'],
            'request'=>$requestId,'actor'=>$actorId,'choice'=>$choice,
            'consent_ref'=>$consent['evidence_ref'],
            'consent_hash'=>$consent['evidence_hash'],
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $fingerprint = hash('sha256',$payload);
        if ((string)$existing['STATUS'] === 'CHOICE_RECORDED_PENDING_SETTLEMENT') {
            if (!hash_equals((string)($existing['CHOICE_PAYLOAD_HASH'] ?? ''),$fingerprint)
                || (string)($existing['CHOICE_REQUEST_ID'] ?? '') !== $requestId
                || (string)($existing['CHOICE_OPTION'] ?? '') !== $choice
                || (string)($existing['CHOICE_EVIDENCE_REF'] ?? '') !== $consent['evidence_ref']
                || !hash_equals((string)($existing['CHOICE_EVIDENCE_HASH'] ?? ''),$consent['evidence_hash'])) {
                throw new \DomainException('UC090 choice replay is materially different.');
            }
            return ['case_id'=>$caseId,'status'=>'CHOICE_RECORDED_PENDING_SETTLEMENT',
                'choice'=>$choice,'reused'=>true,'financial_effect_authorized'=>false];
        }
        if ((string)$existing['STATUS'] !== 'AWAITING_CHOICE' || $existing['CHOICE_OPTION'] !== null) {
            throw new \DomainException('UC090 choice not in an actionable state.');
        }
        $stmt=$db->prepare('UPDATE uc090_late_discount_choice SET '
            . "STATUS='CHOICE_RECORDED_PENDING_SETTLEMENT',CHOICE_OPTION=?,CHOICE_REQUEST_ID=?,"
            . 'CHOICE_ACTOR_ID=?,CHOICE_PAYLOAD_HASH=?,CHOICE_EVIDENCE_REF=?,CHOICE_EVIDENCE_HASH=?,CHOICE_AT=UTC_TIMESTAMP() '
            . "WHERE CASE_ID=? AND STATUS='AWAITING_CHOICE' AND CHOICE_OPTION IS NULL AND SOURCE_FINGERPRINT=?");
        if ($stmt === false || !$stmt->execute([$choice,$requestId,$actorId,$fingerprint,$consent['evidence_ref'],$consent['evidence_hash'],$caseId,$verified['fingerprint']])) {
            throw new \RuntimeException('UC090 journal update failed.');
        }
        if ($stmt->rowCount() !== 1) {
            throw new \DomainException('UC090 concurrent choice update requires reconciliation.');
        }
        return ['case_id'=>$caseId,'status'=>'CHOICE_RECORDED_PENDING_SETTLEMENT',
            'choice'=>$choice,'reused'=>false,'financial_effect_authorized'=>false];
    }

    /** @return array{amount:int,fingerprint:string} */
    private function attest(\PDO $db, string $case, string $source, string $payer): array
    {
        $snapshot=($this->readLockedReconciledCase)($db,$case,$source,$payer);
        if (!is_array($snapshot) || ($snapshot['reconciliation_complete'] ?? null) !== true
            || ($snapshot['case_id'] ?? null) !== $case
            || ($snapshot['source_ref'] ?? null) !== $source
            || ($snapshot['payer_party_key'] ?? null) !== $payer
            || !is_int($snapshot['available_surplus_cents'] ?? null)
            || $snapshot['available_surplus_cents'] < 0
            || !is_string($snapshot['source_fingerprint'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D',$snapshot['source_fingerprint'])!==1) {
            throw new \DomainException('UC090 authoritative reconciliation is missing or invalid.');
        }
        return ['amount'=>$snapshot['available_surplus_cents'],
            'fingerprint'=>$snapshot['source_fingerprint']];
    }

    private function assertSameSource(array $row, string $source, string $payer, array $verified): void
    {
        if ((string)$row['SOURCE_REF'] !== $source || (string)$row['PAYER_PARTY_KEY'] !== $payer
            || !hash_equals((string)$row['SOURCE_FINGERPRINT'],$verified['fingerprint'])
            || (string)$row['AVAILABLE_SURPLUS_CENTS'] !== (string)$verified['amount']) {
            throw new \DomainException('UC090 case snapshot changed; manual reconciliation required.');
        }
    }

    private function fetch(\PDO $db, string $caseId): ?array
    {
        $stmt=$db->prepare('SELECT * FROM uc090_late_discount_choice WHERE CASE_ID=? FOR UPDATE');
        if ($stmt === false || !$stmt->execute([$caseId])) {
            throw new \RuntimeException('UC090 journal read failed.');
        }
        $result=$stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($result) ? $result : null;
    }

    private function transaction(\PDO $db): void
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 choice journal requires a caller-owned transaction.');
        }
    }

    private static function token(string $value, int $max, string $name): void
    {
        if (strlen($value) < 8 || strlen($value) > $max
            || preg_match('/^[A-Za-z0-9._:-]+$/D',$value)!==1) {
            throw new \InvalidArgumentException('UC090 invalid ' . $name . ' token.');
        }
    }
}
