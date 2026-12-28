<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\DecimalAmount as Money;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;

/** Fiscal-only history of exact original specialist lines. Never changes the
 * commercial owner, cash lots, invoice links for receipts or gift rights. */
final class SpecialistRectificationHistory
{
    private static function same(mixed $a,mixed $b):bool
    {return GroupedUc004Coverage::sameCorrection($a,$b);}
    private static function need(bool $ok):void
    {if(!$ok)throw SifException::conflict('Specialist correction history is not fully proven');}
    private static function rows(PDO $db,string $sql,array $args,bool $locked,int $limit=200):array
    {return ManualHistoricalFiscalEvidence::rows($db,$sql.($locked?' FOR UPDATE':''),$args,$limit);}
    private static function hash(array $value):string
    {return (new PayloadIdempotencyValidator())->calculateHash($value);}

    /** Current line state: a reduction changes only the chosen net line.
     * Unmodified lines retain their frozen gross, discount and classification. */
    public static function apply(array $lines,array $scope):array
    {
        $seen=[];
        foreach($scope as $row){
            $i=$row['line_index']??null;$v=$row['final_amount']??null;
            self::need(is_array($row)&&count($row)===2&&is_int($i)&&$i>0&&isset($lines[$i-1])&&!isset($seen[$i])
                &&is_string($v)&&preg_match('/^(0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$v)===1);
            $line=&$lines[$i-1];
            self::need(Money::cents($v)<Money::cents($line['total']));
            foreach(['import_base','taxable_base','total'] as $field)$line[$field]=$v;
            $line['discount_amount']='0.00';unset($line);
            $seen[$i]=true;
        }
        self::need($seen!==[]);
        return $lines;
    }

    private static function currentInvoice(array $invoice,array $lines):array
    {
        $total=0;$gross=0;foreach($lines as $l){$total+=Money::cents($l['total']);$gross+=Money::cents($l['import_base']);}
        return array_replace($invoice,['TOTAL'=>Money::format($total),'BASE_IMPOSABLE'=>Money::format($total),
            'IMPORT_BASE'=>Money::format($gross),'ESTAT_FACTURA'=>'ISSUED']);
    }

    public static function members(array $invoice,array $frozen,array $aeat,array $state):array
    {
        if($state['terminal'])return [];
        $current=SpecialistRecipientRectificationLines::selectableLines(self::currentInvoice($invoice,$state['lines']),
            array_replace($frozen,['lines'=>$state['lines']]),$aeat);
        foreach($current as &$m)$m['original_amount']=$state['original_lines'][$m['line_index']-1]['total'];
        unset($m);
        return $current;
    }

    public static function correction(array $invoice,array $frozen,array $aeat,array $state,array $scope,string $mode,string $type):array
    {
        self::need(!$state['terminal']&&array_is_list($scope));
        usort($scope,static fn($a,$b)=>($a['line_index']??0)<=>($b['line_index']??0));
        $after=self::apply($state['lines'],$scope);
        $c=SpecialistRecipientRectificationLines::scopedReduction(self::currentInvoice($invoice,$state['lines']),
            array_replace($frozen,['lines'=>$state['lines']]),$aeat,$scope,$mode,$type);
        $binding=['schema'=>'SPECIALIST_LINE_CHAIN_V1','original'=>$invoice['UUID_FACTURA'],
            'history'=>self::hash($state['history']),'scope'=>$scope,'mode'=>$mode,'type'=>$type];
        $c['specialist_line_scope']=$binding;
        $c['reference']='SPECIALIST-CHAIN:'.self::hash($binding);
        return $c;
    }

    /** Legacy #2412 created explicit approved fiscal lines but did not
     * store the ordinal. Recover only uniquely matched line identities and
     * the exact previously approved reference, never a proportional split. */
    public static function legacyScope(array $invoice,array $frozen,array $aeat,array $correction,string $type):array
    {
        $lines=SpecialistRecipientRectificationLines::copy($frozen,$aeat);$scope=[];$seen=[];
        foreach($correction['fiscal_lines']??[] as $l){
            $matches=[];
            foreach($lines as $i=>$source){
                if(($source['concept']??null)===($l['concept']??null)&&($source['detail']??null)===($l['detail']??null))$matches[]=$i;
            }
            self::need(count($matches)===1&&!isset($seen[$matches[0]]));$i=$matches[0];$seen[$i]=true;
            $before=Money::cents($lines[$i]['total']);$v=Money::cents($l['total']);
            $after=$correction['mode']==='DIFERENCIES'?$before+$v:$v;
            self::need($after>=0&&$after<=$before);
            if($after!==$before)$scope[]=['line_index'=>$i+1,'final_amount'=>Money::format($after)];
        }
        self::need($scope!==[]);
        $expected=SpecialistRecipientRectificationLines::scopedReduction($invoice,$frozen,$aeat,$scope,$correction['mode'],$type);
        self::need(self::same($expected,$correction));
        return $scope;
    }

    /** Fiscal identity used in the existing AEAT substitution contract. */
    private static function document(array $frozen,string $expected):array
    {
        $p=$frozen['payload'];$a=$p['aeat']['record']??[];$i=$a['IDFactura']??[];
        $details=$a['Desglose']['DetalleDesglose']??[];$d=$details[0]??[];
        self::need(!in_array($frozen['invoice']['aeat_status']??null,['REJECTED','NO_VERIFACTU'],true)&&($p['aeat']['type']??null)==='RegistroAlta'&&($a['TipoFactura']??null)===$frozen['invoice']['type']
            &&($a['ImporteTotal']??null)===$expected&&($p['totals']['total']??null)===$expected
            &&($a['CuotaTotal']??null)==='0.00'&&count($details)===1
            &&($d['BaseImponibleOimporteNoSujeto']??null)===$expected&&isset($d['OperacionExenta'])
            &&!isset($d['CuotaRecargoEquivalencia'])
            &&($i['NumSerieFactura']??null)===$frozen['invoice']['num_visible']
            &&is_string($i['IDEmisorFactura']??null)&&$i['IDEmisorFactura']!==''
            &&($i['FechaExpedicionFactura']??null)===(new \DateTimeImmutable($frozen['invoice']['issued_at']))->format('d-m-Y'));
        return ['uuid'=>$frozen['invoice']['uuid_factura'],'identity'=>['issuer_nif'=>$i['IDEmisorFactura'],
            'number'=>$i['NumSerieFactura'],'issue_date'=>$i['FechaExpedicionFactura']],'base'=>$expected];
    }

    /** Same fiscal treatment as grouped UC004: F1 plus all verified I
     * differences, then a terminal S replacing that exact aggregate. */
    public static function attach(array $payload,array $state,array $correction):array
    {
        $scope=$correction['specialist_line_scope'];
        $proof=$scope+['before'=>array_column($state['lines'],'total'),
            'after'=>array_column(self::apply($state['lines'],$scope['scope']),'total')];
        if($scope['mode']==='SUBSTITUCIO'&&$state['history']!==[]){
            $base=GroupedUc004Coverage::substitutionBase($state['documents'],$proof['before']);
            $proof['substitution_base']=$base;
            $payload['rectification']['invoices']=array_column($base['documents'],'identity');
            $payload['rectification']['original_amounts']=$base['original_amounts'];
        }
        $payload['specialist_line_correction']=$proof;
        return $payload;
    }

    private static function authorization(PDO $db,string $root,string $r,bool $locked):array
    {
        $rows=self::rows($db,"SELECT SOURCE_ENVIRONMENT,CHANGESET_JSON FROM sif_audit_event
            WHERE RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=? AND ACTION='RECTIFICATION_CONFIRM' AND RESULT='SUCCEEDED' LIMIT 2",[$r],$locked,2);
        self::need(count($rows)===1);
        $audit=json_decode($rows[0]['CHANGESET_JSON'],true,64,JSON_THROW_ON_ERROR);
        $classification=$audit['classification']??[];$decision=$classification['decision_event_uuid']??null;
        self::need(is_string($decision)&&$decision!=='');
        $approved=self::rows($db,"SELECT CHANGESET_JSON FROM sif_audit_event WHERE UUID_EVENT=? AND RESOURCE_ID=?
            AND RESOURCE_TYPE='FACTURA' AND ACTION='FISCAL_CORRECTION_CLASSIFIED' AND RESULT='SUCCEEDED' AND SOURCE_ENVIRONMENT=? LIMIT 2",
            [$decision,$root,$rows[0]['SOURCE_ENVIRONMENT']],$locked,2);
        self::need(count($approved)===1);
        $decisionData=json_decode($approved[0]['CHANGESET_JSON'],true,64,JSON_THROW_ON_ERROR);
        $c=$decisionData['correction']??null;
        self::need(is_array($c)&&($decisionData['approval']['mode']??null)==='HUMAN_AUTHORIZED'
            &&($decisionData['approval']['validated_executable_for_uc005']??null)===true
            &&($decisionData['correction_fingerprint']??null)===(new RectificationDecisionFingerprint())->calculate($c)
            &&($classification['correction_fingerprint']??null)===$decisionData['correction_fingerprint']
            &&($classification['source_fingerprint']??null)===($decisionData['source_fingerprint']??null)
            &&($classification['reason_code']??null)===($decisionData['classification']['reason_code']??null)
            &&($classification['invoice_type']??null)===($decisionData['classification']['invoice_type']??null)
            &&($classification['rectification_mode']??null)===($decisionData['classification']['rectification_mode']??null));
        return ['correction'=>$c,'audit'=>$audit,'classification'=>$classification];
    }

    public static function state(PDO $db,array $invoice,array $frozen,array $aeat,bool $locked,?string $replayKey=null):array
    {
        $uuid=$invoice['UUID_FACTURA'];$root=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$uuid);
        self::need(SpecialistRecipientRectificationLines::isSpecialist($frozen,$invoice)
            &&self::same($root['payload']['lines'],$frozen['lines'])&&$invoice['TIPUS_FACTURA']==='F1'
            &&in_array($invoice['ESTAT_FACTURA'],['ISSUED','RECTIFIED'],true));
        $lines=SpecialistRecipientRectificationLines::copy($frozen,$aeat);
        $s=['original_lines'=>$lines,'lines'=>$lines,'history'=>[],'documents'=>[self::document($root,$invoice['TOTAL'])],'terminal'=>false];
        $rows=self::rows($db,"SELECT r.UUID_FACTURA_RECTIFICATIVA,r.MODE_RECTIFICACIO,r.MOTIU,f.IDEMPOTENCY_KEY,f.TOTAL,
            f.ESTAT_FACTURA,f.TIPUS_SERIE,a.FISCAL_ORDER FROM factura_rectificacio r
            JOIN factura f ON f.UUID_FACTURA=r.UUID_FACTURA_RECTIFICATIVA
            JOIN factura_registres a ON a.UUID_FACTURA=f.UUID_FACTURA AND a.TIPUS_REGISTRE='ALTA'
            WHERE r.UUID_FACTURA_RECTIFICADA=? ORDER BY a.FISCAL_ORDER,r.UUID_FACTURA_RECTIFICATIVA",[$uuid],$locked);
        $links=self::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=?',[$uuid],$locked);
        self::need(count($links)===count($rows)&&($invoice['ESTAT_FACTURA']!=='RECTIFIED'||$rows!==[]));$last=$root['record']['fiscal_order'];
        foreach($rows as $row){
            $id=$row['UUID_FACTURA_RECTIFICATIVA'];$order=(int)$row['FISCAL_ORDER'];
            self::need(!$s['terminal']&&$order>$last&&$row['TIPUS_SERIE']==='R'&&$row['ESTAT_FACTURA']==='ISSUED'&&!isset($s['history'][$id]));
            // During the terminal callback the new link exists but the
            // canonical confirmation audit has not yet been appended.
            if($replayKey!==null&&$row['IDEMPOTENCY_KEY']===$replayKey)return $s;
            $doc=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$id);
            $auth=self::authorization($db,$uuid,$id,$locked);$c=$auth['correction'];$mode=$c['mode']??null;
            $type=$auth['classification']['invoice_type']??null;
            self::need($type===$doc['invoice']['type']&&$mode===$row['MODE_RECTIFICACIO']&&($c['reason']??null)===$row['MOTIU']);
            // An unscoped recipient substitution or a legacy whole negative
            // difference closes the base. Do not invent line allocation.
            if(($c['reason']??null)!=='SPECIALIST_LINE_CORRECTION'){
                self::need($s['history']===[]);
                $delta=Money::cents($c['amount']??'0.00');
                $before=Money::cents($s['lines'][0]['total']??'0.00');
                if($mode!=='DIFERENCIES'||count($s['lines'])!==1||isset($c['billing'])
                    ||$delta>=0||-$delta>=$before||!isset($c['fiscal'],$c['fiscal_lines'])){
                    $s['terminal']=true;return $s;
                }
                // The old single-line complete fiscal approval leaves one
                // unambiguous reduced net. Check exact legacy expansion.
                $legacy=$c;unset($legacy['fiscal'],$legacy['fiscal_lines']);
                $expected=SpecialistRecipientRectificationLines::forCorrection(self::currentInvoice($invoice,$s['lines']),$frozen,$aeat,$legacy);
                self::need(self::same($expected,$c));
                $scope=[['line_index'=>1,'final_amount'=>Money::format($before+$delta)]];
            }elseif(isset($c['specialist_line_scope'])){
                $binding=$c['specialist_line_scope'];
                $expected=self::correction($invoice,$frozen,$aeat,$s,$binding['scope']??[],$mode,$type);
                self::need(self::same($expected,$c));
                $scope=$binding['scope'];
            }else{
                self::need($s['history']===[]);
                $scope=self::legacyScope(self::currentInvoice($invoice,$s['lines']),$frozen,$aeat,$c,$type);
            }
            $payload=(new ManualRectificationPayloadBuilder())->forOriginalInvoice($invoice,$c+['type'=>$type],$aeat);
            if(isset($c['specialist_line_scope'])){
                $payload=self::attach($payload,$s,$c);
                $proof=$payload['specialist_line_correction'];
                self::need(self::same($proof,$doc['payload']['specialist_line_correction']??[])
                    &&self::same($proof,$auth['audit']['specialist_line_correction']??[]));
            }
            self::need(self::same($payload['lines'],$doc['payload']['lines'])&&self::same($payload['totals'],$doc['payload']['totals'])
                &&self::same($payload['rectification'],$doc['payload']['rectification']));
            $official=$doc['payload']['aeat']['record']??[];
            $refs=$official['FacturasRectificadas']['IDFacturaRectificada']??[];
            $expectedRefs=array_map(static fn($identity)=>['IDEmisorFactura'=>$identity['issuer_nif'],
                'NumSerieFactura'=>$identity['number'],'FechaExpedicionFactura'=>$identity['issue_date']],$payload['rectification']['invoices']);
            self::need(self::same($refs,$expectedRefs));
            if($mode==='SUBSTITUCIO'){
                $originalAmounts=$payload['rectification']['original_amounts'];
                self::need(($official['ImporteRectificacion']['BaseRectificada']??null)===$originalAmounts['taxable_base']
                    &&($official['ImporteRectificacion']['CuotaRectificada']??null)===$originalAmounts['iva_import']);
            }
            $document=self::document($doc,$row['TOTAL']);
            $s['lines']=self::apply($s['lines'],$scope);
            $s['history'][$id]=['hash'=>$doc['record']['hash'],'order'=>$order,'mode'=>$mode,'base'=>$row['TOTAL']];
            if($mode==='DIFERENCIES')$s['documents'][]=$document;
            $s['terminal']=$mode==='SUBSTITUCIO'||array_sum(array_map(static fn($l)=>Money::cents($l['total']),$s['lines']))===0;
            $last=$order;
        }
        return $s;
    }

    /** Must be recomputed at proposal, approval, preview, locked terminal
     * and after the canonical confirmation. */
    public static function prepare(PDO $db,array $invoice,array $payload,array $input,bool $locked):array
    {
        if(!isset($input['specialist_line_scope'])){
            if(isset($input['grouped_uc004_members'])||isset($input[Uc004MultilineRectificationOwner::FIELD]))return $payload;
            $prior=self::rows($db,"SELECT f.IDEMPOTENCY_KEY,r.MOTIU FROM factura_rectificacio r JOIN factura f
                ON f.UUID_FACTURA=r.UUID_FACTURA_RECTIFICATIVA
                WHERE r.UUID_FACTURA_RECTIFICADA=? LIMIT 201",
                [$invoice['UUID_FACTURA']],$locked);
            if($prior===[])return $payload;
            $record=(new ManualPaymentInvoiceRepository())->findLatestFiscalRecordByUuid($db,$invoice['UUID_FACTURA'],$locked);
            self::need(is_array($record));
            $frozen=json_decode($record['PAYLOAD_JSON'],true,512,JSON_THROW_ON_ERROR);
            $specialist=SpecialistRecipientRectificationLines::isSpecialist($frozen,$invoice);
            if($specialist||in_array('SPECIALIST_LINE_CORRECTION',array_column($prior,'MOTIU'),true)){
                // An earlier unscoped correction is already part of the
                // immutable history. Only an exact replay or the scoped
                // state machine may follow it; never recalculate on F1.
                self::need(in_array($payload['idempotency_key'],array_column($prior,'IDEMPOTENCY_KEY'),true));
            }
            return $payload;
        }
        $repo=new ManualPaymentInvoiceRepository();
        $record=$repo->findLatestFiscalRecordByUuid($db,$invoice['UUID_FACTURA'],$locked);
        self::need(is_array($record));
        (new FiscalCorrectionSourceGuard())->assertUsable($invoice,$record);
        $frozen=json_decode($record['PAYLOAD_JSON'],true,512,JSON_THROW_ON_ERROR);$aeat=$frozen['aeat']??[];
        $state=self::state($db,$invoice,$frozen,$aeat,$locked,$payload['idempotency_key']);
        $c=self::correction($invoice,$frozen,$aeat,$state,$input['specialist_line_scope']['scope']??[],$input['mode'],$payload['type']);
        foreach($c as $k=>$v)self::need(array_key_exists($k,$input)&&(is_array($v)?self::same($v,$input[$k]):$v===$input[$k]));
        return self::attach($payload,$state,$c);
    }

    public static function assertCommitted(PDO $db,array $payload,array $result):void
    {
        $proof=$payload['specialist_line_correction']??null;
        if($proof===null&&($payload['rectification']['reason']??null)!=='SPECIALIST_LINE_CORRECTION')return;
        $root=$proof['original']??$payload['rectification']['original_invoice_uuid']??null;self::need(is_string($root)&&$root!=='');
        $repo=new ManualPaymentInvoiceRepository();$invoice=$repo->findByUuid($db,$root,true);
        $record=$repo->findLatestFiscalRecordByUuid($db,$root,true);self::need(is_array($invoice)&&is_array($record));
        $frozen=json_decode($record['PAYLOAD_JSON'],true,512,JSON_THROW_ON_ERROR);
        $s=self::state($db,$invoice,$frozen,$frozen['aeat'],true);
        self::need(isset($s['history'][$result['uuid_factura']]));
    }
}
