<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Read-only candidate contract for #1986 invoice-scoped transfers.
 * A manifest is a proposal, NOT fiscal approval, ownership or a reservation.
 * No runtime consumer may use it to bypass the existing REVIEW guard.
 */
final class TransitionalEnrollmentInvoiceScopePlan
{
    public static function prepare(
        int $origin, int $destination, string $sourceInvoice, string $destinationInvoice,
        string $operationKey, int $expectedCents, array $parts, array $attributions
    ): array {
        if ($origin <= 0 || $destination <= 0 || $origin === $destination
            || !self::uuid($sourceInvoice) || !self::uuid($destinationInvoice)
            || $sourceInvoice === $destinationInvoice
            || $operationKey === '' || trim($operationKey) !== $operationKey
            || strlen($operationKey) > 160 || preg_match('/[\x00-\x1f\x7f]/', $operationKey)
            || $expectedCents <= 0 || $expectedCents > 999999999999
            || $parts === [] || count($parts) > 256) {
            throw new \DomainException('REVIEW: invalid invoice scope proposal');
        }
        ksort($parts, SORT_STRING);
        $lots = [];
        $rootIdentities = [];
        $total = 0;
        foreach ($parts as $lot => $cents) {
            $a = $attributions[$lot] ?? null;
            if (!self::uuid($lot) || !is_int($cents) || $cents <= 0
                || $cents > $expectedCents - $total || !is_array($a)
                || ($a['current_invoice_uuid'] ?? null) !== $sourceInvoice
                || !is_int($a['remaining_cents'] ?? null)
                || $a['remaining_cents'] < $cents || $a['remaining_cents'] > 999999999999
                || !self::uuid($a['root_movement_uuid'] ?? null)
                || !self::uuid($a['uuid_payment'] ?? null)
                || !self::uuid($a['uuid_factura'] ?? null)
                || !is_int($a['line_id'] ?? null) || $a['line_id'] <= 0
                || !is_int($a['root_enrollment_id'] ?? null) || $a['root_enrollment_id'] <= 0) {
                throw new \DomainException('REVIEW: missing or divergent invoice-scoped lot');
            }
            $identity = [
                'uuid_payment' => $a['uuid_payment'],
                'original_invoice_uuid' => $a['uuid_factura'],
                'original_line_id' => $a['line_id'],
                'root_enrollment_id' => $a['root_enrollment_id'],
            ];
            $root = $a['root_movement_uuid'];
            if (isset($rootIdentities[$root]) && $rootIdentities[$root] !== $identity) {
                throw new \DomainException('REVIEW: inconsistent physical receipt identity');
            }
            $rootIdentities[$root] = $identity;
            $lots[$lot] = [
                'root_movement_uuid' => $root,
                'current_invoice_uuid' => $sourceInvoice,
                'remaining_cents' => $a['remaining_cents'],
                'transfer_cents' => $cents,
            ] + $identity;
            $total += $cents;
        }
        if ($total !== $expectedCents || count($rootIdentities) > 100) {
            throw new \DomainException('REVIEW: incomplete invoice scope proposal');
        }
        $manifest = [
            'version' => 1,
            'source_enrollment_id' => $origin,
            'target_enrollment_id' => $destination,
            'source_invoice' => $sourceInvoice,
            'destination_invoice' => $destinationInvoice,
            'operation_key' => $operationKey,
            'amount_cents' => $total,
            'lots' => $lots,
        ];
        return [
            'status' => 'REVIEW',
            'manifest' => $manifest,
            'manifest_sha256' => hash('sha256', json_encode($manifest, JSON_THROW_ON_ERROR)),
        ];
    }

    private static function uuid(mixed $id): bool
    {
        return is_string($id)
            && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $id) === 1;
    }
}
