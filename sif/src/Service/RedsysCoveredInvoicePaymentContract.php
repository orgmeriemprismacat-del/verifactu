<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Pure UC-003 / UC-004 Redsys payment contract.
 * No DB mutation; covered-invoice lookup, locks, allocation, and idempotent
 * economic posting must happen separately within one authoritative SIF tx.
 */
final class RedsysCoveredInvoicePaymentContract
{
    public function build(
        array $invoicePayload,
        string $uuidFactura,
        string $dsOrder,
        array $snapshot
    ): array {
        $payment = $invoicePayload['payment'] ?? null;
        if (!is_array($payment)) {
            throw SifException::validation('Validated Redsys payload has no payment block');
        }

        $order = trim((string) ($payment['ds_order'] ?? ''));
        if ($order === '' || $order !== trim($dsOrder)) {
            throw SifException::conflict('Redsys order mismatch for covered invoice');
        }

        $amount = $this->positiveMoney(
            $payment['amount'] ?? null,
            'Invalid Redsys covered-invoice payment amount'
        );
        $snapshotAmount = $this->snapshotPaymentAmount($snapshot);
        if ($amount !== $snapshotAmount) {
            throw SifException::conflict(
                'Validated Redsys amount does not match the frozen intent snapshot'
            );
        }

        $movementType = strtoupper(trim((string) ($payment['movement_type'] ?? '')));
        $method = strtoupper(trim((string) ($payment['method'] ?? '')));
        $sourceChannel = strtoupper(trim((string) ($payment['source_channel'] ?? '')));
        if ($movementType !== 'CHARGE' || $method !== 'REDSYS' || $sourceChannel !== 'REDSYS') {
            throw SifException::conflict(
                'Covered Redsys payment requires CHARGE/REDSYS/REDSYS semantics'
            );
        }

        if (!array_key_exists('movement_date', $payment)
            || trim((string) $payment['movement_date']) === ''
        ) {
            throw SifException::validation(
                'Covered Redsys payment requires deterministic movement_date'
            );
        }
        $movementDate = trim((string) $payment['movement_date']);

        $canonicalKey = 'PAYMENT|REDSYS|ORDER:' . $dsOrder;
        if (trim((string) ($payment['idempotency_key'] ?? '')) !== $canonicalKey) {
            throw SifException::conflict(
                'Covered Redsys payment requires the canonical DS_ORDER idempotency key'
            );
        }
        if (trim((string) ($payment['provider_ref'] ?? '')) !== $order) {
            throw SifException::conflict(
                'Covered Redsys payment provider_ref must match DS_ORDER'
            );
        }

        $idpag = $this->positiveInt(
            $payment['idpag'] ?? null,
            'Invalid Redsys covered-invoice IDPAG'
        );
        if ($idpag !== $this->snapshotIdpag($snapshot)) {
            throw SifException::conflict(
                'Covered Redsys payment IDPAG does not match the frozen intent snapshot'
            );
        }

        return [
            'idempotency_key' => $canonicalKey,
            'movement_type' => $movementType,
            'method' => $method,
            'source_channel' => $sourceChannel,
            'amount' => $amount,
            'movement_date' => $movementDate,
            'provider_ref' => $order,
            'ds_order' => $order,
            'idpag' => $idpag,
            'reference' => $payment['reference'] ?? null,
            'notes' => $payment['notes']
                ?? 'UC-003 Redsys payment applied to UC-004 invoice',
            'allocations' => [[
                'uuid_factura' => $uuidFactura,
                'amount' => $amount,
                'allocation_type' => $payment['allocation_type'] ?? 'INVOICE_PAYMENT',
            ]],
        ];
    }

    private function snapshotIdpag(array $snapshot): int
    {
        $inscription = $snapshot['inscription'] ?? null;
        $raw = is_array($inscription)
            ? ($inscription['IDPAG'] ?? $inscription['idpag'] ?? null)
            : null;

        return $this->positiveInt($raw, 'Missing frozen Redsys IDPAG');
    }

    private function positiveInt(mixed $value, string $message): int
    {
        $raw = trim((string) $value);
        if ($raw === '' || !ctype_digit($raw) || (int) $raw <= 0) {
            throw SifException::validation($message);
        }

        return (int) $raw;
    }

    private function snapshotPaymentAmount(array $snapshot): string
    {
        $payment = $snapshot['payment'] ?? null;
        $raw = is_array($payment) ? ($payment['amount'] ?? null) : null;

        return $this->positiveMoney($raw, 'Missing frozen Redsys payment amount');
    }

    private function positiveMoney(mixed $value, string $message): string
    {
        $raw = trim(str_replace(',', '.', (string) $value));
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::validation($message);
        }

        $amount = $this->amount($this->unsignedCents($raw));
        if ($amount === '0.00') {
            throw SifException::validation($message);
        }

        return $amount;
    }

    private function unsignedCents(string $value): int
    {
        [$euros, $decimals] = array_pad(explode('.', $value, 2), 2, '');

        return (int) $euros * 100 + (int) str_pad($decimals, 2, '0');
    }

    private function amount(int $cents): string
    {
        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
