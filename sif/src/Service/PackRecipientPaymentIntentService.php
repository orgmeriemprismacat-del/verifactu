<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

/** Dedicated one-recipient-per-payment consumer of the signed PACK API. */
final class PackRecipientPaymentIntentService
{
    public function __construct(private RedsysPaymentIntentService $intents){}
    public static function assertEnabled(PDO $db):void
    {
        if (!(new SharedReceiptRuntimePolicy())->enabled()
            || getenv('SIF_UC088_RECIPIENT_CHECKOUT_ENABLED')!=='1'
            || getenv('SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED')!=='1') throw SifException::conflict('UC088 recipient checkout is disabled');
        (new SharedReceiptRuntimePolicy())->assertDevelopmentDatabase($db);
    }
    public function create(PDO $db,array $input):array
    {
        self::assertEnabled($db);
        if($db->inTransaction())throw SifException::conflict('UC088 intent creation owns its transaction');
        $idpag=filter_var($input['idpag']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if(!is_int($input['source_id']??null)&&!is_string($input['source_id']??null))throw SifException::validation('Invalid UC088 PACK identity');
        if(!is_int($input['idpag']??null)&&!is_string($input['idpag']??null))$idpag=false;
        $packId=filter_var($input['source_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $snapshot=$input['snapshot']??null;$amount=$input['expected_amount']??null;$raw=$input['billing_confirmation']??null;
        if($idpag===false||$packId===false
            || (string)$idpag!==(string)$input['idpag'] || (string)$packId!==(string)$input['source_id']
            || !is_string($input['ds_order']??null)||preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$input['ds_order'])!==1
            || ($input['source_type']??null)!=='PACK'||($input['currency']??'EUR')!=='EUR'
            || !is_string($input['terminal']??null)||preg_match('/^[0-9]{1,3}$/D',$input['terminal'])!==1
            || !is_string($amount)||preg_match('/^(?:0|[1-9][0-9]{0,8})\.[0-9]{2}$/D',$amount)!==1
            || $amount==='0.00'||!is_array($snapshot)||!is_array($raw)
            || array_key_exists('uc088_scope',$snapshot)||array_key_exists('confirmed_billing',$snapshot))throw SifException::validation('Invalid UC088 PACK intent input');
        $confirmation=PackRecipientCheckoutBinding::normalize($snapshot,$raw,$idpag,$packId,$amount);
        $records=new RedsysPaymentIntentRepository();$stager=new PackPaymentCommercialStager(new UuidGenerator());
        $db->beginTransaction();
        try{
            $q=$db->prepare('SELECT UUID_OPERATION FROM commercial_operation WHERE IDEMPOTENCY_KEY=? FOR UPDATE');
            $q->execute(['UC015|PACK_PAYMENT|IDPAG:'.$idpag.'|PACK:'.$packId]);$operation=$q->fetchColumn();
            if(!is_string($operation)){
                $total=0;foreach($snapshot['items'] as $item){$v=$item['inscription']['TOTAL']??null;if(!is_string($v)||preg_match('/^(?:0|[1-9][0-9]{0,8})\.[0-9]{2}$/D',$v)!==1)throw SifException::validation('UC088 commercial price invalid');$total+=(int)substr($v,0,-3)*100+(int)substr($v,-2);}
                $staged=$stager->stage($db,$snapshot,$idpag,intdiv($total,100).'.'.str_pad((string)($total%100),2,'0',STR_PAD_LEFT),(string)($input['created_by']??''));
                $operation=$staged['uuid_operation'];
            }
            $this->assertRetiredOrdersStillUnpaid($db,$operation,$idpag,$packId);
            // One unresolved bank attempt for the WHOLE commercial IDPAG.
            // UC112 remains the sole authority for verified unpaid retirement.
            $pending=$records->findUnnotifiedByIdpag($db,'PACK',$idpag,true,true);
            if(count($pending)>1)throw SifException::conflict('UC088 multiple pending bank orders require reconciliation');
            if($pending!==[]){
                $existing=$pending[0];$stored=json_decode($existing['SNAPSHOT_JSON'],true,64,JSON_THROW_ON_ERROR);
                if(($stored['uc088_scope']['version']??null)!==1||$existing['SOURCE_ID']!==(string)$packId
                    || $existing['EXPECTED_AMOUNT']!==$amount||$existing['TERMINAL']!==$input['terminal']
                    || ($stored['operation']['uuid']??null)!==$operation
                    || ($stored['uc088_scope']['inscription_ids']??null)!==$confirmation['recipient_payment_scope']['inscription_ids']
                    || PackRecipientCheckoutBinding::canonical($stored['confirmed_billing']??null)!==PackRecipientCheckoutBinding::canonical($confirmation['billing'])
                    || PackRecipientCheckoutBinding::canonical($stored['declared_payer']??null)!==PackRecipientCheckoutBinding::canonical($confirmation['payer'])
                    || PackRecipientCheckoutBinding::canonical($stored['confirmed_pack_scope']??null)!==PackRecipientCheckoutBinding::canonical($confirmation['pack_scope']))throw SifException::conflict('UC088 pending receipt differs from new checkout');
                $this->intents->assertNoBankEvidenceForPackReuse($db,$existing);
                $db->commit();return ['uuid_intent'=>$existing['UUID_INTENT'],'ds_order'=>$existing['DS_ORDER'],
                    'idpag'=>$idpag,'source_type'=>'PACK','source_id'=>(string)$packId,'expected_amount'=>$amount,
                    'currency'=>$existing['CURRENCY'],'terminal'=>$existing['TERMINAL'],'status'=>$existing['STATUS'],
                    'idempotency_reused'=>true,'uuid_operation'=>$operation];
            }
            $q=$db->prepare("SELECT i.DS_ORDER FROM redsys_payment_intent i JOIN redsys_notifications n ON n.DS_ORDER=i.DS_ORDER
                LEFT JOIN payment_transaction p ON p.DS_ORDER=i.DS_ORDER AND p.TIPUS_MOVIMENT='CHARGE' AND p.ESTAT='CONFIRMED'
                WHERE i.IDPAG=? AND p.UUID_PAYMENT IS NULL LIMIT 1 FOR UPDATE");$q->execute([$idpag]);
            if($q->fetchColumn()!==false)throw SifException::conflict('UC088 prior bank callback must be reconciled');
            (new PackRecipientCheckoutBinding())->bindLocked($db,$operation,$idpag,$confirmation);
            $frozen=$snapshot;$frozen['operation']=['uuid'=>$operation];
            $frozen['confirmed_billing']=$confirmation['billing'];$frozen['declared_payer']=$confirmation['payer'];
            $frozen['billing_confirmed_at']=$confirmation['confirmed_at'];$frozen['confirmed_pack_scope']=$confirmation['pack_scope'];
            $frozen['payment']=['idpag'=>$idpag,'amount'=>$amount];
            $frozen['uc088_scope']=['version'=>1]+$confirmation['recipient_payment_scope'];
            $scope=new PackRecipientSettlementScope($frozen);
            $scope->assertCheckoutBalances($db,$operation);
            $route=$scope->prepareRoute($db,$operation,$input['ds_order'],'ON_RECEIPT');
            if(is_string($route['new_invoice_amount'])){
                // Run the same fiscal builder/validator BEFORE offering Redsys.
                $built=$scope->buildInvoice($scope->lockCommercialCoverage($db,$operation,$idpag),$route);
                $payload=(new InvoicePayloadValidator())->validate([
                    'idempotency_key'=>$route['invoice_idempotency_key'],'series'=>'A','type'=>'F1',
                    'source_type'=>'PACK','source_channel'=>'REDSYS','created_by'=>'uc088-preflight',
                    'billing'=>$confirmation['billing'],'totals'=>$built['totals'],'lines'=>$built['lines'],
                    'shared_net_line_links'=>$built['shared_net_line_links'],'uuid_operation'=>$operation,
                ]);
                (new SharedInstallmentFiscalLinkPolicy())->validate($payload);
            }
            SharedDeclaredPayerIdentityPolicy::classify($confirmation['payer']['document']);
            $command=$input;$command['snapshot']=$frozen;$command['idpag']=$idpag;
            $intent=$this->intents->create($db,$command);
            $q=$db->prepare('UPDATE commercial_operation SET UUID_INTENT=COALESCE(UUID_INTENT,?) WHERE UUID_OPERATION=?');$q->execute([$intent['uuid_intent'],$operation]);
            $db->commit();return $intent+['uuid_operation'=>$operation];
        }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }
    private function assertRetiredOrdersStillUnpaid(PDO $db,string $operation,int $idpag,int $packId): void
    {
        $q=$db->prepare("SELECT r.* FROM redsys_verified_intent_retirement r
            JOIN redsys_payment_intent i ON i.UUID_INTENT=r.UUID_INTENT
            WHERE i.IDPAG=? AND i.SOURCE_TYPE='PACK' ORDER BY r.UUID_INTENT FOR UPDATE");
        $q->execute([$idpag]);
        $records=new RedsysPaymentIntentRepository();$utc=new \DateTimeZone('UTC');
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $proof){
            $intent=$records->findByUuid($db,$proof['UUID_INTENT'],true);
            $verified=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$proof['BANK_VERIFIED_AT'],$utc);
            $expiry=$intent===null?false:\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',(string)$intent['EXPIRES_AT'],$utc);
            if($intent===null || $intent['STATUS']!=='CANCELLED' || $proof['UUID_OPERATION']!==$operation
                || $proof['DS_ORDER']!==$intent['DS_ORDER'] || (string)$proof['IDPAG']!==(string)$idpag
                || $proof['SOURCE_TYPE']!=='PACK' || $proof['SOURCE_ID']!==(string)$packId
                || $intent['SOURCE_ID']!==(string)$packId
                || $proof['SNAPSHOT_SHA256']!==hash('sha256',$intent['SNAPSHOT_JSON'])
                || preg_match('/^[a-f0-9]{64}$/D',$proof['BANK_EVIDENCE_SHA256'])!==1
                || trim($proof['BANK_REFERENCE'])==='' || trim($proof['VERIFIED_BY'])===''
                || !$verified || $verified->format('Y-m-d H:i:s')!==$proof['BANK_VERIFIED_AT']
                || !$expiry || $expiry->format('Y-m-d H:i:s')!==$intent['EXPIRES_AT']
                || $verified<$expiry || $verified>new \DateTimeImmutable('now',$utc)){
                throw SifException::conflict('UC088 bank retirement proof changed or is incomplete');
            }
            $this->intents->assertNoBankEvidenceForRetiredPackOrder($db,$intent);
        }
    }

}
