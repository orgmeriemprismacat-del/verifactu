<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialEntitlementRepository;
use Prisma\Sif\Repository\LegacyGiftSnapshotRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository;

/** UC017 remaining balance on its original F1. No enrollment allocation
 * and no second gift purchase/intention. Only the original gift lock. */
final class GiftInvoiceLinkScope
{
    public const KIND='REGAL_BALANCE';

    public static function discover(PDO $db,string $invoice):?int
    {
        $rows=InvoicePaymentLinkService::rows($db,"SELECT SOURCE_ID FROM fact_rels WHERE UUID_FACTURA=? AND SOURCE_TYPE='REGAL'",[$invoice]);
        if(!$rows)return null;
        if(count($rows)!==1||!preg_match('/^[1-9][0-9]{0,9}$/D',(string)$rows[0]['SOURCE_ID'])||(int)$rows[0]['SOURCE_ID']>2147483647)
            throw SifException::conflict('Invalid gift fiscal source');
        return (int)$rows[0]['SOURCE_ID'];
    }

    public static function locked(PDO $db,int $id,callable $run):array
    {
        if($db->inTransaction())throw SifException::conflict('Gift invoice lock requires committed reads');
        $lock='uc017_gift_intent_'.$id;
        $q=InvoicePaymentLinkService::one($db,'SELECT GET_LOCK(?,5) AS acquired',[$lock]);
        if((int)($q['acquired']??0)!==1)throw SifException::unavailable('Gift invoice source lock unavailable');
        try{return $run();}
        finally{
            $r=InvoicePaymentLinkService::one($db,'SELECT RELEASE_LOCK(?) AS released',[$lock]);
            if((int)($r['released']??0)!==1)throw SifException::unavailable('Gift invoice lock release uncertain');
        }
    }

    private static function gift(PDO $web,int $id):array
    {
        $gift=(new LegacyGiftSnapshotRepository())->loadById($web,$id,true)['gift'];
        $usage=InvoicePaymentLinkService::one($web,'SELECT USAT FROM regal WHERE ID=?',[$id]);
        if(!$usage||!in_array($usage['USAT'],[0,'0',null,''],true))throw SifException::conflict('Gift already used or ambiguous');
        return $gift;
    }

    public static function readLocked(PDO $db,PDO $web,string $invoice,int $id):array
    {
        if(!$db->inTransaction()||$db===$web||$web->inTransaction()||self::discover($db,$invoice)!==$id)
            throw SifException::conflict('Gift invoice identity changed');
        SignedDeniedGiftIntentRetirement::assertSourceLock($db,$id);
        $gift=self::gift($web,$id);
        $total=$gift['IMPORT'];
        $owner=ManualWorkspaceSpecialistCommand::giftCollectOwner($db,$id,$invoice,$total,$gift,true);
        $rels=InvoicePaymentLinkService::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID FROM fact_rels WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        if(count($rels)!==1||$rels[0]['SOURCE_TYPE']!=='REGAL'||(int)$rels[0]['SOURCE_ID']!==$id)
            throw SifException::conflict('Gift fiscal relation is not exclusive');
        $ref=trim((string)($gift['FACT_REL']??''));
        if(!in_array($ref,['','0'],true)){
            $r=InvoicePaymentLinkService::one($db,"SELECT FACTURA_RELACIONADA FROM fact_rels WHERE UUID_FACTURA=? AND SOURCE_TYPE='REGAL' AND SOURCE_ID=? FOR UPDATE",[$invoice,(string)$id]);
            if((string)($r['FACTURA_RELACIONADA']??'')!==$ref)throw SifException::conflict('Gift WEB fiscal reference differs');
        }
        $f=InvoicePaymentLinkService::one($db,'SELECT ESTAT_COBRAMENT FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        if(!$f||(!ManualExternalTpvInvoiceReceipt::ownsScope($db)&&$f['ESTAT_COBRAMENT']!=='PARTIAL')||!in_array($f['ESTAT_COBRAMENT'],['PENDING','PARTIAL'],true))throw SifException::conflict('Gift invoice is not partially paid');
        $b=$owner['balance'];
        foreach($b['receipt_ids'] as $receipt){
            $joint=ManualExternalTpvInvoiceReceipt::entityScope($db,$receipt,$invoice,self::KIND);
            if(InvoicePaymentLinkService::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT=?'.($joint!==null?' AND UUID_FACTURA=?':'').' LIMIT 1 FOR UPDATE',$joint!==null?[$receipt,$invoice]:[$receipt]))
                throw SifException::conflict('Gift receipt must not fund an enrollment');
        }
        $scope=['uuid_factura'=>$invoice,'kind'=>self::KIND,'gift_id'=>$id,'uuid_operation'=>$owner['uuid'],
            'gift_code_hash'=>hash('sha256',$gift['CODI']),'gift_total'=>$total,'gift_receipt_ids'=>$b['receipt_ids'],
            'pending_cents'=>ManualLinkedSettlementPolicy::cents($b['pending']),'members'=>[]];
        self::plan($scope,ManualExternalTpvInvoiceReceipt::ownsScope($db));
        return $scope+['replacement_preflight_ready'=>true,'partial_coverage'=>false,'uncovered_cents'=>0];
    }

    public static function plan(array $s,bool $external=false):array
    {
        $id=$s['gift_id']??null;$invoice=$s['uuid_factura']??null;$op=$s['uuid_operation']??null;
        $total=ManualLinkedSettlementPolicy::cents($s['gift_total']??null);$pending=$s['pending_cents']??null;
        $uuid=static fn($u)=>is_string($u)&&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$u);
        if(($s['kind']??null)!==self::KIND||($s['members']??null)!==[]||!is_int($id)||$id<1||$id>2147483647
            ||!$uuid($invoice)||!$uuid($op)||!preg_match('/^[a-f0-9]{64}$/D',(string)($s['gift_code_hash']??''))
            ||!is_int($pending)||$pending<=0||($external?$pending>$total:$pending>=$total)||!is_array($s['gift_receipt_ids']??null)
            ||!array_is_list($s['gift_receipt_ids'])||(!$external&&!$s['gift_receipt_ids'])||(($pending===$total)!==($s['gift_receipt_ids']===[]))||count($s['gift_receipt_ids'])>199)
            throw SifException::conflict('Gift residual coverage invalid');
        $last='';foreach($s['gift_receipt_ids'] as $r){
            if(!$uuid($r)||strcmp($r,$last)<=0)throw SifException::conflict('Gift previous receipts are ambiguous');
            $last=$r;
        }
        return [['uuid_factura'=>$invoice,'amount'=>InvoicePaymentLinkService::money($pending),'allocation_type'=>'INVOICE_PAYMENT']];
    }

    /** Browser may choose only a positive exact-cent amount within the
     * server-side frozen balance. Old snapshots continue to pay the whole remainder. */
    public static function requestedCents(array $scope,?string $amount):int
    {
        self::plan($scope);
        if($amount===null)return $scope['pending_cents'];
        try{$c=ManualLinkedSettlementPolicy::cents($amount);}catch(\DomainException){
            throw SifException::validation('Invalid gift installment amount');
        }
        if($c<=0||$c>$scope['pending_cents'])throw SifException::validation('Gift installment exceeds remaining balance');
        return $c;
    }

    public static function chargePlan(array $snapshot):array
    {
        $scope=$snapshot['invoice_collection']??[];
        $plan=self::plan($scope);
        $c=$snapshot['gift_charge_cents']??$scope['pending_cents'];
        if(!is_int($c)||$c<=0||$c>$scope['pending_cents'])throw SifException::conflict('Invalid frozen gift charge');
        $plan[0]['amount']=InvoicePaymentLinkService::money($c);
        return $plan;
    }

    /** Rotation is allowed only after durable receipt and complete callback ACK.
     * The old version is retained in the append-only event and signed intent. */
    public static function assertPriorVersion(PDO $db,array $link,array $intent,array $snapshot,array $receipt):void
    {
        $version=$snapshot['link_version']??null;
        if(!is_int($version)||$version<1||$version>(int)$link['VERSION_NO']||$link['PUBLIC_ID']!==($snapshot['public_id']??null)
            ||$intent['SOURCE_ID']!==$link['UUID_FACTURA']||in_array($receipt['UUID_PAYMENT'],$snapshot['invoice_collection']['gift_receipt_ids']??[],true))
            throw SifException::conflict('Gift previous link identity differs');
        $suffix=$db->inTransaction()?' FOR UPDATE':'';
        $events=InvoicePaymentLinkService::rows($db,"SELECT ACTION_CODE,ACTOR_ID FROM invoice_payment_link_event WHERE UUID_FACTURA=? AND VERSION_NO=? AND ACTION_CODE IN ('START','SETTLE') ORDER BY ID".$suffix,[$link['UUID_FACTURA'],$version]);
        $job=InvoicePaymentLinkService::one($db,'SELECT STATUS,UUID_PAYMENT,UUID_FACTURA,NOTIFICATION_ID FROM redsys_callback_queue WHERE UUID_INTENT=?'.$suffix,[$intent['UUID_INTENT']]);
        $note=InvoicePaymentLinkService::one($db,'SELECT ID FROM redsys_notifications WHERE BINARY DS_ORDER=BINARY ?'.$suffix,[$intent['DS_ORDER']]);
        self::assertVersionProof($events,$job,$note,$link['UUID_FACTURA'],$receipt['UUID_PAYMENT']);
    }

    public static function assertVersionProof(array $events,?array $job,?array $note,string $invoice,string $receipt):void
    {
        if($events!==[['ACTION_CODE'=>'START','ACTOR_ID'=>'INVOICE_LINK'],['ACTION_CODE'=>'SETTLE','ACTOR_ID'=>'REDSYS_WORKER']]
            ||!$job||!$note||($job['STATUS']??null)!=='PROCESSED'||($job['UUID_PAYMENT']??null)!==$receipt
            ||($job['UUID_FACTURA']??null)!==$invoice||!isset($job['NOTIFICATION_ID'],$note['ID'])||(string)$job['NOTIFICATION_ID']!==(string)$note['ID'])
            throw SifException::conflict('Previous gift card receipt has not been fully reconciled');
    }

    public static function assertRotatable(PDO $db,array $link,array $scope):void
    {
        if(($scope['kind']??null)!==self::KIND||$scope['pending_cents']<=0||$link['STATE']!=='SETTLED')
            throw SifException::conflict('Gift link has no remaining balance');
        $i=(new RedsysPaymentIntentRepository())->findByDsOrder($db,$link['DS_ORDER'],true);
        $p=InvoicePaymentLinkService::one($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$link['UUID_PAYMENT']]);
        if(!$i||!$p||!in_array($p['UUID_PAYMENT'],$scope['gift_receipt_ids'],true))
            throw SifException::conflict('Gift previous receipt not in remaining scope');
        $snapshot=json_decode($i['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        self::assertSettledCard($db,$link['UUID_FACTURA'],$p);
        self::assertPriorVersion($db,$link,$i,$snapshot,$p);
    }

    /** Exact signed receipt and its durable custody. No reconstructed bank
     * date or coercion of a full original REGAL intent into an installment. */
    private static function signed(PDO $db,array $intent,string $order,string $invoice,array $snapshot, array $link,bool $archived=false):array
    {
        $s=$snapshot['invoice_collection']??[];$plan=self::chargePlan($snapshot);
        $hash=new PayloadIdempotencyValidator();
        $note=InvoicePaymentLinkService::one($db,'SELECT * FROM redsys_notifications WHERE BINARY DS_ORDER=BINARY ? FOR UPDATE',[$order]);
        $proof=InvoicePaymentLinkService::one($db,'SELECT DS_ORDER FROM redsys_signed_callback_evidence WHERE BINARY DS_ORDER=BINARY ? FOR UPDATE',[$order]);
        if(!$proof||!$note||$s['uuid_factura']!==$invoice||$intent['SOURCE_TYPE']!==InvoicePaymentLinkService::SOURCE
            ||$intent['SOURCE_ID']!==$invoice||$intent['DS_ORDER']!==$order||$intent['IDPAG']!==null||$intent['CURRENCY']!=='EUR'
            ||$intent['STATUS']!=='PENDING'||$intent['EXPECTED_AMOUNT']!==$plan[0]['amount']
            ||$link['UUID_FACTURA']!==$invoice||$link['PUBLIC_ID']!==($snapshot['public_id']??null)
            ||(!$archived&&($link['DS_ORDER']!==$order||!in_array($link['STATE'],['PENDING','SETTLED'],true)||(int)$link['VERSION_NO']!==($snapshot['link_version']??null)))
            ||$hash->calculateHash($snapshot)!==$hash->calculateHash(json_decode($intent['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR))
            ||(!$archived&&$hash->calculateHash($s)!==$hash->calculateHash(json_decode($link['SCOPE_JSON'],true,32,JSON_THROW_ON_ERROR)))
            ||$note['STATUS']!=='VALIDATED'||(int)$note['SIGNATURE_VALID']!==1||$note['IDPAG']!==null
            ||$note['IMPORT']!==$intent['EXPECTED_AMOUNT']||(string)$note['TERMINAL']!==(string)$intent['TERMINAL']||(string)$note['CURRENCY_CODE']!=='978')
            throw SifException::conflict('Gift installment signed evidence differs');
        (new RedsysSignedCallbackEvidenceRepository())->assertWorkerMaySettle($db,$order);
        $date=(new ConfirmedRedsysReceiptDate())->fromNotification($note);
        if($date===null)throw SifException::conflict('Gift installment lacks signed receipt date');
        return ['date'=>$date,'amount'=>$intent['EXPECTED_AMOUNT']];
    }

    public static function assertSettledCard(PDO $db,string $invoice,array $row):void
    {
        $order=$row['DS_ORDER']??null;
        if(!is_string($order)||!preg_match('/^[0-9]{12}$/D',$order))throw SifException::conflict('Gift card receipt order invalid');
        $link=InvoicePaymentLinkService::one($db,'SELECT * FROM invoice_payment_link WHERE UUID_FACTURA=?',[$invoice]);
        $i=(new RedsysPaymentIntentRepository())->findByDsOrder($db,$order);
        if(!$link||!$i)
            throw SifException::conflict('Gift card receipt is not owned by its settled invoice link');
        $s=json_decode($i['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        $archived=is_int($s['link_version']??null)&&$s['link_version']<(int)$link['VERSION_NO'];
        if($archived)self::assertPriorVersion($db,$link,$i,$s,$row);
        elseif($link['STATE']!=='SETTLED'||$link['UUID_PAYMENT']!==$row['UUID_PAYMENT'])
            throw SifException::conflict('Gift card receipt not linked to settled version');
        $proof=self::signed($db,$i,$order,$invoice,$s,$link,$archived);
        if($proof['date']!==substr($row['DATA_MOVIMENT'],0,19)||$proof['amount']!==$row['IMPORT'])
            throw SifException::conflict('Gift card receipt date or amount differs');
    }

    public static function completeExternal(PDO $db,PDO $web,array $scope,string $payment,string $order,string $actor):void
    {
        $invoice=$scope['uuid_factura'];$id=$scope['gift_id'];
        if(!ManualExternalTpvInvoiceReceipt::activeGift($db,$invoice,$order))throw SifException::conflict('Gift external owner unavailable');
        SignedDeniedGiftIntentRetirement::assertSourceLock($db,$id);
        $gift=self::gift($web,$id);
        if(hash('sha256',$gift['CODI'])!==$scope['gift_code_hash']||$gift['IMPORT']!==$scope['gift_total'])
            throw SifException::conflict('Gift external identity changed');
        $balance=GiftValidityPolicy::manualInstallmentEvidence($db,$invoice,$scope['gift_total']);
        if(!in_array($payment,$balance['receipt_ids'],true)||array_diff($scope['gift_receipt_ids'],$balance['receipt_ids'])||count($balance['receipt_ids'])!==count($scope['gift_receipt_ids'])+1)
            throw SifException::conflict('Gift external receipt set differs');
        if($balance['pending']==='0.00'){
            $ent=(new GiftEntitlementIssuerService(new UuidGenerator(),new CommercialEntitlementRepository(new UuidGenerator())))
                ->issue($db,$gift,['uuid_factura'=>$invoice,'uuid_payment'=>$payment],$order,'RECONCILIATION',$actor,true,true,false,true);
            if($ent['uuid_operation']!==$scope['uuid_operation']||$ent['expires_at']!==$balance['expires_at'])
                throw SifException::conflict('Gift external purchase right differs');
        }
        if(self::gift($web,$id)!==$gift)throw SifException::conflict('Gift WEB identity changed before commit');
    }

    public static function settle(PDO $db,PDO $web,PaymentService $payments,string $order,array $snapshot):array
    {
        $scope=$snapshot['invoice_collection'];$alloc=self::chargePlan($snapshot);$invoice=$scope['uuid_factura'];$id=$scope['gift_id'];
        return self::locked($db,$id,fn()=>InvoicePaymentReservationGuard::duringVerifiedSettlement($db,$invoice,$order,function()use($db,$web,$payments,$order,$snapshot,$scope,$alloc,$invoice,$id):array{
            if(!$db->beginTransaction())throw SifException::unavailable('Gift receipt transaction unavailable');
            try{
                $f=InvoicePaymentLinkService::one($db,'SELECT NUM_VISIBLE FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
                $link=InvoicePaymentLinkService::one($db,'SELECT * FROM invoice_payment_link WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
                $i=(new RedsysPaymentIntentRepository())->findByDsOrder($db,$order,true);
                if(!$f||!$link||!$i)throw SifException::conflict('Gift card receipt owner missing');
                // A previously reconciled version may be recovered without
                // attempting another payment or touching a newer reservation.
                if(is_int($snapshot['link_version']??null)&&$snapshot['link_version']<(int)$link['VERSION_NO']){
                    $prior=InvoicePaymentLinkService::one($db,"SELECT * FROM payment_transaction WHERE BINARY DS_ORDER=BINARY ? AND ESTAT='CONFIRMED' AND TIPUS_MOVIMENT='CHARGE' AND METODE='REDSYS' FOR UPDATE",[$order]);
                    if(!$prior)throw SifException::conflict('Previous gift receipt missing');
                    self::assertSettledCard($db,$invoice,$prior);
                    self::signed($db,$i,$order,$invoice,$snapshot,$link,true);
                    $a=InvoicePaymentLinkService::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? FOR UPDATE',[$prior['UUID_PAYMENT']]);
                    if(!InvoicePaymentReservationGuard::matchesMultiAllocation($alloc,$a)||$prior['IDPAG']!==null)
                        throw SifException::conflict('Previous gift receipt allocation differs');
                    SignedDeniedGiftIntentRetirement::assertSourceLock($db,$id);
                    if(!$db->commit())throw SifException::unavailable('Gift receipt replay uncertain');
                    return ['ok'=>true,'idempotency_reused'=>true,'uuid_payment'=>$prior['UUID_PAYMENT'],'uuid_factura'=>$invoice,'num_visible'=>$f['NUM_VISIBLE'],'no_new_invoice'=>true,'invoice_collection_idpags'=>[],'invoice_collection_kind'=>self::KIND,'invoice_allocations'=>$alloc];
                }
                $proof=self::signed($db,$i,$order,$invoice,$snapshot,$link);
                if($link['STATE']==='PENDING'){
                    $current=self::readLocked($db,$web,$invoice,$id);
                    InvoicePaymentLinkService::assertScope($link,$current);
                    $gift=self::gift($web,$id);
                    if(hash('sha256',$gift['CODI'])!==$scope['gift_code_hash']||$gift['IMPORT']!==$scope['gift_total'])
                        throw SifException::conflict('Gift WEB identity changed');
                }
                $payload=['idempotency_key'=>'PAYMENT|REDSYS|INVOICE:'.$order,'movement_type'=>'CHARGE',
                    'method'=>'REDSYS','source_channel'=>'REDSYS','amount'=>$proof['amount'],'movement_date'=>$proof['date'],
                    'provider_ref'=>$order,'ds_order'=>$order,'idpag'=>null,'allocations'=>$alloc,'enrollment_allocations'=>[]];
                $created=$payments->registerPaymentInTransaction($db,$payload);
                $payment=$created['uuid_payment'];
                if($link['STATE']==='PENDING'){
                    if(($created['idempotency_reused']??null)!==false)throw SifException::conflict('Gift receipt already exists without custody');
                    InvoicePaymentLinkService::execute($db,"UPDATE invoice_payment_link SET STATE='SETTLED',UUID_PAYMENT=? WHERE UUID_FACTURA=? AND STATE='PENDING' AND DS_ORDER=?",[$payment,$invoice,$order],1);
                    InvoicePaymentLinkService::event($db,$invoice,(int)$link['VERSION_NO'],'SETTLE','REDSYS_WORKER');
                    $balance=GiftValidityPolicy::manualInstallmentEvidence($db,$invoice,$scope['gift_total']);
                    if(ManualLinkedSettlementPolicy::cents($balance['pending'])!==$scope['pending_cents']-ManualLinkedSettlementPolicy::cents($proof['amount'])||array_diff($scope['gift_receipt_ids'],$balance['receipt_ids'])||count($balance['receipt_ids'])!==count($scope['gift_receipt_ids'])+1)
                        throw SifException::conflict('Gift completion receipt set differs');
                    $ent=null;
                    if($balance['pending']==='0.00')$ent=(new GiftEntitlementIssuerService(new UuidGenerator(),new CommercialEntitlementRepository(new UuidGenerator())))
                        ->issue($db,$gift,['uuid_factura'=>$invoice,'uuid_payment'=>$payment],$order,'REDSYS','redsys-gift-balance',true,true,true);
                    $fresh=self::gift($web,$id);
                    if($fresh['CODI']!==$gift['CODI']||$fresh['IMPORT']!==$gift['IMPORT']||$fresh['CCURS']!==$gift['CCURS'])
                        throw SifException::conflict('Gift WEB identity changed before commit');
                    if($ent!==null&&($ent['uuid_operation']!==$scope['uuid_operation']||$ent['expires_at']!==$balance['expires_at']))
                        throw SifException::conflict('Gift completion right differs');
                }else{
                    if($payment!==$link['UUID_PAYMENT']||($created['idempotency_reused']??null)!==true)throw SifException::conflict('Gift receipt replay differs');
                    $balance=GiftValidityPolicy::manualInstallmentEvidence($db,$invoice,$scope['gift_total']);
                    $ent=InvoicePaymentLinkService::one($db,'SELECT UUID_ENTITLEMENT,EXPIRES_AT FROM commercial_entitlement WHERE ORIGIN_UUID_OPERATION=? FOR UPDATE',[$scope['uuid_operation']]);
                    if(($balance['pending']==='0.00'&&(!$ent||$ent['EXPIRES_AT']!==$balance['expires_at']))||($balance['pending']!=='0.00'&&$ent))throw SifException::conflict('Gift receipt replay lacks original right');
                }
                SignedDeniedGiftIntentRetirement::assertSourceLock($db,$id);
                if(!$db->commit())throw SifException::unavailable('Gift receipt commit uncertain');
                return $created+['uuid_factura'=>$invoice,'num_visible'=>$f['NUM_VISIBLE'],'no_new_invoice'=>true,
                    'invoice_collection_idpags'=>[],'invoice_collection_kind'=>self::KIND,'invoice_allocations'=>$alloc];
            }finally{if($db->inTransaction())$db->rollBack();}
        }));
    }
}
