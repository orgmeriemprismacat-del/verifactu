<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\ManualLinkedSettlementReader;
use Prisma\Sif\Repository\ManualInvoiceOriginalPricingReader;
use Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository as Links;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;
use Prisma\Sif\Service\ManualLinkedSettlementPolicy as Money;

/** Exact family evidence. The effective fiscal pointer may be additive;
 * the money, lot identity, receipt and WEB projection are never rewritten. */
final class ManualHistoricalReceiptFamily
{
    /** Pure family validation and capacities. Missing fiscal pointers on
     * independent siblings are not assumed to be available money. */
    public static function reconcile(array $payments,array $lots,array $allocations,array $paid,array $lines,array $invoices):array
    {
        $byReceipt=[];$byMember=[];$seen=[];$linked=[];$used=[];$unlinked=[];
        foreach($lots as $lot){
            $u=$lot['UUID_MOVEMENT']??null;$p=$lot['UUID_PAYMENT']??null;$id=(int)($lot['ID_INSC_DESTI']??0);
            $n=Money::cents($lot['IMPORT']??null);
            if(!Links::uuid($u)||isset($seen[$u])||!isset($payments[$p])||!array_key_exists($id,$paid)||$n<=0
                ||($lot['MOVEMENT_TYPE']??null)!=='EXTERNAL_ALLOCATION'||($lot['CURRENCY']??null)!=='EUR')
                throw SifException::conflict('Invalid original family lot');
            foreach(['ID_INSC_ORIGEN','UUID_CREDIT','REVERSES_UUID_MOVEMENT'] as $field)
                if(!array_key_exists($field,$lot)||$lot[$field]!==null)throw SifException::conflict('Original fund lineage is not direct');
            $seen[$u]=true;$byReceipt[$p]=($byReceipt[$p]??0)+$n;$byMember[$id]=($byMember[$id]??0)+$n;
            $f=$lot['UUID_FACTURA'];$l=$lot['ID_FACTURA_LINIA'];
            if($f===null&&$l===null){
                $unlinked[$p][]=['uuid_movement'=>$u,'id_insc'=>$id,'amount'=>Money::money($n)];
                continue;
            }
            $line=$lines[(int)$l]??null;
            if(!$line||$line['uuid_factura']!==$f||$line['id_insc']!==$id
                ||isset($linked[$p][$f]['line_ids'][(int)$l]))
                throw SifException::conflict('Historical original fiscal line ambiguous');
            $linked[$p][$f]['line_ids'][(int)$l]=true;
            $linked[$p][$f]['cents']=($linked[$p][$f]['cents']??0)+$n;
            $used[(int)$l]=($used[(int)$l]??0)+$n;
            if($used[(int)$l]>$line['net_cents'])throw SifException::conflict('Original funds exceed fiscal line capacity');
        }
        foreach($paid as $id=>$v)if(Money::cents($v)!==($byMember[$id]??0))
            throw SifException::conflict('Historical family does not match WEB per member');
        $allocated=[];$invoiceAllocated=[];
        foreach($payments as $p=>$receipt){
            if(($byReceipt[$p]??0)!==Money::cents($receipt['IMPORT']))throw SifException::conflict('Historical receipt does not conserve original amount');
            foreach($allocations[$p]??[] as $a){
                $f=$a['UUID_FACTURA']??null;$n=Money::cents($a['IMPORT_ASSIGNAT']??null);
                if(!isset($invoices[$f])||isset($allocated[$p][$f])||$n<=0
                    ||!in_array($a['TIPUS_ASSIGNACIO']??null,['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'],true)
                    ||($linked[$p][$f]['cents']??null)!==$n)
                    throw SifException::conflict('Original allocation differs from original fiscal lots');
                $allocated[$p][$f]=$n;$invoiceAllocated[$f]=($invoiceAllocated[$f]??0)+$n;
            }
        }
        $coverage=[];$total=0;
        foreach($invoices as $f=>$invoice){
            $n=$invoice['net_cents'];$total+=$n;$already=$invoiceAllocated[$f]??0;
            $lineNet=0;$fundNet=0;foreach($lines as $lid=>$l)if($l['uuid_factura']===$f){$lineNet+=$l['net_cents'];$fundNet+=$used[$lid]??0;}
            if($lineNet!==$n||$already>$n||$fundNet>$n)throw SifException::conflict('Invoice line or allocation cap mismatch');
            $coverage[]=['uuid_factura'=>$f,'issue_order'=>$invoice['issue_order'],'covered_amount'=>Money::money($n),
                'allocated_before'=>Money::money($already)];
        }
        foreach($unlinked as &$rows)usort($rows,static fn($a,$b)=>$a['id_insc']<=>$b['id_insc']?:strcmp($a['uuid_movement'],$b['uuid_movement']));
        unset($rows);
        return ['unlinked'=>$unlinked,'linked'=>$linked,'used'=>$used,'allocated'=>$allocated,
            'coverage'=>$coverage,'fiscal_total'=>Money::money($total)];
    }

    /** Do not split a historical immutable lot or guess between candidates.
     * Each new sidecar link targets exactly one eligible pending invoice line.
     * Prior allocations cannot be overwritten, enlarged or duplicated. */
    public static function assignExisting(string $payment,array $family,array $lines):array
    {
        $used=$family['used'];$linked=$family['linked'][$payment]??[];$existing=$family['allocated'][$payment]??[];
        $result=[];
        foreach($family['unlinked'][$payment]??[] as $lot){
            $n=Money::cents($lot['amount']);$candidates=[];
            foreach($lines as $id=>$l){
                $f=$l['uuid_factura'];
                if($l['id_insc']!==$lot['id_insc']||isset($existing[$f])||isset($linked[$f]['line_ids'][$id])
                    ||$l['net_cents']-($used[$id]??0)<$n)continue;
                $candidates[$id]=$l;
            }
            if(count($candidates)!==1)throw SifException::conflict('Original lot has no unique existing pending fiscal line');
            $id=array_key_first($candidates);$f=$candidates[$id]['uuid_factura'];
            $used[$id]=($used[$id]??0)+$n;$linked[$f]['line_ids'][$id]=true;
            $result[]=$lot+['uuid_factura'=>$f,'invoice_line_id'=>$id];
        }
        return $result;
    }

    /** Confirmed callback proof is accepted only for an already materialized
     * exact original receipt and F1. Never acknowledge/retire a live intent. */
    public static function validateTerminalIntent(array $intent,array $jobs,array $payments,array $invoices):void
    {
        if(count($jobs)!==1)throw SifException::conflict('TPV attempt has no unique terminal evidence');
        $j=$jobs[0];$p=$payments[$j['UUID_PAYMENT']??'']??null;
        if(!$p||($j['STATUS']??null)!=='PROCESSED'||!isset($invoices[$j['UUID_FACTURA']??''])
            ||($j['UUID_INTENT']??null)!==($intent['UUID_INTENT']??null)
            ||($p['METODE']??null)!=='REDSYS'||($p['DS_ORDER']??null)!==($intent['DS_ORDER']??null)
            ||($intent['EXPECTED_AMOUNT']??null)!==($p['IMPORT']??null)
            ||($intent['CURRENCY']??null)!=='EUR'
            ||!in_array($intent['STATUS']??null,['CREATED','PENDING','VALIDATED','PAID','PROCESSED','CONFIRMED'],true))
            throw SifException::conflict('TPV attempt remains unresolved');
    }

    public static function read(PDO $db,PDO $web,int $anchor,array $collection,?array $lockedIds=null):array
    {
        $collection=Money::request($collection);$locked=$lockedIds!==null;$suffix=$locked?' FOR UPDATE':'';
        if($collection['mode']!=='EXISTING'||$db->inTransaction()!==$locked)
            throw SifException::conflict('Historical family requires original receipt observation');
        $reader=new ManualLinkedSettlementReader();
        $obs=$locked?($lockedIds===[$anchor]?$reader->readLockedCourse($web,$db,$anchor,$collection):
            $reader->readLockedShared($web,$db,$anchor,$collection,$lockedIds)):$reader->read($web,$db,$anchor,$collection,true);
        $scope=$obs['scope'];$ids=$scope['member_ids'];$idpag=$scope['idpag'];
        $r=$obs['plan']['receipt']??null;
        if(!is_array($r)||!in_array($r['attribution_state'],['LOT_ASSIGNMENT_REVIEW','UNLINKED_ORIGINAL_LOTS'],true)
            ||!in_array($obs['plan']['action'],['EXISTING_UNALLOCATED_REVIEW','EXISTING_PARTIAL_REVIEW'],true))
            throw SifException::conflict('No missing original fiscal assignment');
        $q=static fn(PDO $d,string $sql,array $args,int $limit=500)=>ManualHistoricalFiscalEvidence::rows($d,$sql,$args,$limit);
        $repo=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
        $matches=[];$reference=$collection['reference'];
        foreach(['reference','ds_order','provider_ref'] as $field){
            $p=$repo->findByExternalReceipt($db,[$field=>$reference],$locked);
            if($p!==null)$matches[$p['UUID_PAYMENT']]=true;
        }
        if(Links::uuid($reference))foreach($q($db,'SELECT UUID_PAYMENT FROM payment_transaction WHERE UUID_PAYMENT=?'.$suffix,[$reference],1) as $p)$matches[$p['UUID_PAYMENT']]=true;
        if(count($matches)!==1)throw SifException::conflict('Historical receipt reference ambiguous');
        $uuid=array_key_first($matches);
        $payments=[];
        foreach($q($db,'SELECT * FROM payment_transaction WHERE IDPAG=? ORDER BY DATA_MOVIMENT,UUID_PAYMENT LIMIT 501'.$suffix,[$idpag]) as $p){
            $key=$p['UUID_PAYMENT'];
            if(!Links::uuid($key)||$p['ESTAT']!=='CONFIRMED'||$p['TIPUS_MOVIMENT']!=='CHARGE'
                ||!in_array($p['METODE'],['TRANSFERENCIA','REDSYS'],true)
                ||!preg_match('/^[a-f0-9]{64}$/D',(string)$p['PAYLOAD_HASH'])
                ||$q($db,'SELECT UUID_CREDIT FROM credit_balance WHERE SOURCE_ID=? LIMIT 1'.$suffix,[$key],1)!==[])
                throw SifException::conflict('Original family receipt has uncertain economic lineage');
            $payments[$key]=$p;
        }
        if(!isset($payments[$uuid])||$payments[$uuid]['IMPORT']!==$r['total']||$payments[$uuid]['METODE']!==$r['method'])
            throw SifException::conflict('Historical receipt not owned by purchase');
        $marks=implode(',',array_fill(0,count($ids),'?'));
        $lots=$q($db,"SELECT * FROM ".Links::source($db)." WHERE UUID_PAYMENT IN
            (SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG=?) OR ID_INSC_DESTI IN ($marks) OR ID_INSC_ORIGEN IN ($marks)
            ORDER BY UUID_MOVEMENT LIMIT 501".$suffix,[$idpag,...$ids,...$ids]);
        foreach($lots as $lot){
            $u=$lot['UUID_MOVEMENT'];
            if($q($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement_provenance WHERE UUID_SOURCE_MOVEMENT=? OR UUID_MOVEMENT=? LIMIT 1'.$suffix,[$u,$u],1)!==[]
                ||$q($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? LIMIT 1'.$suffix,[$u],1)!==[])
                throw SifException::conflict('Original lot consumed or reversed');
            if($scope['kind']!=='CURS'&&$q($db,'SELECT UUID_MOVEMENT FROM shared_receipt_fund_ownership WHERE UUID_MOVEMENT=? AND UUID_PAYMENT=? LIMIT 1'.$suffix,[$u,$lot['UUID_PAYMENT']],1)===[])
                throw SifException::conflict('Historical shared ownership not proven');
        }
        $webRows=$q($web,"SELECT ID,CAST(PAGAMENT AS CHAR) AS PAID,FACTURA_RELACIONADA FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 501",[$idpag]);
        $paid=[];foreach($webRows as $row)$paid[(int)$row['ID']]=$row['PAID'];
        if(array_keys($paid)!==$ids)throw SifException::conflict('WEB historical member scope changed');
        $packId=null;if($scope['kind']==='PACK'){
            $markers=$q($web,'SELECT OBSERVACIONS FROM inscripcions WHERE ID=?',[$anchor],1);
            $packId=ManualInvoiceOriginalPricingReader::packMarkers($markers[0]['OBSERVACIONS']??null)['pack'];
        }
        $lines=[];$invoices=[];$allocations=[];$invoiceIds=$obs['related_invoice_ids']??[];sort($invoiceIds,SORT_STRING);
        foreach($invoiceIds as $f){
            $invoice=$q($db,"SELECT UUID_FACTURA,TOTAL,ESTAT_FACTURA,TIPUS_FACTURA,TIPUS_SERIE,
                (SELECT MIN(FISCAL_ORDER) FROM factura_registres WHERE UUID_FACTURA=factura.UUID_FACTURA AND TIPUS_REGISTRE='ALTA') AS ISSUE_ORDER
                FROM factura WHERE UUID_FACTURA=?".$suffix,[$f],1)[0]??null;
            $rel=$q($db,'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,IDPAG FROM fact_rels WHERE UUID_FACTURA=? ORDER BY SOURCE_TYPE,SOURCE_ID LIMIT 501'.$suffix,[$f]);
            $rows=$q($db,'SELECT ID,SOURCE_TYPE,SOURCE_ID,TOTAL,DESC_IMPORT FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID LIMIT 501'.$suffix,[$f]);
            if(!$invoice||$invoice['ESTAT_FACTURA']!=='ISSUED'||$invoice['TIPUS_FACTURA']!=='F1'||$invoice['TIPUS_SERIE']!=='A'||(int)$invoice['ISSUE_ORDER']<1
                ||!ManualLinkedSettlementReader::invoiceGraphMatches($scope,$packId,$rel,$rows,$invoice['TOTAL'])
                ||$q($db,'SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? OR UUID_FACTURA_RECTIFICATIVA=? LIMIT 1'.$suffix,[$f,$f],1)!==[]
                ||$q($db,'SELECT UUID_CREDIT FROM credit_balance WHERE UUID_FACTURA_ORIGEN=? OR UUID_FACTURA_RECTIFICATIVA=? LIMIT 1'.$suffix,[$f,$f],1)!==[]
                ||$q($db,'SELECT UUID_MOVEMENT FROM '.Links::source($db).' WHERE UUID_FACTURA=? AND (UUID_PAYMENT IS NULL OR UUID_PAYMENT NOT IN (SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG=?)) LIMIT 1'.$suffix,[$f,$idpag],1)!==[])
                throw SifException::conflict('Prior fiscal invoice no longer available for historical assignment');
            $frozen=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$f);
            $invoices[$f]=['net_cents'=>Money::cents($invoice['TOTAL']),'issue_order'=>(int)$invoice['ISSUE_ORDER'],
                'recipient'=>\Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository::billingIdentity($frozen['payload']['billing'])];
            foreach($rows as $line)if(in_array($line['SOURCE_TYPE'],['INSCRIPCIO','ENROLLMENT'],true)){
                $n=$invoice['TOTAL'];
                if($scope['kind']!=='CURS'){
                    $link=$q($db,'SELECT LINKED_AMOUNT FROM operation_line_invoice_link WHERE FACTURA_LINE_ID=? LIMIT 2'.$suffix,[$line['ID']],1);
                    if(count($link)!==1)throw SifException::conflict('Historical shared net line unavailable');
                    $n=$link[0]['LINKED_AMOUNT'];
                }
                $lines[(int)$line['ID']]=['uuid_factura'=>$f,'id_insc'=>(int)$line['SOURCE_ID'],'net_cents'=>Money::cents($n)];
            }
            foreach($q($db,'SELECT UUID_PAYMENT,UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_FACTURA=? ORDER BY UUID_PAYMENT LIMIT 501'.$suffix,[$f]) as $a){
                if(!isset($payments[$a['UUID_PAYMENT']]))throw SifException::conflict('Foreign invoice receipt');
                $allocations[$a['UUID_PAYMENT']][]=$a;
            }
        }
        // No hidden allocation to another fiscal family.
        foreach($payments as $p=>$payment){
            $actual=$q($db,'SELECT UUID_PAYMENT,UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA LIMIT 501'.$suffix,[$p]);
            $expected=$allocations[$p]??[];usort($expected,static fn($a,$b)=>strcmp($a['UUID_FACTURA'],$b['UUID_FACTURA']));
            if($actual!==$expected)throw SifException::conflict('Original payment has foreign fiscal assignment');
        }
        $family=self::reconcile($payments,$lots,$allocations,$paid,$lines,$invoices);
        if(Money::cents($family['fiscal_total'])>Money::cents($scope['net']))throw SifException::conflict('Historical fiscal coverage exceeds purchase');
        foreach($webRows as $row){
            $ref=trim((string)$row['FACTURA_RELACIONADA']);
            if(!in_array($ref,['','0'],true)){
                $match=$q($db,"SELECT DISTINCT UUID_FACTURA FROM fact_rels WHERE SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT') AND SOURCE_ID=? AND FACTURA_RELACIONADA=? LIMIT 2".$suffix,[(string)$row['ID'],$ref],2);
                if(count($match)!==1||!isset($invoices[$match[0]['UUID_FACTURA']]))throw SifException::conflict('Unresolved legacy invoice reference');
            }
        }
        $intents=$q($db,"SELECT * FROM redsys_payment_intent WHERE IDPAG=? OR (SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID IN ($marks)) ORDER BY UUID_INTENT LIMIT 501".$suffix,[$idpag,...$ids]);
        foreach($intents as $i){
            $jobs=$q($db,'SELECT UUID_INTENT,STATUS,UUID_FACTURA,UUID_PAYMENT,NOTIFICATION_ID FROM redsys_callback_queue WHERE UUID_INTENT=? LIMIT 2'.$suffix,[$i['UUID_INTENT']],2);
            self::validateTerminalIntent($i,$jobs,$payments,$invoices);
            $n=$q($db,'SELECT * FROM redsys_notifications WHERE ID=?'.$suffix,[$jobs[0]['NOTIFICATION_ID']],1);
            $signed=$q($db,'SELECT DS_ORDER,PAYLOAD_HASH,IMPORT,RESPONSE_CODE,STATUS FROM redsys_signed_callback_evidence WHERE DS_ORDER=? LIMIT 2'.$suffix,[$i['DS_ORDER']],1);
            if(count($n)!==1||count($signed)!==1)throw SifException::conflict('Original signed TPV evidence missing');
            (new \Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository())->assertWorkerMaySettle($db,$i['DS_ORDER']);
            ManualWorkspaceTpvRecovery::evidence($scope,$i,$n[0],$signed[0],$i['DS_ORDER']);
            if(!isset($family['allocated'][$jobs[0]['UUID_PAYMENT']][$jobs[0]['UUID_FACTURA']]))
                throw SifException::conflict('Processed TPV lacks its original fiscal allocation');
        }
        // Oldest unlinked receipt first; a later selection cannot consume a
        // pending fiscal/commercial slice belonging to an earlier receipt.
        foreach($payments as $p=>$unused){
            if($p===$uuid)break;
            if(!empty($family['unlinked'][$p]))throw SifException::conflict('Reconcile earlier original receipt first');
        }
        $targetLots=array_values(array_filter($lots,static fn($l)=>$l['UUID_PAYMENT']===$uuid));
        return ['observation'=>$obs,'scope'=>$scope,'payment'=>$payments[$uuid],'payments'=>$payments,'lots'=>$targetLots,
            'all_lots'=>$lots,'family'=>$family,'allocations'=>$allocations,'lines'=>$lines,'invoices'=>$invoices,
            'web_rows'=>$webRows,'intents'=>$intents];
    }
}
