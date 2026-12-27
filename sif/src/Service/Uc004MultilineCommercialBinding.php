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
            $plan=self::plan($account,$family,$idpag);
            foreach($plan as $id=>$line){
                $claim=InvoicePaymentLinkService::one($db,"SELECT UUID_FACTURA FROM invoice_before_payment_coverage
                    WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=? FOR UPDATE",[$id]);
                if(($claim['UUID_FACTURA']??null)!==$uuid)throw SifException::conflict('UC004 specialist coverage changed');
                $existing=InvoicePaymentLinkService::rows($db,'SELECT FACTURA_LINE_ID,LINK_TYPE,LINKED_AMOUNT FROM operation_line_invoice_link WHERE UUID_LINE=? FOR UPDATE',[$line['UUID_LINE']]);
                foreach($existing as $link)if((int)$link['FACTURA_LINE_ID']!==$account['course_line_id'])
                    throw SifException::conflict('UC004 commercial product already materialized in another invoice');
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
    private static function plan(array $a,array $family,int $idpag):array
    {
        $result=[];
        foreach($a['targets'] as $key=>$target){
            if($target['kind']==='ENTITY')continue;
            $id=$target['id_insc'];
            $line=$family[$id]??null;
            $ctx=$a['context'];
            if($target['kind']!=='MEMBER'||$target['idpag']!==$idpag||$line===null
                ||strtoupper((string)$line['PRODUCT_CODE'])!==strtoupper((string)$ctx['course_code'])
                ||$line['PRODUCT_EDITION']!==$ctx['course_year'].'/'.str_pad((string)$ctx['course_month'],2,'0',STR_PAD_LEFT)
                ||!self::matchesPrice($target,Uc004MultilineEconomicPlan::cents($line['NET_AMOUNT'])))
                throw SifException::conflict('UC004 specialist product differs from signed course, edition or price');
            $result[$id]=$line;
        }
        if($result===[])throw SifException::conflict('UC004 specialist invoice has no member');
        return $result;
    }

    /** A signed additional discount may reduce the already accepted
     * commercial net, never increase it or replace its price source. */
    public static function matchesPrice(array $target,int $commercialNet):bool
    {
        return $target['total']>0&&($target['total']===$commercialNet
            ||($target['gross']===$commercialNet&&$target['total']<$commercialNet));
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

    /** Obtain the specialist identity only from durable fiscal links. */
    public static function linkedFamily(PDO $db,array $account):?array
    {
        $rows=InvoicePaymentLinkService::rows($db,'SELECT DISTINCT c.UUID_OPERATION,o.SOURCE_TYPE,o.SOURCE_ID
            FROM operation_line_invoice_link l JOIN commercial_operation_line c ON c.UUID_LINE=l.UUID_LINE
            JOIN commercial_operation o ON o.UUID_OPERATION=c.UUID_OPERATION WHERE l.FACTURA_LINE_ID=?',[$account['course_line_id']]);
        if($rows===[])return null;
        if(count($rows)!==1||!preg_match('/^IDPAG:([1-9][0-9]*)(?:\|PACK:[1-9][0-9]*)?$/D',$rows[0]['SOURCE_ID'],$m))
            throw SifException::conflict('UC004 ambiguous specialist projection scope');
        $kind=match($rows[0]['SOURCE_TYPE']){'PACK_PAYMENT'=>'PACK','GRUP_INVOICE'=>'GRUP',default=>throw SifException::conflict('UC004 unrelated commercial owner')};
        $idpag=(int)$m[1];$op=$rows[0]['UUID_OPERATION'];
        self::assertLinked($db,$account,$op,$kind,$idpag);
        // All CHARGE lots must retain the actual specialist ownership.
        foreach(InvoicePaymentLinkService::rows($db,"SELECT m.UUID_OPERATION,o.SOURCE_TYPE,o.UUID_MOVEMENT
            FROM enrollment_fund_movement m LEFT JOIN shared_receipt_fund_ownership o
            ON o.UUID_MOVEMENT=m.UUID_MOVEMENT AND o.UUID_PAYMENT=m.UUID_PAYMENT
            WHERE m.UUID_FACTURA=? AND m.MOVEMENT_TYPE='EXTERNAL_ALLOCATION' FOR UPDATE",[$account['uuid']]) as $lot)
            if($lot['UUID_OPERATION']!==$op||$lot['SOURCE_TYPE']!==$kind||empty($lot['UUID_MOVEMENT']))
                throw SifException::conflict('UC004 specialist receipt ownership missing');
        return ['operation'=>$op,'kind'=>$kind,'idpag'=>$idpag];
    }

    /** Verify only existing links: used by projection and settlement, never
     * infer a commercial operation from IDPAG or a matching amount alone. */
    public static function assertLinked(PDO $db,array $a,string $operation,string $kind,int $idpag):array
    {
        $plan=self::plan($a,self::family($db,$operation,$kind,$idpag),$idpag);
        $expected=[];
        foreach($plan as $id=>$line){
            $links=InvoicePaymentLinkService::rows($db,'SELECT FACTURA_LINE_ID,LINK_TYPE,LINKED_AMOUNT FROM operation_line_invoice_link WHERE UUID_LINE=? FOR UPDATE',[$line['UUID_LINE']]);
            if(count($links)!==1||(int)$links[0]['FACTURA_LINE_ID']!==$a['course_line_id'])
                throw SifException::conflict('UC004 specialist product has extra fiscal materialization');
            $expected[$line['UUID_LINE']]=$a['targets']['M:'.$id]['total'];
        }
        $actual=[];
        foreach(InvoicePaymentLinkService::rows($db,'SELECT l.UUID_LINE,l.LINK_TYPE,l.LINKED_AMOUNT,c.UUID_OPERATION FROM operation_line_invoice_link l JOIN commercial_operation_line c ON c.UUID_LINE=l.UUID_LINE WHERE l.FACTURA_LINE_ID=? FOR UPDATE',[$a['course_line_id']]) as $row){
            if($row['UUID_OPERATION']!==$operation||$row['LINK_TYPE']!=='MATERIALISED_AS'||isset($actual[$row['UUID_LINE']]))
                throw SifException::conflict('UC004 unrelated commercial link');
            $actual[$row['UUID_LINE']]=Uc004MultilineEconomicPlan::cents($row['LINKED_AMOUNT']);
        }
        ksort($expected);ksort($actual);
        if($expected!==$actual)throw SifException::conflict('UC004 incomplete specialist commercial binding');
        return $plan;
    }
}
