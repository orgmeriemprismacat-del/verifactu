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

    /** Pure comparison. Existing roots are immutable and may be reused only
     * for the very same signed member, line and amount. New roots are whole
     * missing members, never an arbitrary reassignment or duplicate. */
    public static function plan(array $scope,array $allocations,array $roots):array
    {
        $parts=RedsysInvoiceCollectionHandler::plan($scope);
        self::need(!isset($scope['kind'])&&count($scope['members'])>1&&empty($scope['partial_coverage'])&&empty($scope['fiscal_document']));
        $invoice=$scope['uuid_factura'];$amount=InvoicePaymentLinkService::money($scope['pending_cents']);
        $expected=[];foreach($scope['members'] as $m)if($m['pending_cents']>0)$expected[$m['id_insc']]=[
            'id_insc'=>$m['id_insc'],'line_id'=>$m['line_id'],'amount'=>InvoicePaymentLinkService::money($m['pending_cents'])];
        self::need(count($parts)===count($expected)&&$expected!==[]);
        $allocation=['UUID_FACTURA'=>$invoice,'IMPORT_ASSIGNAT'=>$amount,'TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT'];
        self::need($allocations===[]||$allocations===[$allocation]);
        $seen=[];$movements=[];
        foreach($roots as $r){
            $id=(int)$r['ID_INSC_DESTI'];$e=$expected[$id]??null;$u=$r['UUID_MOVEMENT']??null;
            self::need($e!==null&&Links::uuid($u)&&!isset($seen[$id])&&!isset($movements[$u])
                &&$r['UUID_FACTURA']===$invoice&&(int)$r['ID_FACTURA_LINIA']===$e['line_id']&&$r['IMPORT']===$e['amount']
                &&$r['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION'&&$r['CURRENCY']==='EUR'&&$r['ID_INSC_ORIGEN']===null
                &&$r['UUID_CREDIT']===null&&$r['REVERSES_UUID_MOVEMENT']===null&&$r['SOURCE_UUID_FACTURA']===null&&$r['DESTINATION_UUID_FACTURA']===null);
            $seen[$id]=$u;$movements[$u]=true;
        }
        ksort($seen,SORT_NUMERIC);
        return ['append_allocation'=>$allocations===[],'existing_roots'=>$seen,'missing_roots'=>array_values(array_diff_key($expected,$seen))];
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
            &&InvoicePaymentReservationGuard::isSettlingInvoice($scope['uuid_factura'],$order));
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
        $alloc=self::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA,ID LIMIT 501 FOR UPDATE',[$uuid]);
        $roots=self::rows($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=? ORDER BY UUID_MOVEMENT LIMIT 501 FOR UPDATE',[$uuid]);
        foreach($roots as $r){
            $u=$r['UUID_MOVEMENT'];
            self::need(self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement_provenance WHERE UUID_SOURCE_MOVEMENT=? OR UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$u,$u],1)===[]
                &&self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$u],1)===[]
                &&!LateDiscountFamilyReservedLotFence::isReserved($db,$u)
                &&self::rows($db,'SELECT case_id FROM pending_refund_lot WHERE lot_uuid=? AND reserved_cents>0 LIMIT 1 FOR UPDATE',[$u],1)===[]);
        }
        $state=self::plan($scope,$alloc,$roots);
        $owner=new self($db,$receipt,$scope,$intent,$note,$link,$payload,$state);
        if($link['STATE']==='SETTLED'){
            self::need(count($claims)===2&&$link['UUID_PAYMENT']===$uuid&&$state['append_allocation']===false&&$state['missing_roots']===[]
                &&count($events)===1&&$events[0]['AFTER_HASH']===$owner->digest()
                &&(new PayloadIdempotencyValidator())->calculateHash(json_decode($events[0]['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR))===$owner->digest());
        }else self::need($link['STATE']==='PENDING'&&$events===[]&&$link['UUID_PAYMENT']===null);
        return $owner;
    }

    public function uuid(PDO $db):string
    {
        self::need($db===$this->db&&$db->inTransaction()&&ManualLinkedRuntime::fenceEnabled()
            &&InvoicePaymentReservationGuard::isSettlingInvoice($this->scope['uuid_factura'],$this->payload['ds_order']));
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
        self::need($actual===$prior||$actual===$prior+$amount);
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

    public function proof(?array $state=null):array
    {
        $state??=$this->state;
        self::need($state['append_allocation']===false&&$state['missing_roots']===[]);
        return ['uuid_payment'=>$this->receipt['UUID_PAYMENT'],'payment_hash'=>$this->receipt['PAYLOAD_HASH'],
            'uuid_intent'=>$this->intent['UUID_INTENT'],'order'=>$this->payload['ds_order'],'notification_hash'=>$this->note['PAYLOAD_HASH'],
            'invoice'=>$this->scope['uuid_factura'],'link_version'=>(int)$this->link['VERSION_NO'],
            'scope_sha256'=>(new PayloadIdempotencyValidator())->calculateHash($this->scope),'roots'=>$state['existing_roots']];
    }
    private function digest():string{return (new PayloadIdempotencyValidator())->calculateHash($this->proof());}

    public function journal(PDO $db):void
    {
        $uuid=$this->uuid($db);
        $alloc=self::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA,ID LIMIT 501 FOR UPDATE',[$uuid]);
        $roots=self::rows($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=? ORDER BY UUID_MOVEMENT LIMIT 501 FOR UPDATE',[$uuid]);
        $proof=$this->proof(self::plan($this->scope,$alloc,$roots));
        (new SifAuditEventRepository())->append($db,['request_id'=>$this->intent['UUID_INTENT'],'correlation_id'=>$this->intent['UUID_INTENT'],
            'action'=>'ASSIGN_ORIGINAL','result'=>'SUCCEEDED','resource_type'=>self::RESOURCE,'resource_id'=>$this->receipt['UUID_PAYMENT'],
            'source_environment'=>'DEV','source_channel'=>'REDSYS','actor_type'=>'SYSTEM','actor_id'=>'REDSYS_WORKER',
            'reason_code'=>'MIXED_INVOICE_RECEIPT','after_hash'=>(new PayloadIdempotencyValidator())->calculateHash($proof),'changeset'=>$proof]);
    }
}
