<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Build a non-issuable candidate for the FIRST manually confirmed fraction
 * from a frozen SIF commercial snapshot, never from an invoice browser draft.
 * Only the trusted atomic issuer can turn this into an AEAT-ready fiscal F1.
 */
final class ManualFirstFractionFiscalDraftBuilder
{
    public function build(array $scope, array $receipt): array
    {
        if (($scope['paid_before'] ?? null) !== '0.00') {
            throw SifException::conflict('UC023 first fraction requires zero prior payment');
        }
        return $this->buildUncovered($scope, $receipt, []);
    }

    /** Later receipt: only fully settled prior F1s, no mixed allocation or
     * pre-invoice. The caller must independently verify the coverage ledger.
     * This pure method cannot be consumed by the first-fraction atomic gate. */
    public function buildLater(array $scope, array $receipt, array $issuedCoverage): array
    {
        $paid = ManualLinkedSettlementPolicy::cents($scope['paid_before'] ?? null);
        $sum = 0;
        $seen = [];
        foreach ($issuedCoverage as $row) {
            $id = $row['uuid_factura'] ?? null;
            if (!is_string($id) || isset($seen[$id])
                || ($row['covered_amount'] ?? null) !== ($row['allocated_before'] ?? null)) {
                throw SifException::conflict('UC023 later receipt needs fully collected prior F1s');
            }
            $seen[$id] = true;
            $sum += ManualLinkedSettlementPolicy::cents($row['covered_amount']);
        }
        if ($paid <= 0 || $sum !== $paid) {
            throw SifException::conflict('UC023 prior fiscal coverage differs from paid amount');
        }
        $draft = $this->buildUncovered($scope, $receipt, $issuedCoverage);
        (new ManualUncoveredInstallmentPreflight())->inspect($scope, $receipt, $issuedCoverage, $draft);
        return $draft;
    }

    private function buildUncovered(array $scope, array $receipt, array $issuedCoverage): array
    {
        $paidBefore = $scope['paid_before'] ?? null;
        $id = $scope['inscription_id'] ?? null;
        $idpag = $scope['idpag'] ?? null;
        $reference = $receipt['reference'] ?? null;
        $method = $receipt['method'] ?? null;
        $gross = $scope['contract_gross'] ?? null;
        $discount = $scope['contract_discount'] ?? null;
        $net = $scope['contract_total'] ?? null;
        $amount = $receipt['amount'] ?? null;
        $components = $scope['discount_components'] ?? null;
        if (!is_int($id) || $id <= 0 || !is_int($idpag) || $idpag <= 0
            || !is_string($paidBefore)
            || ($scope['fiscal_timing'] ?? null) !== 'ON_RECEIPT'
            || !in_array($scope['fiscal_classification'] ?? null, ['ADVANCE', 'POST_SERVICE'], true)
            || ($receipt['status'] ?? null) !== 'CONFIRMED'
            || ($receipt['source_channel'] ?? null) !== 'INTRANET'
            || !in_array($method, ['MANUAL', 'TRANSFERENCIA'], true)
            || !is_string($reference) || $reference === '' || trim($reference) !== $reference
            || strlen($reference) > 120 || preg_match('/[\x00-\x1f\x7f]/', $reference) === 1
            || !is_string($amount) || !is_string($gross)
            || !is_string($discount) || !is_string($net)
            || !is_array($components) || !array_is_list($components)
            || ($method === 'TRANSFERENCIA'
                && (!is_string($receipt['bank'] ?? null) || trim($receipt['bank']) === ''))
            || !is_string($receipt['movement_date'] ?? null)
        ) {
            throw SifException::conflict('UC023 first fiscal draft lacks a confirmed frozen course receipt');
        }
        foreach (['ds_order', 'dsOrder', 'DS_ORDER'] as $forbidden) {
            if (!in_array($receipt[$forbidden] ?? null, [null, ''], true)
                || !in_array($scope[$forbidden] ?? null, [null, ''], true)) {
                throw SifException::conflict('UC023 manual draft may not invent a Redsys order');
            }
        }
        $plan = (new ConfirmedReceiptInvoiceRoutingPolicy())->plan(
            $net, $paidBefore, $amount, $issuedCoverage, $idpag, $reference, 'ON_RECEIPT'
        );
        if ($plan['new_invoice_amount'] !== $plan['receipt_amount']
            || $plan['invoice_allocations'] !== []) {
            throw SifException::conflict('UC023 cannot draft an already-covered course receipt');
        }
        $slice = (new CourseInstallmentDiscountAllocator())->allocate(
            $gross, $discount, $net, $paidBefore, $amount
        );
        $lines = [['source_type' => 'INSCRIPCIO', 'source_id' => $id,
            'total' => $slice['import_base']]];
        if ($slice['discount_amount'] !== '0.00') {
            if ($components === []) {
                throw SifException::conflict('Frozen discount components are required for a discounted first fraction');
            }
            $approved = (new CourseInstallmentDiscountComponentsAllocator())->allocate(
                $components, $net, $paidBefore, $amount,
                $slice['discount_amount'], $discount
            );
            foreach ($approved as $component) {
                $lines[] = [
                    'source_type' => null, 'source_id' => null,
                    'total' => '-' . $component['amount'],
                    'discount_amount' => $component['amount'],
                    'discount_origin' => $component['origin'],
                    'discount_text' => $component['text'],
                ];
            }
        } elseif ($discount === '0.00' && $components !== []) {
            throw SifException::conflict('UC023 frozen discounts cannot be silently introduced');
        }
        $key = $plan['invoice_idempotency_key'];
        $payment = [
            'movement_type' => 'CHARGE', 'method' => $method,
            'source_channel' => 'INTRANET', 'reference' => $reference,
            'movement_date' => $receipt['movement_date'], 'idpag' => $idpag,
            'allocation_type' => 'INSTALLMENT_PAYMENT',
            'idempotency_key' => 'PAYMENT|' . $key,
            'amount' => $plan['receipt_amount'],
        ];
        if ($method === 'TRANSFERENCIA') {
            $payment['bank'] = $receipt['bank'];
        }
        return [
            'type' => 'F1', 'source_channel' => 'INTRANET',
            'uuid_operation' => $scope['uuid_operation'] ?? null,
            'idempotency_key' => $key,
            'billing' => ['nif' => $scope['billing_nif'] ?? null],
            'totals' => ['total' => $slice['total']],
            'relations' => [['source_type' => 'INSCRIPCIO',
                'source_id' => $id, 'idpag' => $idpag]],
            'course_receipt_existing_allocations' => [],
            'payment' => $payment, 'lines' => $lines,
            // This is commercial math, not a complete tax/AEAT invoice payload.
            'frozen_discount_share' => $slice['discount_amount'],
        ];
    }
}

