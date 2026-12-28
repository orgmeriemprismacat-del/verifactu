<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\PrivatePaymentRecoveryAccess;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Repository\Uc004MultilineEconomicJournal;

/** Correct ONE erroneous materialized migration assignment against the already
 * correct immutable physical lot. This is not a bank refund, compensation,
 * change of payer, fiscal correction or transfer of funds. A prior allocation
 * row is archived in the append-only SIF audit in the same commit before
 * moving its active pointer. Native journals, consumed roots and specialists
 * are intentionally not remapped by this narrowly scoped owner. */
final class ManualMigratedAllocationCorrection
{
    private const RESOURCE='MIGRATED_ALLOCATION_CORRECTION';
    private const ACTION='REALLOCATE_MIGRATED_ASSIGNMENT';
    private static function need(bool $ok):void
    {if(!$ok)throw SifException::conflict('No uniquely proven unconsumed migrated assignment correction');}
    private static function rows(PDO $db,string $sql,array $args):array
    {return InvoicePaymentLinkService::rows($db,$sql,$args);}
    private static function hash(array $v):string{return (new PayloadIdempotencyValidator())->calculateHash($v);}
    private static function money(string $v):int{return ManualLinkedSettlementPolicy::cents($v);}

    /** No operator-selected destination: derive it from a single original
     * cash lot already directly bound to an original F1 line. */
    public static function correction(array $payment,array $allocation,array $lot,int $anchor):array
    {
        $uuid=$payment['UUID_PAYMENT']??null;$from=$allocation['UUID_FACTURA']??null;$to=$lot['UUID_FACTURA']??null;
        $amount=self::money($payment['IMPORT']??'0.00');
        self::need(is_string($uuid)&&is_string($from)&&is_string($to)&&$from!==$to&&$amount>0
            &&($payment['SOURCE_CHANNEL']??null)==='MIGRACIO'&&($payment['TIPUS_MOVIMENT']??null)==='CHARGE'
            &&($payment['ESTAT']??null)==='CONFIRMED'&&($payment['METODE']??null)==='REDSYS'
            &&($allocation['UUID_PAYMENT']??null)===$uuid&&($lot['UUID_PAYMENT']??null)===$uuid
            &&($allocation['TIPUS_ASSIGNACIO']??null)==='INVOICE_PAYMENT'
            &&self::money($allocation['IMPORT_ASSIGNAT']??'0.00')===$amount
            &&self::money($lot['IMPORT']??'0.00')===$amount&&($lot['MOVEMENT_TYPE']??null)==='EXTERNAL_ALLOCATION'
            &&($lot['CURRENCY']??null)==='EUR'&&(int)($lot['ID_INSC_DESTI']??0)===$anchor
            &&$anchor>0&&(int)($lot['ID_FACTURA_LINIA']??0)>0
            &&($lot['ID_INSC_ORIGEN']??null)===null&&($lot['UUID_CREDIT']??null)===null
            &&($lot['REVERSES_UUID_MOVEMENT']??null)===null);
        return ['from'=>$from,'to'=>$to,'amount_cents'=>$amount,'uuid_payment'=>$uuid,'row_id'=>(int)$allocation['ID']];
    }

    private static function payment(PDO $db,string $order,bool $locked):array
    {
        $aliases=ManualIndependentHistoricalAuthorization::aliases($order);
        $args=ctype_digit($order)?$aliases:[strtoupper($order)];
        $condition=ctype_digit($order)?'DS_ORDER IN ('.implode(',',array_fill(0,count($args),'?')).')':'UPPER(DS_ORDER)=?';
        $r=self::rows($db,"SELECT * FROM payment_transaction WHERE ($condition) LIMIT 2".($locked?' FOR UPDATE':''),$args);
        self::need(count($r)===1&&$r[0]['SOURCE_CHANNEL']==='MIGRACIO'&&$r[0]['METODE']==='REDSYS'
            &&$r[0]['TIPUS_MOVIMENT']==='CHARGE'&&$r[0]['ESTAT']==='CONFIRMED'&&(int)$r[0]['IDPAG']>0
            &&preg_match('/^[a-f0-9]{64}$/D',(string)$r[0]['PAYLOAD_HASH'])===1);
        return $r[0];
    }
    private static function audit(PDO $db,string $uuid):?array
    {
        $r=self::rows($db,'SELECT ACTOR_ID,CHANGESET_JSON FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND ACTION=? AND RESULT=? LIMIT 2 FOR UPDATE',
            [self::RESOURCE,$uuid,self::ACTION,'SUCCEEDED']);
        self::need(count($r)<=1);
        return $r===[]?null:['actor'=>$r[0]['ACTOR_ID'],'record'=>json_decode($r[0]['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR)];
    }
    private static function enabled(array $config):bool
    {return ManualWorkspaceHistoricalReceiptCommand::enabled($config);}
    public static function run(PDO $db,PDO $web,array $cfg,array $actor,int $anchor,string $order,bool $apply,?string $fingerprint):array
    {
        PrivatePaymentRecoveryAccess::assertAllowed($actor);
        ManualLinkedCollectionCommand::authorize($db,$cfg,$actor,false);
        TransitionalBusinessRuntime::assertDatabase($db,'sif');TransitionalBusinessRuntime::assertDatabase($web,'web');
        if(!ManualLinkedRuntime::fenceEnabled()||!SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled()
            ||($apply&&!self::enabled($cfg)))throw SifException::unavailable('Historical assignment correction terminal disabled');
        $alias=ManualExternalTpvReceipt::acquireAliasLock($db,$order);
        try{$lock=RedsysOrderCriticalSection::acquire($db,$order);try{
            $original=self::payment($db,$order,false);$idpag=(int)$original['IDPAG'];
            return CourseCancellationIngressFence::withIdpag($db,$web,$idpag,static function()use($db,$web,$cfg,$actor,$anchor,$order,$apply,$fingerprint,$original,$idpag):array{
                return (new TransactionRunner($db))->run(static function(PDO $tx)use($web,$cfg,$actor,$anchor,$order,$apply,$fingerprint,$original,$idpag):array{
                    SensitiveDiscountPaymentFence::lockAndAssertIds($tx,[$anchor]);
                    TransitionalProjectionIngress::assertNoForeignOwner($tx,$anchor);
                    (new TransitionalEnrollmentPaymentProjection())->assertNoPending($tx,[$anchor]);
                    $p=self::payment($tx,$order,true);self::need($p===$original);
                    $uuid=$p['UUID_PAYMENT'];
                    $a=self::rows($tx,'SELECT * FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY ID LIMIT 2 FOR UPDATE',[$uuid]);
                    $lots=self::rows($tx,'SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=? ORDER BY ID LIMIT 2 FOR UPDATE',[$uuid]);
                    self::need(count($a)===1&&count($lots)===1&&(int)$lots[0]['ID_INSC_DESTI']===$anchor);
                    if(($prior=self::audit($tx,$uuid))!==null){
                        $j=$prior['record'];self::need($prior['actor']===$actor['actor_id']&&($j['payment_hash']??null)===$p['PAYLOAD_HASH']
                            &&($j['anchor']??null)===$anchor&&($j['after_allocation']??null)===$a[0]
                            &&(!$apply||is_string($fingerprint)&&hash_equals($j['fingerprint'],$fingerprint)));
                        (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($tx,$uuid);
                        return ['ok'=>true,'status'=>'CORRECTION_COMMITTED','uuid_payment'=>$uuid,'invoices'=>[$j['plan']['from'],$j['plan']['to']]];
                    }
                    $plan=self::correction($p,$a[0],$lots[0],$anchor);
                    // An independently confirmed physical DS_ORDER must own
                    // the sole original CHARGE. Do not repair a native intent.
                    $claim=self::rows($tx,"SELECT UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_TYPE='DS_ORDER' AND RECEIPT_VALUE=? FOR UPDATE",[$p['DS_ORDER']]);
                    self::need(count($claim)===1&&$claim[0]['UUID_PAYMENT']===$uuid);
                    $receipt=(new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator()))->findByExternalReceipt($tx,
                        array_filter(['ds_order'=>$p['DS_ORDER'],'provider_ref'=>$p['PROVIDER_REF'],'reference'=>$p['REFERENCIA_BANCARIA']],static fn($v)=>is_string($v)&&$v!==''),true);
                    self::need($receipt!==null&&$receipt['UUID_PAYMENT']===$uuid);
                    ManualExternalTpvReceipt::assertNoLateBankEvidence($tx,$p['DS_ORDER']);
                    ManualExternalTpvReceipt::assertNotReserved($tx,$p['DS_ORDER'],is_string($p['REFERENCIA_BANCARIA'])&&$p['REFERENCIA_BANCARIA']!==''?$p['REFERENCIA_BANCARIA']:null);
                    Uc023ManualCommercialSnapshotProducer::assertNoIntent($tx,$anchor,$idpag,true);
                    $w=self::rows($web,'SELECT ID,IDPAG,TIPUS_INSC,DNI,TIPUS_DESC,USOC_PAYMENT_MODEL,CAST(PAGAMENT AS CHAR) AS PAID,CAST(A_PAGAR AS CHAR) AS NET,FACTURA_RELACIONADA FROM inscripcions WHERE IDPAG=? LIMIT 2',[$idpag]);
                    self::need(count($w)===1&&(int)$w[0]['ID']===$anchor&&$w[0]['TIPUS_INSC']==='I'&&(int)$w[0]['TIPUS_DESC']!==4
                        &&trim((string)$w[0]['USOC_PAYMENT_MODEL'])===''&&self::money($w[0]['PAID'])===$plan['amount_cents']
                        &&self::money($w[0]['NET'])>=$plan['amount_cents']);
                    self::need(count(self::rows($tx,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE ID_INSC_DESTI=? OR ID_INSC_ORIGEN=? LIMIT 2 FOR UPDATE',[$anchor,$anchor]))===1);
                    self::need(self::rows($tx,'SELECT ID FROM enrollment_fund_movement_provenance WHERE UUID_MOVEMENT=? OR UUID_SOURCE_MOVEMENT=? LIMIT 1 FOR UPDATE',[$lots[0]['UUID_MOVEMENT'],$lots[0]['UUID_MOVEMENT']])===[]);
                    $ids=[$plan['from'],$plan['to']];sort($ids,SORT_STRING);$headers=[];$frozen=[];
                    foreach($ids as $f){
                        InvoicePaymentReservationGuard::assertAvailable($tx,$f);
                        self::need(Uc004MultilineEconomicJournal::discover($tx,$f)===null);
                        $h=InvoicePaymentLinkService::one($tx,'SELECT UUID_FACTURA,TOTAL,TIPUS_FACTURA,ESTAT_FACTURA,BILLING_NIF_CIF,DATA_PAGAMENT,ESTAT_COBRAMENT,SOURCE_CHANNEL FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$f]);
                        self::need($h!==null&&$h['TIPUS_FACTURA']==='F1'&&$h['ESTAT_FACTURA']==='ISSUED'&&$h['SOURCE_CHANNEL']==='MIGRACIO'&&self::money($h['TOTAL'])>=$plan['amount_cents']);
                        $doc=(new InvoiceDocumentSnapshotRepository())->loadFrozen($tx,$f);
                        self::need(FiscalRecipientIdentificationBoundary::toAeatIdentifier($doc['payload']['billing'])===['NIF'=>$w[0]['DNI']]&&$h['BILLING_NIF_CIF']===$w[0]['DNI']);
                        $rels=self::rows($tx,"SELECT SOURCE_TYPE,SOURCE_ID,IDPAG,FACTURA_RELACIONADA,DS_ORDER FROM fact_rels WHERE UUID_FACTURA=? ORDER BY ID FOR UPDATE",[$f]);
                        $members=array_values(array_filter($rels,static fn($r)=>$r['SOURCE_TYPE']==='INSCRIPCIO'));
                        self::need(count($members)===1&&(int)$members[0]['SOURCE_ID']===$anchor&&(int)$members[0]['IDPAG']===$idpag);
                        foreach($rels as $rel){
                            self::need(($rel['IDPAG']===null||(int)$rel['IDPAG']===$idpag)
                                &&($rel['DS_ORDER']===null||$rel['DS_ORDER']===''||($f===$plan['to']&&$rel['DS_ORDER']===$p['DS_ORDER'])));
                        }
                        // No changed WEB invoice pointer or downstream fiscal,
                        // credit, payment or commercial ownership is allowed.
                        if($f===$plan['to']&&(int)($w[0]['FACTURA_RELACIONADA']??0)>0)
                            self::need(in_array((string)$w[0]['FACTURA_RELACIONADA'],array_map('strval',array_column($rels,'FACTURA_RELACIONADA')),true));
                        self::need(self::rows($tx,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? OR UUID_FACTURA_RECTIFICATIVA=? LIMIT 1 FOR UPDATE',[$f,$f])===[]
                            &&self::rows($tx,'SELECT UUID_CREDIT FROM credit_balance WHERE UUID_FACTURA_ORIGEN=? OR UUID_FACTURA_RECTIFICATIVA=? LIMIT 1 FOR UPDATE',[$f,$f])===[]
                            &&self::rows($tx,'SELECT UUID_OPERATION FROM commercial_operation WHERE UUID_FACTURA=? OR UUID_PAYMENT=? LIMIT 1 FOR UPDATE',[$f,$uuid])===[]);
                        $alloc=self::rows($tx,'SELECT * FROM payment_allocation WHERE UUID_FACTURA=? ORDER BY ID LIMIT 2 FOR UPDATE',[$f]);
                        self::need($alloc===($f===$plan['from']?$a:[]));
                        $headers[$f]=$h;$frozen[$f]=$doc['record']['hash'];
                    }
                    $line=InvoicePaymentLinkService::one($tx,'SELECT UUID_FACTURA,SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia WHERE ID=? FOR UPDATE',[(int)$lots[0]['ID_FACTURA_LINIA']]);
                    self::need($line!==null&&$line['UUID_FACTURA']===$plan['to']&&$line['SOURCE_TYPE']==='INSCRIPCIO'&&(int)$line['SOURCE_ID']===$anchor&&self::money($line['TOTAL'])>=$plan['amount_cents']);
                    $calc=new PaymentStatusCalculator();$from=$headers[$plan['from']];$to=$headers[$plan['to']];
                    $oldState=$calc->calculate($from['TOTAL'],$p['IMPORT'],'0.00');$newState=$calc->calculate($to['TOTAL'],$p['IMPORT'],'0.00');
                    self::need($from['ESTAT_COBRAMENT']===$oldState&&$to['ESTAT_COBRAMENT']==='PENDING'&&$to['DATA_PAGAMENT']===null
                        &&($oldState==='PAID'?$from['DATA_PAGAMENT']===$p['DATA_MOVIMENT']:$from['DATA_PAGAMENT']===null));
                    $hash=self::hash([$p,$a,$lots,$headers,$frozen,$w,$plan]);
                    if(!$apply)return ['ok'=>true,'status'=>'CORRECTION_PREVIEW','execution_available'=>self::enabled($cfg),'fingerprint'=>$hash,
                        'uuid_payment'=>$uuid,'amount'=>$p['IMPORT'],'allocations'=>[['uuid_factura'=>$plan['from'],'amount'=>$p['IMPORT'],'compatible'=>false],['uuid_factura'=>$plan['to'],'amount'=>$p['IMPORT'],'compatible'=>true]]];
                    self::need(is_string($fingerprint)&&hash_equals($hash,$fingerprint));
                    $after=$a[0];$after['UUID_FACTURA']=$plan['to'];$command=(new UuidGenerator())->generate();
                    (new SifAuditEventRepository())->append($tx,['request_id'=>$command,'correlation_id'=>$command,'action'=>self::ACTION,'result'=>'SUCCEEDED',
                        'resource_type'=>self::RESOURCE,'resource_id'=>$uuid,'source_environment'=>'DEV','source_channel'=>'INTRANET','actor_type'=>'HUMAN','actor_id'=>$actor['actor_id'],
                        'reason_code'=>'MIGRATED_POINTER_DIFFERS_FROM_ORIGINAL_LOT','before_snapshot'=>$a[0],'after_snapshot'=>$after,
                        'changeset'=>['fingerprint'=>$hash,'anchor'=>$anchor,'payment_hash'=>$p['PAYLOAD_HASH'],'plan'=>$plan,'before_allocation'=>$a[0],
                            'after_allocation'=>$after,'previous_invoice_status'=>$headers,'fiscal_hashes'=>$frozen,'original_lot'=>$lots[0]]]);
                    InvoicePaymentLinkService::execute($tx,'UPDATE payment_allocation SET UUID_FACTURA=? WHERE ID=? AND UUID_PAYMENT=? AND UUID_FACTURA=?',
                        [$plan['to'],$plan['row_id'],$uuid,$plan['from']],1);
                    InvoicePaymentLinkService::execute($tx,"UPDATE factura SET ESTAT_COBRAMENT='PENDING',DATA_PAGAMENT=NULL WHERE UUID_FACTURA=?",[$plan['from']],1);
                    InvoicePaymentLinkService::execute($tx,'UPDATE factura SET ESTAT_COBRAMENT=?,DATA_PAGAMENT=? WHERE UUID_FACTURA=?',
                        [$newState,$newState==='PAID'?$p['DATA_MOVIMENT']:null,$plan['to']],1);
                    (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($tx,$uuid);
                    self::need(self::rows($tx,'SELECT * FROM payment_allocation WHERE UUID_PAYMENT=? FOR UPDATE',[$uuid])===[$after]
                        &&self::payment($tx,$order,true)===$p
                        &&self::rows($tx,'SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=? FOR UPDATE',[$uuid])===$lots);
                    return ['ok'=>true,'status'=>'CORRECTION_COMMITTED','uuid_payment'=>$uuid,'invoices'=>[$plan['from'],$plan['to']]];
                });
            });
        }finally{RedsysOrderCriticalSection::release($db,$lock);}}finally{RedsysOrderCriticalSection::release($db,$alias);}
    }
}
