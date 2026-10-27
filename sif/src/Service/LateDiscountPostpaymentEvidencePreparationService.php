<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/**
 * UC090 internal, atomic preparation of an approved exact price and an
 * independently reviewed private proof. No commercial grant, fiscal record,
 * credit, refund, or notification is created here.
 *
 * The TWO authorization sources must be independent, trusted, server-owned
 * case readers. A raw HTTP form or mutable tariff cannot be passed as one.
 * This service must be called inside a caller-owned SIF transaction.
 */
final class LateDiscountPostpaymentEvidencePreparationService
{
    /**
     * @param \Closure(\PDO,array,array,array,string):array $approvedTerms
     *    Trusted price decision from the commercial authority, NOT POST.
     * @param \Closure(\PDO,array,array,array,string):array $reviewedProof
     *    Human-reviewed private evidence with independently verified subject.
     */
    public function __construct(
        private array $trustedReviewer,
        private array $approvalRoles,
        private \Closure $approvedTerms,
        private \Closure $reviewedProof,
        private DiscountEvidencePrivateStorage $storage
    ) {
        if (!is_string($trustedReviewer['actor_id'] ?? null)
            || !is_array($trustedReviewer['roles'] ?? null)
            || !array_is_list($trustedReviewer['roles'])) {
            throw new \DomainException('UC090 reviewer identity must come from authenticated transport.');
        }
    }

    /**
     * The initial ID_INSC is a lock hint only; intake is read again under lock
     * and its scope must be byte-consistent with the requested payment.
     */
    public function prepare(\PDO $db, string $intakeRequestId, int $idInsc, string $uuidPayment): array
    {
        if (!$db->inTransaction() || $idInsc < 1) {
            throw new \LogicException('UC090 preparation requires caller-owned SIF transaction.');
        }
        (new EnrollmentPaymentFlowLockRepository())->lockInscription($db, $idInsc);
        $intake = (new LateDiscountPostpaymentRequestEvidenceReader())
            ->inspect($db, $intakeRequestId, $idInsc, $uuidPayment);
        $actor = $this->trustedReviewer['actor_id'];
        (new LateDiscountPostpaymentCaseAccess($this->approvalRoles))
            ->allowed($db, $actor, $this->trustedReviewer['roles'], $intake);
        $rule = (new LateDiscountPostpaymentRuleRegistryReader())->inspect($db, $intake);
        $original = (new LateDiscountPostpaymentOriginalInvoiceQuoteReader())->inspect($db, $intake);

        // The two inputs are NOT browser claims. They must have already been
        // confirmed in independently permissioned commercial/private sources.
        $terms = ($this->approvedTerms)($db, $intake, $rule, $original, $actor);
        if (!is_array($terms) || ($terms['origin'] ?? null) !== 'AUTHORIZED_CASE_PRICE_DECISION'
            || ($terms['request_id'] ?? null) !== $intake['request_id']
            || ($terms['id_insc'] ?? null) !== $idInsc
            || ($terms['uuid_payment'] ?? null) !== $intake['uuid_payment']
            || ($terms['intake_source_hash'] ?? null) !== $intake['source_fingerprint']
            || ($terms['original_quote_hash'] ?? null) !== $original['original_quote_hash']
            || ($terms['rule_ref'] ?? null) !== $rule['rule_ref']
            || ($terms['rule_version'] ?? null) !== $rule['rule_version']
            || ($terms['discount_type'] ?? null) !== $intake['requested_discount_type']
            || ($terms['approved_by'] ?? null) !== $actor
            || !is_int($terms['after_net_cents'] ?? null)
            || $terms['after_net_cents'] < 0
            || $terms['after_net_cents'] >= $original['before_net_cents']) {
            throw new \DomainException('UC090 authorized terms do not match the frozen invoice/rule.');
        }
        $before = $original['before_net_cents'];
        $after = $terms['after_net_cents'];
        $approvedAt = self::utc($terms['approved_at'] ?? null);
        $chargedAt = self::utc($intake['snapshot']['charge_at'] ?? null);
        self::afterPaymentWithinRule($approvedAt, $chargedAt, $rule);
        $price = [
            'request_id'=>$intake['request_id'], 'id_insc'=>$idInsc,
            'uuid_payment'=>$intake['uuid_payment'],
            'intake_source_hash'=>$intake['source_fingerprint'],
            'discount_type'=>$intake['requested_discount_type'],
            'rule_ref'=>$rule['rule_ref'], 'rule_version'=>$rule['rule_version'],
            'original_quote_hash'=>$original['original_quote_hash'],
            'before_net_cents'=>$before, 'reduction_cents'=>$before-$after,
            'after_net_cents'=>$after, 'approved_by'=>$actor,
            'approved_at'=>$approvedAt->format('Y-m-d H:i:s'),
            'currency'=>'EUR','status'=>'APPROVED',
        ];
        $priceHash = LateDiscountPostpaymentApprovedPriceReader::digest($price);
        $decision = ($this->reviewedProof)($db, $intake, $rule, $price, $actor);
        if (!is_array($decision) || ($decision['origin'] ?? null) !== 'AUTHORIZED_PRIVATE_CASE_REVIEW'
            || ($decision['request_id'] ?? null) !== $intake['request_id']
            || ($decision['id_insc'] ?? null) !== $idInsc
            || ($decision['discount_type'] ?? null) !== $intake['requested_discount_type']
            || ($decision['rule_ref'] ?? null) !== $rule['rule_ref']
            || ($decision['rule_version'] ?? null) !== $rule['rule_version']
            || ($decision['original_quote_hash'] ?? null) !== $original['original_quote_hash']
            || ($decision['approved_price_hash'] ?? null) !== $priceHash
            || ($decision['reviewer_id'] ?? null) !== $actor
            || ($decision['eligibility_confirmed'] ?? null) !== true
            || ($decision['retroactivity_confirmed'] ?? null) !== true
            || ($decision['subject_confirmed'] ?? null) !== true) {
            throw new \DomainException('UC090 review is not an independently authorized case decision.');
        }
        $reviewedAt = self::utc($decision['reviewed_at'] ?? null);
        self::afterPaymentWithinRule($reviewedAt, $chargedAt, $rule);
        $ref = $decision['evidence_ref'] ?? null;
        $hash = $decision['evidence_hash'] ?? null;
        $mime = $decision['evidence_mime'] ?? null;
        $size = $decision['evidence_size_bytes'] ?? null;
        $reason = $decision['reason_code'] ?? null;
        if (!is_string($ref) || preg_match('~^discount-evidence/[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}\.bin$~D',$ref) !== 1
            || !is_string($hash) || preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1
            || !is_int($size) || $size < 1 || $size > 2097152
            || !in_array($mime, ['application/pdf','image/jpeg','image/png'], true)
            || !is_string($reason) || preg_match('/^[A-Za-z0-9._:-]{1,80}$/D', $reason) !== 1) {
            throw new \DomainException('UC090 review private object metadata invalid.');
        }
        $physical = $this->storage->verifyPrivate($ref, $hash, $size);
        if (($physical['storage_ref'] ?? null) !== $ref
            || ($physical['content_hash'] ?? null) !== $hash
            || ($physical['size_bytes'] ?? null) !== $size
            || ($physical['mime_type'] ?? null) !== $mime) {
            throw new \DomainException('UC090 original private evidence bytes changed.');
        }
        $review = [
            'request_id'=>$intake['request_id'], 'id_insc'=>$idInsc,
            'discount_type'=>$intake['requested_discount_type'],
            'rule_ref'=>$rule['rule_ref'], 'rule_version'=>$rule['rule_version'],
            'original_quote_hash'=>$original['original_quote_hash'],
            'approved_price_hash'=>$priceHash, 'reviewer_id'=>$actor,
            'reviewed_at'=>$reviewedAt->format('Y-m-d H:i:s'),
            'reason_code'=>$reason, 'evidence_ref'=>$ref,
            'evidence_hash'=>$hash, 'evidence_size_bytes'=>$size,
            'evidence_mime'=>$mime, 'eligibility_confirmed'=>true,
            'retroactivity_confirmed'=>true, 'subject_confirmed'=>true,
            'status'=>'APPROVED',
        ];
        $reviewHash = LateDiscountPostpaymentReviewedProofReader::digest($review);

        // Both rows must be present together. Never fill a half-written
        // historical record after an uncertain outcome, or overwrite a source.
        $oldPrice = self::one($db,'SELECT SNAPSHOT_HASH FROM uc090_postpayment_approved_price WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE',[$intakeRequestId]);
        $oldReview = self::one($db,'SELECT SNAPSHOT_HASH FROM uc090_postpayment_reviewed_proof WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE',[$intakeRequestId]);
        if (($oldPrice === null) !== ($oldReview === null)) {
            throw new \DomainException('UC090 commercial preparation has incomplete prior evidence.');
        }
        $reused = $oldPrice !== null;
        if ($reused) {
            if (!hash_equals((string)($oldPrice['SNAPSHOT_HASH'] ?? ''), $priceHash)
                || !hash_equals((string)($oldReview['SNAPSHOT_HASH'] ?? ''), $reviewHash)) {
                throw new \DomainException('UC090 approved terms or private proof drifted on retry.');
            }
        } else {
            self::insert($db,
                'INSERT INTO uc090_postpayment_approved_price '
                . '(REQUEST_ID,ID_INSC,UUID_PAYMENT,INTAKE_SOURCE_HASH,DISCOUNT_TYPE,RULE_REF,RULE_VERSION,'
                . 'ORIGINAL_QUOTE_HASH,BEFORE_NET_CENTS,REDUCTION_CENTS,AFTER_NET_CENTS,APPROVED_BY,'
                . 'APPROVED_AT,CURRENCY,STATUS,SNAPSHOT_HASH) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [$intake['request_id'],$idInsc,$intake['uuid_payment'],$intake['source_fingerprint'],
                    $intake['requested_discount_type'],$rule['rule_ref'],$rule['rule_version'],
                    $original['original_quote_hash'],$before,$before-$after,$after,$actor,
                    $price['approved_at'],'EUR','APPROVED',$priceHash]);
            self::insert($db,
                'INSERT INTO uc090_postpayment_reviewed_proof '
                . '(REQUEST_ID,ID_INSC,DISCOUNT_TYPE,RULE_REF,RULE_VERSION,ORIGINAL_QUOTE_HASH,'
                . 'APPROVED_PRICE_HASH,REVIEWER_ID,REVIEWED_AT,REASON_CODE,EVIDENCE_REF,EVIDENCE_HASH,'
                . 'EVIDENCE_SIZE_BYTES,EVIDENCE_MIME,ELIGIBILITY_CONFIRMED,RETROACTIVITY_CONFIRMED,'
                . 'SUBJECT_CONFIRMED,STATUS,SNAPSHOT_HASH) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [$intake['request_id'],$idInsc,$intake['requested_discount_type'],
                    $rule['rule_ref'],$rule['rule_version'],$original['original_quote_hash'],
                    $priceHash,$actor,$review['reviewed_at'],$reason,$ref,$hash,$size,$mime,
                    1,1,1,'APPROVED',$reviewHash]);
        }
        // Full revalidation by the actual read consumers ensures that no
        // duplicate or unexpected database row is treated as approved.
        $approved = (new LateDiscountPostpaymentApprovedPriceReader())->inspect($db,$intake,$rule,$actor);
        $verified = (new LateDiscountPostpaymentReviewedProofReader(
            fn(string $p,string $h,int $n):array => $this->storage->verifyPrivate($p,$h,$n)
        ))->inspect($db,$intake,$rule,$approved,$actor);
        if (($approved['approved_price_fingerprint'] ?? null) !== $priceHash
            || ($verified['approved_price_fingerprint'] ?? null) !== $priceHash
            || ($verified['eligibility_verified'] ?? null) !== true) {
            throw new \DomainException('UC090 commercial evidence cannot be read back as approved.');
        }
        return [
            'request_id'=>$intakeRequestId,
            'status'=>'PRICE_AND_PROOF_FROZEN_PENDING_COMMERCIAL_GRANT',
            'price_hash'=>$priceHash,
            'proof_hash'=>$reviewHash,
            'reused'=>$reused,
            'fiscal_effect_authorized'=>false,
            'financial_effect_authorized'=>false,
            'commercial_grant_recorded'=>false,
        ];
    }

    private static function insert(\PDO $db,string $sql,array $args):void
    {
        $stmt=$db->prepare($sql);
        if (!$stmt instanceof \PDOStatement || !$stmt->execute($args) || $stmt->rowCount() !== 1) {
            throw new \RuntimeException('UC090 commercial review evidence insert failed.');
        }
    }

    private static function one(\PDO $db,string $sql,array $args):?array
    {
        $stmt=$db->prepare($sql);
        if (!$stmt instanceof \PDOStatement || !$stmt->execute($args)) {
            throw new \RuntimeException('UC090 frozen evidence record unavailable.');
        }
        $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows)>1 || ($rows !== [] && !is_array($rows[0]))) {
            throw new \DomainException('UC090 duplicate or unreadable frozen evidence rows.');
        }
        return $rows[0] ?? null;
    }

    private static function utc(mixed $raw):\DateTimeImmutable
    {
        if (!is_string($raw) || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D',$raw)!==1) {
            throw new \DomainException('UC090 frozen commercial decision date invalid.');
        }
        $time=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$raw,new \DateTimeZone('UTC'));
        if (!$time || $time->format('Y-m-d H:i:s')!==$raw) {
            throw new \DomainException('UC090 invalid commercial review UTC date.');
        }
        return $time;
    }

    private static function afterPaymentWithinRule(\DateTimeImmutable $approved,\DateTimeImmutable $charged,array $rule):void
    {
        $now=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
        $days=$rule['max_retroactive_days'] ?? null;
        if ($approved<=$charged || $approved>$now || !is_int($days) || $days<1 || $days>3650
            || $approved->getTimestamp()-$charged->getTimestamp()>$days*86400) {
            throw new \DomainException('UC090 decision outside retroactive approved rule.');
        }
    }
}
