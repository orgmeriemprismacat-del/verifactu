<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-090 read-only, conservative bridge from the drift-checked frozen SIF
 * coverage graph to the N:M candidate money preview. No financial authority.
 *
 * The line quotes and payer provenance must be supplied by trusted, locked
 * commercial readers; never accept either from a browser. This bridge does
 * not verify real bank ownership, eligibility, tax correction or consent.
 */
final class LateDiscountFrozenLotPreviewAdapter
{
    private const MAX_ROWS = 300;

    /**
     * @param array<string,mixed> $coverage Frozen evidence from inspectFrozenEvidenceForPreview().
     * @param list<array{line_ref:string,invoice_uuid:string,invoice_line_id:int,id_insc:int,net_before_cents:int,net_after_cents:int}> $quotes
     * @param array<string,array{party_key:string,origin:string}> $payerByCharge
     * @return array<string,mixed> Strictly an unverified candidate for review.
     */
    public function inspect(
        array $coverage, array $quotes, array $payerByCharge, int $approvedReductionCents
    ): array {
        if (($coverage['status'] ?? null) !== 'FROZEN_EVIDENCE_PREVIEW_ONLY'
            || ($coverage['reconciliation_complete'] ?? null) !== false
            || ($coverage['financial_effect_authorized'] ?? null) !== false
            || ($coverage['fiscal_effect_authorized'] ?? null) !== false
            || !self::hash($coverage['source_fingerprint'] ?? null)
            || !self::hash($coverage['recorded_evidence_hash'] ?? null)
            || !is_array($coverage['evidence'] ?? null)) {
            throw new \DomainException('UC090 requires a drift-checked internal frozen graph.');
        }
        $evidence = $coverage['evidence'];
        foreach (['invoices','payments','global_confirmed_charge_scopes','fund_movements'] as $key) {
            if (!is_array($evidence[$key] ?? null) || count($evidence[$key]) > self::MAX_ROWS) {
                throw new \DomainException('UC090 frozen SIF evidence is incomplete.');
            }
        }
        if ($quotes === [] || count($quotes) > self::MAX_ROWS || count($payerByCharge) > self::MAX_ROWS) {
            throw new \DomainException('UC090 quote and payer scopes require review.');
        }
        $wanted = [];
        $lines = [];
        $lineRefs = [];
        foreach ($quotes as $q) {
            if (!is_array($q) || !is_int($q['id_insc'] ?? null) || $q['id_insc'] < 1
                || !is_int($q['invoice_line_id'] ?? null) || $q['invoice_line_id'] < 1
                || !is_string($q['line_ref'] ?? null)
                || preg_match('/^[A-Za-z0-9._:-]{1,80}$/D', $q['line_ref']) !== 1) {
                throw new \DomainException('UC090 source quote is not a uniquely frozen fiscal line.');
            }
            $invoice = self::uuid($q['invoice_uuid'] ?? null);
            $lineId = (string)$q['invoice_line_id'];
            $key = $invoice . ':' . $lineId;
            if (isset($wanted[$key]) || isset($lineRefs[$q['line_ref']])) {
                throw new \DomainException('UC090 repeated fiscal line or commercial quote.');
            }
            $invoiceNode = $evidence['invoices'][$invoice] ?? null;
            $found = false;
            foreach (is_array($invoiceNode['lines'] ?? null) ? $invoiceNode['lines'] : [] as $row) {
                if ((string)($row['ID'] ?? '') !== $lineId) continue;
                if (($row['SOURCE_TYPE'] ?? null) !== 'INSCRIPCIO'
                    || (string)($row['SOURCE_ID'] ?? '') !== (string)$q['id_insc']) {
                    throw new \DomainException('UC090 fiscal line does not belong to quoted enrollment.');
                }
                $found = true;
                break;
            }
            if (!$found) throw new \DomainException('UC090 quoted fiscal line is not in frozen invoice.');
            foreach (['net_before_cents','net_after_cents'] as $moneyKey) {
                if (!is_int($q[$moneyKey] ?? null) || $q[$moneyKey] < 0) {
                    throw new \DomainException('UC090 only accepts authoritative integer-cent quotes.');
                }
            }
            if ($q['net_before_cents'] < $q['net_after_cents']) {
                throw new \DomainException('UC090 quote increases rather than discounts net price.');
            }
            $wanted[$key] = [
                'line_ref' => $q['line_ref'], 'id_insc' => $q['id_insc'],
                'invoice_uuid' => $invoice,
            ];
            $lineRefs[$q['line_ref']] = true;
            $lines[] = [
                'line_ref' => $q['line_ref'], 'id_insc' => $q['id_insc'],
                'invoice_uuid' => $invoice,
                'net_before_cents' => $q['net_before_cents'],
                'net_after_cents' => $q['net_after_cents'],
            ];
        }
        // If another enrollment line is present on a selected invoice, this
        // may be a shared receipt or a second fraction not in the quote. Deny
        // a silent partial claim rather than reconstructing a current price.
        foreach ($evidence['invoices'] as $invoiceId => $node) {
            if (!is_array($node) || !is_array($node['lines'] ?? null)) {
                throw new \DomainException('UC090 frozen invoice composition unavailable.');
            }
            foreach ($node['lines'] as $row) {
                if (($row['SOURCE_TYPE'] ?? null) !== 'INSCRIPCIO') continue;
                $source = $row['SOURCE_ID'] ?? null;
                foreach ($quotes as $q) {
                    if ((string)$source !== (string)$q['id_insc']) continue;
                    $fiscalKey = $invoiceId . ':' . (string)($row['ID'] ?? '');
                    if (!isset($wanted[$fiscalKey])) {
                        throw new \DomainException('UC090 a frozen enrollment invoice line was excluded from the quote.');
                    }
                }
            }
        }

        $lots = [];
        $seenMovements = [];
        $usedPayers = [];
        foreach ($evidence['fund_movements'] as $key => $row) {
            if (!is_array($row)) throw new \DomainException('UC090 fund node malformed.');
            $uuidMovement = self::uuid($row['UUID_MOVEMENT'] ?? null);
            if ($key !== $uuidMovement || isset($seenMovements[$uuidMovement])) {
                throw new \DomainException('UC090 fund identities are inconsistent.');
            }
            $seenMovements[$uuidMovement] = true;
            $invoice = $row['UUID_FACTURA'] ?? null;
            $lineId = $row['ID_FACTURA_LINIA'] ?? null;
            if ($invoice === null || $lineId === null) {
                // Outside the quoted line; any global financial dependency
                // is still captured by the frozen graph and needs fiscal review.
                continue;
            }
            $lineKey = self::uuid($invoice) . ':' . (string)$lineId;
            if (!isset($wanted[$lineKey])) continue;
            $target = $wanted[$lineKey];
            if (($row['MOVEMENT_TYPE'] ?? null) !== 'EXTERNAL_ALLOCATION'
                || ($row['CURRENCY'] ?? null) !== 'EUR'
                || (string)($row['ID_INSC_DESTI'] ?? '') !== (string)$target['id_insc']
                || ($row['REVERSES_UUID_MOVEMENT'] ?? null) !== null) {
                throw new \DomainException('UC090 correction/refund/reversal on line requires full provenance review.');
            }
            $uuidPayment = self::uuid($row['UUID_PAYMENT'] ?? null);
            $payment = $evidence['payments'][$uuidPayment] ?? null;
            $scope = $evidence['global_confirmed_charge_scopes'][$uuidPayment] ?? null;
            if (!is_array($payment) || ($payment['TIPUS_MOVIMENT'] ?? null) !== 'CHARGE'
                || ($payment['ESTAT'] ?? null) !== 'CONFIRMED'
                || !is_array($scope)
                || ($scope['has_attribution_gaps'] ?? null) !== false
                || ($scope['has_unreviewed_allocation_type'] ?? null) !== false
                || (string)($scope['reversal_count'] ?? '') !== '0') {
                throw new \DomainException('UC090 payment is unconfirmed or shared coverage is ambiguous.');
            }
            $owner = $payerByCharge[$uuidPayment] ?? null;
            if (!is_array($owner)
                || !is_string($owner['party_key'] ?? null)
                || preg_match('/^[A-Za-z0-9._:-]{1,100}$/D', $owner['party_key']) !== 1
                || !in_array($owner['origin'] ?? null, ['PAY_CHECKOUT_DECLARED','MANUAL_BANK_REVIEWED'], true)) {
                throw new \DomainException('UC090 every CHARGE must have trusted commercial payer provenance.');
            }
            $amount = self::cents($row['IMPORT'] ?? null);
            if ($amount < 1) throw new \DomainException('UC090 recorded payment lot is not positive.');
            $lots[] = [
                'uuid_movement' => $uuidMovement,
                'uuid_payment' => $uuidPayment,
                'line_ref' => $target['line_ref'],
                'payer_party_key' => $owner['party_key'],
                'paid_cents' => $amount,
                'reversed_cents' => 0,
                'refunded_cents' => 0,
                'credited_cents' => 0,
            ];
            $usedPayers[$uuidPayment] = $owner['origin'];
        }
        // Even a refund or transfer without the quoted line ID can consume
        // that line's source through the separate provenance graph. No
        // inferred remaining entitlement while such history exists.
        if (($evidence['fund_provenance'] ?? []) !== []
            || ($evidence['rectification_relations'] ?? []) !== []
            || ($evidence['credit_balances'] ?? []) !== []) {
            throw new \DomainException('UC090 related reversions, fiscal corrections or credit history require specialist reconciliation.');
        }
        foreach ($evidence['payments'] as $row) {
            if (!is_array($row) || !in_array($row['TIPUS_MOVIMENT'] ?? null, ['CHARGE','COMPENSATION'], true)) {
                throw new \DomainException('UC090 historical refund or unclassified payment requires review.');
            }
        }
        if (count($lots) > self::MAX_ROWS) {
            throw new \DomainException('UC090 candidate lot limit reached.');
        }
        $candidate = (new LateDiscountMultiPayerSettlementPreview())
            ->preview($lines, $lots, $approvedReductionCents);
        ksort($usedPayers, SORT_STRING);
        $candidate['source_status'] = 'DRIFT_CHECKED_FROZEN_GRAPH_WITH_UNVERIFIED_PAYERS';
        $candidate['coverage_fingerprint'] = $coverage['source_fingerprint'];
        $candidate['payer_provenance_by_payment'] = $usedPayers;
        $candidate['reconciliation_complete'] = false;
        $candidate['payer_verified'] = false;
        $candidate['financial_effect_authorized'] = false;
        $candidate['fiscal_effect_authorized'] = false;
        return $candidate;
    }

    private static function hash(mixed $hash): bool
    {
        return is_string($hash) && preg_match('/^[a-f0-9]{64}$/D',$hash) === 1;
    }

    private static function uuid(mixed $uuid): string
    {
        if (!is_string($uuid)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $uuid) !== 1) {
            throw new \DomainException('UC090 invalid fund/invoice UUID.');
        }
        return strtolower($uuid);
    }

    private static function cents(mixed $amount): int
    {
        if (!is_string($amount)
            || preg_match('/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D', $amount, $matches) !== 1) {
            throw new \DomainException('UC090 requires exact SIF decimal strings.');
        }
        return ((int)$matches[1] * 100) + (int)str_pad($matches[2] ?? '', 2, '0');
    }
}
