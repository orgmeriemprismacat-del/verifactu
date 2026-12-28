<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Only complete, homogeneous, single-root member coverage can be split.
 * The browser chooses an amount, never the distribution or the fiscal owner. */
final class InvoiceCollectionInstallmentPolicy
{
    public const KEY='invoice_charge_cents';

    public static function supported(array $scope):bool
    {
        $kind=$scope['kind']??'ORDINARY';
        if(!in_array($kind,['ORDINARY','PACK','GRUP',Uc004MultilineInvoiceLinkScope::KIND],true)
            ||!is_string($scope['uuid_factura']??null)||!is_int($scope['pending_cents']??null)||$scope['pending_cents']<=0||!empty($scope['installment_excluded'])||!empty($scope['historical_lots'])||!empty($scope['partial_coverage'])
            ||!empty($scope['bank_review_required'])||($scope['fiscal_document']??$scope['uuid_factura'])!==$scope['uuid_factura'])return false;
        foreach($scope['members']??[] as $m)if(isset($m['original_pending_cents'])||isset($m['corrected_net_cents'])||!empty($m['bank_review_required']))return false;
        if(isset($scope['shared_invoices'])&&(count($scope['shared_invoices'])!==1||$scope['shared_invoices'][0]['uuid_factura']!==$scope['uuid_factura']))return false;
        if(isset($scope['shared_lines'])){
            $ids=array_column($scope['shared_lines'],'id_insc');
            if(count($ids)!==count($scope['members'])||count(array_unique($ids))!==count($ids))return false;
        }
        if($kind===Uc004MultilineInvoiceLinkScope::KIND)
            foreach(array_keys($scope['target_allocations']??[]) as $key)if(!str_starts_with((string)$key,'M:'))return false;
        // The native plan enforces exact sums, identities and complete graph.
        try{RedsysInvoiceCollectionHandler::plan($scope);}catch(SifException|\DomainException){return false;}
        return true;
    }

    public static function requestedCents(array $scope,?string $amount):int
    {
        if($amount===null)return $scope['pending_cents'];
        if(!self::supported($scope))throw SifException::validation('Invoice installments unavailable for this scope');
        try{$c=ManualLinkedSettlementPolicy::cents($amount);}catch(\DomainException){throw SifException::validation('Invalid invoice installment amount');}
        if($c<=0||$c>$scope['pending_cents'])throw SifException::validation('Invoice installment exceeds remaining balance');
        return $c;
    }

    public static function cents(array $snapshot):int
    {
        $scope=$snapshot['invoice_collection']??[];
        $c=$snapshot[self::KEY]??null;
        if(!self::supported($scope)||!is_int($c)||$c<=0||$c>$scope['pending_cents']||array_key_exists('gift_charge_cents',$snapshot))
            throw SifException::conflict('Invalid frozen invoice installment');
        return $c;
    }

    public static function members(array $snapshot):array
    {
        $c=self::cents($snapshot);$result=[];
        foreach($snapshot['invoice_collection']['members'] as $m){
            $part=min($c,$m['pending_cents']);
            if($part>0)$result[$m['id_insc']]=$part;
            $c-=$part;
        }
        if($c!==0)throw SifException::conflict('Unallocated invoice installment');
        return $result;
    }

    public static function plan(array $snapshot):array
    {
        $scope=$snapshot['invoice_collection'];$parts=self::members($snapshot);$out=[];
        foreach($parts as $id=>$part){
            if(($scope['kind']??null)===Uc004MultilineInvoiceLinkScope::KIND)$out['M:'.$id]=$part;
            else $out[]=['uuid_factura'=>$scope['uuid_factura'],'id_insc'=>$id,'amount'=>InvoicePaymentLinkService::money($part)];
        }
        return $out;
    }

    public static function assertRemaining(array $snapshot,array $current):void
    {
        $old=$snapshot['invoice_collection'];$parts=self::members($snapshot);
        if(!self::supported($current)||$old['uuid_factura']!==$current['uuid_factura']
            ||($old['kind']??'ORDINARY')!==($current['kind']??'ORDINARY')
            ||($old['uuid_operation']??null)!==($current['uuid_operation']??null)
            ||($old['shared_idpag']??null)!==($current['shared_idpag']??null)
            ||count($old['members'])!==count($current['members']))throw SifException::conflict('Remaining invoice scope changed');
        foreach($old['members'] as $i=>$m){
            $now=$current['members'][$i];
            if($m['id_insc']!==$now['id_insc']||$m['idpag']!==$now['idpag']||$m['line_id']!==$now['line_id']
                ||$now['pending_cents']>$m['pending_cents']-($parts[$m['id_insc']]??0))
                throw SifException::conflict('Remaining invoice member balance differs');
        }
    }
}
