<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository;
use Prisma\Sif\Repository\LegacyGroupSnapshotRepository;
use Prisma\Sif\Repository\LegacyPackSnapshotRepository;
use Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository;
use Prisma\Sif\Repository\SharedReceiptFundCoverageRepository;

/**
 * FAC027 read-only proof of a simple original GRUP with incomplete fiscal
 * coverage, or PACK with an intact original commercial snapshot. Uses the
 * accepted UC091 quote / legacy PACK frozen terms and the same ledger,
 * fund custody and routing as PAY; it cannot
 * stage a commercial operation, choose a fiscal recipient, invoice or charge.
 * Caller holds the whole group's OTP/CURS/FLOW and WEB row locks.
 */
final class FinalGroupPayableDebtEvidence
{
    /** Choose the canonical proof, not an exception fallback. */
    public static function incompleteCoverage(PDO $db,string $operation): bool
    {
        $rows=self::rows($db,'SELECT NET_AMOUNT FROM commercial_operation WHERE UUID_OPERATION=? LIMIT 2 FOR UPDATE',[$operation]);
        if(count($rows)!==1) throw SifException::conflict('FINAL group commercial source differs');
        $links=self::rows($db,'SELECT l.LINKED_AMOUNT FROM commercial_operation_line c
            JOIN operation_line_invoice_link l ON c.UUID_LINE=l.UUID_LINE
            WHERE c.UUID_OPERATION=? ORDER BY c.UUID_LINE,l.FACTURA_LINE_ID FOR UPDATE',[$operation]);
        $covered=0;
        foreach($links as $line) $covered+=TransitionalCourseTerms::cents($line['LINKED_AMOUNT']);
        $total=TransitionalCourseTerms::cents($rows[0]['NET_AMOUNT']);
        if($total<=0||$covered>$total) throw SifException::conflict('FINAL group coverage differs');
        return $covered<$total;
    }

    private static function rows(PDO $db,string $sql,array $args): array
    {
        $q=$db->prepare($sql);
        if(!$q||!$q->execute($args)) throw SifException::unavailable('FINAL group evidence unavailable');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function money(int $value): string
    { return sprintf('%d.%02d',intdiv($value,100),$value%100); }

    /** Exact per-member WEB projection; never use the group total as the selected debt. */
    public static function memberAmounts(array $members,int $id,string $source='GRUP',?string $entity=null): array
    {
        if(!in_array($source,['GRUP','PACK'],true)) throw SifException::conflict('FINAL shared source differs');
        $type=$source==='PACK'?'P':'G';
        $parts=[];$total=0;$paid=0;
        foreach($members as $m){
            $member=(int)$m['ID'];$price=TransitionalCourseTerms::cents((string)$m['A_PAGAR']);
            $received=TransitionalCourseTerms::cents((string)$m['PAGAMENT']);
            if($member<1||isset($parts[$member])||$m['TIPUS_INSC']!==$type||!self::sameEntity($m['ENTITAT'],$entity)
                ||!in_array($m['state'],['0','1','M'],true)||$price<=0||$received<0||$received>$price)
                throw SifException::conflict('FINAL group membership differs');
            $parts[$member]=['total'=>$price,'paid'=>$received];$total+=$price;$paid+=$received;
        }
        ksort($parts,SORT_NUMERIC);$ids=array_keys($parts);
        if(count($parts)<($source==='PACK'?2:1)||count($parts)>2000||!isset($parts[$id])||$parts[$id]['total']===$parts[$id]['paid'])
            throw SifException::conflict('FINAL group member has no outstanding obligation');
        return ['parts'=>$parts,'ids'=>$ids,'total'=>$total,'paid'=>$paid,
            'pending'=>$parts[$id]['total']-$parts[$id]['paid']];
    }

    /** NULL and a non-empty original CIF are distinct scopes. Do not mix
     * an entity with a student-funded member or accept a blank CIF. */
    public static function sameEntity(mixed $member,?string $entity): bool
    {
        if($entity===null) return $member===null;
        $expected=strtoupper(trim($entity));
        return $expected!==''&&is_string($member)&&strtoupper(trim($member))===$expected;
    }

    /**
     * @param list<array<string,mixed>> $members exact WEB membership under the original IDPAG
     */
    public function inspect(PDO $db,PDO $web,int $id,int $order,array $members,?string $operation,string $source='GRUP',?string $entity=null): array
    {
        if($db===$web||!$db->inTransaction()||!$web->inTransaction()
            ||getenv('SIF_ENV')!=='development'||!(new SharedReceiptRuntimePolicy())->enabled()
            ||getenv('PRISMA_UC130_ENABLED')==='1'||AcademicIdentityCheckoutFence::enabled()
            ||(int)$db->query('SELECT DATABASE()=\'sif_dev\'')->fetchColumn()!==1
            ||(int)$web->query('SELECT DATABASE()=\'web_dev\'')->fetchColumn()!==1)
            throw SifException::conflict('FINAL original shared receipt scope unavailable');
        $locked=self::rows($db,'SELECT IS_USED_LOCK(?) = CONNECTION_ID() AS OWNED',[GroupedPaymentInvitationPolicy::lockName($source,$order)]);
        if(count($locked)!==1||(int)$locked[0]['OWNED']!==1)
            throw SifException::conflict('FINAL group invitation lock unavailable');
        ['parts'=>$parts,'ids'=>$ids,'total'=>$total,'paid'=>$paid,'pending'=>$pending]=self::memberAmounts($members,$id,$source,$entity);
        $sourceId='IDPAG:'.$order;
        $packId=null;$packPrices=[];
        if($source==='PACK'){
            // Use the canonical frozen PACK commercial reader, not current
            // pack catalogue tariffs or totals divided among its courses.
            $snapshot=(new LegacyPackSnapshotRepository())->loadCommercialByIdpag($web,$order);
            $packId=(int)($snapshot['pack']['ID_PACK']??0);
            if($packId<1) throw SifException::conflict('FINAL original PACK identity unavailable');
            $sourceId.='|PACK:'.$packId;
            $ordinals=[];
            foreach($snapshot['items'] as $item){
                $row=$item['inscription'];$member=(int)$row['ID'];
                if(!isset($parts[$member])||isset($packPrices[$member])
                    ||TransitionalCourseTerms::cents((string)$row['TOTAL'])!==$parts[$member]['total'])
                    throw SifException::conflict('FINAL PACK original course price differs');
                $ordinal=(int)$item['ordinal'];
                $gross=TransitionalCourseTerms::cents((string)$row['IMPORT_BASE']);
                $discount=TransitionalCourseTerms::cents((string)$row['DESC_IMPORT']);
                if($ordinal<1||isset($ordinals[$ordinal])||$gross-$discount!==$parts[$member]['total'])
                    throw SifException::conflict('FINAL PACK frozen ordinal or discount differs');
                $ordinals[$ordinal]=true;
                $packPrices[$member]=[$ordinal,(string)$row['IMPORT_BASE'],(string)$row['DESC_IMPORT'],(string)$row['TOTAL']];
            }
            ksort($packPrices,SORT_NUMERIC);ksort($ordinals,SORT_NUMERIC);
            if(array_keys($packPrices)!==$ids||array_keys($ordinals)!==range(1,count($ids))) throw SifException::conflict('FINAL PACK commercial membership differs');
            $quoteHash=hash('sha256',json_encode([$packId,$order,$packPrices],JSON_THROW_ON_ERROR));
        }else{
            // UC091 is the price authority before the first invoice. Use the same
            // commercial-only checkout preflight, not a reconstruction from WEB
            // amounts or today's tariffs. Hypothetical full outstanding amount
            // is not a request to pay, and never enters a persisted fiscal event.
            $snapshot=(new LegacyGroupSnapshotRepository())->loadByIdpag($web,$order,self::money($total-$paid));
            $quote=Uc091GroupCommercialPreflight::previewAndBuild($web,$snapshot,$order,self::money($total-$paid),
                static fn(array $verified):array=>(new LegacyGroupInvoicePayloadBuilder())->build($verified));
            $quoteHash=$quote['snapshot']['uc091_accepted_quote_sha256']??null;
            if(!is_string($quoteHash)||!preg_match('/^[a-f0-9]{64}$/D',$quoteHash)
                ||TransitionalCourseTerms::cents((string)($quote['invoice_payload']['totals']['total']??''))!==$total)
                throw SifException::conflict('FINAL accepted group quote differs');
        }
        // PACK source IDs have a second key; never choose a family by just
        // the first matching PACK id. Reject competing families for IDPAG.
        $family=$source==='PACK'
            ?self::rows($db,"SELECT UUID_OPERATION,SOURCE_TYPE,PRODUCT_TYPE,SOURCE_ID FROM commercial_operation
                WHERE SOURCE_ID=? OR SOURCE_ID LIKE ? ORDER BY UUID_OPERATION FOR UPDATE",['IDPAG:'.$order,'IDPAG:'.$order.'|%'])
            :self::rows($db,'SELECT UUID_OPERATION,SOURCE_TYPE,PRODUCT_TYPE,SOURCE_ID FROM commercial_operation
                WHERE SOURCE_ID=? ORDER BY UUID_OPERATION FOR UPDATE',[$sourceId]);
        if($source==='PACK'&&count($family)===1) $operation=$family[0]['UUID_OPERATION'];
        if(($operation===null&&$family!==[])||($operation!==null&&(count($family)!==1
            ||$family[0]['UUID_OPERATION']!==$operation||$family[0]['SOURCE_ID']!==$sourceId
            ||$family[0]['SOURCE_TYPE']!==($source==='PACK'?'PACK_PAYMENT':'GRUP_INVOICE')
            ||$family[0]['PRODUCT_TYPE']!==$source)))
            throw SifException::conflict('FINAL group commercial source is ambiguous');
        $relations=array_map(static fn(int $member):array=>['source_type'=>'INSCRIPCIO','source_id'=>$member,'relation_type'=>'ORIGIN'],$ids);
        if((new InvoiceBeforePaymentCoverageRepository())->findClaims($db,$relations,true)!==[])
            throw SifException::conflict('FINAL group prior invoice commitment needs full fiscal reconciliation');
        $graph=null;$invoices=[];$requests=[];$paidByInvoice=[];$knownLines=[];$historical=array_fill_keys($ids,0);
        if($operation!==null){
            $graph=(new SharedInstallmentCommercialCoverageRepository())->lockForNewInvoice($db,$operation,$order);
            $fiscal=$graph['fiscal'];
            if($fiscal['source_type']!==$source||$fiscal['uuid_operation']!==$operation
                ||TransitionalCourseTerms::cents($fiscal['contract_total'])!==$total
                ||TransitionalCourseTerms::cents($fiscal['paid_before'])!==$paid)
                throw SifException::conflict('FINAL group commercial ledger differs');
            foreach($graph['lines'] as $line){
                $member=(int)$line['id_insc'];
                if(!isset($parts[$member])||isset($knownLines[$member])
                    ||TransitionalCourseTerms::cents($line['net_amount'])!==$parts[$member]['total'])
                    throw SifException::conflict('FINAL group commercial membership differs');
                if($source==='PACK'&&($packPrices[$member][0]!==$line['ordinal']
                    ||TransitionalCourseTerms::cents($packPrices[$member][1])!==TransitionalCourseTerms::cents($line['gross_amount'])
                    ||TransitionalCourseTerms::cents($packPrices[$member][2])!==TransitionalCourseTerms::cents($line['discount_amount'])))
                    throw SifException::conflict('FINAL PACK frozen commercial line differs');
                $knownLines[$member]=true;
            }
            ksort($knownLines,SORT_NUMERIC);
            if(array_keys($knownLines)!==$ids) throw SifException::conflict('FINAL group scope differs from commercial obligation');
            foreach($fiscal['issued_coverage'] as $invoice){
                $uuid=$invoice['uuid_factura'];$invoices[$uuid]=true;
                $requests[]=['uuid_factura'=>$uuid,'amount'=>'0.00'];$paidByInvoice[$uuid]=$invoice['allocated_before'];
            }
            if($requests!==[]){
                $coverage=(new SharedReceiptFundCoverageRepository())->lockForSettlement($db,$operation,$requests,$paidByInvoice);
                foreach($coverage['rows'] as $row){
                    $member=(int)$row['id_insc'];
                    if(!isset($historical[$member])||!isset($invoices[$row['uuid_factura']]))
                        throw SifException::conflict('FINAL group receipt fund has foreign fiscal scope');
                    $historical[$member]+=TransitionalCourseTerms::cents($row['paid_before']);
                }
            }
        }elseif($paid!==0) throw SifException::conflict('FINAL group has paid money without frozen SIF obligation');
        foreach($parts as $member=>$part) if($part['paid']!==$historical[$member])
            throw SifException::conflict('FINAL group WEB/SIF member balance differs');

        $marks=implode(',',array_fill(0,count($ids),'?'));
        // Any economic family outside the verified original scope vetoes this
        // narrow read. Never interpret a moved/refunded amount as fresh debt.
        $relationsFound=$source==='PACK'
            ?self::rows($db,"SELECT UUID_FACTURA FROM fact_rels WHERE RELATION_TYPE='ORIGIN'
                AND ((SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID IN ($marks)) OR IDPAG=?)
                ORDER BY ID FOR UPDATE",array_merge($ids,[$order]))
            :self::rows($db,"SELECT UUID_FACTURA FROM fact_rels WHERE RELATION_TYPE='ORIGIN'
                AND ((SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID IN ($marks)) OR (SOURCE_TYPE='GRUP' AND SOURCE_ID=?))
                ORDER BY ID FOR UPDATE",array_merge($ids,[(string)$order]));
        foreach($relationsFound as $row) if(!isset($invoices[$row['UUID_FACTURA']]))
            throw SifException::conflict('FINAL group has unrelated original fiscal coverage');
        if($source==='PACK'){
            foreach(self::rows($db,"SELECT UUID_FACTURA FROM factura_linia WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID IN ($marks) ORDER BY ID FOR UPDATE",$ids) as $row)
                if(!isset($invoices[$row['UUID_FACTURA']])) throw SifException::conflict('FINAL PACK has foreign original fiscal lines');
        }
        $receipts=self::rows($db,'SELECT UUID_PAYMENT,IMPORT,ESTAT,TIPUS_MOVIMENT FROM payment_transaction
            WHERE IDPAG=? ORDER BY ID FOR UPDATE',[$order]);
        $receiptMap=[];$sumPaid=0;$allocations=[];
        foreach($receipts as $receipt){
            $uuid=$receipt['UUID_PAYMENT'];
            if($receipt['ESTAT']!=='CONFIRMED'||$receipt['TIPUS_MOVIMENT']!=='CHARGE'||isset($receiptMap[$uuid]))
                throw SifException::conflict('FINAL group receipt requires lifecycle review');
            (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($db,$uuid);
            $receiptMap[$uuid]=true;$sumPaid+=TransitionalCourseTerms::cents($receipt['IMPORT']);
            $allocation=self::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY ID FOR UPDATE',[$uuid]);
            foreach($allocation as $row) if(!isset($invoices[$row['UUID_FACTURA']]))
                throw SifException::conflict('FINAL group receipt contains foreign fiscal allocations');
            $allocations[$uuid]=$allocation;
        }
        if($sumPaid!==$paid) throw SifException::conflict('FINAL group receipts differ from locked commercial balance');
        // Conversely, never accept allocations from a different payment group.
        foreach(array_keys($invoices) as $uuid){
            foreach(self::rows($db,'SELECT UUID_PAYMENT FROM payment_allocation WHERE UUID_FACTURA=? ORDER BY ID FOR UPDATE',[$uuid]) as $row)
                if(!isset($receiptMap[$row['UUID_PAYMENT']])) throw SifException::conflict('FINAL group fiscal receipt has another IDPAG');
        }
        $funds=self::rows($db,"SELECT UUID_MOVEMENT,UUID_PAYMENT,UUID_FACTURA,ID_FACTURA_LINIA,ID_INSC_ORIGEN,ID_INSC_DESTI,
            IMPORT,MOVEMENT_TYPE FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN IN ($marks) OR ID_INSC_DESTI IN ($marks)
            ORDER BY ID FOR UPDATE",array_merge($ids,$ids));
        foreach($funds as $fund) if($fund['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION'||(int)$fund['ID_INSC_ORIGEN']!==0
            ||!isset($parts[(int)$fund['ID_INSC_DESTI']],$invoices[$fund['UUID_FACTURA']],$receiptMap[$fund['UUID_PAYMENT']]))
            throw SifException::conflict('FINAL group has transformed or foreign funds');
        $creditSql="SELECT 1 AS FOUND FROM credit_balance WHERE (SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID IN ($marks))";
        $creditArgs=$ids;
        if($invoices!==[]){
            $invoiceIds=array_keys($invoices);$im=implode(',',array_fill(0,count($invoiceIds),'?'));
            $creditSql.=" OR UUID_FACTURA_ORIGEN IN ($im) OR UUID_FACTURA_RECTIFICATIVA IN ($im)";
            $creditArgs=array_merge($creditArgs,$invoiceIds,$invoiceIds);
        }
        if(self::rows($db,$creditSql.' LIMIT 1 FOR UPDATE',$creditArgs)!==[]
            ||self::rows($db,'SELECT UUID_AUTH FROM withdrawn_course_debt_authorization WHERE IDPAG=? LIMIT 1 FOR UPDATE',[$order])!==[]
            ||self::rows($db,'SELECT ID FROM payment_link_source_block WHERE IDPAG=? LIMIT 1 FOR UPDATE',[$order])!==[])
            throw SifException::conflict('FINAL group has prior credit, withdrawal or link revocation');
        if($operation!==null&&self::rows($db,"SELECT UUID_PAYMENT_LINK FROM payment_link WHERE UUID_OPERATION=? AND STATUS='ACTIVE' LIMIT 1 FOR UPDATE",[$operation])!==[])
            throw SifException::conflict('FINAL group has another active payment link');
        $intents=self::rows($db,"SELECT UUID_INTENT,DS_ORDER,SOURCE_TYPE,SOURCE_ID,STATUS FROM redsys_payment_intent
            WHERE IDPAG=? OR (SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID IN ($marks))
            ORDER BY UUID_INTENT FOR UPDATE",array_merge([$order],$ids));
        foreach($intents as $intent) if($operation===null||$intent['SOURCE_TYPE']!==$source||($source==='PACK'&&(string)$intent['SOURCE_ID']!==(string)$packId)||!in_array($intent['STATUS'],['PROCESSED','CANCELLED'],true))
            throw SifException::conflict('FINAL group has another or unresolved bank intent');
        // Check the canonical route, without opening Redsys or storing its
        // hypothetical invoice idempotency key.
        $route=(new ConfirmedReceiptInvoiceRoutingPolicy())->plan(self::money($total),self::money($paid),self::money($total-$paid),
            $graph['fiscal']['issued_coverage']??[],$order,($source==='PACK'?'PACK':'GROUP').'_INTENT_PREFLIGHT:'.$order,'ON_RECEIPT');
        if($source==='GRUP'&&($route['new_invoice_amount']??null)===null) throw SifException::conflict('FINAL group requires fully issued fiscal proof instead');
        unset($route['invoice_idempotency_key']);
        return ['uuid_factura'=>null,'amount'=>self::money($pending),'pending_cents'=>$pending,'idpag'=>$order,
            'fingerprint'=>hash('sha256',json_encode([$id,$order,$parts,$quoteHash,$graph,$relationsFound,$receipts,$allocations,$funds,$intents,$route],JSON_THROW_ON_ERROR))];
    }
}
