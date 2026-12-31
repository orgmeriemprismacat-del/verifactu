<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use RuntimeException;

/** Preserve the public denial; classify only a fixed, non-identifying DEV log reason. */
final class HistoricalPaymentScopeException extends RuntimeException
{
    private const REASONS = [
        'SCOPE_MEMBER_ID_INVALID',
        'SCOPE_NO_ROWS',
        'SCOPE_ROW_LIMIT',
        'SCOPE_DUPLICATE_MEMBER',
        'SCOPE_UNSUPPORTED_PRODUCT',
        'SCOPE_MIXED_PRODUCTS',
        'SCOPE_ROUTE_MISMATCH',
        'SCOPE_COURSE_NOT_UNIQUE',
        'SCOPE_INACTIVE',
        'SCOPE_INSUFFICIENT_ACTIVE_MEMBERS',
        'SCOPE_CANDIDATE_DISABLED',
        'SCOPE_CANDIDATE_SHAPE',
        'SCOPE_GIFT_NOT_FOUND',
        'SCOPE_GIFT_NOT_UNIQUE',
        'SCOPE_GIFT_CODE_MISMATCH',
        'SCOPE_SIGNED_PRODUCT_MISMATCH',
    ];

    private string $reason;

    public function __construct(string $reason)
    {
        parent::__construct('HISTORICAL_SCOPE_INVALID');
        $this->reason = in_array($reason, self::REASONS, true) ? $reason : 'SCOPE_INVALID';
    }

    public function diagnosticReason(): string
    {
        return $this->reason;
    }
}
