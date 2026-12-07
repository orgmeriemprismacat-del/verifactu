<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-023: pure preflight for a confirmed manual receipt with uncovered F1.
 *
 * Inputs MUST be assembled from locked SIF commercial/fiscal snapshots and
 * authenticated accounting evidence by the caller. This class does not verify
 * the bank/operator source, issue an invoice, create a payment, or authorize a
 * fiscal classification. It cannot replace the atomic SIF issuer.
 */
final class ManualUncoveredInstallmentPreflight
{
    public function inspect(
        array $trustedScope,
        array $confirmedReceipt,
        array $issuedCoverage,
        array $candidateInvoice
    ): array {
        $enrollment = $trustedScope['inscription_id'] ?? null;
        $idpag = $trustedScope['idpag'] ?? null;
        $operation = $trustedScope['uuid_operation'] ?? null;
        $nif = $trustedScope['billing_nif'] ?? null;
        $classification = $trustedScope['fiscal_classification'] ?? null;
        if (!is_int($enrollment) || $enrollment < 1 || !is_int($idpag) || $idpag < 1
            || !is_string($operation) || !$this->uuid($operation)
            || !is_string($nif) || trim($nif) === '' || strlen($nif) > 20
            || !in_array($classification, ['ADVANCE', 'POST_SERVICE'], true)
        ) {
            throw SifException::conflict('Manual installment needs frozen enrollment, receiver and fiscal classification');
        }

        // MANUAL/TRANSFERENCIA must never be given an invented Redsys identity.
        // Check the commercial scope, top-level draft, receipt, payment and
        // invoice relation, including aliases from legacy producers.
        foreach ([
            $trustedScope,
            $confirmedReceipt,
            $candidateInvoice,
            $candidateInvoice['payment'] ?? null,
            $candidateInvoice['relations'][0] ?? null,
        ] as $identity) {
            if (!is_array($identity)) {
                continue; // Subsequent structural guards reject missing blocks.
            }
            foreach (['ds_order', 'dsOrder', 'DS_ORDER'] as $key) {
                if (array_key_exists($key, $identity)
                    && !in_array($identity[$key], [null, ''], true)) {
                    throw SifException::conflict(
                        'Manual first fraction must not impersonate Redsys DS_ORDER'
                    );
                }
            }
        }

        $method = $confirmedReceipt['method'] ?? null;
        $reference = $confirmedReceipt['reference'] ?? null;
        $date = $confirmedReceipt['movement_date'] ?? null;
        if (($confirmedReceipt['status'] ?? null) !== 'CONFIRMED'
            || !in_array($method, ['MANUAL', 'TRANSFERENCIA'], true)
            || ($confirmedReceipt['source_channel'] ?? null) !== 'INTRANET'
            || !is_string($reference) || trim($reference) !== $reference
            || strlen($reference) < 1 || strlen($reference) > 120
            || preg_match('/[\x00-\x1f\x7f]/', $reference) === 1
            || !is_string($date) || preg_match('/^\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2}:\d{2})?$/D', $date) !== 1
            || !$this->validDate($date)
            || ($method === 'TRANSFERENCIA' && (!is_string($confirmedReceipt['bank'] ?? null)
                || trim($confirmedReceipt['bank']) === ''))
        ) {
            throw SifException::conflict('Manual installment lacks a confirmed, stable receipt identity');
        }

        $plan = (new ConfirmedReceiptInvoiceRoutingPolicy())->plan(
            $this->money($trustedScope['contract_total'] ?? null),
            $this->money($trustedScope['paid_before'] ?? null),
            $this->money($confirmedReceipt['amount'] ?? null),
            $issuedCoverage,
            $idpag,
            $reference,
            (string) ($trustedScope['fiscal_timing'] ?? '')
        );
        $uncovered = $plan['new_invoice_amount'];
        if (!is_string($uncovered)) {
            throw SifException::conflict('Receipt has existing coverage; do not issue another F1');
        }
        if (($candidateInvoice['type'] ?? null) !== 'F1'
            || ($candidateInvoice['source_channel'] ?? null) !== 'INTRANET'
            || ($candidateInvoice['uuid_operation'] ?? null) !== $operation
            || ($candidateInvoice['idempotency_key'] ?? null) !== $plan['invoice_idempotency_key']
            || ($candidateInvoice['billing']['nif'] ?? null) !== $nif
            || $this->money($candidateInvoice['totals']['total'] ?? null) !== $uncovered
        ) {
            throw SifException::conflict('Partial manual fiscal draft does not match verified commercial coverage');
        }

        $relations = $candidateInvoice['relations'] ?? null;
        if (!is_array($relations) || count($relations) !== 1
            || ($relations[0]['source_type'] ?? null) !== 'INSCRIPCIO'
            || ($relations[0]['source_id'] ?? null) !== $enrollment
            || ($relations[0]['idpag'] ?? null) !== $idpag
        ) {
            throw SifException::conflict('Manual installment draft must target exactly its enrollment');
        }
        if (($candidateInvoice['course_receipt_existing_allocations'] ?? []) !== $plan['invoice_allocations']) {
            throw SifException::conflict('Prior invoice allocations differ from locked fiscal routing');
        }

        $payment = $candidateInvoice['payment'] ?? null;
        if (!is_array($payment)
            || ($payment['movement_type'] ?? null) !== 'CHARGE'
            || ($payment['method'] ?? null) !== $method
            || ($payment['source_channel'] ?? null) !== 'INTRANET'
            || ($payment['reference'] ?? null) !== $reference
            || ($method === 'TRANSFERENCIA' && ($payment['bank'] ?? null) !== $confirmedReceipt['bank'])
            || ($payment['movement_date'] ?? null) !== $date
            || ($payment['idpag'] ?? null) !== $idpag
            || ($payment['allocation_type'] ?? null) !== 'INSTALLMENT_PAYMENT'
            || ($payment['idempotency_key'] ?? null) !== 'PAYMENT|' . $plan['invoice_idempotency_key']
            || $this->money($payment['amount'] ?? null) !== $plan['receipt_amount']
        ) {
            throw SifException::conflict('Manual receipt and invoice draft would create different economic identities');
        }

        $sum = 0;
        $products = 0;
        $lines = $candidateInvoice['lines'] ?? null;
        if (!is_array($lines) || $lines === [] || count($lines) > 21) {
            throw SifException::validation('Manual partial invoice requires bounded fiscal lines');
        }
        foreach ($lines as $line) {
            if (!is_array($line)) {
                throw SifException::validation('Invalid manual partial fiscal line');
            }
            $total = $line['total'] ?? null;
            $sign = is_string($total) && str_starts_with($total, '-') ? -1 : 1;
            $cents = $this->cents($sign < 0 ? substr($total, 1) : $total) * $sign;
            if (($line['source_type'] ?? null) === 'INSCRIPCIO'
                && ($line['source_id'] ?? null) === $enrollment) {
                if (++$products !== 1 || $cents <= 0) {
                    throw SifException::conflict('Manual partial invoice has ambiguous product origin');
                }
            } elseif (($line['source_type'] ?? null) === null
                && ($line['source_id'] ?? null) === null
                && $cents < 0
                && $this->cents($line['discount_amount'] ?? null) === -$cents) {
                // Exact, un-attributed negative discount, not another payer.
            } else {
                throw SifException::conflict('Manual partial invoice has foreign or unbalanced discount lines');
            }
            $sum += $cents;
        }
        if ($products !== 1 || $sum !== $this->cents($uncovered)) {
            throw SifException::conflict('Manual partial gross and discount lines do not equal uncovered cents');
        }

        // A pure preflight cannot confirm the bank, approve VAT classification
        // or serialize invoice/payment writes. Consumers MUST NOT treat this
        // result as permission to call the legacy issueInvoice() endpoint.
        return [
            'status' => 'PREPARED_AWAITING_VERIFIED_MANUAL_FISCAL_ISSUER',
            'requires_atomic_issuer' => true,
            'fiscal_classification' => $classification,
            'new_invoice_amount' => $uncovered,
            'invoice_allocations' => $plan['invoice_allocations'],
            'invoice_idempotency_key' => $plan['invoice_idempotency_key'],
            'receipt_reference_hash' => hash('sha256', $reference),
        ];
    }

    private function validDate(string $raw): bool
    {
        $format = strlen($raw) === 10 ? 'Y-m-d' : 'Y-m-d H:i:s';
        $date = \DateTimeImmutable::createFromFormat(
            '!' . $format, $raw, new \DateTimeZone('Europe/Madrid')
        );
        return $date instanceof \DateTimeImmutable && $date->format($format) === $raw;
    }

    private function money(mixed $amount): string
    {
        return $this->format($this->cents($amount));
    }

    private function cents(mixed $raw): int
    {
        if (!is_string($raw)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $raw) !== 1) {
            throw SifException::validation('Manual installment requires exact EUR decimal strings');
        }
        [$whole, $decimal] = array_pad(explode('.', $raw, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($decimal, 2, '0', STR_PAD_RIGHT);
    }

    private function format(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function uuid(string $uuid): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $uuid) === 1;
    }
}
