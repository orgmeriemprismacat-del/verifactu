<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-090 candidate-only N:M reconciliation of frozen fiscal lines and fund lots.
 * This deliberately cannot allocate a shared line's surplus among payers.
 * Inputs must be assembled from authoritative, locked WEB/SIF evidence by a
 * separate caller. This class does not verify completeness, bank ownership,
 * fiscal correction, representation or an entitlement to money/credit.
 */
final class LateDiscountMultiPayerSettlementPreview
{
    private const MAX_ROWS = 300;
    private const MAX_CENTS = 99999999999;

    /**
     * @param list<array{line_ref:string,id_insc:int,invoice_uuid:string,net_before_cents:int,net_after_cents:int}> $lines
     * @param list<array{uuid_movement:string,uuid_payment:string,line_ref:string,payer_party_key:string,paid_cents:int,reversed_cents:int,refunded_cents:int,credited_cents:int}> $lots
     * @return array<string,mixed>
     */
    public function preview(array $lines, array $lots, int $approvedReductionCents): array
    {
        if ($lines === [] || count($lines) > self::MAX_ROWS || count($lots) > self::MAX_ROWS
            || $approvedReductionCents <= 0 || $approvedReductionCents > self::MAX_CENTS) {
            throw new \InvalidArgumentException('UC090 invalid N:M candidate scope.');
        }
        $byLine = [];
        $discount = 0;
        foreach ($lines as $line) {
            if (!is_array($line)) throw new \InvalidArgumentException('UC090 invalid frozen line.');
            $ref = self::token($line['line_ref'] ?? null, 80);
            $idInsc = $line['id_insc'] ?? null;
            $invoice = self::uuid($line['invoice_uuid'] ?? null);
            $before = self::cents($line['net_before_cents'] ?? null);
            $after = self::cents($line['net_after_cents'] ?? null);
            if (!is_int($idInsc) || $idInsc < 1 || $after > $before || isset($byLine[$ref])) {
                throw new \DomainException('UC090 frozen line is repeated or economically inconsistent.');
            }
            $discount += $before - $after;
            $byLine[$ref] = [
                'id_insc' => $idInsc, 'invoice_uuid' => $invoice,
                'net_before_cents' => $before, 'net_after_cents' => $after,
                'paid_cents' => 0, 'reversed_cents' => 0, 'returned_cents' => 0,
                'payers' => [], 'payment_uuids' => [],
            ];
        }
        if ($discount !== $approvedReductionCents) {
            throw new \DomainException('UC090 N:M line reductions do not match the approved amount.');
        }
        $movementIds = [];
        $paymentPayers = [];
        $lotFingerprint = [];
        foreach ($lots as $lot) {
            if (!is_array($lot)) throw new \InvalidArgumentException('UC090 invalid fund lot.');
            $movement = self::uuid($lot['uuid_movement'] ?? null);
            $payment = self::uuid($lot['uuid_payment'] ?? null);
            $ref = self::token($lot['line_ref'] ?? null, 80);
            $payer = self::token($lot['payer_party_key'] ?? null, 100);
            if (isset($movementIds[$movement]) || !isset($byLine[$ref])
                || (isset($paymentPayers[$payment]) && $paymentPayers[$payment] !== $payer)) {
                throw new \DomainException('UC090 fund source is duplicate, unbound or has conflicting payers.');
            }
            $movementIds[$movement] = true;
            $paymentPayers[$payment] = $payer;
            $paid = self::cents($lot['paid_cents'] ?? null);
            $reversed = self::cents($lot['reversed_cents'] ?? null);
            $refunded = self::cents($lot['refunded_cents'] ?? null);
            $credited = self::cents($lot['credited_cents'] ?? null);
            if ($paid === 0 || $reversed > $paid || $refunded + $credited > $paid - $reversed
                || ($reversed > 0 && ($refunded > 0 || $credited > 0))) {
                throw new \DomainException('UC090 fund lot cannot be consumed twice or exceed its source.');
            }
            $byLine[$ref]['paid_cents'] += $paid;
            $byLine[$ref]['reversed_cents'] += $reversed;
            $byLine[$ref]['returned_cents'] += $refunded + $credited;
            $byLine[$ref]['payers'][$payer] = true;
            $byLine[$ref]['payment_uuids'][$payment] = true;
            $lotFingerprint[$movement] = [$payment, $ref, $payer, $paid, $reversed, $refunded, $credited];
        }

        ksort($byLine, SORT_STRING);
        ksort($lotFingerprint, SORT_STRING);
        $byPayer = [];
        $lineResults = [];
        $debt = 0;
        $unallocatedSurplus = 0;
        $unverifiedSurplus = 0;
        $mixedPayer = false;
        foreach ($byLine as $ref => $row) {
            if ($row['paid_cents'] > $row['net_before_cents']) {
                throw new \DomainException('UC090 fund attributed above the frozen original line price.');
            }
            $cash = $row['paid_cents'] - $row['reversed_cents'] - $row['returned_cents'];
            $openDebt = max(0, $row['net_after_cents'] - $cash);
            $candidate = max(0, $cash - $row['net_after_cents']);
            $debt += $openDebt;
            $unverifiedSurplus += $candidate;
            $keys = array_keys($row['payers']);
            sort($keys, SORT_STRING);
            $payments = array_keys($row['payment_uuids']);
            sort($payments, SORT_STRING);
            $isSharedLine = count($keys) > 1;
            $mixedPayer = $mixedPayer || $isSharedLine;
            $lineResults[$ref] = [
                'id_insc' => $row['id_insc'],
                'invoice_uuid' => $row['invoice_uuid'],
                'paid_cents' => $row['paid_cents'],
                'reversed_cents' => $row['reversed_cents'],
                'returned_cents' => $row['returned_cents'],
                'remaining_debt_cents' => $openDebt,
                'candidate_surplus_cents' => $candidate,
                'payer_party_keys' => $keys,
                'payment_uuids' => $payments,
                'allocation_status' => $isSharedLine ? 'SHARED_LINE_PAYER_ALLOCATION_REVIEW'
                    : ($keys === [] ? 'NO_RECORDED_PAYMENT_REVIEW' : 'SINGLE_DECLARED_PAYER_REVIEW'),
            ];
            if ($isSharedLine || $keys === []) {
                $unallocatedSurplus += $candidate;
                continue;
            }
            $payer = $keys[0];
            if (!isset($byPayer[$payer])) {
                $byPayer[$payer] = ['remaining_debt_cents' => 0, 'candidate_surplus_cents' => 0,
                    'invoices' => [], 'line_refs' => []];
            }
            $byPayer[$payer]['remaining_debt_cents'] += $openDebt;
            $byPayer[$payer]['candidate_surplus_cents'] += $candidate;
            $byPayer[$payer]['invoices'][$row['invoice_uuid']] = true;
            $byPayer[$payer]['line_refs'][] = $ref;
        }
        ksort($byPayer, SORT_STRING);
        foreach ($byPayer as &$row) {
            $row['invoices'] = array_keys($row['invoices']);
            sort($row['invoices'], SORT_STRING);
            sort($row['line_refs'], SORT_STRING);
            $row['status'] = $row['remaining_debt_cents'] > 0 && $row['candidate_surplus_cents'] > 0
                ? 'MIXED_DEBT_AND_SURPLUS_REVIEW' : 'PAYER_AND_FISCAL_REVIEW';
        }
        unset($row);
        // Canonicalize set insertion order before producing the diagnostic hash.
        foreach ($byLine as &$fingerprintLine) {
            ksort($fingerprintLine['payers'], SORT_STRING);
            ksort($fingerprintLine['payment_uuids'], SORT_STRING);
        }
        unset($fingerprintLine);
        return [
            'status' => $mixedPayer ? 'SHARED_LINE_PAYER_ALLOCATION_REVIEW' : 'CANDIDATE_ONLY_REVIEW',
            'approved_reduction_cents' => $discount,
            'remaining_debt_cents' => $debt,
            'candidate_surplus_cents' => $unverifiedSurplus,
            'unallocated_shared_surplus_cents' => $unallocatedSurplus,
            'line_results' => $lineResults,
            'by_payer' => $byPayer,
            'preview_input_fingerprint' => hash('sha256', json_encode([$byLine, $lotFingerprint], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)),
            'reconciliation_complete' => false,
            'payer_verified' => false,
            'fiscal_effect_authorized' => false,
            'financial_effect_authorized' => false,
        ];
    }

    private static function cents(mixed $value): int
    {
        if (!is_int($value) || $value < 0 || $value > self::MAX_CENTS) {
            throw new \InvalidArgumentException('UC090 requires bounded integer cents, never float.');
        }
        return $value;
    }

    private static function uuid(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $value) !== 1) {
            throw new \InvalidArgumentException('UC090 requires a canonical UUID.');
        }
        return strtolower($value);
    }

    private static function token(mixed $value, int $max): string
    {
        if (!is_string($value) || strlen($value) < 1 || strlen($value) > $max
            || preg_match('/^[A-Za-z0-9._:-]+$/D', $value) !== 1) {
            throw new \InvalidArgumentException('UC090 invalid fund or line token.');
        }
        return $value;
    }
}
