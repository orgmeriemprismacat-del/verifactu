<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/**
 * UC090: distinct, immutable provenance for postpayment private evidence.
 * The file must ALREADY reside in canonical, protected DiscountEvidencePrivateStorage;
 * this does not provide a browser upload or assume a UC116 prepayment case.
 * ATTACH_PROOF and REVIEW_PROOF are independent per-case, revocable grants.
 * No invoice, payment, approval, refund, credit or fiscal mutation here.
 */
final class LateDiscountPostpaymentProofCaseJournal
{
    /** @param list<string> $attachRoles @param list<string> $reviewRoles */
    public function __construct(
        private DiscountEvidencePrivateStorage $storage,
        private array $attachRoles,
        private array $reviewRoles,
        private LateDiscountPostpaymentPriceAuthorizationJournal $price
    ) {
        if ($this->attachRoles === [] || $this->reviewRoles === []) {
            throw new \LogicException('UC090 proof actions require separate explicit role policies.');
        }
    }

    /**
     * Bind already-staged immutable private bytes to exactly one intake.
     * A raw filename, arbitrary path or public URL is never a storage reference.
     */
    public function attachExisting(\PDO $db, array $actor, string $requestId, int $idInsc,
        string $payment, string $ref, string $sha, int $size, string $mime): array
    {
        $intake = $this->intake($db, $requestId, $idInsc, $payment);
        $who = $this->authorize($db, $actor, $intake, $this->attachRoles, 'UC090_ATTACH_PROOF');
        $this->assertUploaded($db, $intake, $who, $ref, $sha, $size, $mime);
        self::privateRef($ref);
        self::hash($sha);
        if ($size < 1 || $size > 2097152 || !self::mime($mime)) {
            throw new \DomainException('UC090 private attachment is unbounded or has invalid MIME.');
        }
        $meta = $this->storage->verifyPrivate($ref, $sha, $size);
        self::assertPhysical($meta, $ref, $sha, $size, $mime);
        $payload = self::attachmentPayload($intake, $who, $ref, $sha, $size, $mime);
        $digest = self::digest($payload);
        $old = self::one($db,
            'SELECT * FROM uc090_postpayment_proof_attachment WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE',
            [$requestId]);
        if ($old !== null) {
            $this->assertAttachment($old, $intake, $digest);
            return self::result($requestId, 'PROOF_ATTACHED_PENDING_REVIEW', true);
        }
        self::insert($db,
            'INSERT INTO uc090_postpayment_proof_attachment '
            . '(REQUEST_ID,ID_INSC,UUID_PAYMENT,DISCOUNT_TYPE,INTAKE_SOURCE_HASH,'
            . 'EVIDENCE_REF,EVIDENCE_HASH,EVIDENCE_SIZE_BYTES,EVIDENCE_MIME,ATTACHED_BY,'
            . 'STATUS,SNAPSHOT_HASH) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
            [$requestId, $idInsc, $intake['uuid_payment'], $intake['requested_discount_type'],
                $intake['source_fingerprint'], $ref, $sha, $size, $mime, $who,
                'READY_FOR_REVIEW', $digest]);
        return self::result($requestId, 'PROOF_ATTACHED_PENDING_REVIEW', false);
    }

    /**
     * Bind the real previously uploaded bytes without accepting a browser's
     * private path, hash or MIME as a claim. Exactly one ready upload per case.
     */
    public function attachUploaded(\PDO $db, array $actor, string $requestId,
        int $idInsc, string $payment): array
    {
        $intake=$this->intake($db,$requestId,$idInsc,$payment);
        $who=$this->authorize($db,$actor,$intake,$this->attachRoles,'UC090_ATTACH_PROOF');
        $upload=self::one($db,
            'SELECT * FROM uc090_postpayment_proof_upload WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE',
            [$requestId]);
        if($upload===null||($upload['STATUS']??null)!=='READY'){
            throw new \DomainException('UC090 proof has no verified ready upload.');
        }
        return $this->attachExisting($db,$actor,$requestId,$idInsc,$payment,
            (string)$upload['EVIDENCE_REF'],(string)$upload['EVIDENCE_HASH'],
            (int)$upload['EVIDENCE_SIZE_BYTES'],(string)$upload['EVIDENCE_MIME']);
    }

    /**
     * Bounded metadata preview, AFTER current REVIEW_PROOF permission.
     * Does not expose a storage reference or bytes to a generic list endpoint.
     */
    public function preview(\PDO $db, array $actor, string $requestId,
        int $idInsc, string $payment): array
    {
        $intake = $this->intake($db, $requestId, $idInsc, $payment);
        $this->authorize($db, $actor, $intake, $this->reviewRoles, 'UC090_REVIEW_PROOF');
        $row = $this->attachment($db, $intake);
        $this->verifyAttachedBytes($row);
        return [
            'request_id' => $requestId, 'status' => 'PROOF_READY_FOR_HUMAN_REVIEW',
            'content_hash' => $row['EVIDENCE_HASH'],
            'mime_type' => $row['EVIDENCE_MIME'],
            'size_bytes' => (int)$row['EVIDENCE_SIZE_BYTES'],
            'commercial_approval_granted' => false,
            'fiscal_effect_authorized' => false,
            'financial_effect_authorized' => false,
        ];
    }

    /**
     * Deliver actual private bytes ONLY after per-case REVIEW_PROOF grant.
     * Caller must use no-store and content-disposition attachment; never log bytes.
     */
    public function readForDelivery(\PDO $db, array $actor, string $requestId,
        int $idInsc, string $payment): array
    {
        $intake = $this->intake($db, $requestId, $idInsc, $payment);
        $this->authorize($db, $actor, $intake, $this->reviewRoles, 'UC090_REVIEW_PROOF');
        $row = $this->attachment($db, $intake);
        $data = $this->storage->readVerified(
            $row['EVIDENCE_REF'], $row['EVIDENCE_HASH'], (int)$row['EVIDENCE_SIZE_BYTES']
        );
        if (!is_array($data) || !is_string($data['bytes'] ?? null)
            || strlen($data['bytes']) !== (int)$row['EVIDENCE_SIZE_BYTES']
            || !hash_equals($row['EVIDENCE_HASH'], hash('sha256', $data['bytes']))
            || ($data['mime_type'] ?? null) !== $row['EVIDENCE_MIME']) {
            throw new \DomainException('UC090 private bytes do not match the case attachment.');
        }
        return [
            'request_id' => $requestId,
            'bytes' => $data['bytes'],
            'content_hash' => $row['EVIDENCE_HASH'],
            'size_bytes' => (int)$row['EVIDENCE_SIZE_BYTES'],
            'mime_type' => $row['EVIDENCE_MIME'],
        ];
    }

    /**
     * An explicit human decision, not an automated judgment of the file.
     * Human reviewer MUST have inspected the exact content_hash; Intranet
     * must enforce a session-scoped hash recorded after private delivery.
     * The source price must already have separate AUTHORIZE_PRICE approval.
     */
    public function approveReview(\PDO $db, array $actor, string $requestId, int $idInsc,
        string $payment, string $expectedContentHash, string $reason,
        \DateTimeImmutable $reviewedAt, array $humanAttestations): array
    {
        $flags = array_keys($humanAttestations);
        sort($flags, SORT_STRING);
        if ($flags !== ['eligibility','retroactivity','subject']
            || $humanAttestations['eligibility'] !== true
            || $humanAttestations['retroactivity'] !== true
            || $humanAttestations['subject'] !== true) {
            throw new \DomainException('UC090 human review requires three explicit confirmations.');
        }
        $intake = $this->intake($db, $requestId, $idInsc, $payment);
        $who = $this->authorize($db, $actor, $intake, $this->reviewRoles, 'UC090_REVIEW_PROOF');
        $row = $this->attachment($db, $intake);
        self::hash($expectedContentHash);
        if (!hash_equals($row['EVIDENCE_HASH'], $expectedContentHash)
            || preg_match('/^[A-Z][A-Z0-9_.:-]{2,79}$/D', $reason) !== 1) {
            throw new \DomainException('UC090 reviewed evidence hash or reason differs.');
        }
        $this->verifyAttachedBytes($row);
        $rule = (new LateDiscountPostpaymentRuleRegistryReader())->inspect($db, $intake);
        $original = (new LateDiscountPostpaymentOriginalInvoiceQuoteReader())->inspect($db, $intake);
        // Existing simple-F1 path requires explicit stacking approval until
        // historical discount composition has a trusted reader.
        if (($rule['allows_stacking'] ?? null) !== true) {
            throw new \DomainException('UC090 nonstackable review requires historic-price proof.');
        }
        $price = $this->authorizedPrice($db, $intake, $rule, $original, $who);
        $priceDigest = LateDiscountPostpaymentApprovedPriceReader::digest($price);
        $date = $reviewedAt->setTimezone(new \DateTimeZone('UTC'));
        if ($date <= self::utc($price['approved_at'] ?? null)) {
            throw new \DomainException('UC090 human document review cannot precede price authorization.');
        }
        $charge = self::utc($intake['snapshot']['charge_at'] ?? null);
        $days = $rule['max_retroactive_days'] ?? null;
        if ($date <= $charge || $date > new \DateTimeImmutable('now', new \DateTimeZone('UTC'))
            || !is_int($days) || $days < 1 || $days > 3650
            || $date->getTimestamp() - $charge->getTimestamp() > $days * 86400) {
            throw new \DomainException('UC090 human review outside retroactive rule.');
        }
        $payload = self::reviewPayload($intake, $rule, $row, $priceDigest, $original['original_quote_hash'],
            $who, $date->format('Y-m-d H:i:s'), $reason);
        $digest = self::digest($payload);
        $old = self::one($db,
            'SELECT * FROM uc090_postpayment_proof_decision WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE',
            [$requestId]);
        if ($old !== null) {
            // The recorded human review time is not re-chosen during a retry.
            $saved = $this->verifiedDecision($old, $intake, $rule, $row, $priceDigest, $original['original_quote_hash'], $who);
            if (($saved['reason_code'] ?? null) !== $reason ||
                ($saved['evidence_hash'] ?? null) !== $expectedContentHash) {
                throw new \DomainException('UC090 private human review changed on replay.');
            }
            return self::result($requestId, 'PRIVATE_REVIEW_AUTHORIZED_PENDING_GRANT', true);
        }
        self::insert($db,
            'INSERT INTO uc090_postpayment_proof_decision '
            . '(REQUEST_ID,ID_INSC,DISCOUNT_TYPE,RULE_REF,RULE_VERSION,INTAKE_SOURCE_HASH,'
            . 'ATTACHMENT_HASH,APPROVED_PRICE_HASH,ORIGINAL_QUOTE_HASH,REVIEWER_ID,REVIEWED_AT,REASON_CODE,'
            . 'EVIDENCE_HASH,STATUS,SNAPSHOT_HASH) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [$requestId, $idInsc, $intake['requested_discount_type'],
                $rule['rule_ref'], $rule['rule_version'], $intake['source_fingerprint'],
                $row['SNAPSHOT_HASH'], $priceDigest, $original['original_quote_hash'], $who, $payload['reviewed_at'],
                $reason, $row['EVIDENCE_HASH'], 'AUTHORIZED', $digest]);
        return self::result($requestId, 'PRIVATE_REVIEW_AUTHORIZED_PENDING_GRANT', false);
    }

    /**
     * Trusted reviewed-proof closure for EvidencePreparationService.
     * Its source is one immutable human review under active per-case grant.
     * This reads only; it never marks eligibility through browser booleans.
     */
    public function readForPreparation(\PDO $db, array $intake, array $rule,
        array $approvedPrice, string $actor, array $authenticatedRoles): array
    {
        if (!$db->inTransaction()) throw new \LogicException('UC090 private proof reader needs transaction.');
        (new LateDiscountPostpaymentCaseAccess($this->reviewRoles,'UC090_REVIEW_PROOF'))
            ->allowed($db, $actor, $authenticatedRoles, $intake);
        $row = $this->attachment($db, $intake);
        $this->verifyAttachedBytes($row);
        $priceDigest = LateDiscountPostpaymentApprovedPriceReader::digest($approvedPrice);
        $decision = self::one($db,
            'SELECT * FROM uc090_postpayment_proof_decision WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE',
            [$intake['request_id']]);
        if ($decision === null) {
            throw new \DomainException('UC090 private review not authorized for this case.');
        }
        return $this->verifiedDecision($decision, $intake, $rule, $row, $priceDigest, (string)($approvedPrice['original_quote_hash'] ?? ''), $actor);
    }

    private function authorizedPrice(\PDO $db, array $intake, array $rule,
        array $original, string $actor): array
    {
        $decision = $this->price->readForPreparation($db, $intake, $rule, $original, $actor);
        if (($decision['origin'] ?? null) !== 'AUTHORIZED_CASE_PRICE_DECISION'
            || ($decision['original_quote_hash'] ?? null) !== $original['original_quote_hash']
            || ($decision['after_net_cents'] ?? null) >= $original['before_net_cents']) {
            throw new \DomainException('UC090 private review requires an independently authorized F1 price.');
        }
        $before = $original['before_net_cents'];
        $after = $decision['after_net_cents'];
        return [
            'request_id'=>$intake['request_id'], 'id_insc'=>$intake['id_insc'],
            'uuid_payment'=>$intake['uuid_payment'],
            'intake_source_hash'=>$intake['source_fingerprint'],
            'discount_type'=>$intake['requested_discount_type'],
            'rule_ref'=>$rule['rule_ref'], 'rule_version'=>$rule['rule_version'],
            'original_quote_hash'=>$original['original_quote_hash'],
            'before_net_cents'=>$before, 'reduction_cents'=>$before-$after,
            'after_net_cents'=>$after, 'approved_by'=>$actor,
            'approved_at'=>$decision['approved_at'],
            'currency'=>'EUR', 'status'=>'APPROVED',
        ];
    }

    private function verifiedDecision(array $dbRow, array $intake, array $rule,
        array $attachment, string $priceHash, string $originalHash, string $actor): array
    {
        $time = self::utc($dbRow['REVIEWED_AT'] ?? null);
        $charge = self::utc($intake['snapshot']['charge_at'] ?? null);
        $days = $rule['max_retroactive_days'] ?? null;
        if ($time <= $charge || $time > new \DateTimeImmutable('now', new \DateTimeZone('UTC'))
            || !is_int($days) || $days < 1 || $days > 3650
            || $time->getTimestamp() - $charge->getTimestamp() > $days * 86400) {
            throw new \DomainException('UC090 reviewed proof has invalid human decision time.');
        }
        $expected = self::reviewPayload($intake, $rule, $attachment, $priceHash, $originalHash,
            $actor, $time->format('Y-m-d H:i:s'), (string)($dbRow['REASON_CODE'] ?? ''));
        foreach (self::reviewColumns($expected) as $column => $value) {
            if ((string)($dbRow[$column] ?? '') !== (string)$value) {
                throw new \DomainException('UC090 private review has changed source or actor.');
            }
        }
        if (!self::hash((string)($dbRow['SNAPSHOT_HASH'] ?? ''), false)
            || !hash_equals(self::digest($expected), $dbRow['SNAPSHOT_HASH'])) {
            throw new \DomainException('UC090 private review fingerprint changed.');
        }
        return [
            'origin'=>'AUTHORIZED_PRIVATE_CASE_REVIEW',
            'request_id'=>$intake['request_id'], 'id_insc'=>$intake['id_insc'],
            'discount_type'=>$intake['requested_discount_type'],
            'rule_ref'=>$rule['rule_ref'], 'rule_version'=>$rule['rule_version'],
            'original_quote_hash'=>$expected['original_quote_hash'],
            'approved_price_hash'=>$priceHash, 'reviewer_id'=>$actor,
            'reviewed_at'=>$expected['reviewed_at'],
            'reason_code'=>$expected['reason_code'],
            'evidence_ref'=>$attachment['EVIDENCE_REF'],
            'evidence_hash'=>$attachment['EVIDENCE_HASH'],
            'evidence_size_bytes'=>(int)$attachment['EVIDENCE_SIZE_BYTES'],
            'evidence_mime'=>$attachment['EVIDENCE_MIME'],
            'eligibility_confirmed'=>true, 'retroactivity_confirmed'=>true,
            'subject_confirmed'=>true,
            'fiscal_effect_authorized'=>false, 'financial_effect_authorized'=>false,
        ];
    }

    private function intake(\PDO $db, string $request, int $idInsc, string $payment): array
    {
        if (!$db->inTransaction() || $idInsc < 1) {
            throw new \LogicException('UC090 proof case requires caller-owned transaction.');
        }
        (new EnrollmentPaymentFlowLockRepository())->lockInscription($db, $idInsc);
        return (new LateDiscountPostpaymentRequestEvidenceReader())
            ->inspect($db, $request, $idInsc, $payment);
    }

    private function authorize(\PDO $db, array $actor, array $intake,
        array $allowRoles, string $action): string
    {
        $who = $actor['actor_id'] ?? null;
        $roles = $actor['roles'] ?? null;
        if (!is_string($who) || !is_array($roles) || !array_is_list($roles)) {
            throw new \DomainException('UC090 proof actor is not authenticated.');
        }
        (new LateDiscountPostpaymentCaseAccess($allowRoles, $action))
            ->allowed($db, $who, $roles, $intake);
        return $who;
    }

    private function attachment(\PDO $db, array $intake): array
    {
        $row = self::one($db,
            'SELECT * FROM uc090_postpayment_proof_attachment WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE',
            [$intake['request_id']]);
        if ($row === null) throw new \DomainException('UC090 request has no attached private proof.');
        $this->assertAttachment($row, $intake);
        $this->assertUploaded($db, $intake, (string)$row['ATTACHED_BY'],
            (string)$row['EVIDENCE_REF'], (string)$row['EVIDENCE_HASH'],
            (int)$row['EVIDENCE_SIZE_BYTES'], (string)$row['EVIDENCE_MIME']);
        return $row;
    }

    private function assertAttachment(array $row, array $intake, ?string $digest=null): void
    {
        $meta = self::attachmentPayload($intake, (string)($row['ATTACHED_BY'] ?? ''),
            (string)($row['EVIDENCE_REF'] ?? ''), (string)($row['EVIDENCE_HASH'] ?? ''),
            (int)($row['EVIDENCE_SIZE_BYTES'] ?? 0), (string)($row['EVIDENCE_MIME'] ?? ''));
        $expected = self::digest($meta);
        if (($row['REQUEST_ID'] ?? null) !== $intake['request_id']
            || (string)($row['ID_INSC'] ?? '') !== (string)$intake['id_insc']
            || strtolower((string)($row['UUID_PAYMENT'] ?? '')) !== $intake['uuid_payment']
            || (string)($row['DISCOUNT_TYPE'] ?? '') !== (string)$intake['requested_discount_type']
            || ($row['INTAKE_SOURCE_HASH'] ?? null) !== $intake['source_fingerprint']
            || ($row['STATUS'] ?? null) !== 'READY_FOR_REVIEW'
            || !hash_equals((string)($row['SNAPSHOT_HASH'] ?? ''), $expected)
            || ($digest !== null && !hash_equals($expected, $digest))) {
            throw new \DomainException('UC090 attached proof belongs to another case or version.');
        }
    }

    /** Upload PREPARED cannot confer review or permit using another case's file. */
    private function assertUploaded(\PDO $db,array $intake,string $who,string $ref,
        string $hash,int $size,string $mime):void
    {
        $row=self::one($db,
            'SELECT * FROM uc090_postpayment_proof_upload WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE',
            [$intake['request_id']]);
        if($row===null||($row['STATUS']??null)!=='READY'){
            throw new \DomainException('UC090 private proof is not a READY case upload.');
        }
        $uploadId=$row['UPLOAD_ID']??null;
        if(!is_string($uploadId)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$uploadId)!==1
            || $ref!=='discount-evidence/'.$uploadId.'.bin'
            || ($row['UPLOADED_BY']??null)!==$who){
            throw new \DomainException('UC090 proof upload actor/object has wrong origin.');
        }
        LateDiscountPostpaymentProofUploadService::assertRow($row,
            LateDiscountPostpaymentProofUploadService::payload(
                $intake,$who,$uploadId,$ref,$hash,$size,$mime
            )
        );
    }

    private function verifyAttachedBytes(array $row): void
    {
        $data = $this->storage->verifyPrivate($row['EVIDENCE_REF'], $row['EVIDENCE_HASH'],
            (int)$row['EVIDENCE_SIZE_BYTES']);
        self::assertPhysical($data, $row['EVIDENCE_REF'], $row['EVIDENCE_HASH'],
            (int)$row['EVIDENCE_SIZE_BYTES'], $row['EVIDENCE_MIME']);
    }

    private static function assertPhysical(array $data, string $ref, string $hash,
        int $size, string $mime): void
    {
        if (($data['storage_ref'] ?? null) !== $ref
            || ($data['content_hash'] ?? null) !== $hash
            || ($data['size_bytes'] ?? null) !== $size
            || ($data['mime_type'] ?? null) !== $mime) {
            throw new \DomainException('UC090 physical evidence does not match its frozen metadata.');
        }
    }

    private static function attachmentPayload(array $intake, string $actor,
        string $ref, string $hash, int $size, string $mime): array
    {
        self::privateRef($ref);
        self::hash($hash);
        if ($size < 1 || $size > 2097152 || !self::mime($mime)
            || preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D', $actor) !== 1) {
            throw new \DomainException('UC090 attachment metadata invalid.');
        }
        return [
            'request_id'=>$intake['request_id'], 'id_insc'=>$intake['id_insc'],
            'uuid_payment'=>$intake['uuid_payment'],
            'discount_type'=>$intake['requested_discount_type'],
            'intake_source_hash'=>$intake['source_fingerprint'],
            'evidence_ref'=>$ref, 'evidence_hash'=>$hash,
            'evidence_size_bytes'=>$size, 'evidence_mime'=>$mime,
            'attached_by'=>$actor, 'status'=>'READY_FOR_REVIEW',
        ];
    }

    private static function reviewPayload(array $intake, array $rule, array $attachment,
        string $priceHash, string $originalQuoteHash, string $reviewer, string $date, string $reason): array
    {
        self::hash($priceHash);
        self::hash($originalQuoteHash);
        if (preg_match('/^[A-Z][A-Z0-9_.:-]{2,79}$/D', $reason) !== 1) {
            throw new \DomainException('UC090 invalid reviewed proof reason.');
        }
        return [
            'request_id'=>$intake['request_id'], 'id_insc'=>$intake['id_insc'],
            'discount_type'=>$intake['requested_discount_type'],
            'rule_ref'=>$rule['rule_ref'], 'rule_version'=>$rule['rule_version'],
            'intake_source_hash'=>$intake['source_fingerprint'],
            'attachment_hash'=>$attachment['SNAPSHOT_HASH'],
            'approved_price_hash'=>$priceHash,
            'original_quote_hash'=>$originalQuoteHash,
            'reviewer_id'=>$reviewer, 'reviewed_at'=>$date,
            'reason_code'=>$reason, 'evidence_hash'=>$attachment['EVIDENCE_HASH'],
            'status'=>'AUTHORIZED',
        ];
    }

    private static function reviewColumns(array $p): array
    {
        return [
            'REQUEST_ID'=>$p['request_id'], 'ID_INSC'=>$p['id_insc'],
            'DISCOUNT_TYPE'=>$p['discount_type'], 'RULE_REF'=>$p['rule_ref'],
            'RULE_VERSION'=>$p['rule_version'], 'INTAKE_SOURCE_HASH'=>$p['intake_source_hash'],
            'ATTACHMENT_HASH'=>$p['attachment_hash'],
            'APPROVED_PRICE_HASH'=>$p['approved_price_hash'],
            'ORIGINAL_QUOTE_HASH'=>$p['original_quote_hash'],
            'REVIEWER_ID'=>$p['reviewer_id'], 'REVIEWED_AT'=>$p['reviewed_at'],
            'REASON_CODE'=>$p['reason_code'], 'EVIDENCE_HASH'=>$p['evidence_hash'],
            'STATUS'=>$p['status'],
        ];
    }

    private static function result(string $request, string $status, bool $reused): array
    {
        return [
            'request_id'=>$request, 'status'=>$status, 'reused'=>$reused,
            'commercial_grant_recorded'=>false,
            'fiscal_effect_authorized'=>false,
            'financial_effect_authorized'=>false,
        ];
    }

    private static function digest(array $record): string
    {
        return hash('sha256', json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    private static function one(\PDO $db, string $sql, array $args): ?array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt instanceof \PDOStatement || !$stmt->execute($args)) {
            throw new \RuntimeException('UC090 private evidence query unavailable.');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > 1) {
            throw new \DomainException('UC090 private case evidence ambiguous.');
        }
        return $rows[0] ?? null;
    }

    private static function insert(\PDO $db, string $sql, array $args): void
    {
        $stmt = $db->prepare($sql);
        if (!$stmt instanceof \PDOStatement || !$stmt->execute($args) || $stmt->rowCount() !== 1) {
            throw new \RuntimeException('UC090 private proof record not inserted.');
        }
    }

    private static function privateRef(string $value): void
    {
        if (preg_match('~^discount-evidence/[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}\.bin$~D',$value) !== 1) {
            throw new \DomainException('UC090 document must have canonical opaque private reference.');
        }
    }

    private static function hash(string $value, bool $throw=true): bool
    {
        $valid = preg_match('/^[a-f0-9]{64}$/D', $value) === 1;
        if (!$valid && $throw) throw new \DomainException('UC090 document fingerprint invalid.');
        return $valid;
    }

    private static function mime(string $mime): bool
    {
        return in_array($mime, ['application/pdf','image/jpeg','image/png'], true);
    }

    private static function utc(mixed $raw): \DateTimeImmutable
    {
        if (!is_string($raw) || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $raw) !== 1) {
            throw new \DomainException('UC090 human review timestamp not UTC canonical.');
        }
        $t=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $raw, new \DateTimeZone('UTC'));
        if (!$t || $t->format('Y-m-d H:i:s') !== $raw) {
            throw new \DomainException('UC090 human review date invalid.');
        }
        return $t;
    }
}
