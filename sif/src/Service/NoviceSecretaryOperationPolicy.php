<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Secretary review is independent of the JASOM post-payment promotion. */
final class NoviceSecretaryOperationPolicy
{
    public const REVIEW_SCHEMA = 'UC111_NONPROMOTIONAL_REVIEW_V1';
    public const REVIEW_COMPLETE = 'REVIEW_COMPLETED';

    public static function course(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[A-Z0-9][A-Z0-9_-]{0,79}$/D', $value) !== 1) {
            throw SifException::conflict('Novice enrollment course is invalid.');
        }
        return $value;
    }

    public static function administrative(array $operation): bool
    {
        $course = self::course($operation['PRODUCT_CODE'] ?? null);
        if ($course === 'JASOM') return false;
        $snapshot = json_decode((string) ($operation['PRICE_SNAPSHOT_JSON'] ?? ''), true);
        if (($operation['OPERATION_TYPE'] ?? null) !== 'VALIDATION'
            || ($operation['CLASSIFICATION'] ?? null) !== 'NON_BILLABLE'
            || !is_array($snapshot)
            || ($snapshot['schema'] ?? null) !== self::REVIEW_SCHEMA
            || ($snapshot['course_code'] ?? null) !== $course
            || (string) ($snapshot['enrollment_id'] ?? '') !== (string) ($operation['SOURCE_ID'] ?? '')
            || ($snapshot['promotion_eligible'] ?? null) !== false
            || ($snapshot['payment_enabled'] ?? null) !== false
            || ($snapshot['fiscal_authorized'] ?? null) !== false
            || !empty($operation['UUID_INTENT']) || !empty($operation['UUID_PAYMENT'])
            || !empty($operation['UUID_FACTURA'])) {
            throw SifException::conflict('Non-JASOM review must remain explicitly non-financial.');
        }
        return true;
    }

    public static function assertProjected(array $operation): void
    {
        if (($operation['SOURCE_TYPE'] ?? null) !== 'CURS'
            || ($operation['PRODUCT_TYPE'] ?? null) !== 'CURS') {
            throw SifException::conflict('Novice review enrollment source is invalid.');
        }
        $status = $operation['OPERATION_STATUS'] ?? $operation['STATUS'] ?? null;
        if (self::administrative($operation)) {
            if ($status !== self::REVIEW_COMPLETE) {
                throw SifException::conflict('Non-financial novice review is not completed.');
            }
            return;
        }
        if (!in_array($status, ['READY_FOR_PAYMENT', 'PAYMENT_PENDING', 'INVOICED', 'PAID', 'COMPLETED'], true)) {
            throw SifException::conflict('Novice commercial decision is not projected.');
        }
    }

    public static function recipientResolution(string $course, string $role): string
    {
        self::course($course);
        return $role === 'SECRETARIA' ? 'CONFIGURED_SECRETARY_EMAIL_HASH'
            : ($course === 'JASOM' ? 'LEGACY_JASOM_EMAIL_HASH' : 'LEGACY_ENROLLMENT_EMAIL_HASH');
    }
}
