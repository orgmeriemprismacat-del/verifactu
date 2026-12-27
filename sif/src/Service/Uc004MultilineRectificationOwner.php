<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\Uc004MultilineEconomicJournal as Journal;

/** UC074/UC005 binding of normalized fiscal lines to the immutable UC004
 * allocation graph. The native issuer, not this owner, creates the ALTA. */
final class Uc004MultilineRectificationOwner
{
    public const FIELD='uc004_multiline_final_bases';
    public const PROOF='uc004_multiline_economic_event';

    public static function normalize(mixed $value):array
    {
        if(!is_array($value)||$value===[]||count($value)>300||array_is_list($value))
            throw SifException::validation('UC004 explicit final target bases required');
        $out=[];
        foreach($value as $key=>$base){
            if(!is_string($key)||!preg_match('/^[ME]:[1-9][0-9]*$/D',$key)
                ||!is_string($base)||!preg_match('/^(0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$base))
                throw SifException::validation('Invalid UC004 final target base');
            $out[$key]=$base;
        }
        ksort($out,SORT_STRING);return $out;
    }

    private static function signed(string $v):int
    {
        return str_starts_with($v,'-')?-Uc004MultilineEconomicPlan::cents(substr($v,1)):Uc004MultilineEconomicPlan::cents($v);
    }

    public static function prepare(PDO $db,string $uuid,array $payload,array $input,bool $locked):array
    {
        if(!isset($input[self::FIELD])||isset($input['grouped_uc004_members'])||isset($input['specialist_line_scope'])
            ||!str_starts_with($payload['idempotency_key']??'','RECTIFICATIVA|REF:')
            ||($payload['rectification']['original_invoice_uuid']??null)!==$uuid)
            throw SifException::conflict('UC004 multiline correction requires a unique approved target scope');
        $bases=array_map([Uc004MultilineEconomicPlan::class,'cents'],self::normalize($input[self::FIELD]));
        $own=!$db->inTransaction();
        if($locked&&$own)throw SifException::conflict('UC004 correction transaction unavailable');
        if($own&&!$db->beginTransaction())throw SifException::unavailable('UC004 correction snapshot unavailable');
        try{
            $account=(new Journal())->account($db,$uuid);
            $state=$account['state'];$prefix=$account['events'];$replay=null;
            foreach($prefix as $i=>$event){
                if($event['kind']!=='CORRECTION')continue;
                $row=InvoicePaymentLinkService::one($db,'SELECT IDEMPOTENCY_KEY FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$event['uuid']]);
                if(($row['IDEMPOTENCY_KEY']??null)===$payload['idempotency_key']){
                    $replay=$event;$prefix=array_slice($prefix,0,$i);
                    $state=Uc004MultilineEconomicPlan::replay($account['targets'],$prefix);
                    break;
                }
            }
            $mode=$payload['rectification']['mode']??'';
            $reference='UC004-ML:'.(new PayloadIdempotencyValidator())->calculateHash([$account['hash'],$state['balances'],self::normalize($input[self::FIELD]),$mode,$payload['type']]);
            if($payload['idempotency_key']!=='RECTIFICATIVA|REF:'.$reference)throw SifException::conflict('UC004 correction proposal balance changed');
            foreach($prefix as $event)if($event['kind']==='CORRECTION'&&$event['mode']==='SUBSTITUCIO')
                throw SifException::conflict('UC004 substitution is terminal for this correction origin');
            $effect=Uc004MultilineEconomicPlan::correction($account['targets'],$state['balances'],$state['paid'],$bases,$mode);
            $original=$account['lines'];$lines=$payload['lines']??[];
            if(count($lines)!==count($effect['lines'])||self::signed($payload['totals']['total'])!==$effect['total'])
                throw SifException::conflict('UC004 fiscal correction does not conserve target effect');
            $i=0;
            foreach($effect['lines'] as $order=>$expected){
                $line=$lines[$i++];$source=$original[$order-1];
                foreach(['taxable_base'=>'base','iva_import'=>'vat','total'=>'total'] as $field=>$amount)
                    if(self::signed($line[$field])!==$expected[$amount])throw SifException::conflict('UC004 fiscal line amount differs from target effect');
                if(self::signed($line['iva_pct'])!==$expected['rate']*100)
                    throw SifException::conflict('UC004 fiscal correction rate changed');
                foreach(['iva_regim','exemption_reason','tax_code','tax_regime_key','tax_qualification'] as $field){
                    $default=in_array($field,['tax_code','tax_regime_key'],true)?'01':'';
                    if(($line[$field]??$default)!==($source[$field]??$default))throw SifException::conflict('UC004 fiscal correction tax qualification changed');
                }
            }
            $proof=['kind'=>'CORRECTION','mode'=>$mode,'final_bases'=>$bases,'total'=>$effect['total'],'remaining_total'=>array_sum(array_column($effect['after'],'total'))];
            if($mode==='SUBSTITUCIO'){
                $family=self::family($db,$uuid,$prefix,$state['balances']);
                $payload['rectification']['invoices']=array_column($family,'identity');
                $payload['rectification']['original_amounts']=['taxable_base'=>\Prisma\Sif\Domain\DecimalAmount::format(array_sum(array_column($state['balances'],'base'))),'iva_import'=>\Prisma\Sif\Domain\DecimalAmount::format(array_sum(array_column($state['balances'],'vat')))];
                $proof['family']=$family;
            }
            if($replay!==null){
                unset($replay['uuid']);
                if(!GroupedUc004Coverage::sameCorrection($replay,$proof))throw SifException::conflict('UC004 correction replay changed');
            }
            if($own)$db->commit();
            return array_replace($payload,[self::PROOF=>$proof]);
        }finally{if($own&&$db->inTransaction())$db->rollBack();}
    }

    /** Official immutable F1 and all confirmed differences, ordered by
     * fiscal sequence. Check base and quota separately, including mixed VAT. */
    private static function family(PDO $db,string $uuid,array $prefix,array $balances):array
    {
        $ids=[$uuid];foreach($prefix as $e)if($e['kind']==='CORRECTION')$ids[]=$e['uuid'];
        $documents=[];$base=0;$vat=0;$last=0;$issuer=null;
        foreach($ids as $i=>$id){
            $doc=(new \Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository())->loadFrozen($db,$id);
            $p=$doc['payload'];$a=$p['aeat']['record']??[];$identity=$a['IDFactura']??[];
            if(in_array($doc['invoice']['aeat_status'],['REJECTED','NO_VERIFACTU'],true)
                ||($p['aeat']['type']??null)!=='RegistroAlta'||($a['TipoFactura']??null)!==$doc['invoice']['type']
                ||($i===0?$doc['invoice']['type']!=='F1':($a['TipoRectificativa']??null)!=='I')
                ||($identity['NumSerieFactura']??null)!==$doc['invoice']['num_visible']
                ||($identity['FechaExpedicionFactura']??null)!==(new \DateTimeImmutable($doc['invoice']['issued_at']))->format('d-m-Y')
                ||!is_string($identity['IDEmisorFactura']??null)||$identity['IDEmisorFactura']===''
                ||($issuer!==null&&$issuer!==$identity['IDEmisorFactura'])||$doc['record']['fiscal_order']<=$last)
                throw SifException::conflict('UC004 official substitution family identity changed');
            $issuer=$identity['IDEmisorFactura'];$last=$doc['record']['fiscal_order'];$b=0;$v=0;
            $details=$a['Desglose']['DetalleDesglose']??[];
            if(!is_array($details)||$details===[])throw SifException::conflict('UC004 official fiscal details unavailable');
            foreach($details as $d){
                if(isset($d['CuotaRecargoEquivalencia']))throw SifException::conflict('UC004 unsupported surcharge in fiscal family');
                $b+=self::signed((string)$d['BaseImponibleOimporteNoSujeto']);
                $v+=self::signed((string)($d['CuotaRepercutida']??'0.00'));
            }
            if($b!==self::signed($p['totals']['taxable_base'])||$v!==self::signed($p['totals']['iva_import'])
                ||$b+$v!==self::signed((string)$a['ImporteTotal']))throw SifException::conflict('UC004 official family amount mismatch');
            $base+=$b;$vat+=$v;
            $documents[]=['uuid'=>$id,'identity'=>['issuer_nif'=>$issuer,'number'=>$identity['NumSerieFactura'],'issue_date'=>$identity['FechaExpedicionFactura']],'hash'=>$doc['record']['hash']];
        }
        if($base!==array_sum(array_column($balances,'base'))||$vat!==array_sum(array_column($balances,'vat')))
            throw SifException::conflict('UC004 substituted official base differs from net targets');
        return $documents;
    }

    /** Existing proposal UI uses stable selectable line ordinals. These are
     * target selectors only, not enrollment or physical invoice line IDs. */
    public static function members(array $account):array
    {
        foreach($account['events'] as $e)if($e['kind']==='CORRECTION'&&$e['mode']==='SUBSTITUCIO')return [];
        $out=[];$i=0;
        foreach($account['targets'] as $key=>$target){
            $i++;$line=$account['lines'][$target['line_order']-1];$state=$account['state']['balances'][$key];
            if($state['base']===0)continue;
            $out[]=['line_index'=>$i,'target'=>$key,'concept'=>$target['kind']==='MEMBER'?'Matrícula '.$target['id_insc'].' · '.$line['concept']:$line['concept'],
                'detail'=>$target['kind']==='ENTITY'?'Base neta sense IVA':null,
                'original_amount'=>GroupedUc004Coverage::money($target['base']),'current_amount'=>GroupedUc004Coverage::money($state['base'])];
        }
        return $out;
    }

    public static function correction(array $account,array $scope,string $mode,string $type):array
    {
        $choices=array_column(self::members($account),null,'line_index');$bases=[];
        foreach($scope as $row){
            $i=$row['line_index']??null;
            if(!is_int($i)||!isset($choices[$i])||isset($bases[$choices[$i]['target']]))throw SifException::validation('UC004 invalid correction target');
            $bases[$choices[$i]['target']]=$row['final_amount']??null;
        }
        $bases=self::normalize($bases);
        $effect=Uc004MultilineEconomicPlan::correction($account['targets'],$account['state']['balances'],$account['state']['paid'],
            array_map([Uc004MultilineEconomicPlan::class,'cents'],$bases),$mode);
        $lines=[];$regimes=[];$sums=['taxable_base'=>0,'iva_import'=>0,'total'=>0];
        $money=[\Prisma\Sif\Domain\DecimalAmount::class,'format'];
        foreach($effect['lines'] as $order=>$e){
            $l=$account['lines'][$order-1];
            $row=['concept'=>$l['concept'],'detail'=>$l['detail']??null,'taxable_base'=>$money($e['base']),
                'iva_import'=>$money($e['vat']),'total'=>$money($e['total']),'iva_pct'=>$money($e['rate']*100),
                'iva_regim'=>$l['iva_regim'],'tax_code'=>$l['tax_code']??'01','tax_regime_key'=>$l['tax_regime_key']??'01'];
            if($l['iva_regim']==='EXEMPT')$row['exemption_reason']=$l['exemption_reason'];else $row['tax_qualification']=$l['tax_qualification']??'S1';
            $regimes[implode('|',[$row['iva_regim'],$row['iva_pct'],$row['tax_code'],$row['tax_regime_key'],$row['exemption_reason']??$row['tax_qualification']])]=true;
            $sums['taxable_base']+=$e['base'];$sums['iva_import']+=$e['vat'];$sums['total']+=$e['total'];$lines[]=$row;
        }
        $fiscal=array_map($money,$sums)+['import_base'=>$money($sums['taxable_base']),
            'iva_regim'=>count($regimes)===1?$lines[0]['iva_regim']:'MIXED','iva_pct'=>count($regimes)===1?$lines[0]['iva_pct']:'0.00'];
        if($fiscal['iva_regim']==='EXEMPT')$fiscal['exemption_reason']=$lines[0]['exemption_reason'];
        $ref='UC004-ML:'.(new PayloadIdempotencyValidator())->calculateHash([$account['hash'],$account['state']['balances'],$bases,$mode,$type]);
        return ['amount'=>$fiscal['total'],'mode'=>$mode,'reason'=>'UC004_MULTILINE_CORRECTION','reference'=>$ref,'fiscal'=>$fiscal,
            'fiscal_lines'=>$lines,self::FIELD=>$bases];
    }

    public static function append(PDO $db,string $root,array $payload,array $issued):void
    {
        if(getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled())throw SifException::unavailable('UC004 multiline correction fence unavailable');
        $proof=$payload[self::PROOF]??null;
        if(!is_array($proof))throw SifException::conflict('UC004 correction proof missing');
        // Must have passed the original UC074 approval and UC005 fingerprint
        // inside this exact native transaction. A bare manual writer rolls back.
        $audit=InvoicePaymentLinkService::rows($db,"SELECT CHANGESET_JSON FROM sif_audit_event WHERE RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=? AND ACTION='RECTIFICATION_CONFIRM' AND RESULT='SUCCEEDED' FOR UPDATE",[$issued['uuid_factura']]);
        if(count($audit)!==1)throw SifException::conflict('UC004 correction requires native UC005 confirmation');
        $confirmed=json_decode($audit[0]['CHANGESET_JSON'],true,64,JSON_THROW_ON_ERROR);
        if(!GroupedUc004Coverage::sameCorrection($confirmed[self::PROOF]??null,$proof)||!is_string($confirmed['classification']['correction_fingerprint']??null))
            throw SifException::conflict('UC004 confirmed target scope changed');
        Uc004MultilinePaymentOwner::refreshStatus($db,$root,(new Journal())->append($db,$root,$proof+['uuid'=>$issued['uuid_factura']])['state']);
        if(($issued['idempotency_reused']??false)!==true)Uc004MultilinePendingRefund::publish($db,$root,$issued['uuid_factura'],$payload['created_by']??'');
    }

    public static function assertCommitted(PDO $db,string $root,array $payload,array $result):void
    {
        $account=(new Journal())->account($db,$root);
        foreach($account['events'] as $event){
            if($event['uuid']!==$result['uuid_factura'])continue;
            unset($event['uuid']);
            if(GroupedUc004Coverage::sameCorrection($event,$payload[self::PROOF]??null))return;
        }
        throw SifException::conflict('UC004 correction lacks committed native economic event');
    }
}
