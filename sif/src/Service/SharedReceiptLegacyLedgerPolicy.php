<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Pure read-model guard before projecting PACK/GRUP money to legacy WEB.
 *
 * The complete confirmed CHARGE/payment_allocation ledger must equal the
 * original, verified enrollment fund lots. A partial list of lots must NEVER
 * silently become the WEB paid total. No mutation is allowed here.
 */
final class SharedReceiptLegacyLedgerPolicy
{
    /**
     * @param array<int,array{uuid_payment:string,uuid_factura:string,amount:string,receipt_amount:string,global_allocated:string,status:string,movement_type:string}> $allocations
     * @param array<int,array{uuid_payment:string,uuid_factura:string,amount:string,id_insc:int|string,invoice_line_id:int|string,movement_type:string,owner_evidence:string,owner_source_type:string,fiscal_source_type:string,fiscal_source_id:int|string,line_operation:string,link_type:string}> $lots
     * @param array<int,array{cap:int,paid:int}> $enrollments
     * @return array{paid_by_enrollment:array<int,int>,payment_count:int,lot_count:int}
     */
    public function verify(
        string $uuidOperation,
        ?string $requiredUuidPayment,
        string $sourceType,
        array $allocations,
        array $lots,
        array $enrollments,
        array $verifiedNativeCharges = [],
        array $verifiedAdjustments = [],
        array $verifiedTransferDeltas = []
    ): array {
        $operation = $this->uuid($uuidOperation);
        $required = $requiredUuidPayment===null?null:$this->uuid($requiredUuidPayment);
        if (!in_array($sourceType, ['PACK', 'GRUP'], true)) {
            throw SifException::validation('Unsupported shared source type for legacy fund projection');
        }
        if ($enrollments === [] || ($required!==null && $verifiedNativeCharges === [] && ($allocations === [] || $lots === []))) {
            throw SifException::conflict('Shared legacy projection has incomplete SIF economic evidence');
        }

        foreach($verifiedNativeCharges as $payment=>$amount){
            if($this->uuid($payment)!==$payment||!is_int($amount)||$amount<=0)
                throw SifException::conflict('Invalid verified native receipt contribution');
        }
        $expected = [];
        $receipts = [];
        $global = [];
        $kinds=[];
        foreach ($allocations as $row) {
            if (!is_array($row) || ($row['status'] ?? null) !== 'CONFIRMED'
                || !in_array($row['movement_type'] ?? null,['CHARGE','COMPENSATION','REFUND'],true)) {
                throw SifException::conflict('Shared fiscal family contains unconfirmed or adjusted payment');
            }
            $payment = $this->uuid($row['uuid_payment'] ?? null);
            $invoice = $this->uuid($row['uuid_factura'] ?? null);
            $kind=$row['movement_type'];
            if(isset($kinds[$payment])&&$kinds[$payment]!==$kind)
                throw SifException::conflict('Shared payment has inconsistent movement type');
            $kinds[$payment]=$kind;
            $amount = $this->cents($row['amount'] ?? null);
            $receipt = $this->cents($row['receipt_amount'] ?? null);
            $allAllocated = $this->cents($row['global_allocated'] ?? null);
            if ($amount <= 0 || $receipt <= 0 || $allAllocated !== $receipt
                || (isset($receipts[$payment]) && $receipts[$payment] !== $receipt)
                || (isset($global[$payment]) && $global[$payment] !== $allAllocated)) {
                throw SifException::conflict('Shared receipt cannot be reconciled globally');
            }
            $receipts[$payment] = $receipt;
            $global[$payment] = $allAllocated;
            $key = $payment . '|' . $invoice;
            $expected[$key] = ($expected[$key] ?? 0) + $amount;
        }

        $actual = [];
        $paidByEnrollment = [];
        $seenLots = [];
        $originalLots = [];
        foreach ($lots as $row) {
            $type=$row['movement_type']??null;
            $adjustment=$type!=='EXTERNAL_ALLOCATION';
            $movement=$row['owner_evidence']??null;
            if (!is_array($row) || !in_array($type,['EXTERNAL_ALLOCATION','COMPENSATION_ALLOCATION','REFUND_EXIT'],true)
                || !is_string($movement) || trim($movement)===''
                || ($row['owner_source_type'] ?? null) !== $sourceType
                || ($row['fiscal_source_type'] ?? null) !== 'INSCRIPCIO'
                || ($row['link_type'] ?? null) !== 'MATERIALISED_AS'
                || strtolower((string) ($row['line_operation'] ?? '')) !== $operation) {
                throw SifException::conflict('Shared fund lot has no immutable fiscal origin or owner');
            }
            $payment = $this->uuid($row['uuid_payment'] ?? null);
            $invoice = $this->uuid($row['uuid_factura'] ?? null);
            $line = $this->canonicalPositiveId($row['invoice_line_id'] ?? null);
            $idInsc = $this->canonicalPositiveId($row['id_insc'] ?? null);
            $sourceId = $this->canonicalPositiveId($row['fiscal_source_id'] ?? null);
            $amount = $this->cents($row['amount'] ?? null);
            $kind=match($type){'EXTERNAL_ALLOCATION'=>'CHARGE','COMPENSATION_ALLOCATION'=>'COMPENSATION','REFUND_EXIT'=>'REFUND'};
            if(($kinds[$payment]??null)!==$kind
                ||($adjustment&&($verifiedAdjustments[$movement]??null)!==[$payment,$invoice,$line,$idInsc,$amount,$type]))
                throw SifException::conflict('Shared adjustment lacks exact verified owner evidence');
            if($adjustment)unset($verifiedAdjustments[$movement]);
            $key = $payment . '|' . $invoice;
            $lotKey = $key . '|' . $line . '|' . $idInsc;
            if ($line === null || $idInsc === null || $sourceId === null || $sourceId !== $idInsc
                || !isset($enrollments[$idInsc]) || $amount <= 0
                || !isset($expected[$key]) || isset($seenLots[$lotKey])) {
                throw SifException::conflict('Duplicated or foreign shared enrollment payment lot');
            }
            $seenLots[$lotKey] = true;
            $owner=$row['owner_evidence'];
            $slice=$row['fiscal_slice_id']??null;
            $original=$row['original_amount']??null;
            // Each projected fragment must retain the immutable owner UUID,
            // receipt and enrollment. Verify full conservation across the
            // operation before publishing even one of its members.
            if($slice!==null){
                $owner=$this->uuid($owner);
                if($slice!==$owner.':'.$line||$original===null)
                    throw SifException::conflict('Invalid shared historical slice identity');
                $cap=$this->cents($original);
                $identity=[$payment,$idInsc,$cap,true];
                if($cap<$amount||(isset($originalLots[$owner])&&$originalLots[$owner]['identity']!==$identity))
                    throw SifException::conflict('Shared historical slice changes original lot');
            }else{
                $identity=[$payment,$idInsc,$amount,false];
                if(isset($originalLots[$owner]))
                    throw SifException::conflict('Duplicated original shared movement');
            }
            $originalLots[$owner]=['identity'=>$identity,'sum'=>($originalLots[$owner]['sum']??0)+$amount];
            $actual[$key] = ($actual[$key] ?? 0) + $amount;
            $paidByEnrollment[$idInsc] = ($paidByEnrollment[$idInsc] ?? 0) + ($type==='REFUND_EXIT'?-$amount:$amount);
        }

        if($verifiedAdjustments!==[])throw SifException::conflict('Unclassified shared adjustment proof');
        foreach($originalLots as $lot)if($lot['sum']!==$lot['identity'][2])
            throw SifException::conflict('Shared fiscal fragments do not conserve original money');
        ksort($actual, SORT_STRING);
        ksort($expected, SORT_STRING);
        if (($required!==null&&!isset($receipts[$required]) && !isset($verifiedNativeCharges[$required])) || $actual !== $expected) {
            throw SifException::conflict(
                'SIF CHARGE/payment_allocation amounts differ from verified enrollment fund lots'
            );
        }
        $sumByPayment = [];
        foreach ($expected as $key => $amount) {
            $payment = explode('|', $key, 2)[0];
            $sumByPayment[$payment] = ($sumByPayment[$payment] ?? 0) + $amount;
        }
        foreach ($receipts as $payment => $receipt) {
            if (($sumByPayment[$payment] ?? 0) + ($verifiedNativeCharges[$payment] ?? 0) !== $receipt) {
                // No cross-operation allocation may silently enter this
                // enrollment projection: require explicit reconciliation.
                throw SifException::conflict('Shared receipt has outside-family invoice allocations');
            }
        }

        // Transfers are not receipts. Apply only the independently proved
        // net changes after the entire receipt/member ledger conserved money.
        foreach($verifiedTransferDeltas as $id=>$delta){
            if(!isset($enrollments[$id])||!is_int($delta))
                throw SifException::conflict('Invalid shared historical transfer adjustment');
            $paidByEnrollment[$id]=($paidByEnrollment[$id]??0)+$delta;
        }
        foreach ($enrollments as $id => $item) {
            $paidByEnrollment[$id] ??= 0;
            if (!is_int($item['cap'] ?? null) || $item['cap'] <= 0
                || $paidByEnrollment[$id]<0 || $paidByEnrollment[$id] > $item['cap']) {
                throw SifException::conflict('Shared enrollment cap differs from SIF money');
            }
        }
        ksort($paidByEnrollment, SORT_NUMERIC);
        return [
            'paid_by_enrollment' => $paidByEnrollment,
            'payment_count' => count($receipts),
            'lot_count' => count($lots),
        ];
    }

    /** A fund lot must not coerce an alien fiscal or enrollment ID into an existing one. */
    private function canonicalPositiveId(mixed $raw): ?int
    {
        if ((!is_int($raw) && !is_string($raw))
            || preg_match('/^[1-9][0-9]*$/D', (string) $raw) !== 1
            || filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            return null;
        }
        return (int) $raw;
    }

    private function uuid(mixed $raw): string
    {
        if (!is_string($raw)
            || preg_match('/^[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}$/D', $raw) !== 1) {
            throw SifException::validation('Shared legacy ledger requires canonical UUID identity');
        }
        return strtolower($raw);
    }

    private function cents(mixed $raw): int
    {
        if (!is_string($raw)
            || preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,2})?$/D', $raw) !== 1) {
            throw SifException::validation('Shared legacy ledger requires exact EUR cents');
        }
        [$whole, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }
}
