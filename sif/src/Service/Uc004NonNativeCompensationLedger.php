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
    private static ?array $application=null;

    public static function members(PDO $db,string $uuid,bool $locked):array
    {
        $suffix=$locked?' FOR UPDATE':'';
        $lines=InvoicePaymentLinkService::rows($db,'SELECT ID,ORDRE,SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID'.$suffix,[$uuid]);
        if(count($lines)===1&&$lines[0]['SOURCE_TYPE']==='CURS'&&$lines[0]['SOURCE_ID']===null)
            return GroupedUc004Coverage::readAll($db,$uuid,$locked);
        // The signed workspace contract can have unassigned discount rows.
        // Do not mistake them for independent positive free lines.
        $header=InvoicePaymentLinkService::one($db,'SELECT IDEMPOTENCY_KEY FROM factura WHERE UUID_FACTURA=?'.$suffix,[$uuid]);
        if(ManualUc004NetCoverage::isWorkspace($header['IDEMPOTENCY_KEY']??null)){
            $key=explode(':',$header['IDEMPOTENCY_KEY']);
            $id=self::id($key[count($key)-2]??null);
            return [$id=>ManualUc004NetCoverage::read($db,$uuid,$id,$locked)];
        }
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

    /** An exact fiscal contract, including signed grouped member corrections. */
    public static function read(PDO $db,array $invoice,?array $family=null):array
    {
        if(!$db->inTransaction()||($invoice['TIPUS_FACTURA']??null)!=='F1'||($invoice['TIPUS_SERIE']??null)!=='A'
            ||!in_array($invoice['ESTAT_FACTURA']??null,['ISSUED','RECTIFIED'],true))
            throw SifException::conflict('UC004 non-native destination requires an issued F1');
        $uuid=$invoice['UUID_FACTURA'];
        $corrections=InvoicePaymentLinkService::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? ORDER BY UUID_FACTURA_RECTIFICATIVA FOR UPDATE',[$uuid]);
        $members=self::members($db,$uuid,true);
        $corrected=isset(reset($members)['ORIGINAL_TOTAL']);
        if(($corrections!==[]||$invoice['ESTAT_FACTURA']==='RECTIFIED')&&!$corrected)
            throw SifException::conflict('UC004 non-native corrected fiscal root requires lifecycle owner');
        $correctionDocs=$corrected?array_column($corrections,'UUID_FACTURA_RECTIFICATIVA'):[];
        if($corrected&&($family!==null||$correctionDocs===[]))
            throw SifException::conflict('UC004 corrected fiscal scope requires grouped owner');
        $targets=[];$sum=0;
        foreach($members as $id=>$m){
            $cap=Uc004MultilineEconomicPlan::cents($m['TOTAL']);
            $sum+=Uc004MultilineEconomicPlan::cents($m['ORIGINAL_TOTAL']??$m['TOTAL']);
            $targets[$id]=['line'=>(int)$m['ID'],'due'=>$cap,'paid'=>0,'date'=>null];
        }
        if($sum!==Uc004MultilineEconomicPlan::cents($invoice['TOTAL']))
            throw SifException::conflict('UC004 non-native fiscal coverage does not conserve total');
        if(self::family($db,$uuid,true)!==$family)throw SifException::conflict('UC004 commercial destination scope changed');
        $partitioned=$family!==null&&Uc004MultilineCommercialBinding::hasPartition($db,$family['operation'])
            ?(new SharedReceiptLegacyProjectionService())->partitionedFamily($db,$family):null;
        foreach(InvoicePaymentLinkService::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,IDPAG,RELATION_TYPE FROM fact_rels WHERE UUID_FACTURA=? FOR UPDATE',[$uuid]) as $r)
            if(($r['RELATION_TYPE']??null)==='USOC_ENTITY'||(!in_array($r['SOURCE_TYPE'],['INSCRIPCIO','CURS','COURSE'],true)
                && !($family!==null&&$r['SOURCE_TYPE']===$family['kind']&&(string)$r['SOURCE_ID']===(string)$family['source_id']&&(string)$r['IDPAG']===(string)$family['idpag']))
                ||($r['SOURCE_TYPE']==='INSCRIPCIO'&&!isset($members[self::id($r['SOURCE_ID'])])))
                throw SifException::conflict('UC004 non-native destination has foreign relation');
        foreach(array_keys($members) as $id){
            foreach(InvoicePaymentLinkService::rows($db,"SELECT DISTINCT f.UUID_FACTURA FROM factura f
                WHERE f.UUID_FACTURA<>? AND f.ESTAT_FACTURA IN ('ISSUED','RECTIFIED')
                AND (EXISTS (SELECT 1 FROM factura_linia l WHERE l.UUID_FACTURA=f.UUID_FACTURA AND l.SOURCE_TYPE='INSCRIPCIO' AND l.SOURCE_ID=?)
                OR EXISTS (SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=f.UUID_FACTURA AND r.SOURCE_TYPE='INSCRIPCIO' AND r.SOURCE_ID=?))",[$uuid,$id,$id]) as $other){
                $root=$other['UUID_FACTURA'];
                if(in_array($root,$correctionDocs,true))continue;
                if(!isset($partitioned['partitions'][$id][$root]))
                    throw SifException::conflict('UC004 non-native destination has overlapping fiscal roots');
            }
            if(isset($partitioned['partitions'][$id])){
                $part=$partitioned['partitions'][$id][$uuid]??null;
                if(!$part||$part['line']!==$targets[$id]['line']||$part['effective']!==$targets[$id]['due'])
                    throw SifException::conflict('UC004 destination does not match historical partition');
                foreach($partitioned['accounts'] as $root=>$account)if(isset($partitioned['partitions'][$id][$root]))
                    Uc004MultilineWebProjection::assertNativeFunds($db,$account,$id,$partitioned);
            }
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
        $expected=[];$actual=[];$proofs=[];$seen=[];$creditDebits=[];$transfers=[];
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
            if($m['MOVEMENT_TYPE']==='INTERNAL_TRANSFER'&&HistoricalInvoiceTransferReconciliation::selected()){
                $proof=HistoricalInvoiceTransferReconciliation::inspect($db,$m);
                $matches=false;
                foreach($proof['sides'] as $side){
                    $id=$side['member'];$root=$side['root'];
                    if($root===$uuid&&isset($targets[$id])){
                        if($side['line']!==$targets[$id]['line'])throw SifException::conflict('Historical transfer line changed');
                        $matches=true;$targets[$id]['paid']+=$side['delta'];
                        if($side['delta']>0&&$proof['receipt_date']!==null)
                            $targets[$id]['date']=max($targets[$id]['date']??'',$proof['receipt_date']);
                        $seen[$proof['movement'].'|'.$id]=[null,'INTERNAL_TRANSFER',$id,$side['delta'],$side['line']];
                    }elseif(isset($targets[$id],$partitioned['partitions'][$id][$root])){
                        if($side['line']!==$partitioned['partitions'][$id][$root]['line'])throw SifException::conflict('Historical transfer partition changed');
                        $matches=true;
                    }
                }
                if(!$matches||isset($transfers[$proof['movement']]))throw SifException::conflict('Foreign or duplicate historical transfer');
                $transfers[$proof['movement']]=true;$proofs[$proof['movement']]=$proof['proof'];continue;
            }
            if($m['UUID_FACTURA']!==$uuid&&$partitioned!==null){
                // Common partition reader verified every sibling allocation;
                // native owner additionally verifies its journal and fund topology.
                $foreignId=(int)($m[$m['MOVEMENT_TYPE']==='REFUND_EXIT'||$m['MOVEMENT_TYPE']==='CREDIT_CREATE'?'ID_INSC_ORIGEN':'ID_INSC_DESTI']??0);
                if(isset($targets[$foreignId],$partitioned['partitions'][$foreignId][$m['UUID_FACTURA']])){
                    if(isset($partitioned['accounts'][$m['UUID_FACTURA']]))continue;
                    if($m['MOVEMENT_TYPE']==='REFUND_EXIT'){self::refundAnchor($db,$m,$family['operation']);continue;}
                    if(in_array($m['MOVEMENT_TYPE'],['EXTERNAL_ALLOCATION','COMPENSATION_ALLOCATION'],true)
                        &&$m['UUID_OPERATION']===$family['operation']
                        &&(int)$m['ID_FACTURA_LINIA']===$partitioned['partitions'][$foreignId][$m['UUID_FACTURA']]['line']
                        &&$m['REVERSES_UUID_MOVEMENT']===null)continue;
                }
            }
            $type=$m['MOVEMENT_TYPE'];$pay=$m['UUID_PAYMENT'];$move=$m['UUID_MOVEMENT'];
            if($type==='CREDIT_CREATE'&&$corrected&&$family===null&&$m['UUID_FACTURA']===$uuid){
                $creditDebits[]=$m;continue;
            }
            $kind=match($type){'EXTERNAL_ALLOCATION'=>'CHARGE','COMPENSATION_ALLOCATION'=>'COMPENSATION','REFUND_EXIT'=>'REFUND',default=>null};
            $id=self::id($m[$type==='REFUND_EXIT'?'ID_INSC_ORIGEN':'ID_INSC_DESTI']??null);
            $n=Uc004MultilineEconomicPlan::cents($m['IMPORT']);
            if($kind===null||$m['UUID_FACTURA']!==$uuid||!isset($targets[$id])||($expected[$pay][0]??null)!==$kind
                ||($type!=='REFUND_EXIT'&&(int)$m['ID_FACTURA_LINIA']!==$targets[$id]['line'])
                ||($type==='REFUND_EXIT'&&$m['ID_FACTURA_LINIA']!==null&&(int)$m['ID_FACTURA_LINIA']!==$targets[$id]['line'])
                ||($family!==null&&$m['UUID_OPERATION']!==$family['operation']&&!($type==='REFUND_EXIT'&&$m['UUID_OPERATION']===null))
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
        if($creditDebits!==[]){
            $debits=self::historicalCreditDebits($db,$uuid,$members,$creditDebits);
            foreach($debits as $move=>$debit){
                $targets[$debit['member']]['paid']-=$debit['cents'];
                $proofs[$move]=$debit['proof'];
                $seen[$move]=[null,'CREDIT_CREATE',$debit['member'],$debit['cents'],$debit['line']];
            }
        }
        foreach($targets as $id=>$target)if($target['paid']<0||$target['paid']>Uc004MultilineEconomicPlan::cents($members[$id]['ORIGINAL_TOTAL']??$members[$id]['TOTAL']))
            throw SifException::conflict('UC004 non-native member paid amount outside fiscal capacity');
        if($family!==null){
            $shared=(new SharedReceiptLegacyProjectionService())->readDebtFamily($db,$family['operation'],null,$family['kind'],$family['idpag']);
            if(array_keys($shared)!==$family['ids'])throw SifException::conflict('UC004 non-native specialist scope changed');
            foreach($targets as $id=>$target)if(!isset($partitioned['partitions'][$id])?(($shared[$id]['cap']??null)!==$target['due']||($shared[$id]['paid']??null)!==$target['paid']):(($shared[$id]['cap']??0)<$target['due']||($shared[$id]['paid']??0)<$target['paid']))
                throw SifException::conflict('UC004 non-native root and specialist obligation disagree');
        }else $shared=null;
        ksort($proofs,SORT_STRING);
        return ['targets'=>$targets,'receipts'=>$expected,'movements'=>$seen,'proofs'=>$proofs,'specialist'=>$shared,'corrected'=>$corrected,'correction_documents'=>$correctionDocs,'partition'=>$partitioned['partitions']??[],
            'partition_events'=>$partitioned===null?[]:array_map(static fn($a)=>['hash'=>$a['hash'],'events'=>$a['events']],$partitioned['accounts'])];
    }

    public static function pending(array $ledger):int
    {
        return array_sum(array_map(static fn($t)=>max(0,$t['due']-$t['paid']),$ledger['targets']));
    }

    /** Only the reviewed credit writer can enter the corrected collection
     * route. A generic registerPayment payload is not authorization. */
    public static function withApplication(PDO $db,array $ordinary,array $payload,callable $persist):array
    {
        if(!($ordinary['destination_ledger']['corrected']??false))return $persist();
        if(self::$application!==null||!$db->inTransaction())throw SifException::conflict('UC004 corrected compensation owner unavailable');
        self::$application=['db'=>$db,'payload'=>$payload,'ordinary'=>$ordinary];
        try{return $persist();}finally{self::$application=null;}
    }

    public static function assertCorrectedApplication(PDO $db,string $uuid,array $payload,int $requested):bool
    {
        if(($payload['movement_type']??null)!=='COMPENSATION')return false;
        $a=self::$application;
        if(!$a||$a['db']!==$db||$a['payload']!==$payload||count($payload['allocations']??[])!==1
            ||($payload['allocations'][0]['uuid_factura']??null)!==$uuid
            ||($payload['allocations'][0]['allocation_type']??null)!=='CREDIT_COMPENSATION'
            ||$requested<=0||$requested!==Uc004MultilineEconomicPlan::cents($payload['amount'])
            ||($payload['target_enrollment_id']??null)!==$a['ordinary']['enrollment']
            ||$requested>$a['ordinary']['member_pending'])
            throw SifException::conflict('UC004 corrected compensation requires reviewed member owner');
        return true;
    }

    public static function refundAnchor(PDO $db,array $m,string $operation):array
    {
        $uuid=$m['UUID_FACTURA'];$id=self::id($m['ID_INSC_ORIGEN']??null);
        $family=self::family($db,$uuid,true);
        $member=self::members($db,$uuid,true)[$id]??null;
        if(!$family||$family['operation']!==$operation||!$member
            ||($m['ID_FACTURA_LINIA']!==null&&(int)$m['ID_FACTURA_LINIA']!==(int)$member['ID']))
            throw SifException::conflict('UC004 historical refund fiscal anchor unavailable');
        $proof=self::adjustment($db,$m,$uuid,$id,$operation);
        return ['line'=>(int)$member['ID'],'id'=>$id,'proof'=>$proof];
    }

    /** Exact, original adjustment lot, not a balance inferred from WEB.
     * All callers additionally match the fiscal line and specialist scope. */
    public static function adjustment(PDO $db,array $m,string $uuid,int $id,?string $operation=null):array
    {
        if(getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled()||!$db->inTransaction()
            ||($m['UUID_FACTURA']??null)!==$uuid||($m['CURRENCY']??null)!=='EUR'||($m['REVERSES_UUID_MOVEMENT']??null)!==null
            ||($operation!==null&&($m['UUID_OPERATION']??null)!==$operation&&!($m['MOVEMENT_TYPE']==='REFUND_EXIT'&&$m['UUID_OPERATION']===null)))
            throw SifException::conflict('UC004 adjustment owner unavailable');
        $n=Uc004MultilineEconomicPlan::cents($m['IMPORT']);$type=$m['MOVEMENT_TYPE'];
        if($n<=0)throw SifException::conflict('UC004 adjustment amount invalid');
        if($type==='COMPENSATION_ALLOCATION'&&(int)$m['ID_INSC_DESTI']===$id){
            $proof=RefundRegistrationMonetaryLineage::inspectExternalHistoricalRoot($db,$m);
            return ['delta'=>$n,'proof'=>hash('sha256',json_encode($proof,JSON_THROW_ON_ERROR))];
        }
        if($type==='REFUND_EXIT'&&(int)$m['ID_INSC_ORIGEN']===$id){
            if($operation!==null){
                $family=self::family($db,$uuid,true);
                if(!$family||$family['operation']!==$operation||!isset(self::members($db,$uuid,true)[$id]))
                    throw SifException::conflict('UC004 historical refund lacks its exact specialist anchor');
            }
            $proof=RefundRegistrationMonetaryLineage::inspectCompletedHistoricalRefund($db,$m);$approved=0;
            foreach($proof['parts'] as $part)if(($part['uuid_factura']??null)===$uuid
                &&($part['source_enrollment_id']??null)===$id&&empty($part['uuid_credit']))$approved+=Uc004MultilineEconomicPlan::cents($part['amount']);
            if($approved===$n)return ['delta'=>-$n,'proof'=>$proof['evidence_hash']];
        }
        throw SifException::conflict('UC004 adjustment not approved for this member and root');
    }

    /** Historical, non-native grouped credit creation is a debit of the
     * original member's received consideration, not a second payment. Verify
     * the UC029 approval, exact correction reduction and entire monetary DAG. */
    public static function historicalCreditDebits(PDO $db,string $uuid,array $members,array $moves):array
    {
        if($moves===[])return [];
        if(!$db->inTransaction()||!UsocEntityRefundOwner::selected()||!ManualLinkedRuntime::fenceEnabled()
            ||!GroupedUc004Coverage::isShared($db,$uuid,true))
            throw SifException::conflict('Grouped historical credit debit requires locked exact fiscal ownership');
        $original=GroupedUc004Coverage::readAll($db,$uuid,true,true);
        // The effective member read requires every correction's durable confirmation.
        GroupedUc004Coverage::readAll($db,$uuid,true);
        $history=GroupedUc004Coverage::correctionState($db,$uuid,$original,true)['history'];
        $out=[];$released=[];
        foreach($moves as $m){
            $id=self::id($m['ID_INSC_ORIGEN']??null);$move=$m['UUID_MOVEMENT'];$creditId=$m['UUID_CREDIT']??null;
            $n=Uc004MultilineEconomicPlan::cents($m['IMPORT']);
            if(!isset($members[$id],$original[$id])||isset($out[$move])||$n<=0||$m['UUID_FACTURA']!==$uuid
                ||$m['MOVEMENT_TYPE']!=='CREDIT_CREATE'||$m['CURRENCY']!=='EUR'||$m['UUID_PAYMENT']!==null
                ||$m['ID_INSC_DESTI']!==null||$m['UUID_OPERATION']!==null||$m['REVERSES_UUID_MOVEMENT']!==null
                ||($m['ID_FACTURA_LINIA']!==null&&(int)$m['ID_FACTURA_LINIA']!==(int)$members[$id]['ID'])
                ||!is_string($creditId)||InvoicePaymentLinkService::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? FOR UPDATE',[$move])!==[])
                throw SifException::conflict('Unproven historical grouped credit debit');
            $credit=InvoicePaymentLinkService::one($db,'SELECT * FROM credit_balance WHERE UUID_CREDIT=? FOR UPDATE',[$creditId]);
            $rect=$credit['UUID_FACTURA_RECTIFICATIVA']??null;$scope=$history[$rect]??null;
            if(!$credit||$credit['UUID_FACTURA_ORIGEN']!==$uuid||!is_array($scope)
                ||($scope['schema']??null)!=='UC004_MEMBER_CORRECTION_V1'||!isset($scope['before'][$id],$scope['after'][$id])
                ||!preg_match('/^UC029\|RIGHT\|([a-f0-9]{64})$/D',(string)$credit['IDEMPOTENCY_KEY'],$key))
                throw SifException::conflict('Grouped credit has no exact member correction');
            $doc=(new \Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository())->loadFrozen($db,$rect);
            if(!GroupedUc004Coverage::sameCorrection($scope,$doc['payload']['grouped_uc004_correction']??null))
                throw SifException::conflict('Grouped credit correction differs from immutable ALTA');
            $source=RefundRegistrationMonetaryLineage::inspectHistoricalCredit($db,$credit);
            $owner=Uc004MultilineCreditOwner::approvedCreditOwner($db,$credit,$source['original_receipts']);
            $case=InvoicePaymentLinkService::one($db,"SELECT CHANGESET_JSON FROM sif_audit_event WHERE RESOURCE_TYPE='CREDIT_CREATION_CASE'
                AND RESOURCE_ID=? AND ACTION='CREDIT_CREATION_COMPLETED' AND RESULT='SUCCEEDED' FOR UPDATE",[$key[1]]);
            $input=json_decode($case['CHANGESET_JSON']??'null',true,64,JSON_THROW_ON_ERROR)['case']['input']??[];
            $backing=$source['credits'][$creditId]['backing']??[];
            // UC029 source is one enrollment; all backing must have that exact
            // owner. No allocation of a historical cross-payer wallet by NIF.
            if($owner===null||($input['source_enrollment_id']??null)!==$id||count($backing)!==1
                ||($backing[0]['UUID_MOVEMENT']??null)!==$move||Uc004MultilineEconomicPlan::cents($credit['IMPORT_ORIGINAL'])!==$n)
                throw SifException::conflict('Grouped credit historical owner is not uniquely approved');
            $released[$rect][$id]=($released[$rect][$id]??0)+$n;
            if($released[$rect][$id]>Uc004MultilineEconomicPlan::cents($scope['before'][$id])-Uc004MultilineEconomicPlan::cents($scope['after'][$id]))
                throw SifException::conflict('Grouped credit debit exceeds its exact fiscal reduction');
            $out[$move]=['member'=>$id,'line'=>(int)$members[$id]['ID'],'cents'=>$n,'proof'=>(new PayloadIdempotencyValidator())->calculateHash([
                'source'=>$source,'owner'=>$owner,'rectification_hash'=>$doc['record']['hash'],'member'=>$id,'movement'=>$move])];
        }
        ksort($out,SORT_STRING);return $out;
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
