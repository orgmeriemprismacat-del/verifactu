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
    public function fromApprovedSnapshot(array $case, array $operation): array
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
