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

        $billing = [];
        foreach ([
            'name' => [2, 150], 'nif' => [5, 20], 'address' => [3, 180],
            'cp' => [2, 20], 'city' => [2, 100], 'province' => [0, 100],
            'country' => [2, 2], 'email' => [3, 190],
        ] as $key => [$min, $max]) {
            $value = $input['billing'][$key] ?? null;
            if (!is_string($value)) {
                throw SifException::validation('Invalid UC014 billing ' . $key);
            }
            $value = trim($value);
            if (strlen($value) < $min || strlen($value) > $max
                || preg_match('/[\x00-\x1F\x7F<>]/', $value)) {
                throw SifException::validation('Invalid UC014 billing ' . $key);
            }
            $billing[$key] = $value;
        }
        $billing['nif'] = strtoupper(preg_replace('/[\s.\-]/', '', $billing['nif']));
        $billing['country'] = strtoupper($billing['country']);
        if (!preg_match('/^[A-Z0-9]{5,20}$/D', $billing['nif'])
            || !preg_match('/^[A-Z]{2}$/D', $billing['country'])
            || filter_var($billing['email'], FILTER_VALIDATE_EMAIL) === false) {
            throw SifException::validation('Invalid UC014 fiscal document or email');
        }

        $payer = $input['payer'];
        $payerName = $payer['name'] ?? null;
        $payerDocument = $payer['document'] ?? null;
        if (!is_string($payerName) || !is_string($payerDocument)
            || (string) ($payer['source'] ?? '') !== 'PAY_CHECKOUT_DECLARED') {
            throw SifException::validation('Invalid UC014 declared payer');
        }
        $payerName = trim($payerName);
        $payerDocument = strtoupper(trim($payerDocument));
        if (strlen($payerName) < 2 || strlen($payerName) > 150
            || preg_match('/[\x00-\x1F\x7F<>]/', $payerName)
            || !preg_match('/^[A-Z0-9.\- ]{5,30}$/D', $payerDocument)) {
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
