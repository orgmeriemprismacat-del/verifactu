<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-020b post-commit generic notification intent, not a send or an outbox
 * write. A restricted backend must independently load/authorize SIF REVIEW+
 * PRICE_PROJECTION DONE and the committed, authenticated WEB receipt first.
 * A template approved by the product owner must be explicitly configured.
 * No cause, category, proof, student data or payment link enters the payload.
 */
final class SensitiveDiscountNeutralNotificationPlan
{
    public const SECRETARY_EMAIL='resguard.secretaria@formacio.prisma.cat';
    public function __construct(
        private string $templateCode,
        private string $templateVersion
    ) {
        if (($templateCode !== 'COURSE_PRICE_UPDATED_ALUMNE')
            || preg_match('/^[A-Za-z0-9._:-]{1,40}$/D', $templateVersion) !== 1) {
            throw SifException::unavailable('UC020b neutral notification template has not been approved.');
        }
    }

    /** Template version must be explicitly configured and approved by caller. */
    public function version(): string { return $this->templateVersion; }

    /**
     * @return array{idempotency_key:string,template_code:string,template_version:string,
     *   recipient_type:string,recipient_hash:string,correlation_id:string,payload:array<string,mixed>}
     */
    public function build(
        array $case, array $operation, array $review, array $projection,
        array $verifiedReceipt, string $trustedStudentEmail, string $recipientType = 'ALUMNE'
    ): array {
        if(!in_array($recipientType,['ALUMNE','SECRETARIA'],true))throw SifException::validation('UC020b notice recipient type invalid.');
        $reviewPayload=DiscountEvidenceReviewRecord::decode($case,$review);
        $validation = $case['UUID_VALIDATION'] ?? null;
        $operationId = $case['UUID_OPERATION'] ?? null;
        $id = $operation['SOURCE_ID'] ?? null;
        $evidence = $review['UUID_EVIDENCE'] ?? null;
        if (!self::uuid($validation) || !self::uuid($operationId)
            || ($operation['UUID_OPERATION'] ?? null) !== $operationId
            || ($operation['SOURCE_TYPE'] ?? null) !== 'INSCRIPCIO'
            || (!is_string($id) && !is_int($id))
            || !preg_match('/^[1-9][0-9]{0,9}$/D', (string)$id)
            || (int)$id > 2147483647
            || !in_array($case['STATUS'] ?? null, ['APPROVED', 'REJECTED'], true)
            || trim((string)($case['VALIDATED_BY'] ?? '')) === ''
            || trim((string)($case['VALIDATED_AT'] ?? '')) === ''
            || !in_array((string)($case['DISCOUNT_TYPE'] ?? ''), ['5', '6', '7', '8'], true)
            || ($review['WORK_KIND'] ?? null) !== 'REVIEW'
            || ($review['UUID_VALIDATION'] ?? null) !== $validation
            || ($review['STATUS'] ?? null) !== 'DONE'
            || !self::sha($review['PAYLOAD_HASH'] ?? null)
            || (!self::uuid($evidence) && !DiscountEvidenceReviewRecord::withoutEvidence($reviewPayload))
            || ($projection['WORK_KIND'] ?? null) !== 'PRICE_PROJECTION'
            || ($projection['UUID_VALIDATION'] ?? null) !== $validation
            || ($projection['UUID_EVIDENCE'] ?? null) !== $evidence
            || ($projection['STATUS'] ?? null) !== 'DONE'
            || !self::sha($projection['PAYLOAD_HASH'] ?? null)
            || ($verifiedReceipt['committed'] ?? null) !== true
            || ($verifiedReceipt['uuid_validation'] ?? null) !== $validation
            || ($verifiedReceipt['uuid_operation'] ?? null) !== $operationId
            || (int)($verifiedReceipt['id_insc'] ?? 0) !== (int)$id
            || !self::sha($verifiedReceipt['receipt_sha256'] ?? null)
            || !self::sha($verifiedReceipt['proposal_sha256'] ?? null)
            || ($case['STATUS'] === 'APPROVED'
                && (($verifiedReceipt['valid_desc'] ?? null) !== 1
                    || (int)($verifiedReceipt['discount_type'] ?? 0) !== (int)$case['DISCOUNT_TYPE']))
            || ($case['STATUS'] === 'REJECTED'
                && (($verifiedReceipt['valid_desc'] ?? null) !== 2
                    || !in_array($verifiedReceipt['discount_type'] ?? null, [0, 1], true)))) {
            throw SifException::conflict('UC020b neutral notice requires a reconciled completed review and price.');
        }
        $recipient = $recipientType==='SECRETARIA' ? self::SECRETARY_EMAIL : strtolower(trim($trustedStudentEmail));
        if ($recipient === '' || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false
            || strpbrk($recipient, "\r\n") !== false) {
            throw SifException::conflict('UC020b notification recipient was not verified from WEB.');
        }
        $id = (int)$id;
        $projectionPayload=json_decode((string)($projection['PAYLOAD_JSON'] ?? ''),true);
        $administrativeReview=is_array($projectionPayload)
            && ($projectionPayload['schema'] ?? null)===SensitiveDiscountProjectionPayload::REVIEW_SCHEMA;
        $plan = [
            'idempotency_key' => 'NOTIFY|UC020B|PRICE_CONFIRMED|ID_INSC:' . $id . ($recipientType==='SECRETARIA'?'|SECRETARIA':''),
            'template_code' => $recipientType==='SECRETARIA'?'COURSE_PRICE_UPDATED_SECRETARIA':$this->templateCode,
            'template_version' => $this->templateVersion,
            'recipient_type' => $recipientType,
            'recipient_hash' => hash('sha256', $recipient),
            'correlation_id' => 'UC020B|ID_INSC:' . $id,
            'payload' => [
                'source_type' => 'COURSE_PRICE_UPDATED',
                'inscription_id' => $id,
                'recipient_resolution' => $recipientType==='SECRETARIA'?'SECRETARY_RECEIPT_EMAIL_HASH':'WEB_INSCRIPTION_EMAIL_HASH',
                // Historical V1 notices keep their old meaning. V2 does not
                // fabricate a student confirmation after the manual review.
                'price_reconfirmed' => !$administrativeReview,
                'case_fingerprint' => hash('sha256', $validation . '|' . $operationId),
                'web_receipt_sha256' => $verifiedReceipt['receipt_sha256'],
                'payment_link_status' => 'NOT_PROVIDED',
                'contains_personal_cause' => false,
            ],
        ];
        if($administrativeReview)$plan['payload']['authorization_kind']='ADMINISTRATIVE_REVIEW';
        return $plan;
    }

    private static function uuid(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $value) === 1;
    }

    private static function sha(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/D', $value) === 1;
    }
}
