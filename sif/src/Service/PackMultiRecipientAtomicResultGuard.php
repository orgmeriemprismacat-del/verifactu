<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * PURE invariant guard for a proposed multi-recipient PACK settlement.
 *
 * Inputs must be reread from SIF INSIDE the same open transaction after
 * creating all new F1 and exactly one CHARGE. Never authorizes/replaces those
 * writes itself. A broken proposed result must abort the owning transaction.
 */
final class PackMultiRecipientAtomicResultGuard
{
    public static function assertMatches(array $plan, array $newInvoices, array $payment, array $lots): void
    {
        $uuidOperation = self::uuid($plan['uuid_operation'] ?? null);
        $expectedAmount = self::cents($plan['receipt_amount'] ?? null);
        $order = $plan['ds_order'] ?? null;
        $idpag = $plan['idpag'] ?? null;
        if ($expectedAmount <= 0 || ($plan['currency'] ?? null) !== 'EUR'
            || !is_string($order)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || !is_int($idpag) || $idpag <= 0
            || ($plan['required_charge_count'] ?? null) !== 1
            || !is_array($plan['new_invoice_partitions'] ?? null)
            || !is_array($plan['existing_invoice_allocations'] ?? null)
            || !is_array($plan['enrollment_allocations'] ?? null)) {
            throw SifException::validation('Invalid PACK multi-recipient fiscal partition plan');
        }

        $expectedInvoices = [];
        $expectedNew = [];
        foreach ($plan['existing_invoice_allocations'] as $part) {
            if (!is_array($part)) throw SifException::validation('Invalid existing invoice partition');
            $uuid = self::uuid($part['uuid_factura'] ?? null);
            if (isset($expectedInvoices[$uuid])) throw SifException::conflict('Duplicate existing F1 allocation');
            $cents = self::cents($part['amount'] ?? null);
            if ($cents <= 0) throw SifException::validation('Existing PACK F1 allocation must be positive');
            $expectedInvoices[$uuid] = $cents;
        }

        foreach ($plan['new_invoice_partitions'] as $part) {
            if (!is_array($part)
                || !is_string($part['invoice_idempotency_key'] ?? null)
                || preg_match('/^SIF\|PACK\|MULTI\|[a-f0-9]{64}$/D',
                    $part['invoice_idempotency_key']) !== 1
                || !is_string($part['recipient_key'] ?? null)
                || preg_match('/^NIF:[A-Z0-9]{9}$/D', $part['recipient_key']) !== 1
                || self::cents($part['amount'] ?? null) <= 0
                || isset($expectedNew[$part['invoice_idempotency_key']])) {
                throw SifException::validation('Invalid or duplicated proposed new F1');
            }
            // A syntactically valid key from another operation/order is NOT
            // an idempotent fiscal invoice for this immutable receipt.
            $expectedKey = 'SIF|PACK|MULTI|' . hash('sha256',
                $uuidOperation . '|' . $order . '|' . $part['recipient_key']);
            if (!hash_equals($expectedKey, $part['invoice_idempotency_key'])) {
                throw SifException::validation('Foreign PACK fiscal invoice idempotency scope');
            }
            $expectedNew[$part['invoice_idempotency_key']] = $part;
        }
        if (count($newInvoices) !== count($expectedNew)) {
            throw SifException::conflict('PACK did not issue exactly its required F1 partitions');
        }
        $recipientInvoices = [];
        foreach ($newInvoices as $invoice) {
            if (!is_array($invoice)) throw SifException::validation('Invalid committed F1 evidence');
            $key = $invoice['invoice_idempotency_key'] ?? null;
            if (!is_string($key) || !isset($expectedNew[$key])) {
                throw SifException::conflict('Foreign or repeated invoice idempotency key');
            }
            $expected = $expectedNew[$key];
            $uuid = self::uuid($invoice['uuid_factura'] ?? null);
            if (isset($expectedInvoices[$uuid])
                || isset($recipientInvoices[$expected['recipient_key']])
                || ($invoice['recipient_key'] ?? null) !== $expected['recipient_key']
                || self::cents($invoice['amount'] ?? null) !== self::cents($expected['amount'] ?? null)
                || ($invoice['invoice_status'] ?? null) !== 'ISSUED_F1_UNRECTIFIED') {
                throw SifException::conflict('Created F1 does not match frozen recipient partition');
            }
            $recipientInvoices[$expected['recipient_key']] = $uuid;
            $expectedInvoices[$uuid] = self::cents($expected['amount']);
            unset($expectedNew[$key]);
        }
        if ($expectedNew !== []) {
            throw SifException::conflict('One or more new fiscal partitions were not issued');
        }

        // This proposed CHARGE is one immutable SIF payment, not merely a
        // matching order/amount. Every fiscal allocation MUST be reread with
        // its own UUID_PAYMENT and belong to this same payment transaction.
        // Never silently combine rows from two real receipts.
        $uuidPayment = self::uuid($payment['uuid_payment'] ?? null);
        if (($payment['ds_order'] ?? null) !== $order
            || (($payment['idpag'] ?? null) !== $idpag
                && ($payment['idpag'] ?? null) !== (string) $idpag)
            || ($payment['movement_type'] ?? null) !== 'CHARGE'
            || ($payment['status'] ?? null) !== 'CONFIRMED'
            || ($payment['source_channel'] ?? null) !== 'REDSYS'
            || self::cents($payment['amount'] ?? null) !== $expectedAmount
            || !is_array($payment['invoice_allocations'] ?? null)) {
            throw SifException::conflict('PACK single confirmed CHARGE does not match planned receipt');
        }

        $actualInvoices = [];
        foreach ($payment['invoice_allocations'] as $allocation) {
            if (!is_array($allocation)) throw SifException::validation('Malformed invoice payment allocation');
            $uuid = self::uuid($allocation['uuid_factura'] ?? null);
            if (self::uuid($allocation['uuid_payment'] ?? null) !== $uuidPayment) {
                throw SifException::conflict('PACK invoice allocation belongs to another CHARGE');
            }
            if (isset($actualInvoices[$uuid])) {
                throw SifException::conflict('One CHARGE allocates twice to the same F1');
            }
            $cents = self::cents($allocation['amount'] ?? null);
            if ($cents <= 0) {
                throw SifException::conflict('PACK CHARGE invoice allocation must be positive');
            }
            $actualInvoices[$uuid] = $cents;
        }
        if ($expectedInvoices !== $actualInvoices
            && self::sorted($expectedInvoices) !== self::sorted($actualInvoices)) {
            throw SifException::conflict('CHARGE allocations differ from all original fiscal partitions');
        }
        if (array_sum($actualInvoices) !== $expectedAmount) {
            throw SifException::conflict('CHARGE amount does not reconcile to fiscal invoices');
        }

        $expectedLots = [];
        foreach ($plan['enrollment_allocations'] as $lot) {
            if (!is_array($lot) || !is_int($lot['id_insc'] ?? null)
                || ($lot['id_insc'] ?? 0) <= 0) {
                throw SifException::validation('Invalid planned enrollment fund lot');
            }
            $fiscalInvoice = $lot['invoice_uuid'] ?? null;
            if ($fiscalInvoice === null) {
                $fiscalInvoice = $recipientInvoices[$lot['recipient_key'] ?? ''] ?? null;
            }
            $uuid = self::uuid($fiscalInvoice);
            $key = $uuid . '|' . $lot['id_insc'] . '|' . self::uuid($lot['uuid_line'] ?? null);
            if (isset($expectedLots[$key])) throw SifException::conflict('Repeated planned fund lot');
            $cents = self::cents($lot['amount'] ?? null);
            if ($cents <= 0) throw SifException::validation('Planned PACK fund lot must be positive');
            $expectedLots[$key] = $cents;
        }
        $actualLots = [];
        foreach ($lots as $lot) {
            if (!is_array($lot) || !is_int($lot['id_insc'] ?? null)
                || ($lot['id_insc'] ?? 0) <= 0
                || ($lot['movement_type'] ?? null) !== 'EXTERNAL_ALLOCATION'
                || ($lot['verified_source'] ?? null) !== 'SIF_IMMUTABLE_ORIGIN') {
                throw SifException::conflict('Fund lot has no SIF-verified original ownership');
            }
            if (self::uuid($lot['uuid_payment'] ?? null) !== $uuidPayment) {
                throw SifException::conflict('PACK fund lot belongs to another CHARGE');
            }
            $uuid = self::uuid($lot['uuid_factura'] ?? null);
            $key = $uuid . '|' . $lot['id_insc'] . '|' . self::uuid($lot['uuid_line'] ?? null);
            if (isset($actualLots[$key])) throw SifException::conflict('Duplicate persisted fund lot');
            $cents = self::cents($lot['amount'] ?? null);
            if ($cents <= 0) throw SifException::conflict('Persisted PACK fund lot must be positive');
            $actualLots[$key] = $cents;
        }
        if (self::sorted($expectedLots) !== self::sorted($actualLots)
            || array_sum($actualLots) !== $expectedAmount) {
            throw SifException::conflict('PACK enrollment fund lots do not reconcile to single CHARGE');
        }
    }

    private static function sorted(array $items): array
    {
        ksort($items, SORT_STRING);
        return $items;
    }

    private static function uuid(mixed $value): string
    {
        $raw = is_string($value) ? strtolower($value) : '';
        if (!preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $raw)) {
            throw SifException::validation('Invalid PACK fiscal invoice UUID');
        }
        return $raw;
    }

    private static function cents(mixed $value): int
    {
        if (!is_string($value)
            || !preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $value)) {
            throw SifException::validation('PACK receipt requires exact EUR cents');
        }
        [$euro, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $euro * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }
}
