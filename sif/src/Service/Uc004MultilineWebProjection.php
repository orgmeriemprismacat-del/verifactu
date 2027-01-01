<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\Uc004MultilineEconomicJournal as Journal;

/** Cross-database projection with exact old/new images and durable ACK.
 * Only member net prices and actual member receipts belong to WEB. */
final class Uc004MultilineWebProjection
{
    private static function desired(array $account):array
    {
        $out=[];
        foreach($account['targets'] as $key=>$t){
            if($t['kind']!=='MEMBER')continue;
            $out[$t['id_insc']]=['idpag'=>$t['idpag'],'due'=>$account['state']['balances'][$key]['total'],'paid'=>$account['state']['paid'][$key]];
        }
        ksort($out,SORT_NUMERIC);return $out;
    }

    private static function initial(array $account):array
    {
        $out=[];
        foreach($account['targets'] as $t)if($t['kind']==='MEMBER')
            $out[$t['id_insc']]=['idpag'=>$t['idpag'],'due'=>$t['gross'],'paid'=>0];
        ksort($out,SORT_NUMERIC);return $out;
    }

    private static function ack(PDO $sif,array $account):?array
    {
        $row=InvoicePaymentLinkService::one($sif,'SELECT SNAPSHOT_HASH,MEMBER_JSON FROM uc004_multiline_web_ack WHERE UUID_FACTURA=? FOR UPDATE',[$account['uuid']]);
        if($row===null)return null;
        if(!hash_equals($account['hash'],$row['SNAPSHOT_HASH']))throw SifException::conflict('UC004 WEB acknowledgement origin changed');
        $ack=json_decode($row['MEMBER_JSON'],true,32,JSON_THROW_ON_ERROR);
        return self::normalizeAck($ack,self::desired($account));
    }

    /** MySQL JSON object key order is not a storage contract. Validate the
     * exact topology and types, then return the canonical numeric images. */
    public static function normalizeAck(mixed $ack,array $desired):array
    {
        if(!is_array($ack))throw SifException::conflict('UC004 WEB acknowledgement topology changed');
        ksort($ack,SORT_NUMERIC);
        if(array_keys($ack)!==array_keys($desired))throw SifException::conflict('UC004 WEB acknowledgement topology changed');
        $out=[];
        foreach($ack as $id=>$row){
            if(!is_array($row)||count($row)!==3||!is_int($row['idpag']??null)||$row['idpag']!==$desired[$id]['idpag']
                ||!is_int($row['due']??null)||$row['due']<0||!is_int($row['paid']??null)||$row['paid']<0)
                throw SifException::conflict('UC004 invalid WEB acknowledgement image');
            $out[$id]=['idpag'=>$row['idpag'],'due'=>$row['due'],'paid'=>$row['paid']];
        }
        return $out;
    }

    /** Used by the common specialist projector, under its full family lease. */
    public static function ackImages(PDO $sif,array $account):array
    {
        if(!$sif->inTransaction())throw SifException::conflict('UC004 partition requires locked account');
        $before=self::ack($sif,$account)??self::initial($account);$out=[];
        foreach(self::desired($account) as $id=>$target)$out[$id]=['before'=>$before[$id],'desired'=>$target];
        return $out;
    }

    public static function ackPartitioned(PDO $sif,array $account):void
    {
        if(!$sif->inTransaction())throw SifException::conflict('UC004 partition ACK requires transaction');
        $sif->prepare('INSERT INTO uc004_multiline_web_ack (UUID_FACTURA,SNAPSHOT_HASH,MEMBER_JSON) VALUES (?,?,?) ON DUPLICATE KEY UPDATE MEMBER_JSON=VALUES(MEMBER_JSON)')
            ->execute([$account['uuid'],$account['hash'],json_encode(self::desired($account),JSON_THROW_ON_ERROR)]);
    }

    public static function row(PDO $web,int $id,bool $lock,?string $kind=null,bool $closed=false):array
    {
        $row=InvoicePaymentLinkService::one($web,'SELECT ID,IDPAG,TIPUS_INSC,TIPUS_DESC,VALID_DESC,USOC_PAYMENT_MODEL,DATA_BAIXA,A_PAGAR,PAGAMENT,`INSC CURS`,`DATA PAG` FROM inscripcions WHERE ID=?'.($lock?' FOR UPDATE':''),[$id]);
        if(!$row||(int)$row['ID']!==$id||(int)$row['IDPAG']<=0
            ||!in_array($row['TIPUS_INSC'],$kind===null?[null,'','I']:($kind==='DISCOVERY'?[null,'','I','P','G']:($kind==='USOC'?[null,'','I']:[$kind==='PACK'?'P':'G'])),true)||(!in_array($row['INSC CURS'],['0','1','M'],true)&&!(($closed||$kind==='DISCOVERY')&&$row['INSC CURS']==='X'))
            ||(!in_array($row['DATA_BAIXA'],[null,'','0000-00-00','0000-00-00 00:00:00'],true)
                &&!(($closed||$kind==='DISCOVERY')&&$row['INSC CURS']==='X'))
            ||((int)$row['TIPUS_DESC']===4&&(!in_array($row['USOC_PAYMENT_MODEL'],in_array($kind,['DISCOVERY','USOC'],true)?[UsocCheckoutModelPolicy::AFFILIATE_DISCOUNT,UsocCheckoutModelPolicy::ENTITY_FINANCING]:[UsocCheckoutModelPolicy::AFFILIATE_DISCOUNT],true)||(string)$row['VALID_DESC']!=='1'))
            ||((int)$row['TIPUS_DESC']!==4&&trim((string)$row['USOC_PAYMENT_MODEL'])!==''))
            throw SifException::conflict('UC004 specialized WEB lifecycle needs its own owner');
        return $row;
    }

    private static function image(array $row):array
    {
        return ['idpag'=>(int)$row['IDPAG'],'due'=>Uc004MultilineEconomicPlan::cents((string)$row['A_PAGAR']),'paid'=>Uc004MultilineEconomicPlan::cents((string)$row['PAGAMENT'])];
    }

    /** Initial WEB baseline must be the exact unpaid signed gross, before F1. */
    public static function initialScope(PDO $web,array $account):array
    {
        $scope=[];
        foreach(self::initial($account) as $id=>$image){
            $row=self::row($web,$id,false,'DISCOVERY');
            $kind=match($row['TIPUS_INSC']){'P'=>'PACK','G'=>'GRUP',default=>null};
            if($row['USOC_PAYMENT_MODEL']===UsocCheckoutModelPolicy::ENTITY_FINANCING){
                if($kind!==null)throw SifException::conflict('UC004 mixed specialist quota');
                $kind='USOC';
            }
            self::row($web,$id,false,$kind);
            if($image['idpag']===null||self::image($row)!==$image)
                throw SifException::conflict('UC004 initial WEB baseline changed');
            $scope[$id]=['kind'=>$kind,'image'=>$image];
        }
        return $scope;
    }

    /** Must be called under the original edition/WEB lease and SIF FLOW locks. */
    public static function assertCurrent(PDO $sif,PDO $web,array $account,?string $currentOrder=null):void
    {
        TransitionalBusinessRuntime::assertDatabase($web,'web');
        $desired=self::desired($account);
        if(self::ack($sif,$account)!==$desired)throw SifException::conflict('UC004 WEB projection needs recovery');
        foreach($desired as $id=>$target){
            $row=self::row($web,$id,false,'DISCOVERY');
            if($row['USOC_PAYMENT_MODEL']===UsocCheckoutModelPolicy::ENTITY_FINANCING){
                self::row($web,$id,false,'USOC');Uc004MultilineUsocQuota::verify($sif,$web,$account,$id,false);
            }else{
                self::row($web,$id,false);Uc004MultilineUsocQuota::assertOrdinary($sif,$account,$id);
            }
            if(self::image($row)!==$target)throw SifException::conflict('UC004 WEB member balance changed');
            self::assertNativeFunds($sif,$account,$id);
            self::assertReceiptHistory($sif,$account,$id,$target['idpag'],$currentOrder,$row['USOC_PAYMENT_MODEL']!==UsocCheckoutModelPolicy::ENTITY_FINANCING);
        }
    }

    /** An independent debtor bank receipt may clear the free-line remainder
     * only once every member is completely settled by its specialist. */
    public static function assertEntityRemainder(PDO $db,PDO $web,array $account):void
    {
        TransitionalBusinessRuntime::assertDatabase($web,'web');
        $families=Uc004MultilineCommercialBinding::memberFamilies($db,$account);
        if($families===[])throw SifException::conflict('UC004 specialist family missing');
        self::assertSharedAcknowledged($db,$account);
        foreach(self::desired($account) as $id=>$target){
            $key='M:'.$id;
            $funded=Uc004MultilineUsocQuota::siblingBinding($db,$account,$id)!==null;
            $kind=$families[$id]['kind']??($funded?'USOC':null);
            if($funded)Uc004MultilineUsocQuota::verify($db,$web,$account,$id,false);
            $partition=Uc004MultilineCommercialBinding::partitionFamily($db,$account,$id);
            if($partition!==null){
                $proof=(new SharedReceiptLegacyProjectionService())->partitionedFamily($db,$partition);
                $aggregate=$proof['targets'][$id]??null;
                if(!$aggregate||$aggregate['cap']!==$aggregate['paid'])throw SifException::conflict('UC004 member partition remains unsettled');
                $target=['idpag'=>$target['idpag'],'due'=>$aggregate['cap'],'paid'=>$aggregate['paid']];
                foreach($proof['accounts'] as $root)self::assertSharedAcknowledged($db,$root);
            }
            if($account['state']['pending'][$key]!==0||$account['state']['paid'][$key]!==$account['state']['balances'][$key]['total']
                ||self::image(self::row($web,$id,false,$kind,$target['due']===0&&$target['paid']===0))!==$target)
                throw SifException::conflict('UC004 mixed receipt requires separate specialist member collection');
            self::assertNativeFunds($db,$account,$id);
        }
    }

    /** Signed course callback uses the exact ACK and immutable intent amounts;
     * the worker already validates the signed notification and WEB scope. */
    public static function assertAcknowledged(PDO $sif,array $account,int $id,int $idpag,int $net,int $paid,string $order,?array $usoc=null):void
    {
        if(self::ack($sif,$account)!==self::desired($account))
            throw SifException::conflict('UC004 WEB projection needs recovery');
        Uc004MultilineMemberAccount::assertMember($sif,$account,$id,$idpag,$net,$paid);
        $owners=Uc004MultilineCommercialBinding::memberFamilies($sif,$account);
        if(isset($owners[$id]))throw SifException::conflict('UC004 specialist member needs its own receipt owner');
        foreach(self::desired($account) as $member=>$target){
            if($member===$id){
                if($usoc!==null)Uc004MultilineUsocQuota::assertCardBinding($sif,$account,$id,$usoc);
                else Uc004MultilineUsocQuota::assertOrdinary($sif,$account,$id);
                self::assertReceiptHistory($sif,$account,$id,$target['idpag'],$order,$usoc===null);
            }else Uc004MultilineUsocQuota::siblingBinding($sif,$account,$member);
            self::assertNativeFunds($sif,$account,$member);
        }
    }

    /** The specialist student terminal rechecks only its exact physical
     * WEB quota. Sibling commercial prices belong to their own projectors. */
    public static function assertCurrentStudent(PDO $sif,PDO $web,array $account,int $id,int $idpag,int $paid,string $order,array $snapshot):void
    {
        TransitionalBusinessRuntime::assertDatabase($web,'web');
        self::assertAcknowledged($sif,$account,$id,$idpag,1000,$paid,$order,$snapshot);
        Uc004MultilineUsocQuota::verify($sif,$web,$account,$id,false);
        if(self::image(self::row($web,$id,false,'USOC'))!==['idpag'=>$idpag,'due'=>1000,'paid'=>$paid])
            throw SifException::conflict('UC004 student WEB quota changed');
    }

    /** Shared commercial terminal must also start from the last durable
     * member projection; a local fiscal allocation does not imply WEB ACK. */
    public static function assertSharedAcknowledged(PDO $db,array $account):void
    {
        if(self::ack($db,$account)!==self::desired($account))
            throw SifException::conflict('UC004 specialist WEB projection needs recovery');
    }

    private static function assertReceiptHistory(PDO $sif,array $account,int $id,int $idpag,?string $currentOrder,bool $ordinary):void
    {
        $known=array_column(array_filter($account['events'],static fn($e)=>$e['kind']!=='CORRECTION'),null,'uuid');
        $receipts=InvoicePaymentLinkService::rows($sif,"SELECT UUID_PAYMENT,DS_ORDER FROM payment_transaction WHERE IDPAG=? FOR UPDATE",[$idpag]);
        $orders=[];
        foreach($receipts as $r){
            $event=$known[$r['UUID_PAYMENT']]??null;
            if($event===null){
                $alloc=InvoicePaymentLinkService::rows($sif,'SELECT UUID_FACTURA FROM payment_allocation WHERE UUID_PAYMENT=? FOR UPDATE',[$r['UUID_PAYMENT']]);
                if($alloc===[])throw SifException::conflict('UC004 original IDPAG requires receipt reconciliation');
                foreach($alloc as $foreign){
                    $proof=self::closedMemberRoot($sif,$foreign['UUID_FACTURA'],$id);
                    if(!isset($proof['events'][$r['UUID_PAYMENT']]))throw SifException::conflict('UC004 original IDPAG requires receipt reconciliation');
                }
            }elseif(in_array($event['kind'],['CHARGE','COMPENSATION'],true)&&!array_filter(array_keys($event['allocations']),static fn($key)=>str_starts_with($key,'M:')&&($account['targets'][$key]['idpag']??null)===$idpag))
                throw SifException::conflict('UC004 original IDPAG requires receipt reconciliation');
            if(is_string($r['DS_ORDER'])&&$r['DS_ORDER']!=='')$orders[$r['DS_ORDER']]=true;
        }
        $intents=InvoicePaymentLinkService::rows($sif,"SELECT * FROM redsys_payment_intent WHERE IDPAG=? OR (SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID=?) FOR UPDATE",[$idpag,(string)$id]);
        foreach($intents as $i){
            if(isset($orders[$i['DS_ORDER']])||$i['DS_ORDER']===$currentOrder)continue;
            // A terminal, uniquely signed refusal is not an outstanding
            // authorization. Revalidate under FLOW at each read/checkout/
            // settlement; never skip an unresolved, expired or foreign intent.
            if($currentOrder!==null&&($i['STATUS']??null)===RedsysLocalCheckoutRetry::STATE
                &&$i['SOURCE_TYPE']==='USOC_ALUMNE'&&(int)$i['SOURCE_ID']===$id&&(int)$i['IDPAG']===$idpag
                &&(RedsysLocalCheckoutRetry::snapshot($i)['payment']['uc004_student_collection']??null)==='V7'){
                RedsysLocalCheckoutRetry::assertNoLocalReceipt($sif,$i);continue;
            }
            if($ordinary&&Uc004OriginalCourseBankHistory::isProvenUnpaid($sif,$i,$id,$idpag))continue;
            throw SifException::conflict('UC004 existing original card authorization requires reconciliation');
        }
    }

    /** A second invoice identity is not a second balance. A previously
     * attributed member root may coexist only if its signed corrections and
     * verified monetary history close both debt and funds to exactly zero. */
    public static function closedMemberRoot(PDO $db,string $uuid,int $id):?array
    {
        if(Journal::discover($db,$uuid)!==null){
            $a=Journal::snapshot($db,$uuid);$key='M:'.$id;
            if(($a['state']['balances'][$key]['total']??null)!==0||($a['state']['paid'][$key]??null)!==0)return null;
            // Financial journal and confirmed correction must both prove the closure.
            $history=Uc004MultilineMemberAccount::corrections($db,$a)['history'];
            if($history===[])return null;
            return ['line_id'=>$a['course_line_id'],'events'=>array_column($a['events'],null,'uuid')];
        }
        // Older grouped UC004 origins have their own validated fiscal snapshot,
        // correction and member-lot reconciler; never infer from TOTAL alone.
        if(!GroupedUc004Coverage::isShared($db,$uuid,true))return null;
        $members=GroupedUc004Coverage::readAll($db,$uuid,true);
        $m=$members[$id]??null;
        if(!isset($m['ORIGINAL_TOTAL'])||Uc004MultilineEconomicPlan::cents($m['TOTAL'])!==0
            ||(GroupedUc004Coverage::paidByMember($db,$uuid,$members,true)[$id]??null)!==0)return null;
        $events=[];
        foreach(InvoicePaymentLinkService::rows($db,"SELECT p.UUID_PAYMENT,p.TIPUS_MOVIMENT FROM payment_allocation a JOIN payment_transaction p
            ON p.UUID_PAYMENT=a.UUID_PAYMENT WHERE a.UUID_FACTURA=? AND p.ESTAT='CONFIRMED' FOR UPDATE",[$uuid]) as $r)
            $events[$r['UUID_PAYMENT']]=['kind'=>$r['TIPUS_MOVIMENT']];
        return ['line_id'=>(int)$m['ID'],'events'=>$events];
    }

    public static function assertNativeFunds(PDO $sif,array $account,int $id,?array $partitioned=null):void
    {
        $rows=InvoicePaymentLinkService::rows($sif,'SELECT UUID_PAYMENT,UUID_CREDIT,UUID_FACTURA,MOVEMENT_TYPE,ID_FACTURA_LINIA,UUID_OPERATION,UUID_MOVEMENT FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? FOR UPDATE',[$id,$id]);
        if($partitioned===null){
            $family=Uc004MultilineCommercialBinding::partitionFamily($sif,$account,$id);
            if($family!==null)$partitioned=(new SharedReceiptLegacyProjectionService())->partitionedFamily($sif,$family);
        }
        // Keep the original movements locked; read the append-only fiscal
        // attribution only after the complete commercial partition proved
        // its slice conservation. Unlinked raw movements still fail closed.
        if(isset($partitioned['partitions'][$id])){
            $source=\Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository::fiscalSource($sif);
            if($source!=='enrollment_fund_movement')$rows=InvoicePaymentLinkService::rows($sif,
                'SELECT UUID_PAYMENT,UUID_CREDIT,UUID_FACTURA,MOVEMENT_TYPE,ID_FACTURA_LINIA,UUID_OPERATION,UUID_MOVEMENT FROM '.$source.' WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=?',[$id,$id]);
        }

        $known=array_column($account['events'],null,'uuid');$closed=[];
        $kinds=['EXTERNAL_ALLOCATION'=>'CHARGE','COMPENSATION_ALLOCATION'=>'COMPENSATION','CREDIT_CREATE'=>'CREDIT_CREATE','REFUND_EXIT'=>'REFUND'];
        foreach($rows as $r){
            if($r['MOVEMENT_TYPE']==='INTERNAL_TRANSFER'&&HistoricalInvoiceTransferReconciliation::selected()){
                if($partitioned===null){
                    $family=Uc004MultilineCommercialBinding::partitionFamily($sif,$account,$id);
                    if($family!==null)
                        $partitioned=(new SharedReceiptLegacyProjectionService())->partitionedFamily($sif,$family);
                }
                $m=InvoicePaymentLinkService::one($sif,'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? FOR UPDATE',[$r['UUID_MOVEMENT']]);
                $transfer=HistoricalInvoiceTransferReconciliation::inspect($sif,$m??[]);$found=false;
                foreach($transfer['sides'] as $side){
                    if($side['member']!==$id)continue;
                    $root=$side['root'];$part=$partitioned['partitions'][$id][$root]??null;
                    if(!$part||!isset($partitioned['legacy_roots'][$root])||$part['line']!==$side['line'])
                        throw SifException::conflict('UC004 historical transfer has no legacy partition');
                    $found=true;
                }
                if(!$found)throw SifException::conflict('UC004 foreign active transfer');
                continue;
            }
            $root=$r['UUID_FACTURA'];$kind=$kinds[$r['MOVEMENT_TYPE']]??null;
            $eventId=$kind==='CREDIT_CREATE'?$r['UUID_CREDIT']:$r['UUID_PAYMENT'];
            $line=$account['course_line_id'];$events=$known;
            if($root!==$account['uuid']){
                if(!is_string($root)||$kind===null)throw SifException::conflict('UC004 member has unrelated economic history');
                if(!array_key_exists($root,$closed))$closed[$root]=self::closedMemberRoot($sif,$root,$id);
                if($closed[$root]===null){
                    if($partitioned===null){
                        $family=Uc004MultilineCommercialBinding::partitionFamily($sif,$account,$id);
                        if($family!==null)
                            $partitioned=(new SharedReceiptLegacyProjectionService())->partitionedFamily($sif,$family);
                    }
                    $part=$partitioned['partitions'][$id][$root]??null;
                    if(!$part)throw SifException::conflict('UC004 overlapping active fiscal roots need reconciliation');
                    $line=$part['line'];
                    if(isset($partitioned['accounts'][$root]))$events=array_column($partitioned['accounts'][$root]['events'],null,'uuid');
                    else{
                        // Legacy slice was reconciled in the common ledger
                        // policy; accept only exact commercial receipts and approved adjustments.
                        if($kind==='REFUND'){
                            $m=InvoicePaymentLinkService::one($sif,'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? FOR UPDATE',[$r['UUID_MOVEMENT']]);
                            $anchor=Uc004NonNativeCompensationLedger::refundAnchor($sif,$m,$partitioned['operation']);
                            if($anchor['line']!==$line||$anchor['id']!==$id)throw SifException::conflict('UC004 historical refund partition changed');
                            continue;
                        }
                        if(!in_array($kind,['CHARGE','COMPENSATION'],true)||(int)$r['ID_FACTURA_LINIA']!==$line||$r['UUID_OPERATION']!==($partitioned['operation']??null))
                            throw SifException::conflict('UC004 historical partition fund changed');
                        continue;
                    }
                }else{$line=$closed[$root]['line_id'];$events=$closed[$root]['events'];}
            }
            if($kind===null||($events[$eventId]['kind']??null)!==$kind
                ||($r['ID_FACTURA_LINIA']!==null&&(int)$r['ID_FACTURA_LINIA']!==$line))
                throw SifException::conflict('UC004 member has unrelated economic history');
        }
    }

    public function sync(PDO $sif,PDO $web,string $invoice,array $expectedIdpags=[]):array
    {
        if($sif===$web||$sif->inTransaction()||$web->inTransaction()||getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled())
            throw SifException::unavailable('UC004 WEB projection fence unavailable');
        TransitionalBusinessRuntime::assertDatabase($sif,'sif');TransitionalBusinessRuntime::assertDatabase($web,'web');
        $engine=InvoicePaymentLinkService::rows($web,"SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'",[]);
        if(count($engine)!==1||strtoupper((string)$engine[0]['ENGINE'])!=='INNODB')throw SifException::conflict('Transactional WEB enrollment table required');
        $targets=Journal::discover($sif,$invoice);
        if($targets===null)throw SifException::conflict('UC004 origin unavailable');
        $ids=Uc004MultilinePaymentOwner::memberIds($targets);
        // Routing discovery is revalidated by the common full-family lease.
        if(!$sif->beginTransaction())throw SifException::unavailable('UC004 routing snapshot unavailable');
        try{
            $account=(new Journal())->account($sif,$invoice);
            $family=Uc004MultilineCommercialBinding::partitionFamily($sif,$account);
            $split=$family!==null
                ?(new SharedReceiptLegacyProjectionService())->partitionedFamily($sif,$family):null;
            $sif->commit();
        }finally{if($sif->inTransaction())$sif->rollBack();}
        if($split!==null){
            foreach($expectedIdpags as $id=>$idpag)if(!in_array($id,$ids,true)||$idpag!==($account['targets']['M:'.$id]['idpag']??null))
                throw SifException::conflict('UC004 partition IDPAG changed');
            return (new SharedReceiptLegacyProjectionService())->syncPartitioned($sif,$web,$family['operation'],$family['kind'],$family['idpag'],null,$ids)+['uuid_factura'=>$invoice];
        }
        return TransitionalProjectionIngress::runOrdinaryScope($sif,$web,$ids,
            fn(callable $checkpoint):array=>$this->projectScope($sif,$web,$invoice,$ids,$targets,$expectedIdpags,$checkpoint));
    }

    public function syncInitialOwned(PDO $sif,PDO $web,string $invoice,array $ids,callable $checkpoint,Uc004MultilineInitialIssue $owner):array
    {
        $hash=$owner->assertProjection($sif,$web,$ids,$invoice);
        $targets=Journal::discover($sif,$invoice);
        if($targets===null||Uc004MultilinePaymentOwner::memberIds($targets)!==$ids)
            throw SifException::conflict('UC004 initial projection targets changed');
        return $this->projectScope($sif,$web,$invoice,$ids,$targets,[],$checkpoint,$hash);
    }

    private function projectScope(PDO $sif,PDO $web,string $invoice,array $ids,array $targets,array $expectedIdpags,callable $checkpoint,?string $initialHash=null):array
    {
            try{
                if(!$web->beginTransaction())throw SifException::unavailable('WEB transaction unavailable');
                $rows=[];foreach($ids as $id)$rows[$id]=self::row($web,$id,true,'DISCOVERY');
                if(!$sif->beginTransaction())throw SifException::unavailable('SIF projection transaction unavailable');
                foreach($ids as $id)(new EnrollmentPaymentFlowLockRepository())->lockInscription($sif,$id);
                $account=(new Journal())->account($sif,$invoice);
                if($initialHash!==null&&(!hash_equals($initialHash,$account['hash'])||$account['events']!==[]))
                    throw SifException::conflict('UC004 initial projection origin changed');
                if($account['targets']!==$targets)throw SifException::conflict('UC004 member scope changed');
                $families=Uc004MultilineCommercialBinding::memberFamilies($sif,$account);
                $kinds=[];$quotes=[];$closed=[];
                foreach($ids as $id){
                    $kind=$families[$id]['kind']??null;
                    $funded=$rows[$id]['USOC_PAYMENT_MODEL']===UsocCheckoutModelPolicy::ENTITY_FINANCING;
                    $kinds[$id]=$funded&&$kind===null?'USOC':$kind;
                    $key='M:'.$id;
                    $closed[$id]=$rows[$id]['INSC CURS']==='X'&&$kind!==null
                        &&$account['state']['balances'][$key]['total']===0&&$account['state']['paid'][$key]===0;
                    if(self::row($web,$id,true,$kinds[$id],$closed[$id])!==$rows[$id])
                        throw SifException::conflict('UC004 specialist WEB row changed');
                    if($funded)$quotes[$id]=Uc004MultilineUsocQuota::verify($sif,$web,$account,$id,true);
                    else Uc004MultilineUsocQuota::assertOrdinary($sif,$account,$id);
                }
                $desired=self::desired($account);$before=self::ack($sif,$account)??self::initial($account);
                foreach($expectedIdpags as $id=>$idpag)if(($desired[$id]['idpag']??null)!==$idpag)throw SifException::conflict('UC004 projection IDPAG changed');
                $result=[];
                foreach($desired as $id=>$target){
                    self::assertNativeFunds($sif,$account,$id);
                    $row=$rows[$id];$image=self::image($row);
                    if($target['idpag']===null||($image!==$before[$id]&&$image!==$target))throw SifException::conflict('UC004 WEB baseline changed');
                    // A correction may create a refundable excess; do not
                    // silently clamp the actual cash while waiting for return.
                    $paid=$target['due']>0&&$target['paid']>=$target['due'];
                    $date=null;
                    if($paid){
                        $q=$sif->prepare("SELECT MAX(p.DATA_MOVIMENT) FROM enrollment_fund_movement m JOIN payment_transaction p ON p.UUID_PAYMENT=m.UUID_PAYMENT WHERE m.UUID_FACTURA=? AND m.ID_INSC_DESTI=? AND m.MOVEMENT_TYPE IN ('EXTERNAL_ALLOCATION','COMPENSATION_ALLOCATION')");
                        $q->execute([$invoice,$id]);$date=$q->fetchColumn();
                        if(!is_string($date)||$date==='')throw SifException::conflict('UC004 paid member lacks receipt date');
                    }
                    $q=$web->prepare("UPDATE inscripcions SET A_PAGAR=?,PAGAMENT=?, `DATA PAG`=CASE WHEN ?=1 AND `DATA PAG` IS NULL THEN ? ELSE `DATA PAG` END,`INSC CURS`=CASE WHEN ?=1 AND `INSC CURS`='M' THEN '1' ELSE `INSC CURS` END WHERE ID=? AND IDPAG=?");
                    $q->execute([GroupedUc004Coverage::money($target['due']),GroupedUc004Coverage::money($target['paid']),$paid?1:0,$date,$paid?1:0,$id,$target['idpag']]);
                    $actual=self::row($web,$id,true,$kinds[$id],$closed[$id]);
                    if(self::image($actual)!==$target||$actual['INSC CURS']!==($paid&&$row['INSC CURS']==='M'?'1':$row['INSC CURS']))throw SifException::conflict('UC004 WEB projection postcondition failed');
                    Uc002WebPaymentDatePostcondition::assert($row['DATA PAG'],$actual['DATA PAG'],$paid,$date);
                    $result[]=['inscription_id'=>$id,'projected_payment'=>GroupedUc004Coverage::money($target['paid']),'status'=>$paid?'PAID':($target['paid']===0?'UNPAID':'PARTIALLY_PAID')];
                }
                foreach($quotes as $quote)Uc004MultilineUsocQuota::reconcileApproved($sif,$account,$quote);
                $checkpoint();
                if(!$web->commit())throw SifException::unavailable('UC004 WEB commit uncertain');
                $sif->prepare('INSERT INTO uc004_multiline_web_ack (UUID_FACTURA,SNAPSHOT_HASH,MEMBER_JSON) VALUES (?,?,?) ON DUPLICATE KEY UPDATE MEMBER_JSON=VALUES(MEMBER_JSON)')
                    ->execute([$invoice,$account['hash'],json_encode($desired,JSON_THROW_ON_ERROR)]);
                $checkpoint();
                if(!$sif->commit())throw SifException::unavailable('UC004 acknowledgement commit uncertain');
                return ['ok'=>true,'uuid_factura'=>$invoice,'enrollments'=>$result];
            }finally{if($sif->inTransaction())$sif->rollBack();if($web->inTransaction())$web->rollBack();}
    }
}
