<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Real SIF reconciliation after the canonical fiscal correction, not a preview.
 * Supported scope: one complete-course original F1, any number of unchanged
 * direct CHARGEs, one independently verified payer/fund owner. No FIFO split
 * between different owners, historical backfill, browser evidence, or money.
 * Caller owns the transaction; fiscal ACL and enrollment locks remain held.
 */
final class LateDiscountPostFiscalReconciliation
{
    public function __construct(private \PDO $db, private LateDiscountFiscalWorkflow $fiscal) {}

    public function inspect(string $case, string $invoice): array
    {
        if (!$this->db->inTransaction()) {
            throw new \LogicException('UC090 reconciliation needs one caller-owned SIF transaction.');
        }
        $fiscal = $this->fiscal->statusInTransaction($case, $invoice);
        if (($fiscal['status'] ?? null) !== 'FISCAL_CORRECTION_RECORDED'
            || ($fiscal['case_id'] ?? null) !== $case || ($fiscal['invoice_uuid'] ?? null) !== $invoice
            || ($fiscal['financial_effect_authorized'] ?? null) !== false
            || !self::sha($fiscal['fiscal_proof_hash'] ?? null)) {
            throw new \DomainException('UC090 confirmed canonical fiscal correction is required.');
        }
        $grant = $fiscal['locked_grant'] ?? null;
        $intake = $fiscal['locked_intake'] ?? null;
        if (!is_array($grant) || !is_array($intake)
            || ($grant['approval_id'] ?? null) !== $case
            || ($grant['source_snapshot_hash'] ?? null) !== ($intake['source_fingerprint'] ?? null)
            || !is_int($grant['id_insc'] ?? null) || $grant['id_insc'] < 1
            || ($grant['id_insc'] ?? null) !== ($intake['id_insc'] ?? null)
            || !is_int($grant['before_net_cents'] ?? null) || $grant['before_net_cents'] < 1
            || !is_int($grant['after_net_cents'] ?? null) || $grant['after_net_cents'] < 0
            || $grant['after_net_cents'] >= $grant['before_net_cents']
            || ($fiscal['fiscal_effect_cents'] ?? null) !== $grant['after_net_cents'] - $grant['before_net_cents']
            || !is_string($grant['line_ref'] ?? null)
            || preg_match('/^UC090\.LINIA\.([1-9][0-9]{0,11})$/D', $grant['line_ref'], $match) !== 1) {
            throw new \DomainException('UC090 fiscal/price/enrollment binding is incomplete.');
        }
        $id = $grant['id_insc']; $lineId = $match[1];
        $corrector = self::uuid($fiscal['rectification_uuid'] ?? null);
        $recorded = (new LateDiscountRecordedCoverageSource())->inspect($this->db, $grant);
        $old = $recorded['evidence'];
        foreach (['invoices','payments','fund_movements','global_confirmed_charge_scopes',
            'fund_provenance','credit_balances','rectification_relations'] as $field) {
            if (!is_array($old[$field] ?? null)) {
                throw new \DomainException('UC090 original graph is incomplete.');
            }
        }
        if (array_keys($old['invoices']) !== [$invoice] || $old['fund_provenance'] !== []
            || $old['credit_balances'] !== [] || $old['rectification_relations'] !== []
            || $old['payments'] === [] || count($old['payments']) > 200) {
            throw new \DomainException('UC090 shared, transferred or previously settled scope needs its approved plan.');
        }
        $ledger = (new LateDiscountSifLedgerEvidenceReader())->inspect($this->db, $id);
        if (($ledger['id_insc'] ?? null) !== $id || ($ledger['has_shared_invoice'] ?? null) !== false
            || !is_array($ledger['invoice_composition'] ?? null)
            || !isset($ledger['invoice_composition'][$invoice])
            || array_diff(array_keys($ledger['invoice_composition']), [$invoice, $corrector]) !== []) {
            throw new \DomainException('UC090 another fiscal obligation or participant entered the scope.');
        }
        $originalLines = $ledger['invoice_composition'][$invoice];
        if (count($originalLines) !== 1
            || (string)($originalLines[0]['ID'] ?? '') !== $lineId
            || ($originalLines[0]['SOURCE_TYPE'] ?? null) !== 'INSCRIPCIO'
            || (string)($originalLines[0]['SOURCE_ID'] ?? '') !== (string)$id
            || self::cents($originalLines[0]['TOTAL'] ?? null) !== $grant['before_net_cents']
            || !self::same($originalLines, $old['invoices'][$invoice]['lines'] ?? null)) {
            throw new \DomainException('UC090 original invoice lines changed after commercial approval.');
        }
        $links = $this->rows('SELECT UUID_FACTURA_RECTIFICATIVA,UUID_FACTURA_RECTIFICADA '
            . 'FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA IN (?,?) '
            . 'OR UUID_FACTURA_RECTIFICATIVA IN (?,?) ORDER BY ID LIMIT 301 FOR UPDATE',
            [$invoice,$corrector,$invoice,$corrector]);
        if (count($links) !== 1 || ($links[0]['UUID_FACTURA_RECTIFICATIVA'] ?? null) !== $corrector
            || ($links[0]['UUID_FACTURA_RECTIFICADA'] ?? null) !== $invoice) {
            throw new \DomainException('UC090 fiscal transition includes another correction.');
        }
        $allocations = $this->rows('SELECT ID,UUID_PAYMENT,UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO '
            . 'FROM payment_allocation WHERE UUID_FACTURA IN (?,?) ORDER BY ID LIMIT 301 FOR UPDATE',
            [$invoice,$corrector]);
        if (!self::same($allocations, $old['invoices'][$invoice]['allocations'] ?? null)) {
            throw new \DomainException('UC090 payments/allocations changed after the frozen grant.');
        }
        $liveFunds = [];
        foreach ($ledger['fund_movements'] ?? [] as $fund) {
            if (!is_array($fund)) throw new \DomainException('UC090 malformed current fund lot.');
            $uuid = self::uuid($fund['UUID_MOVEMENT'] ?? null);
            if (isset($liveFunds[$uuid])) throw new \DomainException('UC090 duplicate current fund lot.');
            $liveFunds[$uuid] = $fund;
        }
        if ($liveFunds === [] || count($liveFunds) > 200 || !self::same($liveFunds, $old['fund_movements'])) {
            throw new \DomainException('UC090 fund history changed; never refresh a chosen entitlement.');
        }
        $ids = array_keys($liveFunds);
        $in = implode(',', array_fill(0, count($ids), '?'));
        $consumption = $this->rows('SELECT ID FROM enrollment_fund_movement_provenance '
            . 'WHERE UUID_MOVEMENT IN (' . $in . ') OR UUID_SOURCE_MOVEMENT IN (' . $in . ') '
            . 'ORDER BY ID LIMIT 301 FOR UPDATE', array_merge($ids,$ids));
        $credits = $this->rows('SELECT UUID_CREDIT FROM credit_balance '
            . 'WHERE UUID_FACTURA_ORIGEN IN (?,?) OR UUID_FACTURA_RECTIFICATIVA IN (?,?) '
            . 'ORDER BY UUID_CREDIT LIMIT 301 FOR UPDATE', [$invoice,$corrector,$invoice,$corrector]);
        if ($consumption !== [] || $credits !== []) {
            throw new \DomainException('UC090 sources have already funded another movement or credit.');
        }
        $byPayment = []; $paid = 0;
        foreach ($liveFunds as $fund) {
            if (($fund['MOVEMENT_TYPE'] ?? null) !== 'EXTERNAL_ALLOCATION'
                || ($fund['UUID_FACTURA'] ?? null) !== $invoice
                || (string)($fund['ID_FACTURA_LINIA'] ?? '') !== $lineId
                || (string)($fund['ID_INSC_DESTI'] ?? '') !== (string)$id
                || ($fund['ID_INSC_ORIGEN'] ?? null) !== null
                || ($fund['UUID_CREDIT'] ?? null) !== null
                || ($fund['REVERSES_UUID_MOVEMENT'] ?? null) !== null
                || ($fund['CURRENCY'] ?? null) !== 'EUR') {
                throw new \DomainException('UC090 direct full-course lots cannot contain another effect.');
            }
            $charge = self::uuid($fund['UUID_PAYMENT'] ?? null);
            $amount = self::cents($fund['IMPORT'] ?? null);
            if ($amount <= 0 || $paid > $grant['before_net_cents'] - $amount) {
                throw new \DomainException('UC090 confirmed cash exceeds its full original contract.');
            }
            $paid += $amount;
            $byPayment[$charge] = ($byPayment[$charge] ?? 0) + $amount;
        }
        ksort($byPayment, SORT_STRING);
        $oldKeys = array_keys($old['payments']); sort($oldKeys, SORT_STRING);
        if (array_keys($byPayment) !== $oldKeys) {
            throw new \DomainException('UC090 frozen graph contains an omitted financial transaction.');
        }
        $surplus = max(0, $paid - $grant['after_net_cents']);
        $debt = max(0, $grant['after_net_cents'] - $paid);
        $payer = null; $ownerProofs = []; $scopeHashes = [];
        foreach ($byPayment as $charge => $amount) {
            $scope = (new LateDiscountPaymentScopeReader())->inspect($this->db, $charge);
            $frozenScope = $old['global_confirmed_charge_scopes'][$charge] ?? [];
            if (($scope['has_attribution_gaps'] ?? null) !== false
                || ($scope['has_unreviewed_allocation_type'] ?? null) !== false
                || ($scope['reversal_count'] ?? null) !== 0
                || ($scope['confirmed_charge_cents'] ?? null) !== $amount
                || ($scope['invoice_allocated_cents'] ?? null) !== $amount
                || ($scope['enrollment_attributed_cents'] ?? null) !== $amount
                || ($scope['by_enrollment_recorded'] ?? null) !== [$id=>$amount]
                || ($scope['by_invoice'] ?? null) !== [$invoice=>$amount]
                || ($scope['idpag'] ?? null) !== $intake['idpag']
                || !self::sha($scope['snapshot_fingerprint'] ?? null)
                || ($scope['snapshot_fingerprint'] ?? null) !== ($frozenScope['snapshot_fingerprint'] ?? null)) {
                throw new \DomainException('UC090 whole-receipt allocation changed or is incomplete.');
            }
            $scopeHashes[$charge] = $scope['snapshot_fingerprint'];
            $payments = $this->rows('SELECT UUID_PAYMENT,TIPUS_MOVIMENT,ESTAT,IMPORT,IDPAG,DATA_MOVIMENT,PROVIDER_REF '
                . 'FROM payment_transaction WHERE UUID_PAYMENT=? LIMIT 2 FOR UPDATE', [$charge]);
            if (count($payments) !== 1 || !self::same($payments[0], $old['payments'][$charge])) {
                throw new \DomainException('UC090 original external charge evidence changed.');
            }
            // Reducing debt without surplus needs no bank-owner mandate.
            // Do not block that accounting result on an irrelevant identity proof.
            if ($surplus === 0) continue;
            $declaration = (new LateDiscountChargeDeclaredPayerSource())->inspect($this->db, $charge);
            $receipt = $this->rows('SELECT UUID_PAYMENT,DS_ORDER FROM payment_transaction '
                . 'WHERE UUID_PAYMENT=? LIMIT 2 FOR UPDATE', [$charge]);
            if (count($receipt) !== 1 || ($receipt[0]['UUID_PAYMENT'] ?? null) !== $charge
                || !is_string($receipt[0]['DS_ORDER'] ?? null)
                || preg_match('/^[A-Za-z0-9]{1,40}$/D', $receipt[0]['DS_ORDER']) !== 1
                || ($declaration['uuid_payment'] ?? null) !== $charge) {
                throw new \DomainException('UC090 original receipt identity unavailable.');
            }
            $owner = (new SharedReceiptVerifiedOwnerResolver())->resolve($this->db, [
                'receipt_reference'=>$receipt[0]['DS_ORDER'],
                'uuid_operation'=>self::uuid($declaration['uuid_operation'] ?? null),
                'idpag'=>$scope['idpag'],
            ], [['id_insc'=>$id]]);
            $who = $owner['payer'] ?? null; $right = $owner['owners'][$id] ?? null;
            if (!is_array($who) || !is_array($right)
                || !in_array($who['type'] ?? null, ['PERSON','ENTITY'], true)
                || !is_string($who['ref'] ?? null) || $who['ref'] === '' || strlen($who['ref']) > 120
                || ($right['ownership_basis'] ?? null) !== 'DIRECT'
                || ($right['type'] ?? null) !== $who['type'] || ($right['ref'] ?? null) !== $who['ref']
                || !is_string($right['evidence_ref'] ?? null) || $right['evidence_ref'] === ''
                || ($payer !== null && $payer !== $who)) {
                throw new \DomainException('UC090 mixed payer or assigned ownership requires its explicit reconciliation plan.');
            }
            $payer = $who;
            $ownerProofs[$charge] = self::digest([$receipt[0]['DS_ORDER'],$declaration['uuid_operation'],$owner]);
        }
        $payerKey = $surplus > 0 ? 'verified-receipt-' . hash('sha256', $payer['type'] . '|' . $payer['ref']) : null;
        $source = 'UC090.POSTFISCAL.' . hash('sha256', $invoice . '|' . $corrector . '|' . ($payerKey ?? 'NO_SURPLUS'));
        $proof = [
            'contract'=>'UC090_DIRECT_POSTFISCAL_V1','case_id'=>$case,'source_ref'=>$source,
            'grant_hash'=>$grant['snapshot_fingerprint'],'fiscal_hash'=>$fiscal['fiscal_proof_hash'],
            'coverage_hash'=>$recorded['coverage_fingerprint'],'payer_party_key'=>$payerKey,
            'receipt_hashes'=>$scopeHashes,'owner_hashes'=>$ownerProofs,
            'paid_cents'=>$paid,'after_net_cents'=>$grant['after_net_cents'],
            'available_surplus_cents'=>$surplus,'remaining_debt_cents'=>$debt,
        ];
        return [
            'status'=>'POST_FISCAL_RECONCILED','case_id'=>$case,'id_insc'=>$id,'source_ref'=>$source,
            'reconstruction_context'=>[
                'intake_request_id'=>$intake['request_id'],
                'invoice_uuid'=>$invoice,
                'classification_event_uuid'=>$fiscal['locked_fiscal_context']['decision_event_uuid'] ?? null,
                'correction'=>$fiscal['locked_fiscal_context']['correction'] ?? null,
                'source_environment'=>$fiscal['locked_fiscal_context']['source_environment'] ?? null,
            ],
            'source_fingerprint'=>self::digest($proof),'payer_party_key'=>$payerKey,
            'available_surplus_cents'=>$surplus,'remaining_debt_cents'=>$debt,
            'paid_cents'=>$paid,'after_net_cents'=>$grant['after_net_cents'],
            'reconciliation_complete'=>true,'payer_ownership_verified'=>$surplus > 0,
            'customer_consent_verified'=>false,'financial_effect_authorized'=>false,
        ];
    }

    private function rows(string $sql, array $args): array
    {
        $q = $this->db->prepare($sql);
        if (!$q instanceof \PDOStatement || !$q->execute($args)) {
            throw new \RuntimeException('UC090 settlement evidence query failed.');
        }
        $rows = $q->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > 300) {
            throw new \DomainException('UC090 settlement evidence is missing or unbounded.');
        }
        return $rows;
    }
    private static function uuid(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$value)!==1) {
            throw new \DomainException('UC090 settlement evidence UUID invalid.');
        }
        return $value;
    }
    private static function sha(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/D',$value)===1;
    }
    private static function cents(mixed $value): int
    {
        if (!is_string($value) || preg_match('/^(0|[1-9][0-9]{0,9})\.([0-9]{2})$/D',$value,$parts)!==1) {
            throw new \DomainException('UC090 settlement amount must be exact decimal EUR.');
        }
        return (int)$parts[1]*100+(int)$parts[2];
    }
    private static function canonical(mixed $value): mixed
    {
        if (is_array($value)) {
            if (!array_is_list($value)) ksort($value, SORT_STRING);
            foreach ($value as $key=>$item) $value[$key]=self::canonical($item);
            return $value;
        }
        if (is_int($value)) return (string)$value;
        if ($value === null || is_bool($value) || is_string($value)) return $value;
        throw new \DomainException('UC090 settlement evidence contains inexact values.');
    }
    private static function same(mixed $a, mixed $b): bool { return self::canonical($a) === self::canonical($b); }
    private static function digest(array $value): string
    {
        return hash('sha256',json_encode(self::canonical($value),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
    }
}
