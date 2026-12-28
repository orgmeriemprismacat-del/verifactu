<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use DomainException;

/**
 * Transitional preview only. Never confuses a proposed collection with
 * authenticated bank evidence or a SIF fiscal write. The canonical owners
 * re-derive the actual plan under their own locks after cutover.
 */
final class ManualLinkedSettlementPolicy
{
    public static function cents(mixed $v):int
    {
        if(!is_string($v)||preg_match('/^(0|[1-9][0-9]{0,8})(?:\.([0-9]{1,2}))?$/D',$v,$m)!==1)
            throw new DomainException('Invalid exact amount');
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }

    public static function money(int $v):string
    {
        return intdiv($v,100).'.'.str_pad((string)($v%100),2,'0',STR_PAD_LEFT);
    }

    public static function request(mixed $value):array
    {
        if(!is_array($value)||array_is_list($value)||!is_string($value['mode']??null))
            throw new DomainException('Invalid linked collection request');
        $mode=$value['mode'];
        $keys=match($mode){
            'NONE'=>['mode'],
            'EXISTING'=>['mode','reference'],
            'TPV'=>(array_key_exists('date',$value)||array_key_exists('amount',$value))?['mode','reference','date','amount']:['mode','reference'],
            'TRANSFER'=>['mode','reference','bank','date','amount'],
            default=>throw new DomainException('Unknown linked collection situation')
        };
        $actual=array_keys($value);sort($actual);sort($keys);
        if($actual!==$keys)throw new DomainException('Unexpected collection fields');
        if($mode==='NONE')return $value;
        $ref=$value['reference']??null;
        if(!is_string($ref)||$ref!==trim($ref)||$ref===''||strlen($ref)>120||preg_match('/[\x00-\x1f\x7f]/',$ref))
            throw new DomainException('Invalid receipt reference');
        if($mode==='TPV'&&!preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$ref))
            throw new DomainException('Invalid Redsys order');
        if($mode==='TRANSFER'||($mode==='TPV'&&array_key_exists('date',$value))){
            $date=$value['date']??null;
            $tz=new \DateTimeZone('Europe/Madrid');
            $day=is_string($date)?\DateTimeImmutable::createFromFormat('!Y-m-d',$date,$tz):false;
            if(($mode==='TRANSFER'&&!in_array($value['bank']??null,['BBVA','CAIXA'],true))||!$day||$day->format('Y-m-d')!==$date
                ||$day>new \DateTimeImmutable('today',$tz)||self::cents($value['amount'])<=0)
                throw new DomainException('Invalid declared transfer');
            $value['amount']=self::money(self::cents($value['amount']));
        }
        return $value;
    }

    /**
     * $receipt is projected from exact SIF reference + proven enrollment
     * attribution, never supplied by the browser. No available amount can be
     * derived from an unallocated CHARGE: ownership/refund fences are needed.
     */
    public static function decide(array $request,array $scope,array $coverage,?array $receipt):array
    {
        $request=self::request($request);
        $mode=$request['mode'];$kind=$scope['kind'];
        $net=self::cents($scope['net']);$paid=self::cents($scope['paid']);
        if($paid>$net||$net<=0||!in_array($kind,['CURS','PACK','GRUP'],true))
            throw new DomainException('Unreconciled purchase');
        $base=['mode'=>$mode,'owner'=>null,'action'=>'REVIEW','new_invoice_amount'=>null,
            'collection_amount'=>null,'invoice_allocations'=>[],'receipt'=>null,
            'can_issue_invoice'=>false,'can_register_payment'=>false,'simulation'=>true];
        if($receipt!==null){
            $total=self::cents($receipt['total']);$assigned=self::cents($receipt['assigned']);
            if($total<=0||$assigned>$total)throw new DomainException('Unreconciled receipt');
            $base['receipt']=$receipt+['unreconciled'=>self::money($total-$assigned)];
            $mixedLinkReview=($receipt['mixed_purchase_receipt']??false)===true&&
                (self::cents($receipt['unlinked_lots_amount']??'0.00')>0||($receipt['attribution_state']??null)==='LOT_ASSIGNMENT_REVIEW');
            $base['action']=$assigned===$total&&!$mixedLinkReview?'ALREADY_INVOICED':
                ($assigned===0?'EXISTING_UNALLOCATED_REVIEW':'EXISTING_PARTIAL_REVIEW');
            $base['owner']=$assigned===$total&&!$mixedLinkReview?'UC005_UC007':'RECEIPT_RECONCILIATION';
            return $base;
        }
        // TPV never becomes a manually declared bank charge, even where an
        // exact DS_ORDER is absent from the local payment table.
        if($mode==='TPV'||$mode==='EXISTING'){
            $base['action']=$mode==='TPV'?'TPV_RECONCILIATION_REQUIRED':'RECEIPT_NOT_VERIFIED';
            $base['owner']='RECEIPT_RECONCILIATION';return $base;
        }
        if(($coverage['state']??null)!=='RECONCILED_OBSERVATION')return $base;
        $rows=$coverage['invoices'];
        if($mode==='NONE'){
            if($rows!==[]){
                $base['action']='EXISTING_FISCAL_COVERAGE';$base['owner']='UC007';return $base;
            }
            if($paid!==0)return $base;
            $base['action']='PREINVOICE_CANDIDATE';$base['owner']='UC004';
            $base['new_invoice_amount']=self::money($net);return $base;
        }
        $amount=self::cents($request['amount']);
        if($amount>$net-$paid){$base['action']='EXCEEDS_PENDING';return $base;}
        // Reuse the canonical coverage algorithm. It only accepts exact
        // reconciled allocations, contract cap and immutable order; here the
        // result is advisory because the bank receipt is not yet attested.
        $plan=(new ConfirmedReceiptInvoiceRoutingPolicy())->plan(
            self::money($net),self::money($paid),self::money($amount),$rows,
            $scope['idpag'],$request['reference']
        );
        $base['action']=$plan['fiscal_action'];
        $base['collection_amount']=$plan['receipt_amount'];
        $base['new_invoice_amount']=$plan['new_invoice_amount'];
        $base['invoice_allocations']=$plan['invoice_allocations'];
        if($kind!=='CURS'&&$plan['invoice_allocations']!==[]){
            // Canonical SharedReceipt preview establishes the line order.
            // Fiscal issue order is only used above to validate total caps.
            $pending=[];$lineTotals=[];foreach($rows as $row){
                $out=self::cents($row['covered_amount'])-self::cents($row['allocated_before']);
                if($out>0)$pending[strtolower($row['uuid_factura'])]=$out;
            }
            foreach($coverage['shared_lines']??[] as $line){
                $f=$line['uuid_factura']??null;$out=self::cents($line['outstanding']??null);
                if(!is_string($f)||!isset($pending[$f])||$out<=0)throw new DomainException('Invalid shared coverage line');
                $lineTotals[$f]=($lineTotals[$f]??0)+$out;
            }
            ksort($pending);ksort($lineTotals);
            if($pending!==$lineTotals)throw new DomainException('Shared receipt coverage differs');
            $remaining=$amount;$sums=[];
            foreach($coverage['shared_lines']??[] as $line){
                $f=$line['uuid_factura'];$assigned=min($remaining,self::cents($line['outstanding']));
                if($assigned<=0)break;
                $sums[$f]=($sums[$f]??0)+$assigned;$remaining-=$assigned;
            }
            $uncovered=$plan['new_invoice_amount']===null?0:self::cents($plan['new_invoice_amount']);
            if($remaining!==$uncovered)throw new DomainException('Shared receipt order not reconciled');
            $base['invoice_allocations']=[];
            foreach($sums as $uuid=>$sum)$base['invoice_allocations'][]=['uuid_factura'=>$uuid,'amount'=>self::money($sum)];
        }
        $base['owner']=$kind!=='CURS'?'SHARED_RECEIPT':
            ($plan['fiscal_action']==='REGISTER_COLLECTION_ON_ISSUED_INVOICES'?'UC002':'UC023');
        return $base;
    }
}
