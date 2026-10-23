<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Preserve the original manual/transfer CHARGE origin when WEB is projected.
 * A transport ACK plus invoice allocation cannot replace the persisted
 * payment method and external bank/reference identity.
 *
 * Pure: no SQL, payment retry, WEB mutation or HTTP transport.
 */
final class Uc002PostcommitReceiptSourceGuard
{
    public static function assertPayload(array $payload): void
    {
        $method = $payload['method'] ?? null;
        $reference = $payload['reference'] ?? null;
        if (($payload['movement_type'] ?? null) !== 'CHARGE'
            || !in_array($method, ['MANUAL', 'TRANSFERENCIA'], true)
            || !is_string($reference) || trim($reference) === ''
            || strlen($reference) > 120
        ) {
            throw SifException::conflict('UC002 projection requires exact ordinary receipt source');
        }
        if ($method === 'TRANSFERENCIA'
            && (!is_string($payload['bank'] ?? null)
                || trim($payload['bank']) === ''
                || strlen($payload['bank']) > 120)) {
            throw SifException::conflict('UC002 transfer projection requires exact bank source');
        }
        if (array_key_exists('bank', $payload) && $payload['bank'] !== null
            && (!is_string($payload['bank'])
                || strlen($payload['bank']) > 120)) {
            throw SifException::conflict('UC002 projection bank metadata is invalid');
        }
    }

    public static function assertPersisted(array $row, array $payload): void
    {
        self::assertPayload($payload);
        if (($row['METODE'] ?? null) !== $payload['method']
            || ($row['REFERENCIA_BANCARIA'] ?? null) !== $payload['reference']
            || (array_key_exists('bank', $payload)
                && $payload['bank'] !== null
                && ($row['BANK_NAME'] ?? null) !== $payload['bank'])
        ) {
            throw SifException::conflict('UC002 confirmed receipt source differs from original command');
        }
    }
}
