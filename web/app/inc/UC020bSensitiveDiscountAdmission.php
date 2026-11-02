<?php

declare(strict_types=1);

/**
 * UC-020b safety boundary. No verified UC-116 evidence/decision or trusted
 * sensitive pricing contract is wired to the historical WEB writer.
 * Do not infer approval from an existing price in the discounts table.
 */
final class UC020bSensitiveDiscountAdmission
{
    /** @return int|null HTTP rejection status or null for existing guards. */
    public static function rejectionStatus(mixed $rawType): ?int
    {
        if ((!is_string($rawType) && !is_int($rawType))
            || preg_match('/^(0|[1-9][0-9]{0,2})$/D', (string) $rawType) !== 1
        ) {
            return 422;
        }

        return in_array((int) $rawType, [5, 6, 7, 8], true) ? 503 : null;
    }
}
