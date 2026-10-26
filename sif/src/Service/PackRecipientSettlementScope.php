<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PackRecipientLockedHistoryRepository;
use Prisma\Sif\Repository\SharedCommercialInvoiceCoverageRepository;
use Prisma\Sif\Repository\SharedReceiptFundCoverageRepository;

/** UC088 receipt-specific view over the COMPLETE locked SIF family. */
final class PackRecipientSettlementScope
{
    public function __construct(private array $snapshot)
    {
        $scope=$snapshot['uc088_scope']??null;$billing=$snapshot['confirmed_billing']??null;
        if(!is_array($scope)||($scope['version']??null)!==1||!is_array($billing)
            || ($scope['recipient_key']??null)!=='NIF:'.($billing['nif']??'')
            || !is_array($scope['inscription_ids']??null)||!array_is_list($scope['inscription_ids'])
            || $scope['inscription_ids']===[]||count($scope['inscription_ids'])>500) {
            throw SifException::conflict('UC088 frozen receipt scope is missing');
        }
        $ids=$scope['inscription_ids'];
        if (($snapshot['uc088_selection'] ?? null) !== $ids) throw SifException::conflict('UC088 frozen selection differs from original checkout');
        $sorted=$ids;sort($sorted,SORT_NUMERIC);
        if($ids!==$sorted||count(array_unique($ids,SORT_REGULAR))!==count($ids))throw SifException::conflict('UC088 frozen selection is not canonical');
        $all=array_column(array_column($snapshot['items']??[],'inscription'),'ID');
        foreach($ids as $id)if(!is_int($id)||$id<=0||!in_array($id,$all,true))throw SifException::conflict('UC088 frozen selection escapes PACK');
        if(($scope['receipt_amount']??null)!==($snapshot['payment']['amount']??null)
            || ($scope['idpag']??null)!==($snapshot['payment']['idpag']??null)
            || ($scope['pack_id']??null)!==($snapshot['pack']['ID_PACK']??null))throw SifException::conflict('UC088 frozen receipt identity differs');
    }
    public function assertFrozen(array $snapshot):void
    {
        if (PackRecipientCheckoutBinding::canonical($snapshot) !== PackRecipientCheckoutBinding::canonical($this->snapshot)) {
            throw SifException::conflict('UC088 settlement scope differs from locked intent');
        }
    }
    public function assertBilling(PDO $db,string $operation,array $billing,string $recipient):void
    {
        $this->load($db,$operation);
        if($billing!==$this->snapshot['confirmed_billing']||$recipient!==$this->key())throw SifException::conflict('UC088 billing differs from confirmed receiver');
    }
    /** WEB paid fields are consistency assertions, never the SIF balance. */
    public function assertCheckoutBalances(PDO $db, string $operation): void
    {
        $loaded = $this->load($db, $operation);
        $paid = 0; $total = 0;
        foreach ($loaded['lines'] as $line) {
            $paid += $this->cents($line['paid_before']);
            $total += $this->cents($line['net_amount']);
        }
        if ($this->cents($this->snapshot['legacy_paid_before'] ?? null) !== $paid
            || $this->cents($this->snapshot['legacy_pending_amount'] ?? null) !== $total - $paid) {
            throw SifException::conflict('UC088 WEB paid projection differs from locked SIF funds');
        }
    }
    public function key():string{return $this->snapshot['uc088_scope']['recipient_key'];}
    public function ids():array{return $this->snapshot['uc088_scope']['inscription_ids'];}
    public function lockCoverage(PDO $db,string $operation):array
    {
        $loaded=$this->load($db,$operation);$family=$loaded['family'];
        $family['recipient_key']=$this->key();
        // Whole invoices for this recipient remain visible, even when a
        // receipt selects only one of their product lines.
        $family['issued_coverage']=array_values(array_filter($family['issued_coverage'],fn($i)=>$i['recipient_key']===$this->key()));
        return $family;
    }
    public function lockCommercialCoverage(PDO $db,string $operation,int $idpag):array
    {
        if($idpag!==$this->snapshot['payment']['idpag'])throw SifException::conflict('UC088 IDPAG mismatch');
        $all=$this->load($db,$operation);$selected=[];
        foreach($all['lines'] as $line)if(in_array($line['id_insc'],$this->ids(),true)){
            $line['ordinal']=count($selected)+1;$selected[]=$line;
        }
        return ['recipient_key'=>$this->key(),'lines'=>$selected,'fiscal'=>$all['family']];
    }
    public function prepareRoute(PDO $db,string $operation,string $order,string $timing):array
    {
        if($timing!=='ON_RECEIPT')throw SifException::conflict('UC088 unsupported fiscal timing');
        $loaded=$this->load($db,$operation);$remaining=$this->cents($this->snapshot['payment']['amount']);
        $invoiceAlloc=[];$lineAlloc=[];$new=[];
        foreach($loaded['lines'] as $line){
            if(!in_array($line['id_insc'],$this->ids(),true))continue;
            $pending=$this->cents($line['net_amount'])-$this->cents($line['paid_before']);
            if($pending<=0)throw SifException::conflict('UC088 selected enrollment has no pending balance');
            $take=min($pending,$remaining);if($take<=0)throw SifException::conflict('UC088 amount does not reach every selected enrollment');
            $remaining-=$take;$unassigned=$take;
            foreach($loaded['family']['issued_coverage'] as $invoice){
                foreach($loaded['products'][$invoice['uuid_factura']]??[] as $product){
                    if($product['uuid_line']!==$line['uuid_line'])continue;
                    $available=$this->cents($product['net_amount'])-$this->cents($product['covered_before']);
                    $share=min($available,$unassigned);if($share<=0)continue;
                    $uuid=$invoice['uuid_factura'];
                    if($invoice['recipient_key']!==$this->key())throw SifException::conflict('UC088 selected allocation crosses recipients');
                    $invoiceAlloc[$uuid]=($invoiceAlloc[$uuid]??0)+$share;
                    $lineAlloc[$uuid][$product['invoice_line_id']]=$this->money($share);$unassigned-=$share;
                }
            }
            if($unassigned>0)$new[$line['uuid_line']]=$this->money($unassigned);
        }
        if($remaining!==0)throw SifException::conflict('UC088 receipt exceeds selected pending balance');
        $newTotal=array_sum(array_map(fn($v)=>$this->cents($v),$new));$alloc=[];
        foreach($invoiceAlloc as $uuid=>$cents)$alloc[]=['uuid_factura'=>$uuid,'amount'=>$this->money($cents)];
        return ['source_type'=>'PACK','idpag'=>$this->snapshot['payment']['idpag'],'uuid_operation'=>$operation,
            'receipt_reference'=>$order,'receipt_amount'=>$this->snapshot['payment']['amount'],
            'fiscal_recipient_key'=>$this->key(),'fiscal_timing'=>$timing,
            'fiscal_action'=>$newTotal>0?'ISSUE_REMAINDER':'ALLOCATE_EXISTING',
            'invoice_idempotency_key'=>'SIF|ISSUE|IDPAG:'.$this->snapshot['payment']['idpag'].'|RECEIPT:'.hash('sha256',$order),
            'invoice_allocations'=>$alloc,'new_invoice_amount'=>$newTotal>0?$this->money($newTotal):null,
            'uc088_new_net'=>$new,'uc088_line_allocations'=>$lineAlloc];
    }
    public function buildInvoice(array $frozen,array $route):array
    {
        $covered=[];foreach($frozen['lines'] as $line)$covered[$line['uuid_line']]=$line['covered_before'];
        $built=(new SharedInstallmentFiscalLineBuilder())->build($frozen['lines'],$covered,$route['uc088_new_net'],$route['new_invoice_amount'],$this->key());
        $built['shared_net_line_links']=$built['net_line_links'];return $built;
    }
    public function attributionShares(array $route,string $invoice,array $products,bool $isNew):array
    {
        $shares=[];
        foreach($products as $product){
            $share=$isNew?($route['uc088_new_net'][$product['uuid_line']]??'0.00')
                :($route['uc088_line_allocations'][$invoice][$product['invoice_line_id']]??'0.00');
            $shares[$product['uuid_line']]=$share;
        }
        return $shares;
    }
    public function assertAttributions(array $attributions,string $amount):void
    {
        $total=0;foreach($attributions as $a){
            if(!in_array($a['id_insc'],$this->ids(),true))throw SifException::conflict('UC088 fund attribution outside confirmed selection');
            $total+=$this->cents($a['amount']);
        }
        if($total!==$this->cents($amount))throw SifException::conflict('UC088 incomplete selected fund attribution');
    }
    private function load(PDO $db,string $operation):array
    {
        $idpag=$this->snapshot['payment']['idpag'];
        $h=(new PackRecipientLockedHistoryRepository())->lockHistory($db,$operation,$idpag);
        if($h['operation']['SOURCE_ID']!=='IDPAG:'.$idpag.'|PACK:'.$this->snapshot['pack']['ID_PACK'])throw SifException::conflict('UC088 operation mismatch');
        PackRecipientCommercialPartyReferenceGuard::assertComplete($operation,$h['lines'],$h['parties']);
        $family=(new SharedCommercialInvoiceCoverageRepository())->lockPartitionedCoverage($db,$operation);
        $targets=[];$paid=[];$keys=[];
        foreach($family['issued_coverage'] as $invoice){$targets[]=['uuid_factura'=>$invoice['uuid_factura']];$paid[$invoice['uuid_factura']]=$invoice['allocated_before'];$keys[$invoice['uuid_factura']]=$invoice['recipient_key'];}
        foreach($h['invoices'] as $invoice)if(!isset($keys[$invoice['UUID_FACTURA']]))throw SifException::conflict('UC088 historical invoice has no complete commercial coverage');
        $paymentRecipients=[];$paymentTotals=[];
        foreach($h['allocations'] as $allocation){
            $payment=$allocation['UUID_PAYMENT'];$receiver=$keys[$allocation['UUID_FACTURA']]??null;
            if($receiver===null || (isset($paymentRecipients[$payment])&&$paymentRecipients[$payment]!==$receiver))throw SifException::conflict('UC088 historical payment crosses recipients');
            $paymentRecipients[$payment]=$receiver;
            $paymentTotals[$payment]=($paymentTotals[$payment]??0)+$this->cents($allocation['IMPORT_ASSIGNAT']);
        }
        foreach($h['payments'] as $payment)if($payment['TIPUS_MOVIMENT']!=='CHARGE'||$payment['ESTAT']!=='CONFIRMED'
            ||($paymentTotals[$payment['UUID_PAYMENT']]??0)!==$this->cents($payment['IMPORT']))throw SifException::conflict('UC088 historical money requires reconciliation');
        $funds=$targets===[]?['rows'=>[],'products_by_invoice'=>[]]:(new SharedReceiptFundCoverageRepository())->lockForSettlement($db,$operation,$targets,$paid);
        $covered=[];$discount=[];$linePaid=[];$linkedIds=[];$delta=[];
        $fiscalById=[];foreach($h['invoice_lines'] as $f)$fiscalById[(int)$f['ID']]=$f;
        foreach($h['links'] as $link){
            $f=$fiscalById[(int)$link['FACTURA_LINE_ID']]??null;
            if($f===null)throw SifException::conflict('UC088 fiscal product missing');
            $uuid=$link['UUID_LINE'];$invoice=$f['UUID_FACTURA'];$net=$this->cents($link['LINKED_AMOUNT']);$gross=$this->cents($f['TOTAL']);$direct=$this->cents($f['DESC_IMPORT']);
            if($gross<$net||($gross>$net&&$direct>0))throw SifException::conflict('UC088 fiscal discount provenance is ambiguous');
            $covered[$uuid]=($covered[$uuid]??0)+$net;$discount[$uuid]=($discount[$uuid]??0)+$direct+$gross-$net;
            $linkedIds[(int)$f['ID']]=true;$delta[$invoice]=($delta[$invoice]??0)+$gross-$net;
        }
        $negative=[];
        foreach($h['invoice_lines'] as $f){$value=$this->cents($f['TOTAL'],true);
            if($value>0&&!isset($linkedIds[(int)$f['ID']]))throw SifException::conflict('UC088 invoice has an unlinked fiscal product');
            if($value<0){if(trim((string)$f['SOURCE_TYPE'])!==''||trim((string)$f['SOURCE_ID'])!==''||$this->cents($f['DESC_IMPORT'])!==-$value)throw SifException::conflict('UC088 fiscal discount row is not attributable');
                $negative[$f['UUID_FACTURA']]=($negative[$f['UUID_FACTURA']]??0)-$value;}
        }
        foreach($delta as $invoice=>$cents)if(($negative[$invoice]??0)!==$cents)throw SifException::conflict('UC088 invoice discount total differs from commercial links');
        foreach($funds['products_by_invoice'] as $invoice=>$products)foreach($products as $p){$linePaid[$p['uuid_line']]=($linePaid[$p['uuid_line']]??0)+$this->cents($p['covered_before']);}
        $parties=[];foreach($h['parties'] as $p)$parties[$p['PARTY_KEY']]=$p;
        $lines=[];$total=0;$signed=[];
        foreach($this->snapshot['items'] as $item)$signed[$item['inscription']['ID']]=$item['inscription'];
        foreach($h['lines'] as $l){
            $s=json_decode($l['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);$id=$s['source_id'];$uuid=$l['UUID_LINE'];$party=$parties[$l['PARTICIPANT_PARTY_KEY']];
            $net=$this->cents($l['NET_AMOUNT']);$gross=$this->cents($l['GROSS_AMOUNT']);$disc=$this->cents($l['DISCOUNT_AMOUNT']);$prior=$covered[$uuid]??0;
            if(!isset($signed[$id])||$this->cents($signed[$id]['TOTAL']??null)!==$net||$net<=0||$gross-$disc!==$net||$prior>$net
                || ($discount[$uuid]??0)!==intdiv($disc*$prior,$net)||($linePaid[$uuid]??0)>$net
                || $l['TAX_REGIME']!=='EXEMPT'||$l['EXEMPTION_OR_NON_SUBJECT_REASON']!=='E1')throw SifException::conflict('UC088 commercial coverage changed or fiscal discount not reconciled');
            $key=$party['PARTY_ROLE']==='BILLING_RECIPIENT'?'NIF:'.$party['NIF_CIF']:'NIF:'.strtoupper((string)preg_replace('/[\s.\-]/u','',$party['NIF_CIF']));
            if(in_array($id,$this->ids(),true)&&$key!==$this->key())throw SifException::conflict('UC088 selected enrollment belongs to another receiver');
            foreach($h['links'] as $link)if($link['UUID_LINE']===$uuid&&($keys[$link['UUID_FACTURA']]??null)!==$key)throw SifException::conflict('UC088 frozen line and invoice receiver disagree');
            $lines[]=['uuid_line'=>$uuid,'id_insc'=>$id,'ordinal'=>count($lines)+1,'recipient_key'=>$key,'description'=>$s['description']??'Inscripcio '.$id,
                'net_amount'=>$l['NET_AMOUNT'],'gross_amount'=>$l['GROSS_AMOUNT'],'discount_amount'=>$l['DISCOUNT_AMOUNT'],
                'covered_before'=>$this->money($prior),'paid_before'=>$this->money($linePaid[$uuid]??0),'discount_materialized_before'=>$this->money($discount[$uuid]??0),
                'tax_regime'=>$l['TAX_REGIME'],'exemption_reason'=>$l['EXEMPTION_OR_NON_SUBJECT_REASON'],
                'discount_origin'=>$s['discount_origin']??'PACK','discount_text'=>$s['discount_text']??'Descompte pack'];$total+=$net;
        }
        if(count($signed)!==count($lines)||$total!==$this->cents($h['operation']['NET_AMOUNT']))throw SifException::conflict('UC088 signed family and SIF contract disagree');
        usort($lines,fn($a,$b)=>$a['id_insc']<=>$b['id_insc']);
        return ['family'=>$family,'lines'=>$lines,'products'=>$funds['products_by_invoice']];
    }
    private function cents(mixed $value,bool $signed=false):int
    {
        if(!is_string($value)||preg_match($signed?'/^-?(?:0|[1-9][0-9]{0,8})\.[0-9]{2}$/D':'/^(?:0|[1-9][0-9]{0,8})\.[0-9]{2}$/D',$value)!==1)throw SifException::conflict('UC088 monetary evidence must be exact');
        $negative=str_starts_with($value,'-');$value=ltrim($value,'-');$cents=(int)substr($value,0,-3)*100+(int)substr($value,-2);return $negative?-$cents:$cents;
    }
    private function money(int $v):string{return intdiv($v,100).'.'.str_pad((string)($v%100),2,'0',STR_PAD_LEFT);}
}
