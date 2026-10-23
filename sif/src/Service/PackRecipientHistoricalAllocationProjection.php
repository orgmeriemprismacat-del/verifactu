<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-088: pure lossless projection of SIF invoice-level payment allocations to
 * their commercial UUID_LINE. payment_allocation has no UUID_LINE column.
 *
 * Only ONE commercial line per invoice is unambiguous. Invoices spanning more
 * than one commercial line require a separate, authoritative per-line receipt
 * distribution ledger. Never infer proportions or divide cents heuristically.
 *
 * Input MUST be a complete, locked, validated SIF family; this pure function
 * does not attest source, invoice status, bank evidence, or fiscal entitlement.
 */
final class PackRecipientHistoricalAllocationProjection
{
    private const UUID = '/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D';
    private const MONEY = '/^(?:0|[1-9][0-9]{0,8})\.[0-9]{2}$/D';

    /**
     * @param list<array{uuid_factura:string,uuid_line:string,linked_amount:string}> $invoiceLinks
     * @param list<array{uuid_payment:string,uuid_factura:string,amount:string}> $allocations
     * @return list<array{uuid_payment:string,uuid_factura:string,uuid_line:string,amount:string}>
     */
    public static function expand(array $invoiceLinks, array $allocations): array
    {
        if (!array_is_list($invoiceLinks) || $invoiceLinks === []
            || count($invoiceLinks) > 4000 || !array_is_list($allocations)
            || count($allocations) > 4000) {
            throw SifException::validation('UC088 historical SIF invoice links and allocations required');
        }
        $byInvoice = [];
        $seenLinks = [];
        foreach ($invoiceLinks as $link) {
            $invoice = is_array($link) ? ($link['uuid_factura'] ?? null) : null;
            $line = is_array($link) ? ($link['uuid_line'] ?? null) : null;
            $amount = is_array($link) ? ($link['linked_amount'] ?? null) : null;
            if (!self::uuid($invoice) || !self::uuid($line)
                || !self::money($amount) || $amount === '0.00') {
                throw SifException::conflict('UC088 historical invoice link has invalid identity or amount');
            }
            $unique = $invoice . '|' . $line;
            if (isset($seenLinks[$unique])) {
                throw SifException::conflict('UC088 duplicated commercial invoice line linkage');
            }
            $seenLinks[$unique] = true;
            if (isset($byInvoice[$invoice])) {
                // Even a full receipt for a two-line invoice cannot be safely
                // assigned to one commercial enrollment using this schema.
                throw SifException::conflict(
                    'UC088 multi-line invoice requires verified per-line receipt allocation'
                );
            }
            $byInvoice[$invoice] = ['uuid_line' => $line,
                'covered' => self::cents($amount), 'assigned' => 0];
        }

        $pairs = [];
        $result = [];
        foreach ($allocations as $entry) {
            $payment = is_array($entry) ? ($entry['uuid_payment'] ?? null) : null;
            $invoice = is_array($entry) ? ($entry['uuid_factura'] ?? null) : null;
            $amount = is_array($entry) ? ($entry['amount'] ?? null) : null;
            if (!self::uuid($payment) || !self::uuid($invoice)
                || !self::money($amount) || $amount === '0.00'
                || !isset($byInvoice[$invoice])) {
                throw SifException::conflict('UC088 payment has unlinked or invalid commercial invoice coverage');
            }
            $pair = $payment . '|' . $invoice;
            if (isset($pairs[$pair])) {
                throw SifException::conflict('UC088 duplicated payment-to-invoice allocation');
            }
            $pairs[$pair] = true;
            $cents = self::cents($amount);
            $byInvoice[$invoice]['assigned'] += $cents;
            if ($byInvoice[$invoice]['assigned'] > $byInvoice[$invoice]['covered']) {
                throw SifException::conflict('UC088 historical payments exceed invoice-to-line coverage');
            }
            $result[] = [
                'uuid_payment' => $payment,
                'uuid_factura' => $invoice,
                'uuid_line' => $byInvoice[$invoice]['uuid_line'],
                'amount' => $amount,
            ];
        }
        usort($result, static fn (array $a, array $b): int =>
            strcmp($a['uuid_payment'], $b['uuid_payment'])
                ?: strcmp($a['uuid_factura'], $b['uuid_factura']));
        return $result;
    }

    private static function uuid(mixed $value): bool
    {
        return is_string($value) && preg_match(self::UUID, $value) === 1;
    }

    private static function money(mixed $value): bool
    {
        return is_string($value) && preg_match(self::MONEY, $value) === 1;
    }

    private static function cents(string $amount): int
    {
        [$whole, $fraction] = explode('.', $amount, 2);
        return (int) $whole * 100 + (int) $fraction;
    }
}
