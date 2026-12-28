<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\Uc004MultilineEconomicJournal as Journal;

/** Read-only reconciliation of existing inter-enrollment transfers. Fiscal
 * allocations remain on the original receipts. The exact monetary movement
 * debits its source and credits its destination; never create a new CHARGE. */
final class HistoricalInvoiceTransferReconciliation
{
    private static function need(bool $ok):void
    {if(!$ok)throw SifException::conflict('Historical monetary transfer requires exact fiscal endpoints and provenance');}

    public static function selected():bool
    {return getenv('SIF_ENV')==='development'&&ManualLinkedRuntime::fenceEnabled();}

    /** One immutable movement may have two contextual fiscal sides. */
    public static function inspect(PDO $db,array $m):array
    {
        self::need(self::selected()&&$db->inTransaction()&&($m['MOVEMENT_TYPE']??null)==='INTERNAL_TRANSFER'
            &&($m['UUID_PAYMENT']??null)===null&&($m['UUID_CREDIT']??null)===null&&($m['UUID_FACTURA']??null)===null
            &&($m['ID_FACTURA_LINIA']??null)===null&&($m['REVERSES_UUID_MOVEMENT']??null)===null
            &&($m['CURRENCY']??null)==='EUR'&&CourseReceiptOwnershipJournal::uuid($m['UUID_MOVEMENT']??null));
        $from=(int)($m['ID_INSC_ORIGEN']??0);$to=(int)($m['ID_INSC_DESTI']??0);
        $n=RefundRegistrationSourceResolver::cents($m['IMPORT']??null);
        self::need($from>0&&$to>0&&$from!==$to&&$n>0);
        $proof=RefundRegistrationMonetaryLineage::inspectHistoricalAllocation($db,$m);
        $source=$m['SOURCE_UUID_FACTURA']??null;$destination=$m['DESTINATION_UUID_FACTURA']??null;
        if($source===null&&$destination===null){
            $key='transfer:'.$m['UUID_MOVEMENT'];
            $binding=$proof['course_change_bindings'][$key]??$proof['cancellation_bindings'][$key]??null;
            self::need(is_array($binding)&&preg_match('/^[a-f0-9]{64}$/D',(string)($binding['binding_hash']??''))===1
                &&($binding['source_enrollment_id']??null)===$from&&($binding['destination_enrollment_id']??null)===$to);
            $source=$binding['source_invoice'];$destination=$binding['destination_invoice'];
        }
        self::need(CourseReceiptOwnershipJournal::uuid($source)&&CourseReceiptOwnershipJournal::uuid($destination));
        self::need(InvoicePaymentLinkService::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? FOR UPDATE',[$m['UUID_MOVEMENT']])===[]);
        $sides=[];$endpoints=[[$source,$from,-$n],[$destination,$to,$n]];
        // Both actual invoice/member anchors must exist. A native journal
        // without an explicit transfer event is not a historical destination.
        usort($endpoints,static fn($a,$b)=>[$a[0],$a[1]]<=>[$b[0],$b[1]]);
        foreach($endpoints as [$root,$id,$delta]){
            $invoice=InvoicePaymentLinkService::one($db,'SELECT TIPUS_FACTURA,TIPUS_SERIE,ESTAT_FACTURA FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$root]);
            self::need(is_array($invoice)&&$invoice['TIPUS_FACTURA']==='F1'&&$invoice['TIPUS_SERIE']==='A'
                &&in_array($invoice['ESTAT_FACTURA'],['ISSUED','RECTIFIED'],true)&&Journal::discover($db,$root)===null);
            $members=Uc004NonNativeCompensationLedger::members($db,$root,true);
            self::need(isset($members[$id])&&$n<=Uc004MultilineEconomicPlan::cents($members[$id]['ORIGINAL_TOTAL']??$members[$id]['TOTAL']));
            $sides[]=['root'=>$root,'member'=>$id,'line'=>(int)$members[$id]['ID'],'delta'=>$delta];
        }
        $date=null;
        foreach($proof['payments']??[] as $payment)if(($payment['TIPUS_MOVIMENT']??null)==='CHARGE'){
            $d=$payment['DATA_MOVIMENT']??null;
            if(is_string($d)&&preg_match('/^\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2}:\d{2})?$/D',$d))$date=max($date??'',$d);
        }
        return ['movement'=>$m['UUID_MOVEMENT'],'cents'=>$n,'sides'=>$sides,'receipt_date'=>$date,'proof'=>(new PayloadIdempotencyValidator())->calculateHash($proof)];
    }

    /** Fetch each movement once, including unscoped legacy rows that are
     * only identifiable via the producer. Unknown and reversed rows fail. */
    public static function forMembers(PDO $db,array $ids):array
    {
        if(!self::selected()||$ids===[])return [];
        $out=[];$ids=array_values(array_unique($ids));sort($ids,SORT_NUMERIC);
        $marks=implode(',',array_fill(0,count($ids),'?'));
        $rows=InvoicePaymentLinkService::rows($db,"SELECT * FROM enrollment_fund_movement WHERE MOVEMENT_TYPE='INTERNAL_TRANSFER'
            AND (ID_INSC_ORIGEN IN ($marks) OR ID_INSC_DESTI IN ($marks)) ORDER BY ID LIMIT 501 FOR UPDATE",array_merge($ids,$ids));
        self::need(count($rows)<=500);
        foreach($rows as $m){
            $entry=self::inspect($db,$m);self::need(!isset($out[$entry['movement']]));$out[$entry['movement']]=$entry;
        }
        return $out;
    }

    /** Pure net calculation. Only sides explicitly in the fiscal root/line
     * map may affect the member balance (even when several roots overlap). */
    public static function deltas(array $entries,array $anchors):array
    {
        $out=[];$movements=[];
        foreach($entries as $entry){
            self::need(CourseReceiptOwnershipJournal::uuid($entry['movement']??null)&&!isset($movements[$entry['movement']]));
            $movements[$entry['movement']]=true;
            self::need(is_array($entry['sides']??null)&&count($entry['sides'])===2
                &&is_int($entry['cents']??null)&&$entry['cents']>0
                &&preg_match('/^[a-f0-9]{64}$/D',(string)($entry['proof']??''))===1);
            $matched=false;$net=0;$seen=[];
            foreach($entry['sides'] as $side){
                $root=$side['root'];$id=$side['member'];$delta=$side['delta'];
                self::need(is_int($id)&&$id>0&&CourseReceiptOwnershipJournal::uuid($root)
                    &&is_int($side['line'])&&$side['line']>0&&is_int($delta)&&abs($delta)===$entry['cents']
                    &&!isset($seen[$root.'|'.$id]));
                $seen[$root.'|'.$id]=true;$net+=$delta;
                if(!isset($anchors[$root][$id]))continue;
                self::need($anchors[$root][$id]===$side['line']);
                $matched=true;$out[$root][$id]=($out[$root][$id]??0)+$delta;
            }
            self::need($matched&&$net===0);
        }
        return $out;
    }
}
