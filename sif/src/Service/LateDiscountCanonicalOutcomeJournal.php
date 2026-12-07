<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-090 durable terminal ACK for canonical money effects that ALREADY exist.
 * An unknown bank outcome must never be transformed into a confirmed refund.
 * This is NOT a monetary executor and does not notify or create a credit.
 *
 * Every callback is a trusted, locked SIF server reader, never the HTTP body.
 * Caller owns the transaction and must roll back on any error.
 */
final class LateDiscountCanonicalOutcomeJournal
{
    /**
     * @param \Closure(\PDO,array):array $readLockedFiscal Verified correction for every affected invoice
     * @param \Closure(\PDO,array):array $readLockedPayer Verified payer, consent and selected money lots
     * @param \Closure(\PDO,array):array $readLockedCanonicalEffects Recorded credit or externally confirmed refund
     */
    public function __construct(
        private \Closure $readLockedFiscal,
        private \Closure $readLockedPayer,
        private \Closure $readLockedCanonicalEffects,
        private LateDiscountCanonicalOutcomePolicy $policy
    ) {}

    /** Persist one verified terminal outcome or replay the same immutable ACK. */
    public function record(\PDO $db, string $caseId, string $settlementRequestId): array
    {
        $this->transaction($db);
        self::token($caseId,100);
        self::token($settlementRequestId,120);
        $choice=$this->choice($db,$caseId);
        $fiscal=($this->readLockedFiscal)($db,$choice);
        $payer=($this->readLockedPayer)($db,$choice);
        $effects=($this->readLockedCanonicalEffects)($db,$choice);
        if (!is_array($fiscal) || !is_array($payer) || !is_array($effects)) {
            throw new \DomainException('UC090 canonical terminal evidence is unavailable.');
        }
        $confirmed=$this->policy->confirm($choice,$fiscal,$payer,$effects);
        $certificateJson=json_encode($confirmed['certificate'],
            JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        if (strlen($certificateJson)>262144) {
            throw new \DomainException('UC090 canonical terminal certificate is too large.');
        }
        $existing=$this->stored($db,$caseId);
        if ($existing!==null) {
            $decoded=$this->assertStored($choice,$existing);
            if (($existing['SETTLEMENT_REQUEST_ID']??null)!==$settlementRequestId
                || !hash_equals((string)$existing['CERTIFICATE_HASH'],$confirmed['certificate_hash'])
                || !hash_equals((string)$existing['CERTIFICATE_JSON'],$certificateJson)) {
                throw new \DomainException('UC090 terminal ACK replay differs or effects changed.');
            }
            return $this->result($decoded,true);
        }
        $stmt=$db->prepare('INSERT INTO uc090_canonical_outcome '
            . '(CASE_ID,SETTLEMENT_REQUEST_ID,CHOICE_REQUEST_ID,CHOICE_PAYLOAD_HASH,'
            . 'SOURCE_FINGERPRINT,PAYER_PARTY_KEY,CHOICE_OPTION,AMOUNT_CENTS,'
            . 'CERTIFICATE_HASH,CERTIFICATE_JSON,STATUS) '
            . "VALUES (?,?,?,?,?,?,?,?,?,?,'CANONICAL_EFFECTS_RECORDED')");
        if (!$stmt instanceof \PDOStatement || !$stmt->execute([
            $caseId,$settlementRequestId,$choice['choice_request_id'],
            $choice['choice_payload_hash'],$choice['source_fingerprint'],
            $choice['payer_party_key'],$choice['choice'],$choice['amount_cents'],
            $confirmed['certificate_hash'],$certificateJson,
        ]) || $stmt->rowCount()!==1) {
            throw new \RuntimeException('UC090 canonical terminal ACK was not persisted.');
        }
        return $this->result($confirmed['certificate'],false);
    }

    /**
     * Inspect existing terminal evidence for recovery, not current entitlement.
     * Does not reexecute transfers or silently refresh the frozen certificate.
     */
    public function inspect(\PDO $db, string $caseId): array
    {
        $this->transaction($db);
        self::token($caseId,100);
        $choice=$this->choice($db,$caseId);
        $existing=$this->stored($db,$caseId);
        if ($existing===null) {
            return [
                'case_id'=>$caseId,
                'status'=>'CHOICE_RECORDED_PENDING_CANONICAL_OUTCOME',
                'financial_effect_authorized'=>false,
            ];
        }
        return $this->result($this->assertStored($choice,$existing),true);
    }

    /** @return array<string,mixed> */
    private function choice(\PDO $db,string $caseId): array
    {
        $stmt=$db->prepare('SELECT CASE_ID,SOURCE_REF,PAYER_PARTY_KEY,SOURCE_FINGERPRINT,'
            . 'AVAILABLE_SURPLUS_CENTS,STATUS,CHOICE_OPTION,CHOICE_REQUEST_ID,'
            . 'CHOICE_PAYLOAD_HASH,CHOICE_EVIDENCE_REF,CHOICE_EVIDENCE_HASH '
            . 'FROM uc090_late_discount_choice WHERE CASE_ID=? LIMIT 2 FOR UPDATE');
        if (!$stmt instanceof \PDOStatement || !$stmt->execute([$caseId])) {
            throw new \RuntimeException('UC090 choice source read failed.');
        }
        $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows)!==1) {
            throw new \DomainException('UC090 customer choice missing or ambiguous.');
        }
        $row=$rows[0];
        $amount=self::cents($row['AVAILABLE_SURPLUS_CENTS']??null);
        if (($row['CASE_ID']??null)!==$caseId
            || ($row['STATUS']??null)!=='CHOICE_RECORDED_PENDING_SETTLEMENT'
            || !in_array($row['CHOICE_OPTION']??null,['REFUND','CREDIT_BALANCE'],true)
            || !self::sha($row['SOURCE_FINGERPRINT']??null)
            || !self::sha($row['CHOICE_PAYLOAD_HASH']??null)
            || !self::sha($row['CHOICE_EVIDENCE_HASH']??null)
            || !is_string($row['CHOICE_EVIDENCE_REF']??null)
            || strlen($row['CHOICE_EVIDENCE_REF'])<8
            || !is_string($row['PAYER_PARTY_KEY']??null)
            || !is_string($row['CHOICE_REQUEST_ID']??null)
            || strlen($row['CHOICE_REQUEST_ID'])<8) {
            throw new \DomainException('UC090 customer choice is not terminal-ready.');
        }
        return [
            'status'=>'CHOICE_RECORDED_PENDING_SETTLEMENT',
            'case_id'=>$caseId,
            'choice_request_id'=>$row['CHOICE_REQUEST_ID'],
            'source_ref'=>$row['SOURCE_REF'],
            'choice'=>$row['CHOICE_OPTION'],
            'payer_party_key'=>$row['PAYER_PARTY_KEY'],
            'choice_payload_hash'=>$row['CHOICE_PAYLOAD_HASH'],
            'source_fingerprint'=>$row['SOURCE_FINGERPRINT'],
            'consent_evidence_hash'=>$row['CHOICE_EVIDENCE_HASH'],
            'consent_evidence_ref'=>$row['CHOICE_EVIDENCE_REF'],
            'amount_cents'=>$amount,
        ];
    }

    /** @return array<string,mixed>|null */
    private function stored(\PDO $db,string $caseId): ?array
    {
        $stmt=$db->prepare('SELECT * FROM uc090_canonical_outcome WHERE CASE_ID=? LIMIT 2 FOR UPDATE');
        if (!$stmt instanceof \PDOStatement || !$stmt->execute([$caseId])) {
            throw new \RuntimeException('UC090 terminal journal read failed.');
        }
        $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows)||count($rows)>1) {
            throw new \DomainException('UC090 terminal journal is ambiguous.');
        }
        return $rows[0]??null;
    }

    /** Verify the byte-identical certificate and its immutable choice binding. */
    private function assertStored(array $choice,array $row): array
    {
        if (($row['CASE_ID']??null)!==$choice['case_id']
            || ($row['STATUS']??null)!=='CANONICAL_EFFECTS_RECORDED'
            || ($row['CHOICE_REQUEST_ID']??null)!==$choice['choice_request_id']
            || ($row['CHOICE_PAYLOAD_HASH']??null)!==$choice['choice_payload_hash']
            || ($row['SOURCE_FINGERPRINT']??null)!==$choice['source_fingerprint']
            || ($row['PAYER_PARTY_KEY']??null)!==$choice['payer_party_key']
            || ($row['CHOICE_OPTION']??null)!==$choice['choice']
            || self::cents($row['AMOUNT_CENTS']??null)!==$choice['amount_cents']
            || !self::sha($row['CERTIFICATE_HASH']??null)
            || !is_string($row['CERTIFICATE_JSON']??null)
            || strlen($row['CERTIFICATE_JSON'])>262144
            || !hash_equals($row['CERTIFICATE_HASH'],hash('sha256',$row['CERTIFICATE_JSON']))) {
            throw new \DomainException('UC090 terminal journal certificate or payer binding changed.');
        }
        try {$certificate=json_decode($row['CERTIFICATE_JSON'],true,24,JSON_THROW_ON_ERROR);}
        catch (\JsonException $e) {throw new \DomainException('UC090 terminal certificate invalid JSON.',0,$e);}
        if (!is_array($certificate)
            || ($certificate['case_id']??null)!==$choice['case_id']
            || ($certificate['choice']??null)!==$choice['choice']
            || ($certificate['payer_party_key']??null)!==$choice['payer_party_key']
            || ($certificate['amount_cents']??null)!==$choice['amount_cents']
            || ($certificate['choice_payload_hash']??null)!==$choice['choice_payload_hash']
            || ($certificate['source_fingerprint']??null)!==$choice['source_fingerprint']
            || ($certificate['consent_hash']??null)!==$choice['consent_evidence_hash']
            || !is_array($certificate['effects']??null)) {
            throw new \DomainException('UC090 terminal certificate contents are not bound to choice.');
        }
        return $certificate;
    }

    private function result(array $certificate,bool $reused): array
    {
        return [
            'case_id'=>$certificate['case_id'],
            'status'=>'CANONICAL_EFFECTS_RECORDED',
            'choice'=>$certificate['choice'],
            'amount_cents'=>$certificate['amount_cents'],
            'result_uuids'=>array_values(array_map(
                static fn(array $effect):string => $effect['uuid'],
                $certificate['effects']
            )),
            'reused'=>$reused,
            'financial_effect_authorized'=>false,
        ];
    }

    private static function cents(mixed $value): int
    {
        $v=is_int($value)?(string)$value:$value;
        if (!is_string($v)||preg_match('/^[1-9][0-9]{0,11}$/D',$v)!==1) {
            throw new \DomainException('UC090 terminal amount must be positive integer cents.');
        }
        return (int)$v;
    }

    private static function sha(mixed $v): bool
    {
        return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;
    }

    private static function token(string $v,int $max): void
    {
        if (strlen($v)<8 || strlen($v)>$max
            || preg_match('/^[A-Za-z0-9._:-]+$/D',$v)!==1) {
            throw new \InvalidArgumentException('UC090 invalid case or terminal request identifier.');
        }
    }

    private static function transaction(\PDO $db): void
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 terminal outcome requires a caller-owned transaction.');
        }
    }
}
