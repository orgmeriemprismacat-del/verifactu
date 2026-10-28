<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Exact, bounded fiscal invoice parts for one authenticated original payer.
 * A plan never instructs a bank, emits UC029 credit or records UC028 REFUND.
 */
final class LateDiscountFamilySettlementPartsPolicy
{
    public function build(array $mandate, array $consent, array $live, array $fiscal): array
    {
        if (($mandate['version'] ?? null) !== 'UC090_FAMILY_PAYER_MANDATE_V1'
            || ($fiscal['plan']['version'] ?? null) !== 'UC090_FAMILY_FISCAL_ALLOCATION_V1'
            || ($live['status'] ?? null) !== 'FAMILY_ORIGINAL_PAYER_LOTS_LOCKED_VERIFIED'
            || ($live['financial_effect_authorized'] ?? null) !== false
            || ($live['settlement_ready'] ?? null) !== false
            || ($consent['status'] ?? null) !== 'CHOICE_RECORDED_PENDING_SETTLEMENT'
            || ($consent['verified_private_consent'] ?? null) !== true
            || !in_array($consent['choice'] ?? null, ['REFUND', 'CREDIT_BALANCE'], true)) {
            throw new \DomainException('UC090 family settlement has no verified fiscal, source and customer-choice evidence.');
        }
        $case = $mandate['case_id'] ?? null;
        if (!is_string($case) || preg_match('/^UC090\.FAMILY\.[a-f0-9]{64}$/D', $case) !== 1) {
            throw new \DomainException('UC090 family money case identity invalid.');
        }
        $request = LateDiscountFamilyData::uuid($mandate['request_id'] ?? null);
        $approval = $mandate['approval_id'] ?? null;
        LateDiscountPayerContext::token((string)$approval, 100);
        $payer = $mandate['payer_party_key'] ?? null;
        if (!is_string($payer) || preg_match('/^verified-receipt-[a-f0-9]{64}$/D', $payer) !== 1) {
            throw new \DomainException('UC090 family money payer invalid.');
        }
        $amount = LateDiscountFamilyData::integer($mandate['candidate_cents'] ?? null, 99999999999);
        if ($amount < 1 || ($consent['case_id'] ?? null) !== $case
            || ($consent['payer_party_key'] ?? null) !== $payer
            || ($consent['amount_cents'] ?? null) !== $amount
            || ($consent['payer_slice_fingerprint'] ?? null) !== ($mandate['payer_slice_fingerprint'] ?? null)
            || ($consent['locked_fund_scope_hash'] ?? null) !== ($mandate['locked_fund_scope_hash'] ?? null)
            || ($live['payer_party_key'] ?? null) !== $payer
            || ($live['candidate_cents'] ?? null) !== $amount
            || ($live['source_scope_fingerprint'] ?? null) !== ($mandate['locked_fund_scope_hash'] ?? null)
            || ($fiscal['plan']['intake_request_id'] ?? null) !== $request
            || ($fiscal['plan']['approval_id'] ?? null) !== $approval
            || ($fiscal['plan']['id_insc'] ?? null) !== ($mandate['id_insc'] ?? null)
            || !is_array($fiscal['plan']['invoices'] ?? null)
            || !is_array($live['original_lots'] ?? null)
            || !array_is_list($live['original_lots'])
            || $live['original_lots'] === []
            || count($live['original_lots']) > 300) {
            throw new \DomainException('UC090 family money source and genuine payer choice have drifted.');
        }
        $lineLimits = [];
        foreach ($fiscal['plan']['invoices'] as $uuid => $invoice) {
            $invoiceUuid = LateDiscountFamilyData::uuid($uuid);
            if ($uuid !== $invoiceUuid || !is_array($invoice)
                || !is_array($invoice['lines'] ?? null)) {
                throw new \DomainException('UC090 family fiscal invoice is malformed.');
            }
            foreach ($invoice['lines'] as $line) {
                $lineId = LateDiscountFamilyData::id($line['invoice_line_id'] ?? null);
                $before = LateDiscountFamilyData::integer($line['before_cents'] ?? null);
                $after = LateDiscountFamilyData::integer($line['after_cents'] ?? null);
                $reduction = LateDiscountFamilyData::integer($line['reduction_cents'] ?? null);
                $ref = $uuid . ':' . $lineId;
                if ($reduction !== $before - $after || isset($lineLimits[$ref])) {
                    throw new \DomainException('UC090 family fiscal line delta invalid.');
                }
                $lineLimits[$ref] = $reduction;
            }
        }
        if ($lineLimits === [] || count($lineLimits) > 300) {
            throw new \DomainException('UC090 family settlement has no original fiscal lines.');
        }
        $invoices = [];
        $usedLines = [];
        $usedLots = [];
        $total = 0;
        foreach ($live['original_lots'] as $lot) {
            if (!is_array($lot) || array_keys($lot) !== [
                'uuid_movement','uuid_payment','uuid_factura','invoice_line_id',
                'line_ref','payer_party_key','return_cents',
            ]) {
                throw new \DomainException('UC090 family exact spending source shape invalid.');
            }
            $movement = LateDiscountFamilyData::uuid($lot['uuid_movement']);
            $payment = LateDiscountFamilyData::uuid($lot['uuid_payment']);
            $invoice = LateDiscountFamilyData::uuid($lot['uuid_factura']);
            $id = LateDiscountFamilyData::id($lot['invoice_line_id']);
            $ref = $invoice . ':' . $id;
            $cents = LateDiscountFamilyData::integer($lot['return_cents'] ?? null, 99999999999);
            if ($cents < 1 || isset($usedLots[$movement])
                || !isset($lineLimits[$ref]) || $ref !== ($lot['line_ref'] ?? null)
                || $lot['payer_party_key'] !== $payer
                || $cents > $lineLimits[$ref] - ($usedLines[$ref] ?? 0)) {
                throw new \DomainException('UC090 family original money is duplicated, foreign or over allocated.');
            }
            $usedLots[$movement] = true;
            $usedLines[$ref] = ($usedLines[$ref] ?? 0) + $cents;
            $invoices[$invoice]['invoice_uuid'] = $invoice;
            $invoices[$invoice]['amount_cents'] = ($invoices[$invoice]['amount_cents'] ?? 0) + $cents;
            $invoices[$invoice]['lots'][] = [
                'uuid_movement' => $movement,
                'uuid_payment' => $payment,
                'invoice_line_id' => $id,
                'return_cents' => $cents,
            ];
            $total += $cents;
            if ($total > 99999999999) {
                throw new \DomainException('UC090 original payer allocation exceeds monetary bound.');
            }
        }
        if ($total !== $amount || count($invoices) > 300) {
            throw new \DomainException('UC090 original payer settlement parts differ from recorded choice.');
        }
        ksort($invoices, SORT_STRING);
        foreach ($invoices as &$invoice) {
            usort($invoice['lots'], static fn (array $a, array $b): int =>
                strcmp($a['uuid_movement'], $b['uuid_movement']));
        }
        unset($invoice);
        $plan = [
            'version' => 'UC090_FAMILY_SETTLEMENT_PARTS_V1',
            'case_id' => $case,
            'request_id' => $request,
            'approval_id' => $approval,
            'id_insc' => $mandate['id_insc'],
            'payer_party_key' => $payer,
            'choice' => $consent['choice'],
            'consent_proof_hash' => LateDiscountFamilyData::hash($consent['proof_hash'] ?? null),
            'mandate_hash' => LateDiscountFamilyData::hash($mandate['mandate_snapshot_hash'] ?? null),
            'source_scope_hash' => $live['source_scope_fingerprint'],
            'fiscal_plan_hash' => LateDiscountFamilyData::hash($fiscal['plan_hash'] ?? null),
            'amount_cents' => $total,
            'invoices' => array_values($invoices),
        ];
        return [
            'status' => 'FAMILY_EXACT_MONEY_PLAN_PENDING_EXECUTION',
            'case_id' => $case,
            'choice' => $plan['choice'],
            'amount_cents' => $total,
            'invoice_count' => count($invoices),
            'plan' => $plan,
            'plan_hash' => LateDiscountFamilyData::digest($plan),
            'payer_consent_verified' => true,
            'original_lots_currently_unspent_verified' => true,
            'bank_refund_confirmed' => false,
            'financial_effect_authorized' => false,
        ];
    }
}
