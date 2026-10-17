<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/** Pure guard for accepting a rejected documentary discount's replacement offer. */
final class DiscountEvidenceOfferAcceptancePolicy
{
    public static function validate(
        array $case,
        array $enrollment,
        array $projection,
        array $campusBinding,
        string $principalOrigin,
        string $principalId,
        string $requestId
    ): array {
        if (preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $requestId) !== 1) {
            throw SifException::validation('UC116 acceptance request must use UUIDv4.');
        }
        if (!in_array((string)($case['WORK_STATUS'] ?? ''), ['AWAITING_RECONFIRMATION', 'OFFER_ACCEPTED'], true)
            || ($case['DECISION'] ?? null) !== 'REJECTED'
            || ($case['SOURCE_TYPE'] ?? null) !== 'UC116_DOC'
            || ($case['CLASSIFICATION'] ?? null) !== 'NON_BILLABLE'
            || (string)($case['UUID_INTENT'] ?? '') !== ''
            || (string)($case['UUID_FACTURA'] ?? '') !== ''
            || !ctype_digit((string)($case['SOURCE_ID'] ?? ''))
            || (string)($enrollment['ID'] ?? '') !== (string)$case['SOURCE_ID']
            || (string)($projection['UUID_VALIDATION'] ?? '') !== (string)($case['UUID_VALIDATION'] ?? '')
            || (string)($projection['REQUEST_ID'] ?? '') !== (string)($case['REQUEST_ID'] ?? '')
            || (string)($projection['ID_INSC'] ?? '') !== (string)($enrollment['ID'] ?? '')
            || (string)($projection['IDPAG'] ?? '') !== (string)($enrollment['IDPAG'] ?? '')
            || (string)($projection['DECISION'] ?? '') !== 'REJECTED') {
            throw SifException::conflict('UC116 acceptance does not match a rejected case.');
        }
        $sourceType=(int)($projection['ORIGINAL_TYPE'] ?? -1);
        $targetType=(int)($projection['TARGET_TYPE'] ?? -1);
        if (!in_array($sourceType, [5,6,7,8], true) || !in_array($targetType, [0,1], true)
            || !in_array((string)($enrollment['INSC CURS'] ?? ''), ['0','1'], true)
            || (string)($enrollment['GENERAT'] ?? '') !== '0'
            || trim((string)($enrollment['FACTURA_RELACIONADA'] ?? '')) !== ''
            || self::cents($enrollment['PAGAMENT'] ?? null) !== 0) {
            throw SifException::conflict('UC116 enrollment is not eligible for reconfirmation.');
        }
        $username=(string)($enrollment['USUARI'] ?? '');
        if ($username === '' || $username === '0' || (string)($campusBinding['WEB_OWNER_SNAPSHOT'] ?? '') !== $username
            || (string)($campusBinding['IDPAG_SNAPSHOT'] ?? '') !== (string)$enrollment['IDPAG']
            || (string)($campusBinding['ENROLLMENT_ID'] ?? '') !== (string)$enrollment['ID']
            || ($campusBinding['STATUS'] ?? null) !== 'VERIFIED'
            || empty($campusBinding['VERIFIED_AT']) || empty($campusBinding['VERIFIED_BY'])
            || ($campusBinding['REVOKED_AT'] ?? null) !== null
            || !hash_equals((string)($campusBinding['MOODLE_ORIGIN'] ?? ''), $principalOrigin)
            || (string)($campusBinding['MOODLE_USER_ID'] ?? '') !== $principalId) {
            throw SifException::forbidden('UC116 acceptance requires the current verified campus owner.');
        }
        $document=strtoupper((string)preg_replace('/[\s.\-]+/u','',trim((string)($enrollment['DNI'] ?? ''))));
        if ($document === '' || !hash_equals((string)($case['SUBJECT_PARTY_KEY'] ?? ''),
                'legacy-dni-sha256:' . hash('sha256',$document))
            || (string)($enrollment['CURS'] ?? '') !== (string)($case['PRODUCT_CODE'] ?? '')
            || ((string)($enrollment['ANY'] ?? '') . '/' . str_pad((string)($enrollment['MES'] ?? ''),2,'0',STR_PAD_LEFT))
               !== (string)($case['PRODUCT_EDITION'] ?? '')) {
            throw SifException::conflict('UC116 documentary person/course has changed.');
        }
        $original=self::cents($projection['ORIGINAL_AMOUNT'] ?? null);
        $target=self::cents($projection['TARGET_AMOUNT'] ?? null);
        $base=self::cents($projection['BASE_AMOUNT'] ?? null);
        if ($original <= 0 || $base <= 0 || $target <= 0 || $target > $base
            || ($targetType === 0 && $target !== $base)
            || ($targetType === 1 && $target >= $base)) {
            throw SifException::conflict('UC116 replacement price is inconsistent.');
        }
        $requestHash=hash('sha256', $requestId);
        $state=(string)($projection['STATE'] ?? '');
        if ($state === 'ACCEPTED') {
            if (!hash_equals((string)($projection['ACCEPTANCE_REQUEST_HASH'] ?? ''), $requestHash)
                || (string)($enrollment['TIPUS_DESC'] ?? '') !== (string)$targetType
                || (string)($enrollment['VALID_DESC'] ?? '') !== '1'
                || self::cents($enrollment['A_PAGAR'] ?? null) !== $target
                || empty($projection['ACCEPTED_AT'])) {
                throw SifException::conflict('UC116 accepted offer replay is inconsistent.');
            }
            return ['state'=>'ACCEPTED','target_type'=>$targetType,'target_amount'=>DecimalAmount::format($target),
                'request_hash'=>$requestHash,'idempotency_reused'=>true];
        }
        if ($state !== 'AWAITING_RECONFIRMATION'
            || (string)($enrollment['TIPUS_DESC'] ?? '') !== (string)$sourceType
            || (string)($enrollment['VALID_DESC'] ?? '') !== '0'
            || self::cents($enrollment['A_PAGAR'] ?? null) !== $original
            || ($projection['ACCEPTED_AT'] ?? null) !== null
            || ($projection['ACCEPTANCE_REQUEST_HASH'] ?? null) !== null) {
            throw SifException::conflict('UC116 document offer has already changed.');
        }
        return ['state'=>'AWAITING_RECONFIRMATION','target_type'=>$targetType,
            'target_amount'=>DecimalAmount::format($target),'request_hash'=>$requestHash,'idempotency_reused'=>false];
    }

    public static function cents(mixed $value): int
    {
        if (!is_string($value) && !is_int($value)) {
            throw SifException::conflict('UC116 acceptance requires exact money.');
        }
        try {return DecimalAmount::cents($value);}
        catch (\Throwable $failure) {throw SifException::conflict('UC116 acceptance requires exact money.');}
    }
}