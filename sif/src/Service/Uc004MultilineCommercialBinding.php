<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationRepository;
use Prisma\Sif\Repository\OperationLineInvoiceLinkRepository;
use Prisma\Sif\Repository\Uc004MultilineEconomicJournal as Journal;

/** Materialise only the already accepted PACK/GRUP product lines. The
 * commercial ledger remains the price owner; a fiscal line may cover several
 * product lines but never gives a free line a participant. */
final class Uc004MultilineCommercialBinding
{
    /** Called inside the actual specialist stager, after it has verified all
     * source products, prices and payer. No implicit commercial operation. */
    public static function bindStaged(PDO $db,string $operation,string $kind,int $idpag):array
    {
        if(getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled())return [];
        if(!$db->inTransaction())throw SifException::conflict('UC004 commercial binding needs transaction');
        $roots=[];
        foreach(InvoicePaymentLinkService::rows($db,'SELECT SNAPSHOT_JSON FROM commercial_operation_line WHERE UUID_OPERATION=? ORDER BY ORDRE FOR UPDATE',[$operation]) as $row){
            $source=json_decode((string)$row['SNAPSHOT_JSON'],true);
            $id=filter_var($source['source_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if(!$id||($source['source_type']??null)!=='INSCRIPCIO')continue;
            $claim=InvoicePaymentLinkService::one($db,"SELECT UUID_FACTURA FROM invoice_before_payment_coverage
                WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=?",[$id]);
            if($claim===null)continue;
            $uuid=$claim['UUID_FACTURA'];
            if(Journal::discover($db,$uuid)!==null)$roots[$uuid]=true;
        }
        if($roots===[])return [];
        $family=self::family($db,$operation,$kind,$idpag);
        foreach(array_keys($family) as $id)(new \Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository())->lockInscription($db,$id);
        ksort($roots,SORT_STRING);
        foreach(array_keys($roots) as $uuid){
            $account=(new Journal())->account($db,$uuid);
            $plan=self::plan($account,$family,$idpag,true);
            foreach($plan as $id=>$line){
                $claim=InvoicePaymentLinkService::one($db,"SELECT UUID_FACTURA FROM invoice_before_payment_coverage
                    WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=? FOR UPDATE",[$id]);
                if(($claim['UUID_FACTURA']??null)!==$uuid)throw SifException::conflict('UC004 specialist coverage changed');
                $existing=InvoicePaymentLinkService::rows($db,'SELECT FACTURA_LINE_ID,LINK_TYPE,LINKED_AMOUNT FROM operation_line_invoice_link WHERE UUID_LINE=? FOR UPDATE',[$line['UUID_LINE']]);
                if(count($existing)>1){
                    $parts=self::existingPartition($db,$line['UUID_LINE'],$id,Uc004MultilineEconomicPlan::cents($line['NET_AMOUNT']));
                    if(($parts[$uuid]['line']??null)!==$account['course_line_id'])
                        throw SifException::conflict('UC004 staged root not already materialized');
                    continue;
                }
                foreach($existing as $link)if((int)$link['FACTURA_LINE_ID']!==$account['course_line_id'])
                    throw SifException::conflict('UC004 commercial product already materialized in another invoice');
                if(!self::matchesPrice($account['targets']['M:'.$id],Uc004MultilineEconomicPlan::cents($line['NET_AMOUNT'])))
                    throw SifException::conflict('UC004 new materialization requires complete price');
                (new OperationLineInvoiceLinkRepository())->link($db,$line['UUID_LINE'],$account['course_line_id'],GroupedUc004Coverage::money($account['targets']['M:'.$id]['total']),$line['NET_AMOUNT']);
            }
            (new CommercialOperationRepository())->linkOrVerifyFiscalInvoice($db,$operation,$uuid);
            self::assertLinked($db,$account,$operation,$kind,$idpag);
        }
        return array_keys($roots);
    }

    private static function family(PDO $db,string $operation,string $kind,int $idpag):array
    {
        $op=InvoicePaymentLinkService::one($db,'SELECT SOURCE_TYPE,SOURCE_ID,NET_AMOUNT FROM commercial_operation WHERE UUID_OPERATION=? FOR UPDATE',[$operation]);
        if($idpag<=0||!in_array($kind,['PACK','GRUP'],true)||($op['SOURCE_TYPE']??null)!==($kind==='PACK'?'PACK_PAYMENT':'GRUP_INVOICE')
            ||($kind==='GRUP'?$op['SOURCE_ID']!=='IDPAG:'.$idpag:!preg_match('/^IDPAG:'.$idpag.'\\|PACK:[1-9][0-9]*$/D',$op['SOURCE_ID'])))
            throw SifException::conflict('UC004 commercial family identity changed');
        $family=[];$sum=0;
        foreach(InvoicePaymentLinkService::rows($db,'SELECT UUID_LINE,SNAPSHOT_JSON,NET_AMOUNT,PRODUCT_CODE,PRODUCT_EDITION,LINE_TYPE,TAX_REGIME,EXEMPTION_OR_NON_SUBJECT_REASON FROM commercial_operation_line WHERE UUID_OPERATION=? ORDER BY ORDRE FOR UPDATE',[$operation]) as $line){
            $source=json_decode($line['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
            $id=filter_var($source['source_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            $cents=Uc004MultilineEconomicPlan::cents($line['NET_AMOUNT']);
            if(!$id||isset($family[$id])||($source['source_type']??null)!=='INSCRIPCIO'||(string)($source['idpag']??'')!==(string)$idpag
                ||$line['LINE_TYPE']!=='PRODUCT'||$line['TAX_REGIME']!=='EXEMPT'||$line['EXEMPTION_OR_NON_SUBJECT_REASON']!=='E1'||$cents<=0)
                throw SifException::conflict('UC004 invalid specialist product evidence');
            $family[$id]=$line;$sum+=$cents;
        }
        if($family===[]||$sum!==Uc004MultilineEconomicPlan::cents($op['NET_AMOUNT']))throw SifException::conflict('UC004 commercial caps do not conserve the family');
        ksort($family,SORT_NUMERIC);return $family;
    }

    /** The existing commercial owner may not silently take over a free
     * fiscal line or change a previously accepted commercial price. */
    public static function plan(array $a,array $family,int $idpag,bool $existing=false):array
    {
        $result=[];
        foreach($a['targets'] as $key=>$target){
            if($target['kind']==='ENTITY')continue;
            $id=$target['id_insc'];
            if($target['idpag']!==$idpag){
                if(isset($family[$id]))throw SifException::conflict('UC004 specialist product IDPAG changed');
                continue;
            }
            $line=$family[$id]??null;
            $ctx=$a['context'];
            if($target['kind']!=='MEMBER'||$target['idpag']!==$idpag||$line===null
                ||strtoupper((string)$line['PRODUCT_CODE'])!==strtoupper((string)$ctx['course_code'])
                ||$line['PRODUCT_EDITION']!==$ctx['course_year'].'/'.str_pad((string)$ctx['course_month'],2,'0',STR_PAD_LEFT)
                ||(!$existing&&!self::matchesPrice($target,Uc004MultilineEconomicPlan::cents($line['NET_AMOUNT']))))
                throw SifException::conflict('UC004 specialist product differs from signed course, edition or price');
            $result[$id]=$line;
        }
        if($result===[])throw SifException::conflict('UC004 specialist invoice has no member');
        return $result;
    }

    /** Read actual existing coverage under a SIF transaction. Only durable
     * commercial links/receipt lots qualify; a legacy amount never does. */
    public static function existingDebt(PDO $db,string $kind,int $idpag,?int $packId=null):?array
    {
        if(!$db->inTransaction()||$idpag<=0||!in_array($kind,['PACK','GRUP'],true)||($kind==='PACK'&&($packId??0)<=0))throw SifException::conflict('UC004 existing debt requires verified SIF family transaction');
        $source='IDPAG:'.$idpag.($kind==='PACK'?'|PACK:'.$packId:'');
        $rows=InvoicePaymentLinkService::rows($db,'SELECT UUID_OPERATION FROM commercial_operation WHERE SOURCE_TYPE=? AND SOURCE_ID=? FOR UPDATE',
            [$kind==='PACK'?'PACK_PAYMENT':'GRUP_INVOICE',$source]);
        if($rows===[])return null;
        if(count($rows)!==1)throw SifException::conflict('UC004 ambiguous original commercial operation');
        $op=$rows[0]['UUID_OPERATION'];
        $coverage=(new \Prisma\Sif\Repository\SharedCommercialInvoiceCoverageRepository())->lockCoverage($db,$op);
        if($coverage['issued_coverage']===[])return null;
        $debt=(new SharedReceiptLegacyProjectionService())->readDebtFamily($db,$op,null,$kind,$idpag);
        if(array_sum(array_column($debt,'cap'))!==Uc004MultilineEconomicPlan::cents($coverage['contract_total'])
            ||array_sum(array_column($debt,'paid'))!==Uc004MultilineEconomicPlan::cents($coverage['paid_before']))
            throw SifException::conflict('UC004 existing family balances differ from fiscal allocation');
        $family=self::family($db,$op,$kind,$idpag);
        if(array_keys($debt)!==array_keys($family))throw SifException::conflict('UC004 existing product topology changed');
        $bound=[];$verified=[];$legacyRefs=[];$claimTable=null;
        foreach($family as $id=>$p){
            $links=InvoicePaymentLinkService::rows($db,'SELECT f.UUID_FACTURA FROM operation_line_invoice_link l JOIN factura_linia f ON f.ID=l.FACTURA_LINE_ID WHERE l.UUID_LINE=? ORDER BY f.UUID_FACTURA FOR UPDATE',[$p['UUID_LINE']]);
            if($links!==[])$bound[$id]=array_column($links,'UUID_FACTURA');
            foreach($links as $link){
                if(Journal::discover($db,$link['UUID_FACTURA'])!==null)continue;
                $claimTable??=InvoicePaymentLinkService::rows($db,"SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historical_invoice_legacy_coverage'",[])!==[];
                if(!$claimTable)continue;
                foreach(InvoicePaymentLinkService::rows($db,
                    "SELECT SOURCE_ID FROM historical_invoice_legacy_coverage WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND UUID_FACTURA=? FOR UPDATE",[$link['UUID_FACTURA']]) as $ref){
                    $n=(string)$ref['SOURCE_ID'];
                    if(!preg_match('/^[1-9][0-9]*$/D',$n))throw SifException::conflict('UC004 invalid historical invoice identifier');
                    $legacyRefs[$id][]=$n;
                }
            }
            foreach($links as $link){
                $uuid=$link['UUID_FACTURA'];
                if(isset($verified[$uuid])||Journal::discover($db,$uuid)===null)continue;
                Uc004MultilineWebProjection::assertSharedAcknowledged($db,Journal::snapshot($db,$uuid));
                $verified[$uuid]=true;
            }
        }
        return ['operation'=>$op,'debt'=>$debt,'bound'=>$bound,'legacy_refs'=>$legacyRefs,'recipient'=>$coverage['recipient_key']];
    }

    /** A signed additional discount may reduce the already accepted
     * commercial net, never increase it or replace its price source. */
    public static function matchesPrice(array $target,int $commercialNet):bool
    {
        return $target['total']>0&&($target['total']===$commercialNet
            ||($target['gross']===$commercialNet&&$target['total']<$commercialNet));
    }

    /** Reconcile already materialised fiscal slices, not new links. */
    public static function existingPartition(PDO $db,string $product,int $id,int $cap):array
    {
        $rows=InvoicePaymentLinkService::rows($db,"SELECT l.FACTURA_LINE_ID,l.LINK_TYPE,l.LINKED_AMOUNT,
            f.UUID_FACTURA,f.SOURCE_TYPE,f.SOURCE_ID,f.TOTAL
            FROM operation_line_invoice_link l JOIN factura_linia f ON f.ID=l.FACTURA_LINE_ID
            WHERE l.UUID_LINE=? ORDER BY f.UUID_FACTURA FOR UPDATE",[$product]);
        if(count($rows)<2||count($rows)>50)throw SifException::conflict('UC004 commercial partition unavailable');
        $parts=[];$native=false;
        foreach($rows as $r){
            $uuid=$r['UUID_FACTURA'];$line=(int)$r['FACTURA_LINE_ID'];$net=Uc004MultilineEconomicPlan::cents($r['LINKED_AMOUNT']);
            if($line<=0||$net<=0||isset($parts[$uuid])||$r['LINK_TYPE']!=='MATERIALISED_AS')
                throw SifException::conflict('UC004 ambiguous fiscal partition');
            if(Journal::discover($db,$uuid)!==null){
                $a=Journal::snapshot($db,$uuid);$key='M:'.$id;$t=$a['targets'][$key]??null;
                if(!$t||$a['course_line_id']!==$line||$t['total']!==$net)
                    throw SifException::conflict('UC004 partition differs from signed member');
                $gross=$t['gross'];$effective=$a['state']['balances'][$key]['total'];$paid=$a['state']['paid'][$key];$native=true;
            }else{
                $header=InvoicePaymentLinkService::one($db,'SELECT ESTAT_FACTURA,TIPUS_FACTURA,TIPUS_SERIE FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$uuid]);
                if(($header['ESTAT_FACTURA']??null)!=='ISSUED'||$header['TIPUS_FACTURA']!=='F1'||$header['TIPUS_SERIE']!=='A'
                    ||$r['SOURCE_TYPE']!=='INSCRIPCIO'||(string)$r['SOURCE_ID']!==(string)$id
                    ||Uc004MultilineEconomicPlan::cents($r['TOTAL'])!==$net
                    ||count(InvoicePaymentLinkService::rows($db,"SELECT UUID_FACTURA FROM factura_registres WHERE UUID_FACTURA=? AND TIPUS_REGISTRE='ALTA' FOR UPDATE",[$uuid]))!==1
                    ||InvoicePaymentLinkService::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? FOR UPDATE',[$uuid])!==[])
                    throw SifException::conflict('UC004 historic fiscal slice requires independent reconciliation');
                $gross=$effective=$net;$paid=null;
            }
            $parts[$uuid]=['line'=>$line,'net'=>$net,'gross'=>$gross,'effective'=>$effective,'paid'=>$paid];
        }
        // A historical-only partition is equally authoritative when every
        // materialized F1 slice and the original commercial net are exact.
        return self::conservePartition($parts,$cap);
    }

    /** Pure cent-exact conservation, net or signed gross (additional native discount). */
    public static function conservePartition(array $parts,int $cap):array
    {
        $net=0;$gross=0;
        foreach($parts as $p){
            if($p['net']<=0||$p['gross']<$p['net']||$p['effective']<0||$p['effective']>$p['net']
                ||($p['paid']!==null&&($p['paid']<0||$p['paid']>$p['effective'])))
                throw SifException::conflict('UC004 fiscal partition has unassigned excess');
            $net+=$p['net'];$gross+=$p['gross'];
        }
        if(count($parts)<2||$cap<=0||($net!==$cap&&$gross!==$cap))
            throw SifException::conflict('UC004 fiscal partition does not conserve its original price');
        foreach($parts as &$p)$p['basis']=$net===$cap?$p['net']:$p['gross'];
        unset($p);ksort($parts,SORT_STRING);return $parts;
    }

    /** Effective obligation for a fully materialised product. Original
     * commercial rows and links remain immutable. A corrected zero balance
     * is retained only as a closed, fully settled product (no new sale). */
    public static function effective(array $account,int $id,int $commercialNet,int $linked):int
    {
        $key='M:'.$id;$target=$account['targets'][$key]??null;
        $balance=$account['state']['balances'][$key]['total']??null;
        $paid=$account['state']['paid'][$key]??null;
        if(!$target||!self::matchesPrice($target,$commercialNet)||$linked!==$target['total']
            ||!is_int($balance)||!is_int($paid)||$balance<0||$paid<0||$balance>$linked||$paid>$balance)
            throw SifException::conflict('UC004 commercial remainder requires settled member price and no excess');
        return $balance;
    }

    /** Discovery only; exact partition validation follows inside FLOW. */
    public static function hasPartition(PDO $db,string $operation):bool
    {
        return InvoicePaymentLinkService::rows($db,"SELECT c.UUID_LINE FROM commercial_operation_line c
            JOIN operation_line_invoice_link l ON l.UUID_LINE=c.UUID_LINE
            WHERE c.UUID_OPERATION=? GROUP BY c.UUID_LINE HAVING COUNT(*)>1 LIMIT 1",[$operation])!==[];
    }

    /** A physical course line can contain members of distinct immutable
     * commercial families. Never attribute all of that line to one owner. */
    public static function linkedFamilies(PDO $db,array $account):array
    {
        $rows=InvoicePaymentLinkService::rows($db,'SELECT DISTINCT c.UUID_OPERATION,o.SOURCE_TYPE,o.SOURCE_ID
            FROM operation_line_invoice_link l JOIN commercial_operation_line c ON c.UUID_LINE=l.UUID_LINE
            JOIN commercial_operation o ON o.UUID_OPERATION=c.UUID_OPERATION WHERE l.FACTURA_LINE_ID=? ORDER BY c.UUID_OPERATION',[$account['course_line_id']]);
        $families=[];$members=[];
        foreach($rows as $row){
            if(!preg_match('/^IDPAG:([1-9][0-9]*)(?:\|PACK:[1-9][0-9]*)?$/D',$row['SOURCE_ID'],$m))
                throw SifException::conflict('UC004 ambiguous specialist projection scope');
            $kind=match($row['SOURCE_TYPE']){'PACK_PAYMENT'=>'PACK','GRUP_INVOICE'=>'GRUP',default=>throw SifException::conflict('UC004 unrelated commercial owner')};
            $idpag=(int)$m[1];$op=$row['UUID_OPERATION'];
            $plan=self::assertLinked($db,$account,$op,$kind,$idpag);
            $families[$op]=['operation'=>$op,'kind'=>$kind,'idpag'=>$idpag,'ids'=>array_keys($plan)];
            foreach($plan as $id=>$line){
                if(isset($members[$id]))throw SifException::conflict('UC004 duplicate specialist member owner');
                $members[$id]=$families[$op];
            }
        }
        if($families===[])return [];
        foreach(InvoicePaymentLinkService::rows($db,"SELECT m.ID_INSC_DESTI,m.UUID_OPERATION,o.SOURCE_TYPE,o.UUID_MOVEMENT
            FROM enrollment_fund_movement m LEFT JOIN shared_receipt_fund_ownership o
            ON o.UUID_MOVEMENT=m.UUID_MOVEMENT AND o.UUID_PAYMENT=m.UUID_PAYMENT
            WHERE m.UUID_FACTURA=? AND m.MOVEMENT_TYPE='EXTERNAL_ALLOCATION' FOR UPDATE",[$account['uuid']]) as $lot){
            $owner=$members[(int)$lot['ID_INSC_DESTI']]??null;
            if($owner!==null?($lot['UUID_OPERATION']!==$owner['operation']||$lot['SOURCE_TYPE']!==$owner['kind']||empty($lot['UUID_MOVEMENT'])):
                ($lot['UUID_OPERATION']!==null||$lot['UUID_MOVEMENT']!==null))
                throw SifException::conflict('UC004 receipt ownership differs from its member');
        }
        return $families;
    }

    /** Legacy consumers of exactly one family must not silently accept a
     * heterogeneous root. Adapt consumers explicitly to memberFamilies. */
    public static function linkedFamily(PDO $db,array $account):?array
    {
        $families=self::linkedFamilies($db,$account);
        if($families===[])return null;
        if(count($families)!==1)throw SifException::conflict('UC004 heterogeneous specialist scope needs member owner');
        $f=reset($families);unset($f['ids']);return $f;
    }

    public static function memberFamilies(PDO $db,array $account):array
    {
        $members=[];
        foreach(self::linkedFamilies($db,$account) as $f)foreach($f['ids'] as $id)$members[$id]=$f;
        return $members;
    }

    /** Discover a partition; the joint projector expands the full root/family graph.
     * Member callers must never borrow a different family's partition proof. */
    public static function partitionFamily(PDO $db,array $account,?int $id=null):?array
    {
        foreach(self::linkedFamilies($db,$account) as $f)
            if(($id===null||in_array($id,$f['ids'],true))&&self::hasPartition($db,$f['operation']))return $f;
        return null;
    }

    /** Verify only existing links: used by projection and settlement, never
     * infer a commercial operation from IDPAG or a matching amount alone. */
    public static function assertLinked(PDO $db,array $a,string $operation,string $kind,int $idpag):array
    {
        $plan=self::plan($a,self::family($db,$operation,$kind,$idpag),$idpag,true);
        $expected=[];
        foreach($plan as $id=>$line){
            $links=InvoicePaymentLinkService::rows($db,'SELECT FACTURA_LINE_ID,LINK_TYPE,LINKED_AMOUNT FROM operation_line_invoice_link WHERE UUID_LINE=? FOR UPDATE',[$line['UUID_LINE']]);
            if(count($links)===1){
                if((int)$links[0]['FACTURA_LINE_ID']!==$a['course_line_id']
                    ||!self::matchesPrice($a['targets']['M:'.$id],Uc004MultilineEconomicPlan::cents($line['NET_AMOUNT'])))
                    throw SifException::conflict('UC004 specialist product has extra fiscal materialization');
            }else{
                $partition=self::existingPartition($db,$line['UUID_LINE'],$id,Uc004MultilineEconomicPlan::cents($line['NET_AMOUNT']));
                if(!isset($partition[$a['uuid']])||$partition[$a['uuid']]['line']!==$a['course_line_id'])
                    throw SifException::conflict('UC004 specialist member is outside its commercial partition');
            }
            $expected[$line['UUID_LINE']]=$a['targets']['M:'.$id]['total'];
        }
        $actual=[];
        foreach(InvoicePaymentLinkService::rows($db,'SELECT l.UUID_LINE,l.LINK_TYPE,l.LINKED_AMOUNT,c.UUID_OPERATION FROM operation_line_invoice_link l JOIN commercial_operation_line c ON c.UUID_LINE=l.UUID_LINE WHERE l.FACTURA_LINE_ID=? FOR UPDATE',[$a['course_line_id']]) as $row){
            if($row['UUID_OPERATION']!==$operation)continue;
            if($row['LINK_TYPE']!=='MATERIALISED_AS'||isset($actual[$row['UUID_LINE']]))
                throw SifException::conflict('UC004 unrelated commercial link');
            $actual[$row['UUID_LINE']]=Uc004MultilineEconomicPlan::cents($row['LINKED_AMOUNT']);
        }
        ksort($expected);ksort($actual);
        if($expected!==$actual)throw SifException::conflict('UC004 incomplete specialist commercial binding');
        return $plan;
    }
}
