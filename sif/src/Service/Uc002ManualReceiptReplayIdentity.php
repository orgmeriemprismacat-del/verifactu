<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Fail closed on a claimed ordinary INTRANET receipt whose method, channel or
 * existing external identity contradicts the original durable CHARGE.
 * PaymentRepository has already locked/verified the receipt claim; an empty
 * legacy metadata column may receive an additional verified alias, but a
 * nonempty original value cannot be replaced by another value.
 * Runs before claiming any additional aliases. No fiscal mutation here.
 */
final class Uc002ManualReceiptReplayIdentity
{
    public static function assert(array $payload, array $existing): void
    {
        if (($payload['source_channel'] ?? null) !== 'INTRANET'
            || !in_array($payload['method'] ?? null, ['MANUAL', 'TRANSFERENCIA'], true)
            || ($payload['movement_type'] ?? null) !== 'CHARGE') {
            return; // Dedicated channels retain their own identity contracts.
        }
        if (($existing['SOURCE_CHANNEL'] ?? null) !== 'INTRANET'
            || ($existing['METODE'] ?? null) !== $payload['method']) {
            throw SifException::conflict('UC002 replay payment source or method changed');
        }
        $identified = false;
        foreach (['reference' => 'REFERENCIA_BANCARIA',
                  'provider_ref' => 'PROVIDER_REF', 'ds_order' => 'DS_ORDER'] as $incoming => $stored) {
            $value = $payload[$incoming] ?? null;
            if ($value !== null && !is_string($value)) {
                throw SifException::conflict('UC002 replay has invalid external receipt identity');
            }
            if (!is_string($value) || trim($value) === '') continue;
            $identified = true;
            $previous = $existing[$stored] ?? null;
            if ($previous !== null && $previous !== '' && $previous !== $value) {
                throw SifException::conflict('UC002 replay changes a persisted external receipt identifier');
            }
        }
        if (!$identified) {
            throw SifException::conflict('UC002 replay has no traceable external receipt');
        }
        $bank = $payload['bank'] ?? null;
        if ($payload['method'] === 'TRANSFERENCIA') {
            if (!is_string($bank) || trim($bank) === ''
                || ($existing['BANK_NAME'] ?? null) !== $bank) {
                throw SifException::conflict('UC002 bank transfer replay differs from original bank');
            }
        } elseif ($bank !== null
            && (!is_string($bank) || (trim($bank) !== ''
                && ($existing['BANK_NAME'] ?? null) !== $bank))) {
            throw SifException::conflict('UC002 manual replay bank metadata changed');
        }
    }
}
