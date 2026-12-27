<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\PendingRefundCasePolicy as Policy;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\CommercialEntitlementRepository;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;
use Prisma\Sif\Repository\PaymentRepository;

/** FAC044 purchaser preauthorization and cumulative settlement. A gift
 * reservation is NOT a redemption reservation or an enrollment fund lot. */
final class RedsysGiftPrincipalAccount
{
    private static ?array $active=null;
    private const AUTH='gift_buyer_principal_authorized';
    private const PART='gift_buyer_principal_partial';
    private const FINAL='gift_buyer_principal_return';
    public const RESIDUAL_CONTEXT='FAC044_REGAL_RESIDUAL_CONTEXT_V2';

    private static function need(bool $ok):void
    {if(!$ok)throw new \DomainException('FAC044 REGAL principal authorization or settlement requires review');}

    private static function rows(PDO $db,string $sql,array $args=[]):array
    {
        $q=$db->prepare($sql);
        if(!$q||!$q->execute($args))throw new \RuntimeException('FAC044 purchaser account read failed');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function one(PDO $db,string $sql,array $args=[]):array
    {$r=self::rows($db,$sql,$args);self::need(count($r)===1);return $r[0];}

    private static function execute(PDO $db,string $sql,array $args):void
    {$q=$db->prepare($sql);self::need($q&&$q->execute($args)&&$q->rowCount()===1);}

    private static function digest(array $a):string
    {return TransitionalCourseChangeEventBinding::digest($a);}

    private static function at():string
    {return (new \DateTimeImmutable('now',new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');}

    private static function event(PDO $db,string $id,int $v,string $action,string $reason,array $e):void
    {
        self::execute($db,'INSERT INTO pending_refund_event (case_id,version,actor_id,actor_name,action_name,reason,allocation_json)
            VALUES (?,?,?,?,?,?,?)',[$id,$v,RedsysUnallocatedReceiptOwner::ACTOR,'Conciliació bancària',$action,$reason,json_encode($e,JSON_THROW_ON_ERROR)]);
    }

    public static function isResidual(array $facts):bool
    {return ($facts['schema']??null)===self::RESIDUAL_CONTEXT;}

    public static function authorized(array $facts):int
    {
        $gross=$facts['amount_cents']??null;
        self::need(is_int($gross)&&$gross>0&&$gross<=999999999999);
        if(!self::isResidual($facts)){
            self::need(($facts['schema']??null)==='FAC044_REGAL_PRINCIPAL_CONTEXT_V1');
            return $gross;
        }
        $amount=$facts['authorized_cents']??null;
        self::need(is_int($amount)&&$amount>0&&$amount<$gross&&($facts['redeemable_cents']??null)===$gross-$amount);
        return $amount;
    }

    /** Face value and purchase snapshot stay immutable. Only a fully settled
     * account with a native partial R and release event authorizes a reduced
     * one-shot redemption of the same originally purchased product. */
    public static function redeemableCents(PDO $db,array $entitlement):int
    {
        $face=DecimalAmount::cents($entitlement['FACE_VALUE']);
        if(getenv('SIF_ENV')!=='development')return $face;
        $s=$db->inTransaction()?' FOR UPDATE':'';
        $origin=self::one($db,'SELECT UUID_FACTURA,UUID_PAYMENT FROM commercial_operation WHERE UUID_OPERATION=?'.$s,[$entitlement['ORIGIN_UUID_OPERATION']]);
        self::need(CourseReceiptOwnershipJournal::uuid($origin['UUID_FACTURA']??null)&&CourseReceiptOwnershipJournal::uuid($origin['UUID_PAYMENT']??null));
        self::one($db,'SELECT UUID_FACTURA FROM factura WHERE UUID_FACTURA=?'.$s,[$origin['UUID_FACTURA']]);
        if(self::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1'.$s,[$origin['UUID_FACTURA']])===[])return $face;
        $receipt=self::one($db,'SELECT DS_ORDER FROM payment_transaction WHERE UUID_PAYMENT=?'.$s,[$origin['UUID_PAYMENT']]);
        self::need(is_string($receipt['DS_ORDER'])&&$receipt['DS_ORDER']!=='');
        // A rectified gift must not be redeemed in the gap between the fiscal
        // commit and its monetary authorization/settlement. No fallback to face.
        $j=self::read($db,$receipt['DS_ORDER'],$db->inTransaction());
        self::need($j!==null&&self::isResidual($j['auth']['context'])&&$j['remaining']===0
            &&$j['auth']['context']['entitlement_uuid']===$entitlement['UUID_ENTITLEMENT']
            &&$j['auth']['context']['amount_cents']===$face
            &&$j['auth']['context']['invoice_uuid']===$origin['UUID_FACTURA']&&$j['auth']['context']['uuid_payment']===$origin['UUID_PAYMENT']);
        return $face-$j['confirmed'];
    }

    public static function next(int $authorized,int $confirmed,int $part):array
    {
        self::need($authorized>0&&$authorized<=999999999999&&$confirmed>=0&&$confirmed<$authorized
            &&$part>0&&$part<=$authorized-$confirmed);
        $confirmed+=$part;$remaining=$authorized-$confirmed;
        $state=$remaining===0?'COMPLETED':'PARTIAL';
        Policy::project($state,$authorized,$authorized,$confirmed,$remaining);
        return ['confirmed_cents'=>$confirmed,'reserved_cents'=>$remaining,'state'=>$state];
    }

    /** Prevent a generic new REFUND from bypassing a reserved purchaser
     * account. Applies at the canonical repository (not merely the UI). */
    public static function assertRefundRoute(PDO $db,array $payload):void
    {
        if(getenv('SIF_ENV')!=='development'||strtoupper((string)($payload['movement_type']??''))!=='REFUND')return;
        // A committed reservation remains binding when publication switches
        // are turned off. Before FAC044 migration do not touch absent tables.
        if(!RedsysUnallocatedReceiptOwner::enabled()){
            $tables=self::rows($db,"SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
                AND TABLE_NAME IN ('pending_refund_case','pending_refund_event')");
            if($tables===[])return;
            self::need(count($tables)===2);
        }
        $invoices=array_unique(array_column($payload['allocations']??[],'uuid_factura'));sort($invoices,SORT_STRING);
        foreach($invoices as $invoice)self::one($db,'SELECT UUID_FACTURA FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        foreach($payload['allocations']??[] as $part){
            $invoice=$part['uuid_factura']??null;if(!is_string($invoice)||$invoice==='')continue;
            $invoice=self::one($db,'SELECT UUID_FACTURA FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice])['UUID_FACTURA'];
            if(self::rows($db,"SELECT UUID_FACTURA FROM fact_rels WHERE UUID_FACTURA=? AND SOURCE_TYPE='REGAL' AND RELATION_TYPE='ORIGIN' LIMIT 1 FOR UPDATE",[$invoice])===[])continue;
            $r=self::rows($db,"SELECT c.case_id FROM pending_refund_case c JOIN pending_refund_event e ON e.case_id=c.case_id AND e.version=1
                WHERE e.action_name=? AND BINARY JSON_UNQUOTE(JSON_EXTRACT(e.allocation_json,'$.context.invoice_uuid'))=BINARY ? LIMIT 2 FOR UPDATE",
                [self::AUTH,$invoice]);
            if($r===[])continue;
            self::need(count($r)===1&&count($payload['allocations'])===1
                &&self::$active===[$db,$invoice,$payload['idempotency_key']??null,$part['amount']??null]
                &&!array_key_exists('source_enrollment_id',$payload));
        }
    }

    /** Caller owns the validated native initial context and its two-authority
     * disposition. No movement is recorded until a settled receipt arrives. */
    public static function authorize(PDO $db,array $c,array $signed,array $roster,bool $apply):array
    {
        self::need(RedsysUnallocatedReceiptOwner::enabled()&&ManualLinkedRuntime::fenceEnabled()&&$db->inTransaction());
        $f=$c['facts'];$amount=self::authorized($f);$order=$f['ds_order'];$residual=self::isResidual($f);
        SignedDeniedGiftIntentRetirement::assertSourceLock($db,(int)$f['gift_id']);
        self::need($signed['decision']===($residual?'ACCOUNTED_GIFT_RESIDUAL_AUTHORIZE':'ACCOUNTED_GIFT_PRINCIPAL_AUTHORIZE')&&$signed['authorized_cents']===$amount
            &&$signed['original_payer_confirmed']===true&&$signed['cancel_unused_entitlement']===!$residual
            &&(!$residual||($signed['redeemable_cents']===$f['redeemable_cents']&&$signed['preserve_original_gift_scope']===true))
            &&$c['fingerprint']===self::digest($f));
        self::assertSignedScope($f,$signed);
        $key=hash('sha256',RedsysGiftBuyerPrincipalReturn::origin($order),true);
        self::need(self::rows($db,'SELECT case_id FROM pending_refund_case WHERE origin_key=? FOR UPDATE',[$key])===[]);
        if(!$apply)return ['status'=>'DISPOSITION_READY'];
        $case=(new UuidGenerator())->generate();$at=self::at();
        self::execute($db,"UPDATE commercial_entitlement SET STATUS='REFUND_RESERVED',RESERVED_AT=? WHERE UUID_ENTITLEMENT=?
            AND STATUS=? AND RESERVED_AT IS NULL AND CONSUMED_AT IS NULL AND CONSUMED_UUID_OPERATION IS NULL AND CANCELLED_AT IS NULL",
            [$at,$f['entitlement_uuid'],$f['entitlement_status']]);
        $ev=(new CommercialEntitlementRepository(new UuidGenerator()))->appendEvent($db,[
            'uuid_entitlement'=>$f['entitlement_uuid'],'action'=>'RESERVE_REFUND','result'=>'SUCCEEDED','from_status'=>$f['entitlement_status'],
            'to_status'=>'REFUND_RESERVED','uuid_operation'=>$f['uuid_operation'],'actor_type'=>'SYSTEM','actor_id'=>RedsysUnallocatedReceiptOwner::ACTOR,
            'correlation_id'=>$case,'causation_id'=>$f['classification_event_uuid'],'reason_code'=>'FAC044_GIFT_PRINCIPAL_AUTHORIZED',
            'changeset'=>['pair_sha256'=>$signed['pair_sha256'],'authorized_cents'=>$amount],'occurred_at'=>$at]);
        $e=['schema'=>'FAC044_REGAL_PRINCIPAL_AUTH_V1','case_id'=>$case,'context'=>$f,'context_sha256'=>$c['fingerprint'],
            'pair_sha256'=>$signed['pair_sha256'],'authorized_cents'=>$amount,'entitlement_event'=>$ev,'reserved_at'=>$at];
        $display=$c['display'];$display['allocation_status']='GIFT_BUYER_PRINCIPAL_AUTHORIZED';
        $display['reason']=$residual?'Retorn parcial del comprador autoritzat; dret bloquejat fins al cobrament acreditat del retorn.':
            'Retorn íntegre del comprador autoritzat; dret bloquejat per a devolució, pendent de rebut bancari.';
        if($residual)$display['gift_redeemable_cents']=$f['redeemable_cents'];
        Policy::project('AUTHORIZED',$amount,$amount,0,$amount);
        self::execute($db,'INSERT INTO pending_refund_case (case_id,origin_key,input_hash,display_json,state,requested_cents,authorized_cents,confirmed_cents,reserved_cents)
            VALUES (?,?,?,?,?,?,?,?,?)',[$case,$key,hex2bin($c['fingerprint']),json_encode($display,JSON_THROW_ON_ERROR),'AUTHORIZED',$amount,$amount,0,$amount]);
        foreach(RedsysUnallocatedReceiptOwner::roster($roster) as $actor)
            self::execute($db,'INSERT INTO pending_refund_access (case_id,actor_id,can_manage,can_decide) VALUES (?,?,0,0)',[$case,$actor]);
        self::event($db,$case,1,self::AUTH,'Autorització independent; cap retorn bancari registrat.',$e);
        self::read($db,$order,true);
        return ['status'=>'AUTHORIZED','case_id'=>$case];
    }

    private static function assertSignedScope(array $f,array $signed):void
    {
        foreach(['uuid_payment','receipt_sha256','assignment_sha256','amount_cents','invoice_uuid','rectification_invoice_uuid',
            'classification_event_uuid','entitlement_uuid'] as $k)self::need(($signed[$k]??null)===$f[$k]);
    }

    /** Verify immutable authorization, exact chronological settlements and
     * the reserved/closed account. A completed legacy V1 case is not adopted. */
    public static function read(PDO $db,string $order,bool $locked):?array
    {
        $s=$locked?' FOR UPDATE':'';
        $r=self::rows($db,'SELECT * FROM pending_refund_case WHERE origin_key=?'.$s,[hash('sha256',RedsysGiftBuyerPrincipalReturn::origin($order),true)]);
        if($r===[])return null;
        self::need(count($r)===1);
        $case=$r[0];$id=$case['case_id'];
        $rows=self::rows($db,'SELECT version,action_name,allocation_json FROM pending_refund_event WHERE case_id=? ORDER BY version LIMIT 258'.$s,[$id]);
        self::need($rows!==[]&&(int)$rows[0]['version']===1);
        if($rows[0]['action_name']===self::FINAL)return null; // original one-shot V1
        self::need($rows[0]['action_name']===self::AUTH&&count($rows)<=257&&count($rows)===(int)$case['version']);
        $auth=json_decode($rows[0]['allocation_json'],true,32,JSON_THROW_ON_ERROR);$f=$auth['context'];$total=$auth['authorized_cents'];
        self::need($auth['schema']==='FAC044_REGAL_PRINCIPAL_AUTH_V1'&&$auth['case_id']===$id&&$f['ds_order']===$order
            &&$total===self::authorized($f)&&$total>0&&CourseReceiptOwnershipJournal::sha($auth['pair_sha256'])
            &&$auth['context_sha256']===self::digest($f)&&hash_equals($case['input_hash'],hex2bin($auth['context_sha256']))
            &&(int)$case['requested_cents']===$total&&(int)$case['authorized_cents']===$total);
        $display=json_decode($case['display_json'],true,16,JSON_THROW_ON_ERROR);
        self::need(($display['gift_buyer_principal_account']??false)===true&&($display['unallocated_receipt']??false)===true
            &&($display['enrollment_ids']??null)===[]
            &&self::rows($db,'SELECT lot_uuid FROM pending_refund_lot WHERE case_id=? LIMIT 1'.$s,[$id])===[]);
        $returns=[];$confirmed=0;$pairs=[$auth['pair_sha256']=>true];$refs=[];$payments=[];$previous=self::digest($auth);
        foreach(array_slice($rows,1) as $j=>$row){
            $e=json_decode($row['allocation_json'],true,32,JSON_THROW_ON_ERROR);
            $state=self::next($total,$confirmed,$e['return_cents']);
            self::need((int)$row['version']===$j+2&&$row['action_name']===($state['state']==='COMPLETED'?self::FINAL:self::PART)
                &&($e['schema']??null)==='FAC044_REGAL_PRINCIPAL_PART_V1'&&$e['case_id']===$id
                &&$e['authorization_sha256']===self::digest($auth)&&$e['previous_event_sha256']===$previous
                &&$e['previous_confirmed_cents']===$confirmed&&$e['confirmed_cents']===$state['confirmed_cents']
                &&CourseReceiptOwnershipJournal::sha($e['pair_sha256'])&&!isset($pairs[$e['pair_sha256']])
                &&is_string($e['return_provider_ref'])&&preg_match('/^[A-Za-z0-9._:-]{1,80}$/D',$e['return_provider_ref'])===1
                &&$e['return_provider_ref']!==$order&&!isset($refs[$e['return_provider_ref']])
                &&CourseReceiptOwnershipJournal::uuid($e['uuid_refund'])&&!isset($payments[$e['uuid_refund']])
                &&CourseReceiptOwnershipJournal::sha($e['settlement_context_sha256']??null)
                &&($e['idempotency_key']??null)===self::paymentKey($order,$e['return_provider_ref']));
            self::assertSettlementDate($auth,$e['return_date']);
            $confirmed=$state['confirmed_cents'];$pairs[$e['pair_sha256']]=true;$refs[$e['return_provider_ref']]=true;
            $payments[$e['uuid_refund']]=$e;$returns[]=$e;$previous=self::digest($e);
        }
        $remaining=$total-$confirmed;$state=$confirmed===0?'AUTHORIZED':($remaining===0?'COMPLETED':'PARTIAL');
        self::need($case['state']===$state&&(int)$case['confirmed_cents']===$confirmed&&(int)$case['reserved_cents']===$remaining);
        Policy::project($state,$total,$total,$confirmed,$remaining);
        self::verifyEffects($db,$auth,$returns,$payments,$state,$locked);
        return compact('case','auth','returns','confirmed','remaining','pairs','previous');
    }

    private static function paymentKey(string $order,string $reference):string
    {return 'FAC044|REGAL|PRINCIPAL|PART|'.hash('sha256',$order."\n".$reference);}

    public static function assertSettlementDate(array $auth,string $date):void
    {
        self::need(RedsysReceiptDisposition::validDate($date)&&strcmp($date,$auth['context']['payment_date'])>=0);
        $zone=new \DateTimeZone(getenv('SIF_BUSINESS_TIMEZONE')?:'Europe/Madrid');
        $dt=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$date,$zone);
        $start=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$auth['reserved_at'],new \DateTimeZone('UTC'));
        self::need($dt!==false&&$start!==false&&$dt>=$start);
    }

    /** Every cent on the original invoice is either the original CHARGE or
     * an exact journaled REFUND. No unrelated payment or fund root is ignored. */
    private static function verifyEffects(PDO $db,array $auth,array $returns,array $payments,string $state,bool $locked):void
    {
        $s=$locked?' FOR UPDATE':'';$f=$auth['context'];$invoice=$f['invoice_uuid'];$rect=$f['rectification_invoice_uuid'];
        $o=self::one($db,'SELECT TIPUS_FACTURA,TIPUS_SERIE,ESTAT_FACTURA,TOTAL,BILLING_NIF_CIF FROM factura WHERE UUID_FACTURA=?'.$s,[$invoice]);
        $r=self::one($db,'SELECT TIPUS_FACTURA,TIPUS_SERIE,ESTAT_FACTURA,TOTAL,BILLING_NIF_CIF FROM factura WHERE UUID_FACTURA=?'.$s,[$rect]);
        $authorized=self::authorized($f);$residual=self::isResidual($f);
        self::need(RedsysGiftBuyerPrincipalReturn::difference($o,$r,$f['amount_cents'])===$authorized);
        $rel=self::one($db,'SELECT UUID_FACTURA_RECTIFICATIVA,MODE_RECTIFICACIO FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=?'.$s,[$invoice]);
        TransitionalCourseChangeFiscalHandoff::assertSingleDifferenceRelation($rel,self::rows($db,
            'SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=?'.$s,[$rect]),$invoice,$rect);
        self::need(self::rows($db,'SELECT ID FROM payment_allocation WHERE UUID_FACTURA=? LIMIT 1'.$s,[$rect])===[]);
        $source=self::one($db,'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,IDPAG FROM fact_rels WHERE UUID_FACTURA=? LIMIT 2'.$s,[$invoice]);
        self::need($source['SOURCE_TYPE']==='REGAL'&&(string)$source['SOURCE_ID']===$f['gift_id']
            &&$source['RELATION_TYPE']==='ORIGIN'&&$source['IDPAG']===null
            &&self::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1'.$s,[$rect])===[]);
        $op=self::one($db,'SELECT UUID_PAYMENT,UUID_FACTURA,STATUS,NET_AMOUNT,SOURCE_TYPE,SOURCE_ID,CURRENCY FROM commercial_operation WHERE UUID_OPERATION=?'.$s,[$f['uuid_operation']]);
        self::need($op['UUID_PAYMENT']===$f['uuid_payment']&&$op['UUID_FACTURA']===$invoice&&$op['STATUS']==='PAID'
            &&$op['SOURCE_TYPE']==='REGAL'&&(string)$op['SOURCE_ID']===$f['gift_id']&&$op['CURRENCY']==='EUR'
            &&DecimalAmount::cents($op['NET_AMOUNT'])===$f['amount_cents']);
        $ent=self::one($db,'SELECT * FROM commercial_entitlement WHERE UUID_ENTITLEMENT=?'.$s,[$f['entitlement_uuid']]);
        self::need($ent['ORIGIN_UUID_OPERATION']===$f['uuid_operation']
            &&($residual&&$state==='COMPLETED'||($ent['CONSUMED_UUID_OPERATION']===null&&$ent['CONSUMED_AT']===null))
            &&$ent['CURRENCY']==='EUR'&&$ent['ENTITLEMENT_TYPE']==='GIFT'&&DecimalAmount::cents($ent['FACE_VALUE'])===$f['amount_cents']);
        $ev=self::one($db,'SELECT * FROM commercial_entitlement_event WHERE UUID_EVENT=?'.$s,[$auth['entitlement_event']]);
        self::need($ev['UUID_ENTITLEMENT']===$f['entitlement_uuid']&&$ev['ACTION']==='RESERVE_REFUND'&&$ev['RESULT']==='SUCCEEDED'
            &&$ev['FROM_STATUS']===$f['entitlement_status']&&$ev['TO_STATUS']==='REFUND_RESERVED'
            &&$ev['CORRELATION_ID']===$auth['case_id']&&$ev['CAUSATION_ID']===$f['classification_event_uuid']
            &&$ev['OCCURRED_AT']===$auth['reserved_at']&&$ev['UUID_OPERATION']===$f['uuid_operation']
            &&self::digest(json_decode($ev['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR))===self::digest(['pair_sha256'=>$auth['pair_sha256'],'authorized_cents'=>$authorized]));
        if($state==='COMPLETED'){
            $last=end($returns);
            $cancel=self::one($db,'SELECT * FROM commercial_entitlement_event WHERE UUID_EVENT=?'.$s,[$last['entitlement_event']]);
            $changes=['uuid_refund'=>$last['uuid_refund'],'pair_sha256'=>$last['pair_sha256']];
            if($residual){
                $changes['redeemable_cents']=$f['redeemable_cents'];
                self::need($ent['CANCELLED_AT']===null&&in_array($ent['STATUS'],['ISSUED','ACTIVE','RESERVED','CONSUMED','EXPIRED'],true)
                    &&$cancel['ACTION']==='RELEASE'&&$cancel['TO_STATUS']===$f['entitlement_status']
                    &&$cancel['OCCURRED_AT']===$last['released_at']);
                if($ent['STATUS']!=='CONSUMED')self::need($ent['CONSUMED_UUID_OPERATION']===null&&$ent['CONSUMED_AT']===null);
                else self::need(CourseReceiptOwnershipJournal::uuid($ent['CONSUMED_UUID_OPERATION'])&&is_string($ent['CONSUMED_AT']));
                // Native consume deliberately preserves the prior reservation timestamp.
                self::need(in_array($ent['STATUS'],['RESERVED','CONSUMED'],true)===($ent['RESERVED_AT']!==null));
            }else self::need($ent['STATUS']==='CANCELLED'&&$ent['RESERVED_AT']===null&&$ent['CANCELLED_AT']===$last['cancelled_at']
                &&$cancel['ACTION']==='CANCEL'&&$cancel['TO_STATUS']==='CANCELLED'&&$cancel['OCCURRED_AT']===$last['cancelled_at']);
            self::need($cancel['UUID_ENTITLEMENT']===$f['entitlement_uuid']&&$cancel['RESULT']==='SUCCEEDED'
                &&$cancel['FROM_STATUS']==='REFUND_RESERVED'&&$cancel['CORRELATION_ID']===$last['uuid_refund']&&$cancel['CAUSATION_ID']===$auth['entitlement_event']
                &&$cancel['UUID_OPERATION']===$f['uuid_operation']
                &&self::digest(json_decode($cancel['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR))===self::digest($changes));
        }else self::need($ent['STATUS']==='REFUND_RESERVED'&&$ent['RESERVED_AT']===$auth['reserved_at']&&$ent['CANCELLED_AT']===null);
        $rows=self::rows($db,"SELECT p.UUID_PAYMENT,p.TIPUS_MOVIMENT,p.ESTAT,p.METODE,p.IMPORT,p.DS_ORDER,p.IDPAG,p.IDEMPOTENCY_KEY,p.PROVIDER_REF,p.DATA_MOVIMENT,
            a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO,(SELECT COUNT(*) FROM payment_allocation b WHERE b.UUID_PAYMENT=p.UUID_PAYMENT) AS ALLOCATION_COUNT
            FROM payment_allocation a JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT WHERE a.UUID_FACTURA=? ORDER BY a.ID LIMIT 259".$s,[$invoice]);
        self::need(count($rows)===count($payments)+1);$seen=[];$original=false;
        foreach($rows as $p){
            $id=$p['UUID_PAYMENT'];$gross=DecimalAmount::cents($p['IMPORT']);
            self::need(!isset($seen[$id])&&$p['ESTAT']==='CONFIRMED'&&$p['METODE']==='REDSYS'&&$p['IDPAG']===null
                &&(int)$p['ALLOCATION_COUNT']===1&&DecimalAmount::cents($p['IMPORT_ASSIGNAT'])===$gross);
            $seen[$id]=true;
            if($id===$f['uuid_payment']){
                self::need($p['TIPUS_MOVIMENT']==='CHARGE'&&$p['TIPUS_ASSIGNACIO']==='INVOICE_PAYMENT'
                    &&$p['DS_ORDER']===$f['ds_order']&&$p['DATA_MOVIMENT']===$f['payment_date']&&$gross===$f['amount_cents']);
                $claim=self::one($db,'SELECT UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_KEY=?'.$s,['DS_ORDER|'.$f['ds_order']]);
                self::need($claim['UUID_PAYMENT']===$id);$original=true;
            }else{
                $e=$payments[$id]??null;
                self::need(is_array($e)&&$p['TIPUS_MOVIMENT']==='REFUND'&&$p['TIPUS_ASSIGNACIO']==='INVOICE_REFUND'&&$p['DS_ORDER']===null
                    &&$p['IDEMPOTENCY_KEY']===$e['idempotency_key']&&$p['PROVIDER_REF']===$e['return_provider_ref']
                    &&$p['DATA_MOVIMENT']===$e['return_date']&&$gross===$e['return_cents']);
                $claim=self::one($db,'SELECT UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_KEY=?'.$s,['PROVIDER_REF|'.$e['return_provider_ref']]);
                self::need($claim['UUID_PAYMENT']===$id);
            }
            $moves=self::rows($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=? LIMIT 2'.$s,[$id]);
            if($residual&&$state==='COMPLETED'&&$id===$f['uuid_payment']&&$ent['STATUS']==='CONSUMED'){
                self::need(count($moves)===1);
                $m=$moves[0];
                $d=self::one($db,'SELECT UUID_OPERATION,SOURCE_TYPE,SOURCE_ID,IDEMPOTENCY_KEY,PRICE_SNAPSHOT_JSON,STATUS,GROSS_AMOUNT,DISCOUNT_AMOUNT,NET_AMOUNT FROM commercial_operation WHERE UUID_OPERATION=?'.$s,[$ent['CONSUMED_UUID_OPERATION']]);
                GiftRedemptionDocumentIdentity::assertDestinationScope($d,$ent);
                self::need($m['MOVEMENT_TYPE']==='COMPENSATION_ALLOCATION'&&$m['UUID_OPERATION']===$ent['CONSUMED_UUID_OPERATION']
                    &&$d['SOURCE_TYPE']==='INSCRIPCIO'&&$d['STATUS']==='COMPLETED'&&(int)$m['ID_INSC_DESTI']===(int)$d['SOURCE_ID']
                    &&$m['IDEMPOTENCY_KEY']==='FUND|GIFT|ENTITLEMENT:'.$ent['UUID_ENTITLEMENT'].'|INSC:'.$d['SOURCE_ID']
                    &&$m['ID_INSC_ORIGEN']===null&&$m['UUID_FACTURA']===null&&$m['ID_FACTURA_LINIA']===null&&$m['UUID_CREDIT']===null
                    &&$m['REVERSES_UUID_MOVEMENT']===null&&$m['SOURCE_UUID_FACTURA']===null&&$m['DESTINATION_UUID_FACTURA']===null
                    &&$m['CURRENCY']==='EUR'&&DecimalAmount::cents($m['IMPORT'])===$f['redeemable_cents']
                    &&DecimalAmount::cents($d['GROSS_AMOUNT'])===$f['redeemable_cents']&&DecimalAmount::cents($d['DISCOUNT_AMOUNT'])===$f['redeemable_cents']
                    &&DecimalAmount::cents($d['NET_AMOUNT'])===0);
            }else self::need($moves===[]);

        }
        self::need($original&&self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_FACTURA IN (?,?) OR SOURCE_UUID_FACTURA IN (?,?) OR DESTINATION_UUID_FACTURA IN (?,?) LIMIT 1'.$s,
            [$invoice,$rect,$invoice,$rect,$invoice,$rect])===[]);
        if($locked){
            $repo=new InvoiceDocumentSnapshotRepository();
            $o=$repo->loadFrozen($db,$invoice);$r=$repo->loadFrozen($db,$rect);
            self::need([$o['record']['hash'],$r['record']['hash']]===$f['document_hashes']);
            foreach(TransitionalCourseChangeFiscalHandoff::rectificationAudit($db,$invoice,$rect,$f['classification_event_uuid']) as $k=>$v)
                self::need($f[$k]===$v);
        }
    }

    public static function context(PDO $db,PDO $web,string $order,array $j):array
    {
        self::need($db->inTransaction()&&$web->inTransaction()&&$j['remaining']>0);
        $f=$j['auth']['context'];SignedDeniedGiftIntentRetirement::assertSourceLock($db,(int)$f['gift_id']);
        CourseReceiptOwnershipJournal::assertEvidenceWebConnection($web);
        $legacy=self::one($web,'SELECT ID,CODI,IMPORT,USAT FROM regal WHERE ID=? FOR SHARE',[$f['gift_id']]);
        $ent=self::one($db,'SELECT CODE_HASH FROM commercial_entitlement WHERE UUID_ENTITLEMENT=? FOR UPDATE',[$f['entitlement_uuid']]);
        self::need(in_array($legacy['USAT'],[null,0,'0',''],true)&&hash_equals($ent['CODE_HASH'],hash('sha256',(string)$legacy['CODI']))
            &&DecimalAmount::cents($legacy['IMPORT'])===$f['amount_cents']);
        $intent=self::one($db,"SELECT DS_ORDER FROM redsys_payment_intent WHERE SOURCE_TYPE='REGAL' AND SOURCE_ID=? LIMIT 2 FOR UPDATE",[$f['gift_id']]);
        self::need($intent['DS_ORDER']===$order);
        InvoicePaymentReservationGuard::assertAvailable($db,$f['invoice_uuid']);
        $a=RedsysReceiptDisposition::assignment($db,$order,$f['receipt_sha256']);
        self::need($a['uuid_payment']===$f['uuid_payment']&&$a['source_type']==='REGAL'&&(string)$a['source_id']===$f['gift_id']
            &&$a['amount_cents']===$f['amount_cents']);
        $facts=array_replace($f,['schema'=>self::isResidual($f)?'FAC044_REGAL_RESIDUAL_SETTLEMENT_CONTEXT_V2':'FAC044_REGAL_PRINCIPAL_SETTLEMENT_CONTEXT_V1','assignment_sha256'=>$a['assignment_sha256'],
            'authorization_sha256'=>self::digest($j['auth']),'previous_event_sha256'=>$j['previous'],
            'previous_confirmed_cents'=>$j['confirmed'],'authorized_cents'=>$j['auth']['authorized_cents'],'remaining_cents'=>$j['remaining']]);
        return ['facts'=>$facts,'fingerprint'=>self::digest($facts)];
    }

    /** Called under the same order/source locks. Replays recognize a committed
     * pointer before rechecking expiry, but never authorize a new return. */
    public static function resume(PDO $db,PDO $web,string $order,bool $apply):?array
    {
        $j=self::read($db,$order,true);if($j===null)return null;
        $id=$j['case']['case_id'];$pointer=RedsysReceiptDisposition::pointerHash($order,'gift-principal');
        if($pointer!==null&&isset($j['pairs'][$pointer]))return ['status'=>'REUSED','case_id'=>$id];
        if($j['remaining']===0){self::need($pointer===null);return ['status'=>'REUSED','case_id'=>$id];}
        if($pointer===null)return ['status'=>'WAITING_DISPOSITION'];
        $c=self::context($db,$web,$order,$j);$f=$c['facts'];
        $signed=RedsysReceiptDisposition::published($order,$c['fingerprint'],'gift-principal');
        if($signed===null)return ['status'=>'WAITING_DISPOSITION'];
        $residual=self::isResidual($j['auth']['context']);
        self::need($signed['decision']===($residual?'ACCOUNTED_GIFT_RESIDUAL_PART_RETURN':'ACCOUNTED_GIFT_PRINCIPAL_PART_RETURN')
            &&(!$residual||($signed['redeemable_cents']===$f['redeemable_cents']&&$signed['preserve_original_gift_scope']===true))
            &&$signed['authorization_sha256']===$f['authorization_sha256']&&$signed['previous_confirmed_cents']===$j['confirmed']
            &&$signed['authorized_cents']===$f['authorized_cents']&&$signed['return_provider_ref']!==$order);
        self::assertSignedScope($f,$signed);self::assertSettlementDate($j['auth'],$signed['return_date']);
        $amount=$signed['return_cents'];$state=self::next($f['authorized_cents'],$j['confirmed'],$amount);
        self::need(count($j['returns'])<256);
        $key=self::paymentKey($order,$signed['return_provider_ref']);$money=DecimalAmount::format($amount);
        $repo=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
        self::need($repo->findByIdempotencyKey($db,$key,true)===null
            &&$repo->findByExternalReceipt($db,['provider_ref'=>$signed['return_provider_ref']],true)===null&&self::$active===null);
        if(!$apply)return ['status'=>'DISPOSITION_READY'];
        $writer=new PaymentService(new TransactionRunner($db),new PaymentPayloadValidator(),$repo);
        self::$active=[$db,$f['invoice_uuid'],$key,$money];
        try{$result=$writer->registerPaymentInTransaction($db,['idempotency_key'=>$key,'movement_type'=>'REFUND',
            'method'=>'REDSYS','source_channel'=>'INTRANET','amount'=>$money,'movement_date'=>$signed['return_date'],
            'provider_ref'=>$signed['return_provider_ref'],'allocations'=>[['uuid_factura'=>$f['invoice_uuid'],'amount'=>$money,
                'allocation_type'=>'INVOICE_REFUND']],'notes'=>'FAC044 REGAL authorized principal external return']);}
        finally{self::$active=null;}
        self::need(($result['ok']??false)===true&&!($result['idempotency_reused']??true));
        $e=['schema'=>'FAC044_REGAL_PRINCIPAL_PART_V1','case_id'=>$id,'authorization_sha256'=>$f['authorization_sha256'],
            'previous_event_sha256'=>$j['previous'],'previous_confirmed_cents'=>$j['confirmed'],'confirmed_cents'=>$state['confirmed_cents'],
            'settlement_context_sha256'=>$c['fingerprint'],'pair_sha256'=>$signed['pair_sha256'],'return_cents'=>$amount,
            'return_provider_ref'=>$signed['return_provider_ref'],'return_date'=>$signed['return_date'],
            'uuid_refund'=>$result['uuid_payment'],'idempotency_key'=>$key];
        $display=json_decode($j['case']['display_json'],true,16,JSON_THROW_ON_ERROR);
        $final=$state['state']==='COMPLETED';
        if($final){
            $at=self::at();
            $target=$residual?$j['auth']['context']['entitlement_status']:'CANCELLED';
            self::execute($db,"UPDATE commercial_entitlement SET STATUS=?,RESERVED_AT=NULL,CANCELLED_AT=? WHERE UUID_ENTITLEMENT=?
                AND STATUS='REFUND_RESERVED' AND RESERVED_AT=? AND CONSUMED_AT IS NULL AND CONSUMED_UUID_OPERATION IS NULL AND CANCELLED_AT IS NULL",
                [$target,$residual?null:$at,$f['entitlement_uuid'],$j['auth']['reserved_at']]);
            $changes=['uuid_refund'=>$e['uuid_refund'],'pair_sha256'=>$e['pair_sha256']];
            if($residual)$changes['redeemable_cents']=$f['redeemable_cents'];
            $e['entitlement_event']=(new CommercialEntitlementRepository(new UuidGenerator()))->appendEvent($db,[
                'uuid_entitlement'=>$f['entitlement_uuid'],'action'=>$residual?'RELEASE':'CANCEL','result'=>'SUCCEEDED','from_status'=>'REFUND_RESERVED',
                'to_status'=>$target,'uuid_operation'=>$f['uuid_operation'],'actor_type'=>'SYSTEM','actor_id'=>RedsysUnallocatedReceiptOwner::ACTOR,
                'correlation_id'=>$e['uuid_refund'],'causation_id'=>$j['auth']['entitlement_event'],'reason_code'=>$residual?'FAC044_GIFT_RESIDUAL_RELEASE':'FAC044_GIFT_PRINCIPAL_RETURN',
                'changeset'=>$changes,'occurred_at'=>$at]);
            $e[$residual?'released_at':'cancelled_at']=$at;
        }
        $display['allocation_status']=$final?($residual?'GIFT_BUYER_RESIDUAL_RELEASED':'GIFT_BUYER_PRINCIPAL_RETURNED'):'GIFT_BUYER_PRINCIPAL_PARTIAL';
        $display['reason']=$final?($residual?'Retorn parcial del comprador liquidat; romanent del regal bescanviable.':'Principal retornat íntegrament al comprador original; dret cancel·lat.'):
            'Retorn parcial al comprador acreditat; resta autoritzada i dret bloquejat.';
        $v=(int)$j['case']['version'];
        self::execute($db,'UPDATE pending_refund_case SET display_json=?,state=?,confirmed_cents=?,reserved_cents=?,version=? WHERE case_id=? AND version=?',
            [json_encode($display,JSON_THROW_ON_ERROR),$state['state'],$state['confirmed_cents'],$state['reserved_cents'],$v+1,$id,$v]);
        self::event($db,$id,$v+1,$final?self::FINAL:self::PART,'Retorn extern acreditat; consum de la reserva del compte comprador.',$e);
        self::read($db,$order,true);
        return ['status'=>$state['state'],'case_id'=>$id];
    }

    public static function projectionStatus(PDO $db,string $id,int $version,int $confirmed):?string
    {
        try{
            $r=self::rows($db,'SELECT action_name,allocation_json FROM pending_refund_event WHERE case_id=? AND version=1',[$id]);
            if(count($r)!==1||$r[0]['action_name']!==self::AUTH)return null;
            $a=json_decode($r[0]['allocation_json'],true,32,JSON_THROW_ON_ERROR);
            $j=self::read($db,$a['context']['ds_order'],false);
            self::need($j!==null&&$j['case']['case_id']===$id&&(int)$j['case']['version']===$version&&$j['confirmed']===$confirmed);
            return 'ACKNOWLEDGED';
        }catch(\Throwable){return 'REVIEW';}
    }
}

