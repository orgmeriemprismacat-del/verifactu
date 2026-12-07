<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Materialize the previously EVIDENCE-VALIDATED UC023 first-F1 candidate
 * into an InvoicePayloadValidator-compatible F1 using a separately frozen,
 * specifically approved E1 fiscal snapshot. No fiscal/payment/ledger writes.
 */
final class ManualFirstFractionFiscalPayloadAssembler
{
    public function assemble(array $prepared, array $fiscal): array
    {
        if (($prepared['status'] ?? null) !== 'PREPARED_AWAITING_ATOMIC_MANUAL_ISSUER'
            || ($prepared['requires_atomic_issuer'] ?? null) !== true
            || ($prepared['has_issued_invoice'] ?? null) !== false
            || ($prepared['has_registered_charge'] ?? null) !== false
            || ($prepared['has_written_funds'] ?? null) !== false
            || !is_array($prepared['candidate_invoice'] ?? null)
            || !in_array($prepared['fiscal_classification'] ?? null, ['ADVANCE', 'POST_SERVICE'], true)
            || !is_string($prepared['evidence_id'] ?? null)
            || !is_string($prepared['evidence_sha256'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $prepared['evidence_sha256']) !== 1
            || ($fiscal['origin'] ?? null) !== 'SIF_FROZEN_APPROVED'
            || ($fiscal['tax']['iva_regim'] ?? null) !== 'EXEMPT'
            || ($fiscal['tax']['exemption_reason'] ?? null) !== 'E1'
            || ($fiscal['tax']['iva_pct'] ?? null) !== '0.00'
            || ($fiscal['tax']['iva_import'] ?? null) !== '0.00'
            || ($fiscal['tax']['legal_basis'] ?? null) !== 'LIVA_20_UNO_9'
        ) {
            throw SifException::conflict('UC023 fiscal invoice requires confirmed evidence and a frozen approved E1 tax snapshot');
        }
        $draft = $prepared['candidate_invoice'];
        $billing = $fiscal['billing'] ?? null;
        $product = $fiscal['product'] ?? null;
        $actor = $fiscal['created_by'] ?? null;
        if (!is_array($billing) || !is_array($product)
            || !is_string($actor) || trim($actor) === '' || strlen($actor) > 120
            || ($fiscal['uuid_operation'] ?? null) !== ($draft['uuid_operation'] ?? null)
            || ($fiscal['inscription_id'] ?? null) !== ($draft['relations'][0]['source_id'] ?? null)
            || ($fiscal['idpag'] ?? null) !== ($draft['payment']['idpag'] ?? null)
            || ($billing['nif'] ?? null) !== ($draft['billing']['nif'] ?? null)
            || !is_string($billing['name'] ?? null) || trim($billing['name']) === ''
            || !is_string($product['concept'] ?? null) || trim($product['concept']) === ''
            || !is_string($product['detail'] ?? null) || trim($product['detail']) === ''
            || !str_contains($product['detail'], '20.Uno.9')
            || ($draft['type'] ?? null) !== 'F1'
            || ($draft['source_channel'] ?? null) !== 'INTRANET'
            || count($draft['relations'] ?? []) !== 1
            || !is_array($draft['lines'] ?? null) || ($draft['lines'] ?? []) === []
            || ($draft['lines'][0]['source_type'] ?? null) !== 'INSCRIPCIO'
        ) {
            throw SifException::conflict('UC023 tax, source, payer or enrolled product changed after evidence confirmation');
        }
        $net = $draft['totals']['total'] ?? null;
        $discount = $draft['frozen_discount_share'] ?? null;
        $gross = $draft['lines'][0]['total'] ?? null;
        $components = [];
        foreach (array_slice($draft['lines'], 1) as $line) {
            if (!is_array($line) || ($line['source_type'] ?? null) !== null
                || ($line['source_id'] ?? null) !== null
                || !is_string($line['total'] ?? null)
                || !is_string($line['discount_amount'] ?? null)
                || $line['total'] !== '-' . $line['discount_amount']
                || !is_string($line['discount_origin'] ?? null)
                || !is_string($line['discount_text'] ?? null)) {
                throw SifException::conflict('UC023 fiscal discount provenance differs from frozen commercial draft');
            }
            $components[] = [
                'amount' => $line['discount_amount'],
                'origin' => $line['discount_origin'],
                'text' => $line['discount_text'],
            ];
        }
        if (!is_string($gross) || !is_string($discount) || !is_string($net)) {
            throw SifException::validation('UC023 fiscal amount requires exact string cents');
        }
        // This classification was read from the locked SIF commercial/tax
        // source by ManualUncoveredInstallmentPreflight, not supplied by a UI.
        // Receipt movement date was matched to the independent bank/accounting
        // evidence under the very same transaction before assembly.
        $operationDate = $prepared['fiscal_classification'] === 'ADVANCE'
            ? InvoiceOperationDate::fromVerifiedManualAdvance($draft['payment']['movement_date'] ?? null)
            : null;
        $payload = [
            'idempotency_key' => $draft['idempotency_key'],
            'series' => 'A', 'type' => 'F1', 'source_channel' => 'INTRANET',
            'created_by' => $actor, 'uuid_operation' => $draft['uuid_operation'],
            'billing' => $billing,
            'totals' => [
                'import_base' => $gross, 'discount' => $discount,
                'taxable_base' => $net, 'iva_regim' => 'EXEMPT',
                'exemption_reason' => 'E1', 'iva_pct' => '0.00',
                'iva_import' => '0.00', 'total' => $net,
            ],
            'lines' => [[
                'concept' => $product['concept'], 'detail' => $product['detail'],
                'quantity' => '1.00', 'unit_price' => $gross,
                'base' => $gross, 'import_base' => $gross,
                'discount_amount' => $discount, 'taxable_base' => $net,
                'iva_regim' => 'EXEMPT', 'exemption_reason' => 'E1',
                'iva_pct' => '0.00', 'iva_import' => '0.00', 'total' => $net,
                'source_type' => 'INSCRIPCIO',
                'source_id' => $draft['relations'][0]['source_id'],
            ]],
            'relations' => $draft['relations'],
            // InvoiceService::issueInvoice deliberately rejects this marker.
            // Only a future verified atomic MANUAL issuer may consume it.
            'course_receipt_existing_allocations' => [],
            // This is NOT a registered payment. The atomic issuer must supply
            // the approved ledger writer, enrollment ID, bank and fund owner.
            'payment' => $draft['payment'],
        ];
        if ($operationDate !== null) {
            $payload['operation_date'] = $operationDate;
        }
        // POST_SERVICE requires a separately proven actual service date:
        // its verified payment day is never silently used instead.
        $payload = (new InvoiceDiscountLineSplitter())->split($payload,
            $components === [] ? null : $components);
        $payload = (new InvoicePayloadValidator())->validate($payload);
        return [
            'status' => 'VALIDATED_FISCAL_PAYLOAD_NOT_ISSUED',
            'requires_atomic_issuer' => true,
            'invoice_payload' => $payload,
            'evidence_id' => $prepared['evidence_id'],
            'evidence_sha256' => $prepared['evidence_sha256'],
            'evidence_provenance' => $prepared['evidence_provenance'] ?? null,
            'fiscal_classification' => $prepared['fiscal_classification'],
        ];
    }
}
