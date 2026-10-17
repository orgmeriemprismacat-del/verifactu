<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/**
 * Pure frozen source for the ordinary offer after a failed USOC validation.
 * This is not an intent authorization. The dedicated PAY producer must still
 * require buyer confirmation and SIF ledger/fiscal locking and checks.
 */
final class UsocDeniedOrdinaryPricePolicy
{
    public const RULE_VERSION = 'UC019_DENIED_ORDINARY_FROZEN_V1';

    public static function fromProof(array $proof, array $trustedContext): array
    {
        $enrollment = $trustedContext['inscription'] ?? null;
        $course = $trustedContext['course'] ?? null;
        if (!is_array($enrollment) || !is_array($course)) {
            throw SifException::conflict('Denied ordinary offer needs an authoritative enrollment context');
        }
        $requestId = $proof['request_id'] ?? null;
        if (($proof['source'] ?? null) !== 'WEB_USOC_DENIAL_OFFER_AND_SIF_COMMITTED'
            || ($proof['target_type'] ?? null) !== 0
            || !is_string($requestId)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $requestId) !== 1
            || self::id($proof['id_insc'] ?? null) !== self::id($enrollment['ID'] ?? null)
            || self::id($proof['idpag'] ?? null) !== self::id($enrollment['IDPAG'] ?? null)
            || self::id($proof['price_id'] ?? null) !== self::id($course['ID_PREU'] ?? null)
            || self::state($enrollment['TIPUS_DESC'] ?? null) !== 0
            || self::state($enrollment['VALID_DESC'] ?? null) !== 2
            || (array_key_exists('USOC_PAYMENT_MODEL', $enrollment)
                && $enrollment['USOC_PAYMENT_MODEL'] !== null)) {
            throw SifException::conflict('Denied ordinary offer cannot authorize another discount or payer');
        }
        foreach (['base_amount','discount_amount','net_amount'] as $field) {
            if (!is_string($proof[$field] ?? null)) {
                throw SifException::conflict('Denied ordinary offer amount must be a persisted decimal');
            }
        }
        if (!is_string($enrollment['A_PAGAR'] ?? null)) {
            throw SifException::conflict('Denied ordinary enrollment must have exact payable');
        }
        try {
            $base=DecimalAmount::cents($proof['base_amount']);
            $discount=DecimalAmount::cents($proof['discount_amount']);
            $net=DecimalAmount::cents($proof['net_amount']);
            $payable=DecimalAmount::cents($enrollment['A_PAGAR']);
        } catch (\InvalidArgumentException $exception) {
            throw SifException::conflict('Denied ordinary offer contains invalid cents');
        }
        if ($base <= 0 || $net !== $base || $discount !== 0 || $payable !== $net) {
            throw SifException::conflict('Denied ordinary offer has inconsistent full course amount');
        }
        return [
            'origin'=>'DENIED_USOC_ORDINARY',
            'price_rule_version'=>self::RULE_VERSION,
            'request_id'=>$requestId,
            'id_insc'=>self::id($enrollment['ID']),
            'idpag'=>self::id($enrollment['IDPAG']),
            'price_id'=>self::id($course['ID_PREU']),
            'base_amount'=>DecimalAmount::format($base),
            'discount_amount'=>'0.00',
            'net_amount'=>DecimalAmount::format($net),
            'entity_amount'=>'0.00',
        ];
    }

    private static function state(mixed $value): int
    {
        if (is_int($value) && $value >= 0 && $value <= 9) return $value;
        if (is_string($value) && $value !== '' && ctype_digit($value)) {
            $n=ltrim($value,'0');
            if ($n==='') return 0;
            if (strlen($n)===1) return (int)$n;
        }
        throw SifException::conflict('Denied ordinary discount state malformed');
    }

    private static function id(mixed $value): int
    {
        if (!is_int($value) && !is_string($value)) {
            throw SifException::conflict('Denied ordinary identifier must be exact');
        }
        $digits=(string)$value;
        if ($digits==='' || !ctype_digit($digits)) {
            throw SifException::conflict('Denied ordinary identifier invalid');
        }
        $digits=ltrim($digits,'0');$max=(string)PHP_INT_MAX;
        if ($digits==='' || strlen($digits)>strlen($max)
            || (strlen($digits)===strlen($max) && strcmp($digits,$max)>0)) {
            throw SifException::conflict('Denied ordinary identifier outside integer range');
        }
        return (int)$digits;
    }
}
