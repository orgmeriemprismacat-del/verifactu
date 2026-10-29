<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/**
 * A COMMITTED USOC denial is evaluated at denial time, not at DATA_INSC.
 * Used only after UsocDeniedOfferCheckoutProof::load has independently read
 * the authoritative WEB offer + SIF journal (never from browser claims).
 * Generic Alumne PrisMa still uses PrismaStudentDiscountPolicy as before.
 */
final class UsocDeniedPrismaStudentDecisionPolicy
{
    public const RULE_VERSION = 'UC019_DENIED_AP_FROZEN_V1';

    public static function fromProof(array $proof, array $price, array $enrollment): array
    {
        $id = self::id($enrollment['ID'] ?? null);
        $idpag = self::id($enrollment['IDPAG'] ?? null);
        $request = $proof['request_id'] ?? null;
        $source = $price['price_source'] ?? null;
        if (($proof['source'] ?? null) !== 'WEB_USOC_DENIAL_OFFER_AND_SIF_COMMITTED'
            || ($proof['target_type'] ?? null) !== 1
            || self::id($proof['id_insc'] ?? null) !== $id
            || self::id($proof['idpag'] ?? null) !== $idpag
            || !is_array($source)
            || ($price['price_rule_version'] ?? null) !== self::RULE_VERSION
            || !is_string($request)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $request) !== 1
            || ($source['request_id'] ?? null) !== $request
            || self::id($source['id_preu'] ?? null) !== self::id($proof['price_id'] ?? null)) {
            throw SifException::conflict('Denied USOC AP proof does not match immutable price or enrollment');
        }
        foreach (['base_amount','discount_amount','net_amount'] as $field) {
            if (!is_string($proof[$field] ?? null)) {
                throw SifException::conflict('Denied USOC AP price must be exact DECIMAL');
            }
        }
        foreach (['gross_amount','discount_amount','net_amount'] as $field) {
            if (!is_string($price[$field] ?? null)) {
                throw SifException::conflict('Denied USOC AP trusted price must be exact DECIMAL');
            }
        }
        if (!is_string($enrollment['A_PAGAR'] ?? null)) {
            throw SifException::conflict('Denied USOC AP enrollment net must be exact DECIMAL');
        }
        $base = self::cents($proof['base_amount']);
        $discount = self::cents($proof['discount_amount']);
        $net = self::cents($proof['net_amount']);
        if ($base <= 0 || $discount <= 0 || $net <= 0 || $base - $discount !== $net
            || self::cents($price['gross_amount']) !== $base
            || self::cents($price['discount_amount']) !== $discount
            || self::cents($price['net_amount']) !== $net
            || self::cents($enrollment['A_PAGAR']) !== $net) {
            throw SifException::conflict('Denied USOC AP offer price differs from immutable enrollment price');
        }
        return [
            'eligible' => true,
            'discount_type' => 'ALUMNE_PRISMA',
            'rule_version' => self::RULE_VERSION,
            'reason' => 'USOC_DENIAL_OFFER_AT_DECISION_TIME',
            'evidence' => [
                'source_type' => 'USOC_DENIAL_OFFER',
                'source_id' => $id,
                'request_id' => $request,
            ],
        ];
    }

    private static function cents(string $value): int
    {
        try { return DecimalAmount::cents($value); }
        catch (\InvalidArgumentException $e) {
            throw SifException::conflict('Denied USOC AP immutable amount malformed');
        }
    }

    private static function id(mixed $value): int
    {
        if (!is_int($value) && !is_string($value)) {
            throw SifException::conflict('Denied USOC AP identifier invalid');
        }
        $raw = (string) $value;
        if ($raw === '' || !ctype_digit($raw)) {
            throw SifException::conflict('Denied USOC AP identifier invalid');
        }
        $raw = ltrim($raw, '0');
        $max = (string) PHP_INT_MAX;
        if ($raw === '' || strlen($raw) > strlen($max)
            || (strlen($raw) === strlen($max) && strcmp($raw, $max) > 0)) {
            throw SifException::conflict('Denied USOC AP identifier outside integer range');
        }
        return (int) $raw;
    }
}
