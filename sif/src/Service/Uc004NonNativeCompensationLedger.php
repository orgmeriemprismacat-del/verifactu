<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\EnrollmentInvoiceNetCapacity;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\Uc004MultilineEconomicJournal as Journal;

/** Read-only reconciliation of an existing fiscal root. No fiscal or fund
 * rows are manufactured from a historical balance or from the payer's NIF. */
final class Uc004NonNativeCompensationLedger
{
    public static function members(PDO $db,string $uuid,bool $locked):array
    {
        $suffix=$locked?' FOR UPDATE':'';
        $lines=InvoicePaymentLinkService::rows($db,'SELECT ID,ORDRE,SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID'.$suffix,[$uuid]);
        if(count($lines)===1&&$lines[0]['SOURCE_TYPE']==='CURS'&&$lines[0]['SOURCE_ID']===null)
            return GroupedUc004Coverage::readAll($db,$uuid,$locked);
        $groups=[];
        foreach($lines as $l){
            $id=self::id($l['SOURCE_ID']??null);
            if($l['SOURCE_TYPE']!=='INSCRIPCIO')throw SifException::conflict('UC004 non-native fiscal line needs explicit ownership');
            $groups[$id][]=$l;
        }
        if($groups===[]||count($groups)>200)throw SifException::conflict('UC004 non-native member scope unavailable');
        $members=[];
        foreach($groups as $id=>$rows)$members[$id]=EnrollmentInvoiceNetCapacity::resolve($rows,$id);
        ksort($members,SORT_NUMERIC);
        return $members;
    }

    private static function id(mixed $v):int
    {
        if((!is_string($v)&&!is_int($v))||!preg_match('/^[1-9][0-9]*$/D',(string)$v)||(string)(int)$v!==(string)$v)
            throw SifException::conflict('UC004 invalid fiscal member');
        return (int)$v;
    }

    /** A commercial specialist is derived from the exact materialized
     * anchor, never from a caller-selected operation or a shared IDPAG. */
    public static function family(PDO $db,string $uuid,bool $locked):?array
    {
        $suffix=$locked?' FOR UPDATE':'';
        $links=InvoicePaymentLinkService::rows($db,"SELECT f.ID AS LINE_ID,l.LINK_TYPE,l.LINKED_AMOUNT,c.SNAPSHOT_JSON,
            o.UUID_OPERATION,o.SOURCE_TYPE,o.SOURCE_ID FROM factura_linia f
            JOIN operation_line_invoice_link l ON l.FACTURA_LINE_ID=f.ID
            JOIN commercial_operation_line c ON c.UUID_LINE=l.UUID_LINE
            JOIN commercial_operation o ON o.UUID_OPERATION=c.UUID_OPERATION
            WHERE f.UUID_FACTURA=? ORDER BY f.ID,c.UUID_LINE".$suffix,[$uuid]);
        $raw=InvoicePaymentLinkService::rows($db,'SELECT l.UUID_LINE FROM operation_line_invoice_link l JOIN factura_linia f ON f.ID=l.FACTURA_LINE_ID WHERE f.UUID_FACTURA=?'.$suffix,[$uuid]);
        if(count($raw)!==count($links))throw SifException::conflict('UC004 orphan commercial materialization');
        if($links===[])return null;
        $first=$links[0];$op=$first['UUID_OPERATION'];
        $type=match($first['SOURCE_TYPE']){'PACK_PAYMENT'=>'PACK','GRUP_INVOICE'=>'GRUP',default=>null};
        if($type===null||!preg_match($type==='PACK'?'/^IDPAG:([1-9][0-9]*)\|PACK:([1-9][0-9]*)$/D':'/^IDPAG:([1-9][0-9]*)$/D',(string)$first['SOURCE_ID'],$m))
            throw SifException::conflict('UC004 non-native destination requires its dedicated specialist');
        $idpag=self::id($m[1]);$members=self::members($db,$uuid,$locked);$bound=[];
        foreach($links as $l){
            $snap=json_decode($l['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
            $id=self::id($snap['source_id']??null);
            if($l['UUID_OPERATION']!==$op||$l['SOURCE_TYPE']!==$first['SOURCE_TYPE']||$l['SOURCE_ID']!==$first['SOURCE_ID']
                ||$l['LINK_TYPE']!=='MATERIALISED_AS'||($snap['source_type']??null)!=='INSCRIPCIO'
                ||!isset($members[$id])||(int)$members[$id]['ID']!==(int)$l['LINE_ID']||isset($bound[$id])
                ||Uc004MultilineEconomicPlan::cents($l['LINKED_AMOUNT'])!==Uc004MultilineEconomicPlan::cents($members[$id]['TOTAL']))
                throw SifException::conflict('UC004 non-native commercial materialization ambiguous');
            $bound[$id]=true;
        }
        if(count($bound)!==count($members))throw SifException::conflict('UC004 non-native commercial member missing');
        $ids=(new SharedReceiptLegacyProjectionService())->compensationMemberIds($db,$op,$type,$idpag);
        if(array_diff(array_keys($members),$ids)!==[])throw SifException::conflict('UC004 non-native commercial family differs');
        return ['operation'=>$op,'kind'=>$type,'idpag'=>$idpag,'source_id'=>$type==='PACK'?self::id($m[2]):$idpag,'ids'=>$ids];
    }

    /** An unrectified fiscal contract, with a specialist only when all
     * materializations and the complete specialist ledger agree. */
    public static function read(PDO $db,array $invoice,?array $family=null):array
    {
        if(!$db->inTransaction()||($invoice['TIPUS_FACTURA']??null)!=='F1'||($invoice['TIPUS_SERIE']??null)!=='A'
            ||($invoice['ESTAT_FACTURA']??null)!=='ISSUED')
            throw SifException::conflict('UC004 non-native destination requires an issued F1');
        $uuid=$invoice['UUID_FACTURA'];
        if(InvoicePaymentLinkService::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? FOR UPDATE',[$uuid])!==[])
            throw SifException::conflict('UC004 non-native corrected fiscal root requires lifecycle owner');
        $members=self::members($db,$uuid,true);
        $targets=[];$sum=0;
        foreach($members as $id=>$m){
            if(isset($m['ORIGINAL_TOTAL']))throw SifException::conflict('UC004 corrected fiscal root requires lifecycle owner');
            $cap=Uc004MultilineEconomicPlan::cents($m['TOTAL']);$sum+=$cap;
            $targets[$id]=['line'=>(int)$m['ID'],'due'=>$cap,'paid'=>0,'date'=>null];
        }
        if($sum!==Uc004MultilineEconomicPlan::cents($invoice['TOTAL']))
            throw SifException::conflict('UC004 non-native fiscal coverage does not conserve total');
        if(self::family($db,$uuid,true)!==$family)throw SifException::conflict('UC004 commercial destination scope changed');
        foreach(InvoicePaymentLinkService::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,IDPAG FROM fact_rels WHERE UUID_FACTURA=? FOR UPDATE',[$uuid]) as $r)
            if((!in_array($r['SOURCE_TYPE'],['INSCRIPCIO','CURS','COURSE'],true)
                && !($family!==null&&$r['SOURCE_TYPE']===$family['kind']&&(string)$r['SOURCE_ID']===(string)$family['source_id']&&(string)$r['IDPAG']===(string)$family['idpag']))
                ||($r['SOURCE_TYPE']==='INSCRIPCIO'&&!isset($members[self::id($r['SOURCE_ID'])])))
                throw SifException::conflict('UC004 non-native destination has foreign relation');
        foreach(array_keys($members) as $id){
            if(InvoicePaymentLinkService::rows($db,"SELECT DISTINCT f.UUID_FACTURA FROM factura f
                WHERE f.UUID_FACTURA<>? AND f.ESTAT_FACTURA IN ('ISSUED','RECTIFIED')
                AND (EXISTS (SELECT 1 FROM factura_linia l WHERE l.UUID_FACTURA=f.UUID_FACTURA AND l.SOURCE_TYPE='INSCRIPCIO' AND l.SOURCE_ID=?)
                OR EXISTS (SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=f.UUID_FACTURA AND r.SOURCE_TYPE='INSCRIPCIO' AND r.SOURCE_ID=?))",[$uuid,$id,$id])!==[])
                throw SifException::conflict('UC004 non-native destination has overlapping fiscal roots');
        }
        $payments=[];
        foreach(InvoicePaymentLinkService::rows($db,"SELECT a.ID AS ALLOCATION_ID,p.UUID_PAYMENT,p.TIPUS_MOVIMENT,p.ESTAT,p.IMPORT AS RECEIPT_AMOUNT,
            a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO,p.DATA_MOVIMENT,
            (SELECT COUNT(*) FROM payment_allocation b WHERE b.UUID_PAYMENT=p.UUID_PAYMENT) AS PAYMENT_ALLOCATION_COUNT
            FROM payment_allocation a JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT WHERE a.UUID_FACTURA=? ORDER BY p.UUID_PAYMENT,a.ID FOR UPDATE",[$uuid]) as $r){
            $pay=$r['UUID_PAYMENT'];$n=Uc004MultilineEconomicPlan::cents($r['IMPORT_ASSIGNAT']);
            if($r['ESTAT']!=='CONFIRMED'||!in_array($r['TIPUS_MOVIMENT'],['CHARGE','COMPENSATION','REFUND'],true)||$n<=0
                ||!is_string($r['DATA_MOVIMENT'])||!preg_match('/^\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2}:\d{2})?$/D',$r['DATA_MOVIMENT']))
                throw SifException::conflict('UC004 non-native receipt requires reconciliation');
            $payments[$pay][]=$r;
        }
        $expected=[];$actual=[];$proofs=[];$seen=[];
        foreach($payments as $pay=>$rows){
            $r=$rows[0];$kind=$r['TIPUS_MOVIMENT'];$total=0;
            foreach($rows as $row)$total+=Uc004MultilineEconomicPlan::cents($row['IMPORT_ASSIGNAT']);
            $global=0;
            foreach(InvoicePaymentLinkService::rows($db,'SELECT IMPORT_ASSIGNAT FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY ID FOR UPDATE',[$pay]) as $row)
                $global+=Uc004MultilineEconomicPlan::cents($row['IMPORT_ASSIGNAT']);
            if($total<=0||$global!==Uc004MultilineEconomicPlan::cents($r['RECEIPT_AMOUNT'])||$total>$global)
                throw SifException::conflict('UC004 non-native receipt does not conserve allocated money');
            if($kind==='CHARGE')(new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($db,$pay);
            $expected[$pay]=[$kind,$total,$r['DATA_MOVIMENT']];
        }
        // Every member-affecting move is considered. The same receipt may
        // cover multiple members, but the original anchors cannot be changed.
        $ids=array_keys($members);$in=implode(',',array_fill(0,count($ids),'?'));
        foreach(InvoicePaymentLinkService::rows($db,"SELECT * FROM enrollment_fund_movement
            WHERE UUID_FACTURA=? OR ID_INSC_DESTI IN ($in) OR ID_INSC_ORIGEN IN ($in) ORDER BY ID FOR UPDATE",array_merge([$uuid],$ids,$ids)) as $m){
            $type=$m['MOVEMENT_TYPE'];$pay=$m['UUID_PAYMENT'];$move=$m['UUID_MOVEMENT'];
            $kind=match($type){'EXTERNAL_ALLOCATION'=>'CHARGE','COMPENSATION_ALLOCATION'=>'COMPENSATION','REFUND_EXIT'=>'REFUND',default=>null};
            $id=self::id($m[$type==='REFUND_EXIT'?'ID_INSC_ORIGEN':'ID_INSC_DESTI']??null);
            $n=Uc004MultilineEconomicPlan::cents($m['IMPORT']);
            if($kind===null||$m['UUID_FACTURA']!==$uuid||!isset($targets[$id])||($expected[$pay][0]??null)!==$kind
                ||($type!=='REFUND_EXIT'&&(int)$m['ID_FACTURA_LINIA']!==$targets[$id]['line'])
                ||($type==='REFUND_EXIT'&&$m['ID_FACTURA_LINIA']!==null&&(int)$m['ID_FACTURA_LINIA']!==$targets[$id]['line'])
                ||($family!==null&&$m['UUID_OPERATION']!==$family['operation'])
                ||$m['CURRENCY']!=='EUR'||$n<=0||isset($seen[$move])||$m['REVERSES_UUID_MOVEMENT']!==null)
                throw SifException::conflict('UC004 non-native destination has foreign or unattributed funds');
            $seen[$move]=[$pay,$kind,$id,$n,$m['ID_FACTURA_LINIA']];
            if(InvoicePaymentLinkService::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? FOR UPDATE',[$move])!==[])
                throw SifException::conflict('UC004 non-native destination contains reversed funds');
            if($kind!=='CHARGE')$proofs[$move]=self::adjustment($db,$m,$uuid,$id,$family['operation']??null)['proof'];
            $actual[$pay]=($actual[$pay]??0)+$n;
            $targets[$id]['paid']+=$kind==='REFUND'?-$n:$n;
            $targets[$id]['date']=max($targets[$id]['date']??'',$expected[$pay][2]);
        }
        foreach($expected as $pay=>$e)if(($actual[$pay]??0)!==$e[1])
            throw SifException::conflict('UC004 non-native receipt lacks exact member attribution');
        foreach($targets as $target)if($target['paid']<0||$target['paid']>$target['due'])
            throw SifException::conflict('UC004 non-native member paid amount outside fiscal capacity');
        if($family!==null){
            $shared=(new SharedReceiptLegacyProjectionService())->readDebtFamily($db,$family['operation'],null,$family['kind'],$family['idpag']);
            if(array_keys($shared)!==$family['ids'])throw SifException::conflict('UC004 non-native specialist scope changed');
            foreach($targets as $id=>$target)if(($shared[$id]['cap']??null)!==$target['due']||($shared[$id]['paid']??null)!==$target['paid'])
                throw SifException::conflict('UC004 non-native root and specialist obligation disagree');
        }else $shared=null;
        ksort($proofs,SORT_STRING);
        return ['targets'=>$targets,'receipts'=>$expected,'movements'=>$seen,'proofs'=>$proofs,'specialist'=>$shared];
    }

    /** Exact, original adjustment lot, not a balance inferred from WEB.
     * All callers additionally match the fiscal line and specialist scope. */
    public static function adjustment(PDO $db,array $m,string $uuid,int $id,?string $operation=null):array
    {
        if(getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled()||!$db->inTransaction()
            ||($m['UUID_FACTURA']??null)!==$uuid||($m['CURRENCY']??null)!=='EUR'||($m['REVERSES_UUID_MOVEMENT']??null)!==null
            ||($operation!==null&&($m['UUID_OPERATION']??null)!==$operation))
            throw SifException::conflict('UC004 adjustment owner unavailable');
        $n=Uc004MultilineEconomicPlan::cents($m['IMPORT']);$type=$m['MOVEMENT_TYPE'];
        if($n<=0)throw SifException::conflict('UC004 adjustment amount invalid');
        if($type==='COMPENSATION_ALLOCATION'&&(int)$m['ID_INSC_DESTI']===$id){
            $proof=RefundRegistrationMonetaryLineage::inspectExternalHistoricalRoot($db,$m);
            return ['delta'=>$n,'proof'=>hash('sha256',json_encode($proof,JSON_THROW_ON_ERROR))];
        }
        if($type==='REFUND_EXIT'&&(int)$m['ID_INSC_ORIGEN']===$id){
            $proof=RefundRegistrationMonetaryLineage::inspectCompletedHistoricalRefund($db,$m);$approved=0;
            foreach($proof['parts'] as $part)if(($part['uuid_factura']??null)===$uuid
                &&($part['source_enrollment_id']??null)===$id&&empty($part['uuid_credit']))$approved+=Uc004MultilineEconomicPlan::cents($part['amount']);
            if($approved===$n)return ['delta'=>-$n,'proof'=>$proof['evidence_hash']];
        }
        throw SifException::conflict('UC004 adjustment not approved for this member and root');
    }

    /** Reuse the stricter read for the postcommit projector only when the
     * persisted destination really contains a native UC004 credit application. */
    public static function hasNativeCompensation(PDO $db,string $uuid):bool
    {
        if(getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled())return false;
        foreach(InvoicePaymentLinkService::rows($db,"SELECT DISTINCT c.UUID_FACTURA_ORIGEN
            FROM enrollment_fund_movement m JOIN credit_balance c ON c.UUID_CREDIT=m.UUID_CREDIT
            WHERE m.UUID_FACTURA=? AND m.MOVEMENT_TYPE='COMPENSATION_ALLOCATION'",[$uuid]) as $row)
            if(is_string($row['UUID_FACTURA_ORIGEN'])&&Journal::discover($db,$row['UUID_FACTURA_ORIGEN'])!==null)return true;
        return false;
    }
}
