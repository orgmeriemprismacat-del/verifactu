<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Trusted PAY -> SIF confirmation payload. Validated again after signed API
 * authentication. The legal invoice recipient and declared payer stay separate.
 */
final class CourseBillingConfirmationPolicy
{
    public static function normalize(mixed $input): array
    {
        if (!is_array($input) || !is_array($input['billing'] ?? null)
            || !is_array($input['payer'] ?? null)) {
            throw SifException::validation('UC014 billing confirmation is required');
        }

        $billing = self::normalizeBilling($input['billing']);

        $payer = $input['payer'];
        $payerName = $payer['name'] ?? null;
        $payerDocument = $payer['document'] ?? null;
        if (!is_string($payerName) || !is_string($payerDocument)
            || (string) ($payer['source'] ?? '') !== 'PAY_CHECKOUT_DECLARED') {
            throw SifException::validation('Invalid UC014 declared payer');
        }
        $payerName = trim($payerName);
        $payerDocument = strtoupper(trim($payerDocument));
        $payerCharacters = preg_match_all('/./us', $payerName);
        if (!is_int($payerCharacters) || $payerCharacters < 2 || $payerCharacters > 150
            || preg_match('/[^\p{Z}\p{C}]/u', $payerName) !== 1
            // Embedded bidi/zero-width controls and XML noncharacters are
            // unsafe even if other visible letters are present.
            || preg_match('/\p{Cf}/u', $payerName) === 1
            || preg_match('/\A[\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]+\z/uD', $payerName) !== 1
            || preg_match('/[\x00-\x1F\x7F<>]/', $payerName)
            // Exact PAY declared-payer format parity, independent of the
            // recipient's NIF/IDOtro classification and fiscal entitlement.
            || !preg_match('/^[A-Z0-9.\/\- ]{3,30}$/D', $payerDocument)) {
            throw SifException::validation('Invalid UC014 declared payer');
        }

        $rawTime = $input['confirmed_at'] ?? null;
        if (!is_string($rawTime) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $rawTime)) {
            throw SifException::validation('UC014 billing confirmation time is required');
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $rawTime, new \DateTimeZone('UTC'));
        if (!$date instanceof \DateTimeImmutable || $date->format('Y-m-d\TH:i:s\Z') !== $rawTime
            || $date->getTimestamp() > time() + 60
            || $date->getTimestamp() < time() - 1800) {
            throw SifException::conflict('UC014 billing confirmation expired or invalid');
        }

        return [
            'billing' => $billing,
            'payer' => [
                'name' => $payerName,
                'document' => $payerDocument,
                'source' => 'PAY_CHECKOUT_DECLARED',
            ],
            'confirmed_at' => $rawTime,
        ];
    }

    /** Fiscal recipient validation shared with authorized manual gift preparation; no payer or checkout timestamp inferred. */
    public static function normalizeBilling(array $input): array
    {
        $declaredBilling = FiscalRecipientIdentificationBoundary::normalizeForCheckout($input);
        $billing = [];
        foreach ([
            'name' => [2, 120], 'nif' => [1, 80], 'address' => [3, 180],
            'cp' => [2, 20], 'city' => [2, 100], 'province' => [0, 100],
            'country' => [2, 2], 'email' => [3, 190],
        ] as $key => [$min, $max]) {
            $value = $declaredBilling[$key] ?? null;
            if (!is_string($value)) {
                throw SifException::validation('Invalid UC014 billing ' . $key);
            }
            $value = trim($value);
            // Limits on the fiscal form and AEAT XML are Unicode characters,
            // not UTF-8 bytes. preg_match_all works in PHP without mbstring.
            $characters = preg_match_all('/./us', $value);
            if (!is_int($characters) || $characters < $min || $characters > $max
                || preg_match('//u', $value) !== 1
                // Unicode separators and control/format/private-use/unassigned-only
                // text cannot identify a fiscal field; parity with UC-069 operator.
                // Keep legitimate accented text; never infer postal values.
                || ($value !== '' && preg_match('/[^\p{Z}\p{C}]/u', $value) !== 1)
                // UC-069 operator parity: embedded bidi/zero-width Unicode is
                // unsafe even when the rest of the fiscal text is visible.
                || preg_match('/\p{Cf}/u', $value) === 1
                // Match the immutable UC087 XML 1.0 text boundary before a
                // signed PAY -> SIF intent is ever created. A visible name
                // containing U+FFFE is not a renderable fiscal recipient.
                || ($value !== '' && preg_match(
                    '/\A[\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]+\z/uD',
                    $value
                ) !== 1)
                || preg_match('/[\x00-\x1F\x7F<>]/', $value)) {
                throw SifException::validation('Invalid UC014 billing ' . $key);
            }
            $billing[$key] = $value;
        }
        foreach (['id_type', 'id_country'] as $field) {
            if (array_key_exists($field, $declaredBilling)) $billing[$field] = $declaredBilling[$field];
        }
        $billing['country'] = strtoupper($billing['country']);
        // UC-128: frontera signada; mateixa validació mínima que PAY.
        if ($billing['country'] === 'ES' && preg_match('/[^\p{Z}\p{C}]/u', $billing['province']) !== 1) {
            throw SifException::validation('Invalid UC014 billing province');
        }
        if (!preg_match('/^[A-Z]{2}$/D', $billing['country'])
            || filter_var($billing['email'], FILTER_VALIDATE_EMAIL) === false) {
            throw SifException::validation('Invalid UC014 fiscal document or email');
        }

        return $billing;
    }

    public static function assertSameFrozen(array $storedSnapshot, array $confirmation): void
    {
        $expected = $confirmation['billing'];
        $stored = $storedSnapshot['confirmed_billing'] ?? null;
        $payer = $storedSnapshot['declared_payer'] ?? null;
        // MySQL's native JSON representation may reorder object keys.
        // Canonicalize keys only; fiscal values and their types stay exact.
        $canonical = static function (mixed $value) use (&$canonical): mixed {
            if (!is_array($value)) return $value;
            if (!array_is_list($value)) ksort($value, SORT_STRING);
            foreach ($value as $key => $item) $value[$key] = $canonical($item);
            return $value;
        };
        if (!is_array($stored) || !is_array($payer)
            || $canonical($stored) !== $canonical($expected)
            || $canonical($payer) !== $canonical($confirmation['payer'])) {
            throw SifException::conflict(
                'UC014 Redsys pending intent has a different confirmed fiscal recipient or payer; reconcile first'
            );
        }
    }
}
