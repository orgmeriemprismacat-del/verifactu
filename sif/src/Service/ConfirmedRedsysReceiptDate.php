<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Transaction date from the signature-verified provider envelope, never callback arrival. */
final class ConfirmedRedsysReceiptDate
{
    public function fromNotification(array $notification): ?string
    {
        $raw = json_decode((string) ($notification['RAW_PAYLOAD_JSON'] ?? ''), true);
        if (!is_array($raw) || !isset($raw['redsys']['merchant_parameters'])) { return null; }
        $encoded = $raw['redsys']['merchant_parameters'];
        if (!is_string($encoded) || (int) ($notification['SIGNATURE_VALID'] ?? 0) !== 1
            || ($notification['STATUS'] ?? '') !== 'VALIDATED'
            || !hash_equals((string) ($notification['PAYLOAD_HASH'] ?? ''), hash('sha256', $encoded))) {
            throw SifException::conflict('Provider date is not bound to the verified callback');
        }
        $json = base64_decode(strtr($encoded, '-_', '+/'), true);
        $fields = is_string($json) ? json_decode($json, true) : null;
        if (!is_array($fields)) { throw SifException::conflict('Invalid provider date envelope'); }
        $fields = array_change_key_case($fields, CASE_LOWER);
        if (($fields['ds_order'] ?? '') !== ($notification['DS_ORDER'] ?? '')) {
            throw SifException::conflict('Provider date belongs to another receipt');
        }
        $date = rawurldecode((string) ($fields['ds_date'] ?? ''));
        $time = rawurldecode((string) ($fields['ds_hour'] ?? ''));
        if ($date === '' || $time === '') { return null; }
        $value = $date . ' ' . $time;
        $parsed = \DateTimeImmutable::createFromFormat('!d/m/Y H:i', $value, new \DateTimeZone('Europe/Madrid'));
        if ($parsed === false || $parsed->format('d/m/Y H:i') !== $value) {
            throw SifException::conflict('Invalid signed Redsys transaction date');
        }
        return $parsed->format('Y-m-d H:i:s');
    }
}
