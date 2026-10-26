<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Read-only PACK intent status; neither browser return nor worker status alone
 * is evidence of an issued invoice and its confirmed, allocated CHARGE.
 * Incomplete, contradictory or uncertain fiscal evidence fails to REVIEW.
 */
final class PackReturnReceiptStatusPolicy
{
    private const UUID = '/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di';

    public static function classify(
        array $intent,
        ?array $notification,
        ?array $job,
        array $charges = [],
        array $allocations = [],
        array $funds = []
    ): array {
        $out = static fn (string $state, ?string $payment = null, int $invoices = 0): array => [
            'status' => $state,
            'uuid_payment' => $payment,
            'invoice_count' => $invoices,
        ];
        $idpag = filter_var($intent['IDPAG'] ?? null, FILTER_VALIDATE_INT);
        $intentState = strtoupper(trim((string) ($intent['STATUS'] ?? '')));
        $source = strtoupper(trim((string) ($intent['SOURCE_TYPE'] ?? '')));
        $expected = self::cents($intent['EXPECTED_AMOUNT'] ?? null);
        $order = $intent['DS_ORDER'] ?? null;
        $intentUuid = $intent['UUID_INTENT'] ?? null;
        if (!is_string($order) || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || !is_string($intentUuid) || preg_match(self::UUID, $intentUuid) !== 1
            || $source !== 'PACK' || $idpag === false || $idpag < 1
            || !preg_match('/^[1-9][0-9]*$/D', (string) ($intent['SOURCE_ID'] ?? ''))
            || (string) ($intent['CURRENCY'] ?? '') !== 'EUR'
            || $expected === null || $expected < 1) {
            return $out('REVIEW');
        }
        // A missing or nonterminal worker cannot explain a recorded movement.
        // Reconcile the economic ledger before displaying PENDING, CANCELLED
        // or a signed bank REJECTED response.
        $processedJob = is_array($job)
            && strtoupper(trim((string) ($job['STATUS'] ?? ''))) === 'PROCESSED';
        if ($charges !== [] && (!$processedJob || $notification === null)) {
            return $out('REVIEW');
        }
        if ($intentState === 'CANCELLED' || $intentState === 'REVOKED') {
            return $out($notification === null ? 'CANCELLED' : 'REVIEW');
        }
        if ($intentState === 'REVIEW' || !in_array($intentState, ['PENDING', 'PROCESSING', 'PROCESSED'], true)) {
            return $out('REVIEW');
        }
        if ($notification === null) {
            // A processed/processing intent without its signed bank callback is
            // contradictory, not a fresh PENDING checkout. Never invite a retry.
            if ($intentState !== 'PENDING') return $out('REVIEW');
            $expires = $intent['EXPIRES_AT'] ?? null;
            // Historic NULL/empty expiry remains readable, but a supplied date
            // must be an exact UTC timestamp, not a normalized invalid date.
            if ($expires !== null && $expires !== '') {
                if (!is_string($expires)
                    || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $expires) !== 1) {
                    return $out('REVIEW');
                }
                $utc = new \DateTimeZone('UTC');
                $dt = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $expires, $utc);
                if (!$dt instanceof \DateTimeImmutable
                    || $dt->format('Y-m-d H:i:s') !== $expires
                    || $dt <= new \DateTimeImmutable('now', $utc)) {
                    return $out('REVIEW');
                }
            }
            return $out('PENDING');
        }
        $status = strtoupper(trim((string) ($notification['STATUS'] ?? '')));
        $responseCode = (string) ($notification['RESPONSE_CODE'] ?? '');
        // Never call a callback approved OR rejected without the original
        // immutable signed order, amount, terminal and Redsys numeric currency.
        if (($notification['DS_ORDER'] ?? null) !== $order
            || (int) ($notification['ID'] ?? 0) < 1
            || (string) ($notification['IDPAG'] ?? '') !== (string) $idpag
            || (int) ($notification['SIGNATURE_VALID'] ?? 0) !== 1
            || preg_match('/^[0-9]{1,4}$/D', $responseCode) !== 1
            || self::cents($notification['IMPORT'] ?? null) !== $expected
            || (string) ($notification['CURRENCY_CODE'] ?? '') !== '978'
            || trim((string) ($notification['TERMINAL'] ?? '')) !== trim((string) ($intent['TERMINAL'] ?? ''))) {
            return $out('REVIEW');
        }
        $approvedCode = (int) $responseCode <= 99;
        if ($status === 'ERROR') {
            // A real rejected Redsys response cannot have a processed job.
            // Any contradictory queue evidence merits human review.
            return $out(!$approvedCode && $job === null ? 'REJECTED' : 'REVIEW');
        }
        if ($status === 'REVIEW') return $out('REVIEW');
        if ($status !== 'VALIDATED' || !$approvedCode) return $out('REVIEW');
        if ($job === null) return $out('PROCESSING');
        if (($job['UUID_INTENT'] ?? null) !== $intentUuid
            || (string) ($job['NOTIFICATION_ID'] ?? '') !== (string) $notification['ID']) {
            return $out('REVIEW');
        }
        $queueState = strtoupper(trim((string) ($job['STATUS'] ?? '')));
        if ($queueState === 'INCIDENT') return $out('REVIEW');
        if (in_array($queueState, ['QUEUED', 'RETRY', 'PROCESSING'], true)) return $out('PROCESSING');
        if ($queueState !== 'PROCESSED') return $out('REVIEW');

        // A balanced receipt may still contain fund lots for an unrelated
        // enrollment. The immutable SIF intent freezes the actual PACK members.
        $frozenScope = self::frozenReceiptScope($intent, (int) $idpag);
        if ($frozenScope === null) return $out('REVIEW');

        $result = json_decode((string) ($job['RESULT_JSON'] ?? ''), true);
        if (!is_array($result) || ($result['ok'] ?? null) !== true) {
            return $out('REVIEW');
        }
        $jobPayment = strtolower(trim((string) ($job['UUID_PAYMENT'] ?? '')));
        $jobInvoice = strtolower(trim((string) ($job['UUID_FACTURA'] ?? '')));
        if (!preg_match(self::UUID, $jobPayment) || !preg_match(self::UUID, $jobInvoice)
            || strtolower((string) ($result['uuid_payment'] ?? '')) !== $jobPayment
            || strtolower((string) ($result['uuid_factura'] ?? '')) !== $jobInvoice
            || count($charges) !== 1 || count($allocations) < 1) return $out('REVIEW');
        $charge = $charges[0];
        // Same economic origin contract as InvoiceService::settleSharedConfirmedReceipt:
        // matching money, order and IDPAG do not prove a real Redsys CHARGE.
        if (strtolower(trim((string) ($charge['UUID_PAYMENT'] ?? ''))) !== $jobPayment
            || ($charge['DS_ORDER'] ?? null) !== $order
            || (string) ($charge['IDPAG'] ?? '') !== (string) $idpag
            || ($charge['METODE'] ?? null) !== 'REDSYS'
            || ($charge['SOURCE_CHANNEL'] ?? null) !== 'REDSYS'
            || ($charge['PROVIDER_REF'] ?? null) !== $order
            || strtoupper(trim((string) ($charge['TIPUS_MOVIMENT'] ?? ''))) !== 'CHARGE'
            || strtoupper(trim((string) ($charge['ESTAT'] ?? ''))) !== 'CONFIRMED'
            || self::cents($charge['IMPORT'] ?? null) !== $expected) return $out('REVIEW');
        // DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT: each physical CHARGE may
        // settle only invoices of ONE fiscal recipient. These NIFs come from
        // the SIF factura rows joined by the read-only status service, not
        // the browser or the declared card payer. An absent/ambiguous invoice
        // fiscal recipient is REVIEW, not a successful paid receipt.
        $chargeRecipient = null;
        $sum = 0;
        $uniqueInvoices = [];
        foreach ($allocations as $allocation) {
            $invoiceRecipient = self::fiscalRecipientNif($allocation['FISCAL_RECIPIENT_NIF'] ?? null);
            if ($invoiceRecipient === null
                || ($chargeRecipient !== null && $chargeRecipient !== $invoiceRecipient)) {
                return $out('REVIEW');
            }
            $chargeRecipient = $invoiceRecipient;
            $invoice = strtolower(trim((string) ($allocation['UUID_FACTURA'] ?? '')));
            $amount = self::cents($allocation['IMPORT_ASSIGNAT'] ?? null);
            if (!preg_match(self::UUID, $invoice) || ($allocation['TIPUS_ASSIGNACIO'] ?? null) !== 'INVOICE_PAYMENT'
                || $amount === null || $amount < 1
                || strtoupper(trim((string) ($allocation['ESTAT_FACTURA'] ?? ''))) !== 'ISSUED') return $out('REVIEW');
            $sum += $amount;
            $uniqueInvoices[$invoice] = true;
        }
        if ($sum !== $expected || !isset($uniqueInvoices[$jobInvoice]) || $funds === []) return $out('REVIEW');
        // A SIF-frozen PAY confirmation (when present) must name the same
        // invoice recipient. Old verified receipts without this snapshot
        // retain their historical status check but still require one NIF
        // across all physical invoice allocations.
        $checkout = json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true);
        if (!is_array($checkout)) return $out('REVIEW');
        if (array_key_exists('confirmed_billing', $checkout)) {
            $confirmed = $checkout['confirmed_billing'];
            if (!is_array($confirmed)
                || self::fiscalRecipientNif($confirmed['nif'] ?? null) !== $chargeRecipient) {
                return $out('REVIEW');
            }
        }
        // Allocation totals are not sufficient unless original enrollment fund
        // lots are present and attributable to the same fiscal invoice lines.
        $fundSums = [];
        $seenLotLines = [];
        $seenMovements = [];
        $receiptPayer = null;
        foreach ($funds as $fund) {
            $invoice = strtolower(trim((string) ($fund['UUID_FACTURA'] ?? '')));
            $amount = self::cents($fund['IMPORT'] ?? null);
            $enrollment = (string) ($fund['ID_INSC_DESTI'] ?? '');
            $lineId = self::positiveId($fund['ID_FACTURA_LINIA'] ?? null);
            $movement = strtolower(trim((string) ($fund['UUID_MOVEMENT'] ?? '')));
            $ownerMovement = strtolower(trim((string) ($fund['OWNER_MOVEMENT'] ?? '')));
            if (!isset($uniqueInvoices[$invoice]) || $amount === null || $amount < 1
                || !isset($frozenScope['members'][$enrollment])
                || (string) ($fund['CURRENCY'] ?? '') !== 'EUR'
                || !preg_match('/^[1-9][0-9]*$/D', $enrollment)
                || (string) ($fund['SOURCE_TYPE'] ?? '') !== 'INSCRIPCIO'
                || (string) ($fund['SOURCE_ID'] ?? '') !== $enrollment
                || $lineId === null || !preg_match(self::UUID, $movement)
                || $ownerMovement !== $movement
                || strtolower((string) ($fund['OWNER_PAYMENT'] ?? '')) !== $jobPayment
                || (string) ($fund['FUND_OWNER_SOURCE_TYPE'] ?? '') !== 'PACK'
                || strtolower((string) ($fund['UUID_OPERATION'] ?? '')) !== $frozenScope['operation']
                || (string) ($fund['CORRELATION_ID'] ?? '') !== 'REDSYS|' . $order) return $out('REVIEW');

            // The persisted owner is fiscal/economic evidence, not merely a
            // row linking a PACK UUID to a CHARGE. Enforce the immutable
            // writer's ownership shape without inferring an invoice recipient
            // from the receipt payer or changing any committed attribution.
            $payerType = $fund['OWNER_PAYER_TYPE'] ?? null;
            $payerRef = $fund['OWNER_PAYER_REF'] ?? null;
            $ownerType = $fund['OWNER_FUND_TYPE'] ?? null;
            $ownerRef = $fund['OWNER_FUND_REF'] ?? null;
            $basis = $fund['OWNER_BASIS'] ?? null;
            $evidence = $fund['OWNER_EVIDENCE_REF'] ?? null;
            if (!in_array($payerType, ['PERSON', 'ENTITY'], true)
                || !is_string($payerRef) || trim($payerRef) === ''
                || !in_array($ownerType, ['PERSON', 'ENTITY'], true)
                || !is_string($ownerRef) || trim($ownerRef) === ''
                || !in_array($basis, ['DIRECT', 'THIRD_PARTY', 'ASSIGNMENT'], true)
                || ($basis === 'DIRECT'
                    && ($payerType !== $ownerType || $payerRef !== $ownerRef))
                || ($basis !== 'DIRECT'
                    && (!is_string($evidence) || trim($evidence) === ''))
            ) return $out('REVIEW');
            $payer = [$payerType, $payerRef];
            if ($receiptPayer === null) $receiptPayer = $payer;
            elseif ($receiptPayer !== $payer) return $out('REVIEW');
            // Both the movement identity and the canonical invoice-line/INSCRIPCIO
            // tuple must be unique for one physical shared receipt.
            if (isset($seenMovements[$movement])) return $out('REVIEW');
            $seenMovements[$movement] = true;
            // The writer's canonical idempotency key is per invoice line and
            // inscription. Split-lot duplicates may otherwise conserve totals.
            $lotKey = $invoice . '|' . $lineId . '|' . $enrollment;
            if (isset($seenLotLines[$lotKey])) return $out('REVIEW');
            $seenLotLines[$lotKey] = true;
            $fundSums[$invoice] = ($fundSums[$invoice] ?? 0) + $amount;
        }
        $allocated = [];
        foreach ($allocations as $allocation) {
            $invoice = strtolower((string) $allocation['UUID_FACTURA']);
            $allocated[$invoice] = ($allocated[$invoice] ?? 0) + self::cents($allocation['IMPORT_ASSIGNAT']);
        }
        ksort($fundSums);
        ksort($allocated);
        if ($fundSums !== $allocated) return $out('REVIEW');
        // A processed worker also persists its fiscal_documents projection.
        // A self-consistent but stale or substituted RESULT_JSON must not
        // trump real SIF invoice allocations. Legacy terminal results without
        // this newer projection remain readable after the ledger checks.
        if (!PackReturnFiscalProjectionPolicy::matches($result, $allocations)) {
            return $out('REVIEW');
        }
        // For intents with SIF-confirmed PAY checkout, the immutable receipt
        // owner must also be the *frozen declared payer*, including its exact
        // provenance hash. A self-consistent but substituted payer is not
        // evidence of the same checkout. Legacy intents with no such fields
        // retain their original verified-owner contract.
        if (!self::frozenCheckoutPayerMatches($intent, $frozenScope, $funds, $order, $idpag)) {
            return $out('REVIEW');
        }
        return $out('CONFIRMED', $jobPayment, count($uniqueInvoices));
    }

    /**
     * Use the SAME pure SIF-frozen checkout contract as the atomic settlement
     * and replay, rather than approximating the declared payer from the
     * invoice recipient or trusting the internally consistent fund rows.
     * Never write or repair economic/fiscal records from a browser status.
     * @param array{operation:string,members:array<string,true>} $frozenScope
     */
    private static function frozenCheckoutPayerMatches(
        array $intent, array $frozenScope, array $funds, string $order, int $idpag
    ): bool {
        $snapshot = json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true);
        if (!is_array($snapshot)) return false;
        $confirmationKeys = [
            'confirmed_billing', 'declared_payer', 'confirmed_pack_scope',
            'billing_confirmed_at',
        ];
        $hasConfirmation = false;
        foreach ($confirmationKeys as $key) {
            if (array_key_exists($key, $snapshot)) $hasConfirmation = true;
        }
        if (!$hasConfirmation) return true; // Historical verified-owner workflow.

        $coverage = [];
        foreach ($funds as $fund) {
            $id = filter_var($fund['ID_INSC_DESTI'] ?? null, FILTER_VALIDATE_INT);
            if ($id === false || $id < 1) return false;
            $coverage[] = ['id_insc' => $id];
        }
        try {
            $expected = (new SharedReceiptCheckoutPayerResolver())->fromFrozenIntent(
                $intent,
                [
                    'source_type' => 'PACK',
                    'idpag' => $idpag,
                    'uuid_operation' => $frozenScope['operation'],
                    'receipt_reference' => $order,
                    'receipt_amount' => (string) $intent['EXPECTED_AMOUNT'],
                ],
                $coverage
            );
        } catch (SifException|\JsonException) {
            return false; // Partial/altered confirmation is never legacy.
        }
        $payer = $expected['payer'] ?? null;
        $owners = $expected['owners'] ?? null;
        if (!is_array($payer) || !is_array($owners)) return false;
        foreach ($funds as $fund) {
            $id = (int) $fund['ID_INSC_DESTI'];
            $owner = $owners[$id] ?? null;
            if (!is_array($owner)
                || ($fund['OWNER_PAYER_TYPE'] ?? null) !== ($payer['type'] ?? null)
                || ($fund['OWNER_PAYER_REF'] ?? null) !== ($payer['ref'] ?? null)
                || ($fund['OWNER_FUND_TYPE'] ?? null) !== ($owner['type'] ?? null)
                || ($fund['OWNER_FUND_REF'] ?? null) !== ($owner['ref'] ?? null)
                || ($fund['OWNER_BASIS'] ?? null) !== ($owner['ownership_basis'] ?? null)
                || ($fund['OWNER_EVIDENCE_REF'] ?? null) !== ($owner['evidence_ref'] ?? null)
            ) return false;
        }
        return true;
    }

    /**
     * Only the frozen PACK operation and inscription IDs may own this receipt.
     * Browser-selected identifiers or invoice totals are not provenance.
     * @return array{operation:string,members:array<string,true>}|null
     */
    private static function frozenReceiptScope(array $intent, int $idpag): ?array
    {
        $raw = $intent['SNAPSHOT_JSON'] ?? null;
        if (!is_string($raw) || $raw === '') return null;
        try {
            $snapshot = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
        if (!is_array($snapshot) || !is_array($snapshot['pack'] ?? null)) return null;
        $pack = $snapshot['pack'];
        $packId = self::positiveId($pack['ID_PACK'] ?? $pack['id_pack'] ?? $pack['id'] ?? null);
        if ($packId === null || $packId !== (string) ($intent['SOURCE_ID'] ?? '')) return null;
        $operation = $snapshot['operation']['uuid'] ?? null;
        if (!is_string($operation) || preg_match(self::UUID, $operation) !== 1) return null;
        $operation = strtolower($operation);
        $items = $snapshot['items'] ?? null;
        if (!is_array($items) || !array_is_list($items) || $items === []) return null;
        $members = [];
        foreach ($items as $item) {
            if (!is_array($item) || !is_array($item['inscription'] ?? null)) return null;
            $inscription = $item['inscription'];
            $id = self::positiveId($inscription['ID'] ?? $inscription['id'] ?? null);
            $itemIdpag = self::positiveId($inscription['IDPAG'] ?? $inscription['idpag'] ?? null);
            if ($id === null || $itemIdpag !== (string) $idpag || isset($members[$id])) return null;
            $members[$id] = true;
        }
        if (array_key_exists('uc088_scope', $snapshot)) {
            try {
                $selected = (new PackRecipientSettlementScope($snapshot))->ids();
            } catch (SifException) {
                return null;
            }
            $members = array_fill_keys($selected, true);
        }
        return ['operation' => $operation, 'members' => $members];
    }

    /** Invoice recipient, never payer identity or an IDPAG-wide guess. */
    private static function fiscalRecipientNif(mixed $raw): ?string
    {
        if (!is_string($raw)) return null;
        $nif = strtoupper(trim($raw));
        return preg_match('/^[A-Z0-9]{9}$/D', $nif) === 1 ? $nif : null;
    }

    private static function positiveId(mixed $value): ?string
    {
        if (!is_int($value) && !is_string($value)) return null;
        $raw = (string) $value;
        return preg_match('/^[1-9][0-9]*$/D', $raw) === 1 ? $raw : null;
    }

    private static function cents(mixed $value): ?int
    {
        // MySQL DECIMAL values are strings, never round-trip via float.
        if (!is_string($value) || preg_match('/^(?:0|[1-9][0-9]{0,10})(?:\.([0-9]{1,2}))?$/D', $value, $m) !== 1) {
            return null;
        }
        [$integer] = explode('.', $value, 2);
        return (int) $integer * 100 + (int) str_pad($m[1] ?? '', 2, '0', STR_PAD_RIGHT);
    }
}
