<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/**
 * UC-020b: safe public component derived from a PERSISTED approved case and
 * a frozen commercial operation. This does not invoice or approve anything.
 * The returned shape is consumed by InvoiceDiscountLineSplitter when a caller
 * has separately authorized and frozen a lawful invoice/payment snapshot.
 */
final class SensitiveDiscountPublicLineFactory
{
    /** @return array{amount:string,origin:string,text:string,mode:string,internal_reason:null,code:null,id:null,pct:null} */
    public function fromApprovedSnapshot(array $case, array $operation, array $reviewWork, array $projectionWork): array
    {
        if (($case['STATUS'] ?? null) !== 'APPROVED'
            || !in_array((string) ($case['DISCOUNT_TYPE'] ?? ''), ['5', '6', '7', '8'], true)
            || trim((string) ($case['VALIDATED_BY'] ?? '')) === ''
            || trim((string) ($case['VALIDATED_AT'] ?? '')) === ''
            || trim((string) ($case['UUID_OPERATION'] ?? '')) === ''
            || (string) $case['UUID_OPERATION'] !== (string) ($operation['UUID_OPERATION'] ?? '')
            || !empty($operation['UUID_FACTURA'])
        ) {
            throw SifException::conflict('UC020b has no confirmed approved pre-invoice decision.');
        }
        // A reviewer setting STATUS=APPROVED is NOT enough to release a
        // fiscal line: the durable UC-116 projection must have completed.
        $uuid = (string) ($case['UUID_VALIDATION'] ?? '');
        if ($uuid === '' || ($reviewWork['WORK_KIND'] ?? null) !== 'REVIEW'
            || ($reviewWork['UUID_VALIDATION'] ?? null) !== $uuid
            || ($reviewWork['STATUS'] ?? null) !== 'DONE'
            || !preg_match('/^[0-9a-f-]{36}$/D', (string) ($reviewWork['UUID_EVIDENCE'] ?? ''))
            || !preg_match('/^[0-9a-f]{64}$/D', (string) ($reviewWork['PAYLOAD_HASH'] ?? ''))) {
            throw SifException::conflict('UC020b fiscal release requires completed UC116 projection.');
        }
        try {
            $review = json_decode((string) ($reviewWork['PAYLOAD_JSON'] ?? ''), true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) { $review = null; }
        if (!is_array($review)
            || ($review['decision'] ?? null) !== 'APPROVED'
            || ($review['validation'] ?? null) !== $uuid
            || ($review['operation'] ?? null) !== (string)$case['UUID_OPERATION']
            || ($review['subject'] ?? null) !== (string)($case['SUBJECT_PARTY_KEY'] ?? '')
            || ($review['actor'] ?? null) !== (string)$case['VALIDATED_BY']
            || !preg_match('/^[a-f0-9]{64}$/D', (string)($review['content_hash'] ?? ''))) {
            throw SifException::conflict('UC020b fiscal release has an invalid approved review binding.');
        }
        $canonical = json_encode([
            'actor'=>$review['actor'], 'validation'=>$uuid,
            'operation'=>$case['UUID_OPERATION'], 'subject'=>$case['SUBJECT_PARTY_KEY'],
            'decision'=>'APPROVED', 'content_hash'=>$review['content_hash'],
        ], JSON_THROW_ON_ERROR);
        if (!hash_equals((string)$reviewWork['PAYLOAD_HASH'],hash('sha256',$canonical))) {
            throw SifException::conflict('UC020b review journal hash changed.');
        }
        // Prevent premature invoice release if an upstream producer marks the
        // manual review DONE before the WEB projection/receipt is reconciled.
        // Rows must be fetched by trusted server repositories, never supplied
        // from a browser or an untrusted document.
        if (($projectionWork['WORK_KIND'] ?? null) !== 'PRICE_PROJECTION'
            || ($projectionWork['UUID_VALIDATION'] ?? null) !== $uuid
            || ($projectionWork['UUID_EVIDENCE'] ?? null) !== $reviewWork['UUID_EVIDENCE']
            || ($projectionWork['STATUS'] ?? null) !== 'DONE'
            || trim((string)($projectionWork['ACTOR_ID'] ?? '')) === '') {
            throw SifException::conflict('UC020b fiscal release requires a completed WEB projection receipt.');
        }
        $projection = SensitiveDiscountProjectionPayload::decodeVerified(
            $projectionWork['PAYLOAD_JSON'] ?? null,
            $projectionWork['PAYLOAD_HASH'] ?? null,
            SensitiveDiscountProjectionPayload::DONE
        );
        if (($projection['review_sha256'] ?? null) !== $reviewWork['PAYLOAD_HASH']
            || ($projection['actor_sha256'] ?? null) !== hash('sha256',(string)$projectionWork['ACTOR_ID'])) {
            throw SifException::conflict('UC020b completed WEB projection has a different review or actor.');
        }
        $raw = $case['RULE_SNAPSHOT_JSON'] ?? null;
        try {
            $rule = is_string($raw) ? json_decode($raw, true, 32, JSON_THROW_ON_ERROR) : null;
        } catch (\JsonException $exception) {
            $rule = null;
        }
        if (!is_array($rule)
            || ($rule['kind'] ?? null) !== 'SENSITIVE_DOCUMENTARY_PENDING'
            || ($rule['discount_type'] ?? null) !== (string) $case['DISCOUNT_TYPE']
            || ($rule['rule_version'] ?? null) !== ($case['RULE_VERSION'] ?? null)
            || ($rule['public_text'] ?? null) !== 'Descompte aplicat'
            || ($rule['price_applied'] ?? null) !== 'NO'
        ) {
            throw SifException::conflict('UC020b missing trusted documentary rule snapshot.');
        }
        try {
            $gross = DecimalAmount::cents($operation['GROSS_AMOUNT'] ?? null);
            $discount = DecimalAmount::cents($operation['DISCOUNT_AMOUNT'] ?? null);
            $net = DecimalAmount::cents($operation['NET_AMOUNT'] ?? null);
            $resolved = DecimalAmount::cents($case['RESULT_DISCOUNT_AMOUNT'] ?? null);
        } catch (\InvalidArgumentException $exception) {
            throw SifException::conflict('UC020b approved discount requires exact frozen amounts.');
        }
        if ($gross <= 0 || $net <= 0 || $discount <= 0
            || $gross - $discount !== $net || $resolved !== $discount) {
            throw SifException::conflict('UC020b approved discount and frozen operation disagree.');
        }
        // Deliberately no category, evidence reference, private reason,
        // filename or numeric category in any public invoice field.
        return [
            'amount' => DecimalAmount::format($discount),
            'origin' => 'DESCOMPTE',
            'text' => 'Descompte aplicat',
            'mode' => 'AMOUNT',
            'internal_reason' => null,
            'code' => null,
            'id' => null,
            'pct' => null,
        ];
    }

}
