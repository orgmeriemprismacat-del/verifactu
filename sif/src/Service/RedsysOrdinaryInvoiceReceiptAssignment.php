<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository as Links;

/** Recover a materialized ordinary multi-purchase invoice-link CHARGE.
 * Only the original signed worker may own its frozen plan. A quarantined
 * FAC044 receipt is not an invoice-link authorization. */
final class RedsysOrdinaryInvoiceReceiptAssignment
{
    private const RESOURCE='INVOICE_LINK_RECEIPT_ASSIGNMENT';
    private function __construct(private PDO $db,private array $receipt,private array $scope,private array $intent,
        private array $note,private array $link,private array $payload,private array $state) {}

    private static function need(bool $ok):void
    {if(!$ok)throw SifException::conflict('Original mixed TPV receipt requires reconciliation');}

    private static function cents(mixed $value):int
    {
        self::need(is_string($value)&&preg_match('/^(0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$value)===1);
        return (int)str_replace('.','',$value);
    }

    /** Exact-cent additive plan. Never mutate the original allocation or lot.
     * Each existing row must already belong to this signed invoice/member. */
    public static function plan(array $scope,array $allocations,array $roots):array
    {
        $parts=RedsysInvoiceCollectionHandler::plan($scope);
        self::need(!isset($scope['kind'])&&count($scope['members'])>1&&empty($scope['partial_coverage'])&&empty($scope['fiscal_document']));
        $invoice=$scope['uuid_factura'];$total=$scope['pending_cents'];
        $expected=[];foreach($scope['members'] as $m)if($m['pending_cents']>0)$expected[$m['id_insc']]=[
            'id_insc'=>$m['id_insc'],'line_id'=>$m['line_id'],'cents'=>$m['pending_cents']];
        self::need(count($parts)===count($expected)&&$expected!==[]);
        $allocated=0;$allocationRows=[];
        foreach($allocations as $a){
            $cents=self::cents($a['IMPORT_ASSIGNAT']??null);
            self::need(($a['UUID_FACTURA']??null)===$invoice&&($a['TIPUS_ASSIGNACIO']??null)==='INVOICE_PAYMENT'
                &&$cents>0&&$cents<=$total-$allocated);
            $allocated+=$cents;
            if(isset($a['ID'])){
                $id=(string)$a['ID'];
                self::need(ctype_digit($id)&&$id!=='0'&&!isset($allocationRows[$id]));
                $allocationRows[$id]=['id'=>$id,'cents'=>$cents];
            }
        }
        $seen=[];$movements=[];$funded=[];$maxOrder=0;
        foreach($roots as $r){
            $id=(int)$r['ID_INSC_DESTI'];$e=$expected[$id]??null;$u=$r['UUID_MOVEMENT']??null;
            $cents=self::cents($r['IMPORT']??null);
            self::need($e!==null&&Links::uuid($u)&&!isset($movements[$u])&&$cents>0&&$cents<=$e['cents']-($funded[$id]??0)
                &&$r['UUID_FACTURA']===$invoice&&(int)$r['ID_FACTURA_LINIA']===$e['line_id']
                &&$r['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION'&&$r['CURRENCY']==='EUR'&&$r['ID_INSC_ORIGEN']===null
                &&$r['UUID_CREDIT']===null&&$r['REVERSES_UUID_MOVEMENT']===null&&$r['SOURCE_UUID_FACTURA']===null&&$r['DESTINATION_UUID_FACTURA']===null);
            $funded[$id]=($funded[$id]??0)+$cents;
            $maxOrder=max($maxOrder,(int)($r['ORDRE']??0));
            $seen[$id][]=$u;
            $movements[$u]=['id_insc'=>$id,'line_id'=>$e['line_id'],'cents'=>$cents];
        }
        ksort($seen,SORT_NUMERIC);ksort($movements,SORT_STRING);ksort($allocationRows,SORT_NUMERIC);
        ksort($funded,SORT_NUMERIC);
        $missing=[];
        foreach($expected as $id=>$e){
            $delta=$e['cents']-($funded[$id]??0);
            if($delta>0)$missing[]=['id_insc'=>$id,'line_id'=>$e['line_id'],'amount'=>InvoicePaymentLinkService::money($delta)];
        }
        return ['append_allocation'=>$allocated<$total,'allocation_delta_cents'=>$total-$allocated,
            'allocation_rows'=>array_values($allocationRows),'allocation_count'=>count($allocations),
            'existing_roots'=>$seen,'root_details'=>$movements,'funded_cents'=>$funded,'max_order'=>$maxOrder,'missing_roots'=>$missing];
    }

    private static function rows(PDO $db,string $sql,array $args,int $limit=500):array
    { return ManualHistoricalFiscalEvidence::rows($db,$sql,$args,$limit); }

    /** Called after the existing handler has matched link, intent, signature,
     * public ID, version, currency, amount and frozen JSON under its locks. */
    public static function discover(PDO $db,array $scope,array $intent,array $note,array $link,array $payload):?self
    {
        if(isset($scope['kind'])||count($scope['members'])<2||!empty($scope['partial_coverage'])||isset($scope['fiscal_document']))return null;
        $order=$payload['ds_order'];$repo=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
        $receipt=$repo->findByExternalReceipt($db,['ds_order'=>$order,'provider_ref'=>$order],true);
        if($receipt===null)return null;
        $events=self::rows($db,"SELECT AFTER_HASH,CHANGESET_JSON FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=?
            AND ACTION='ASSIGN_ORIGINAL' AND RESULT='SUCCEEDED' LIMIT 2 FOR UPDATE",[self::RESOURCE,$receipt['UUID_PAYMENT']],1);
        // A normally settled link follows the existing PaymentService replay.
        if($link['STATE']==='SETTLED'&&$events===[])return null;
        self::need($db->inTransaction()&&getenv('SIF_ENV')==='development'&&ManualLinkedRuntime::fenceEnabled()
            &&InvoicePaymentReservationGuard::isSettlingOn($db,$scope['uuid_factura'],$order));
        $lock=self::rows($db,'SELECT COALESCE(IS_USED_LOCK(?) = CONNECTION_ID(),0) AS OWNED',['sif:redsys:order:'.substr(hash('sha256',$order),0,40)],1);
        self::need((int)($lock[0]['OWNED']??0)===1);
        (new RedsysSignedCallbackEvidenceRepository())->assertWorkerMaySettle($db,$order);
        $signed=self::rows($db,'SELECT PAYLOAD_HASH,IMPORT,STATUS FROM redsys_signed_callback_evidence WHERE BINARY DS_ORDER=BINARY ? LIMIT 2 FOR UPDATE',[$order],1);
        self::need(count($signed)===1&&$signed[0]['STATUS']==='CAPTURED'&&$signed[0]['PAYLOAD_HASH']===$note['PAYLOAD_HASH']&&$signed[0]['IMPORT']===$payload['amount']);
        $uuid=$receipt['UUID_PAYMENT'];
        self::need(Links::uuid($uuid)&&$receipt['ESTAT']==='CONFIRMED'&&$receipt['TIPUS_MOVIMENT']==='CHARGE'&&$receipt['METODE']==='REDSYS'
            &&$receipt['SOURCE_CHANNEL']==='REDSYS'&&$receipt['DS_ORDER']===$order&&in_array($receipt['PROVIDER_REF'],[null,$order],true)
            &&$receipt['IDPAG']===null&&$receipt['IMPORT']===$payload['amount']&&substr((string)$receipt['DATA_MOVIMENT'],0,19)===substr($payload['movement_date'],0,19)
            &&preg_match('/^[a-f0-9]{64}$/D',(string)$receipt['PAYLOAD_HASH'])===1);
        // Require the original bank claim. Never convert a custody/return
        // case into a generic charge, even if its amount happens to match.
        $claims=self::rows($db,'SELECT RECEIPT_KEY,UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_KEY IN (?,?) ORDER BY RECEIPT_KEY FOR UPDATE',
            ['DS_ORDER|'.$order,'PROVIDER_REF|'.$order],2);
        self::need($claims!==[]&&$claims[0]['RECEIPT_KEY']==='DS_ORDER|'.$order&&array_unique(array_column($claims,'UUID_PAYMENT'))===[$uuid]);
        self::need(self::rows($db,'SELECT case_id FROM pending_refund_case WHERE origin_key=? LIMIT 1 FOR UPDATE',
            [hash('sha256',RedsysUnallocatedReceiptOwner::identity($order)['origin_key'],true)],1)===[]);
        self::need(self::rows($db,'SELECT UUID_CREDIT FROM credit_balance WHERE SOURCE_ID=? LIMIT 1 FOR UPDATE',[$uuid],1)===[]);
        $alloc=self::rows($db,'SELECT ID,UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA,ID LIMIT 501 FOR UPDATE',[$uuid]);
        $roots=self::rows($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=? ORDER BY UUID_MOVEMENT LIMIT 501 FOR UPDATE',[$uuid]);
        foreach($roots as $r){
            $u=$r['UUID_MOVEMENT'];
            self::need(self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement_provenance WHERE UUID_SOURCE_MOVEMENT=? OR UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$u,$u],1)===[]
                &&self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$u],1)===[]
                &&!LateDiscountFamilyReservedLotFence::isReserved($db,$u)
                &&self::rows($db,'SELECT case_id FROM pending_refund_lot WHERE lot_uuid=? AND reserved_cents>0 LIMIT 1 FOR UPDATE',[$u],1)===[]);
        }
        $state=self::plan($scope,$alloc,$roots);
        self::need(count($state['allocation_rows'])===$state['allocation_count']&&$state['max_order']<=2147483647-count($state['missing_roots'])-200);
        $owner=new self($db,$receipt,$scope,$intent,$note,$link,$payload,$state);
        if($link['STATE']==='SETTLED'){
            self::need(count($claims)===2&&$link['UUID_PAYMENT']===$uuid&&$state['append_allocation']===false&&$state['missing_roots']===[]
                &&count($events)===1);
            $stored=json_decode($events[0]['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
            self::need($owner->matchesJournal($stored,$events[0]['AFTER_HASH']));
        }else self::need($link['STATE']==='PENDING'&&$events===[]&&$link['UUID_PAYMENT']===null);
        return $owner;
    }

    public function uuid(PDO $db):string
    {
        self::need($db===$this->db&&$db->inTransaction()&&ManualLinkedRuntime::fenceEnabled()
            &&InvoicePaymentReservationGuard::isSettlingOn($db,$this->scope['uuid_factura'],$this->payload['ds_order']));
        return $this->receipt['UUID_PAYMENT'];
    }

    /** Optional exact exclusion is process local and tied to the same
     * signed receipt, not a caller-supplied UUID. Reconstruct the frozen
     * baseline from all OTHER receipts; WEB may already equal the target. */
    public function baseline(PDO $db,int $id,int $prior,array $web):array
    {
        $this->uuid($db);$amount=null;
        foreach($this->scope['members'] as $m)if($m['id_insc']===$id)$amount=$m['pending_cents'];
        self::need($amount!==null);
        $actual=ManualLinkedSettlementPolicy::cents($web['PAGAMENT']);
        self::need($actual===$prior||$actual===$prior+($this->state['funded_cents'][$id]??0)||$actual===$prior+$amount);
        $web['PAGAMENT']=InvoicePaymentLinkService::money($prior);
        return $web;
    }

    public function command(PDO $db):array
    {
        $uuid=$this->uuid($db);
        self::need($this->link['STATE']==='PENDING');
        $fresh=self::discover($db,$this->scope,$this->intent,$this->note,$this->link,$this->payload);
        self::need($fresh!==null&&$fresh->state===$this->state&&$fresh->receipt===$this->receipt);
        return ['uuid_payment'=>$uuid,'payload'=>$this->payload,'state'=>$this->state,'scope'=>$this->scope];
    }

    /** Stable key per signed member, distinct from an already present root.
     * Equal amounts do not make two separate tranches equivalent. */
    public function rootKey(PDO $db,array $root):string
    {
        $uuid=$this->uuid($db);
        self::need($this->link['STATE']==='PENDING'&&in_array($root,$this->state['missing_roots'],true));
        $key=sprintf('FUND|PAYMENT:%s|INV:%s|INSC:%d',$uuid,$this->scope['uuid_factura'],$root['id_insc']);
        if(!isset($this->state['existing_roots'][$root['id_insc']]))return $key;
        $ids=$this->state['existing_roots'][$root['id_insc']];sort($ids,SORT_STRING);
        return $key.'|R:'.substr(hash('sha256',implode('|',$ids)),0,24);
    }

    /** Narrow, process-local authorization for the additional physical
     * root. Callers cannot opt out of ordinary duplicate detection. */
    public function permitsAdditionalRoot(PDO $db,array $movement):bool
    {
        $part=['id_insc'=>$movement['id_insc'],'line_id'=>$movement['invoice_line_id'],'amount'=>$movement['amount']];
        self::need($this->uuid($db)===$movement['uuid_payment']&&$this->scope['uuid_factura']===$movement['uuid_factura']
            &&$movement['currency']==='EUR'&&$movement['uuid_operation']===null
            &&$movement['idempotency_key']===$this->rootKey($db,$part));
        return isset($this->state['existing_roots'][$part['id_insc']]);
    }

    public function proof(?array $state=null,bool $legacy=false,?array $retained=null):array
    {
        $state??=$this->state;
        self::need($state['append_allocation']===false&&$state['missing_roots']===[]);
        $base=['uuid_payment'=>$this->receipt['UUID_PAYMENT'],'payment_hash'=>$this->receipt['PAYLOAD_HASH'],
            'uuid_intent'=>$this->intent['UUID_INTENT'],'order'=>$this->payload['ds_order'],'notification_hash'=>$this->note['PAYLOAD_HASH'],
            'invoice'=>$this->scope['uuid_factura'],'link_version'=>(int)$this->link['VERSION_NO'],
            'scope_sha256'=>(new PayloadIdempotencyValidator())->calculateHash($this->scope)];
        if($legacy){
            self::need($state['allocation_count']===1);
            $roots=[];foreach($state['existing_roots'] as $id=>$ids){self::need(count($ids)===1);$roots[$id]=$ids[0];}
            return $base+['roots'=>$roots];
        }
        self::need(count($state['allocation_rows'])===$state['allocation_count']);
        self::need($retained!==null&&is_array($retained['allocations']??null)&&is_array($retained['roots']??null));
        self::assertRetained($retained,$state);
        return $base+['schema'=>'PARTIAL_TPV_ASSIGNMENT_V2','allocations'=>$state['allocation_rows'],'roots'=>$state['root_details'],'retained'=>$retained];
    }

    /** The signed completion is an append only: even on replay the audit
     * proves the retained physical identities and at most one delta per member. */
    private static function assertRetained(array $retained,array $final):void
    {
        $hash=new PayloadIdempotencyValidator();
        $old=$retained['allocations'];$new=$final['allocation_rows'];
        self::need(array_is_list($old)&&count($new)-count($old)>=0&&count($new)-count($old)<=1
            &&$hash->calculateHash($old)===$hash->calculateHash(array_slice($new,0,count($old))));
        foreach($retained['roots'] as $u=>$r)self::need(isset($final['root_details'][$u])
            &&$hash->calculateHash($r)===$hash->calculateHash($final['root_details'][$u]));
        $added=array_diff_key($final['root_details'],$retained['roots']);
        $members=array_column($added,'id_insc');
        self::need(count($members)===count(array_unique($members)));
    }

    private function matchesJournal(array $stored,string $digest):bool
    {
        $hash=new PayloadIdempotencyValidator();
        return hash_equals($digest,$hash->calculateHash($stored))
            &&hash_equals($digest,$hash->calculateHash($this->proof(null,!isset($stored['schema']),$stored['retained']??null)));
    }

    /** Re-read the immutable native evidence plus every physical row.
     * This is a read permission only; never authorizes another CHARGE.
     * A pending link can be seen only in the actual writer transaction. */
    public static function verifiedSplit(PDO $db,string $uuid,?string $invoice=null,bool $locked=true):?array
    {
        if(getenv('SIF_ENV')!=='development')return null;
        $lock=$locked&&$db->inTransaction()?' FOR UPDATE':'';
        $events=self::rows($db,"SELECT * FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=?
            AND ACTION='ASSIGN_ORIGINAL' AND RESULT='SUCCEEDED' LIMIT 2".$lock,[self::RESOURCE,$uuid],1);
        if($events===[])return null;
        $event=$events[0];$stored=json_decode($event['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        if(!isset($stored['schema']))return null; // V1 never supports splits.
        self::need($stored['schema']==='PARTIAL_TPV_ASSIGNMENT_V2'&&$stored['uuid_payment']===$uuid
            &&($invoice===null||$stored['invoice']===$invoice)&&$event['SOURCE_ENVIRONMENT']==='DEV'
            &&$event['SOURCE_CHANNEL']==='REDSYS'&&$event['ACTOR_TYPE']==='SYSTEM'&&$event['ACTOR_ID']==='REDSYS_WORKER'
            &&$event['REQUEST_ID']===$stored['uuid_intent']&&$event['CORRELATION_ID']===$stored['uuid_intent']);
        $order=$stored['order'];$invoice=$stored['invoice'];
        $intent=self::rows($db,'SELECT * FROM redsys_payment_intent WHERE UUID_INTENT=? LIMIT 2'.$lock,[$stored['uuid_intent']],1)[0]??null;
        $link=self::rows($db,'SELECT * FROM invoice_payment_link WHERE UUID_FACTURA=? LIMIT 2'.$lock,[$invoice],1)[0]??null;
        $receipt=self::rows($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? LIMIT 2'.$lock,[$uuid],1)[0]??null;
        $note=self::rows($db,'SELECT * FROM redsys_notifications WHERE BINARY DS_ORDER=BINARY ? AND PAYLOAD_HASH=? LIMIT 2'.$lock,
            [$order,$stored['notification_hash']],1)[0]??null;
        self::need($intent!==null&&$link!==null&&$receipt!==null&&$note!==null);
        $snapshot=json_decode($intent['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        $scope=$snapshot['invoice_collection']??[];$hash=new PayloadIdempotencyValidator();
        self::need($intent['SOURCE_TYPE']==='INVOICE_COLLECTION'&&$intent['SOURCE_ID']===$invoice&&$intent['DS_ORDER']===$order
            &&$intent['IDPAG']===null&&$intent['CURRENCY']==='EUR'&&$intent['STATUS']==='PENDING'
            &&($scope['uuid_factura']??null)===$invoice&&($snapshot['public_id']??null)===$link['PUBLIC_ID']
            &&($snapshot['link_version']??null)===(int)$link['VERSION_NO']&&$link['DS_ORDER']===$order
            &&$hash->calculateHash($scope)===$hash->calculateHash(json_decode($link['SCOPE_JSON'],true,32,JSON_THROW_ON_ERROR))
            &&$hash->calculateHash($scope)===$stored['scope_sha256']);
        $pending=$link['STATE']==='PENDING'&&$link['UUID_PAYMENT']===null
            &&$locked&&$db->inTransaction()&&InvoicePaymentReservationGuard::isSettlingOn($db,$invoice,$order);
        self::need($pending||($link['STATE']==='SETTLED'&&$link['UUID_PAYMENT']===$uuid));
        if(!$pending)self::need(count(self::rows($db,"SELECT UUID_FACTURA FROM invoice_payment_link_event WHERE UUID_FACTURA=? AND VERSION_NO=?
            AND ACTION_CODE='SETTLE' AND ACTOR_ID='REDSYS_WORKER' LIMIT 2".$lock,[$invoice,(int)$link['VERSION_NO']],1))===1);
        $amount=InvoicePaymentLinkService::money($scope['pending_cents']);
        self::need($receipt['TIPUS_MOVIMENT']==='CHARGE'&&$receipt['ESTAT']==='CONFIRMED'&&$receipt['METODE']==='REDSYS'
            &&$receipt['SOURCE_CHANNEL']==='REDSYS'&&$receipt['IDPAG']===null&&$receipt['DS_ORDER']===$order
            &&in_array($receipt['PROVIDER_REF'],[null,$order],true)&&$receipt['IMPORT']===$amount&&$intent['EXPECTED_AMOUNT']===$amount
            &&$note['STATUS']==='VALIDATED'&&(int)$note['SIGNATURE_VALID']===1&&$note['IDPAG']===null&&$note['IMPORT']===$amount
            &&(string)$note['TERMINAL']===(string)$intent['TERMINAL']&&(string)$note['CURRENCY_CODE']==='978');
        $signed=self::rows($db,'SELECT PAYLOAD_HASH,IMPORT,STATUS,RESPONSE_CODE FROM redsys_signed_callback_evidence WHERE BINARY DS_ORDER=BINARY ? LIMIT 2'.$lock,[$order],1);
        self::need(count($signed)===1&&$signed[0]['STATUS']==='CAPTURED'&&$signed[0]['PAYLOAD_HASH']===$note['PAYLOAD_HASH']&&$signed[0]['IMPORT']===$amount
            &&ctype_digit((string)$signed[0]['RESPONSE_CODE'])&&(int)$signed[0]['RESPONSE_CODE']<=99
            &&(string)$signed[0]['RESPONSE_CODE']===(string)$note['RESPONSE_CODE']);
        $claims=self::rows($db,'SELECT RECEIPT_KEY,UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_KEY IN (?,?) ORDER BY RECEIPT_KEY'.$lock,
            ['DS_ORDER|'.$order,'PROVIDER_REF|'.$order],2);
        self::need(count($claims)===2&&array_unique(array_column($claims,'UUID_PAYMENT'))===[$uuid]);
        $alloc=self::rows($db,'SELECT ID,UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA,ID LIMIT 501'.$lock,[$uuid]);
        $roots=self::rows($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=? ORDER BY UUID_MOVEMENT LIMIT 501'.$lock,[$uuid]);
        $state=self::plan($scope,$alloc,$roots);
        $owner=new self($db,$receipt,$scope,$intent,$note,$link,['ds_order'=>$order],$state);
        self::need($owner->matchesJournal($stored,$event['AFTER_HASH']));
        return $stored;
    }

    /** Fold physical allocation rows only after verifying their complete
     * per-receipt journal. The ordinary pure guard remains strict. */
    public static function canonicalAllocations(PDO $db,string $invoice,array $rows,bool $locked=true):array
    {
        $byReceipt=[];foreach($rows as $row)$byReceipt[$row['UUID_PAYMENT']][]=$row;
        $out=[];
        foreach($byReceipt as $uuid=>$group){
            if(count($group)===1){$out[]=$group[0];continue;}
            $proof=self::verifiedSplit($db,$uuid,$invoice,$locked);
            self::need($proof!==null&&count($proof['allocations'])===count($group));
            $out[]=self::foldVerified($group,$proof);
        }
        return $out;
    }

    public static function foldVerified(array $group,array $proof):array
    {
        $expected=[];foreach($proof['allocations'] as $a)$expected[(string)$a['id']]=$a['cents'];
        self::need(count($expected)===count($group)&&count($group)>1);
        $sum=0;foreach($group as $row){
            $id=(string)($row['ALLOCATION_ID']??'');$cents=self::cents($row['IMPORT_ASSIGNAT']??null);
            self::need(isset($expected[$id])&&$expected[$id]===$cents&&$row['UUID_PAYMENT']===$proof['uuid_payment']
                &&$row['TIPUS_MOVIMENT']==='CHARGE'&&$row['ESTAT']==='CONFIRMED'&&$row['TIPUS_ASSIGNACIO']==='INVOICE_PAYMENT');
            unset($expected[$id]);$sum+=$cents;
        }
        $row=$group[0];$row['IMPORT_ASSIGNAT']=InvoicePaymentLinkService::money($sum);
        $row['PAYMENT_ALLOCATION_COUNT']=1;
        return $row;
    }

    public function journal(PDO $db):void
    {
        $uuid=$this->uuid($db);
        $alloc=self::rows($db,'SELECT ID,UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA,ID LIMIT 501 FOR UPDATE',[$uuid]);
        $roots=self::rows($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=? ORDER BY UUID_MOVEMENT LIMIT 501 FOR UPDATE',[$uuid]);
        $final=self::plan($this->scope,$alloc,$roots);
        // Verify exact retained rows, one fiscal delta at most and one new
        // physical root per incomplete member. Audit the original identities.
        $before=$this->state;
        self::need(count($final['allocation_rows'])===count($before['allocation_rows'])+($before['append_allocation']?1:0)
            &&array_slice($final['allocation_rows'],0,count($before['allocation_rows']))===$before['allocation_rows']);
        if($before['append_allocation'])self::need(end($final['allocation_rows'])['cents']===$before['allocation_delta_cents']);
        foreach($before['root_details'] as $u=>$r)self::need(($final['root_details'][$u]??null)===$r);
        $added=array_diff_key($final['root_details'],$before['root_details']);
        self::need(count($added)===count($before['missing_roots']));
        foreach($before['missing_roots'] as $r){
            $matches=array_filter($added,static fn($x)=>$x['id_insc']===$r['id_insc']&&$x['line_id']===$r['line_id']
                &&$x['cents']===self::cents($r['amount']));
            self::need(count($matches)===1);
        }
        $proof=$this->proof($final,false,['allocations'=>$before['allocation_rows'],'roots'=>$before['root_details']]);
        (new SifAuditEventRepository())->append($db,['request_id'=>$this->intent['UUID_INTENT'],'correlation_id'=>$this->intent['UUID_INTENT'],
            'action'=>'ASSIGN_ORIGINAL','result'=>'SUCCEEDED','resource_type'=>self::RESOURCE,'resource_id'=>$this->receipt['UUID_PAYMENT'],
            'source_environment'=>'DEV','source_channel'=>'REDSYS','actor_type'=>'SYSTEM','actor_id'=>'REDSYS_WORKER',
            'reason_code'=>'MIXED_INVOICE_RECEIPT','after_hash'=>(new PayloadIdempotencyValidator())->calculateHash($proof),'changeset'=>$proof]);
    }
}
