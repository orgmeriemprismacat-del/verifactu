<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\{ManualInvoiceSpecialistReader,LegacyGiftSnapshotRepository,LegacyUsocSnapshotRepository,UsocFinancingCaseRepository,UsocStudentInvoiceLinkRepository,InvoiceDocumentSnapshotRepository,FiscalSequenceRepository,InvoiceRepository,PaymentRepository,ManualPaymentInvoiceRepository,PaymentActionEventRepository,SifAuditEventRepository};

/** DEV specialist workspace. Read previews never reserve or authorize money.
 * USOC writes delegate to the native owners. REGAL full purchases use the
 * same invoice transaction for the commercial owner and entitlement. */
final class ManualWorkspaceSpecialistCommand
{
    public const RESOURCE='MANUAL_SPECIALIST_COMMAND';
    private static function uuid(mixed $v):bool
    {return is_string($v)&&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$v)===1;}
    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        if(!$q||!$q->execute($args))throw SifException::unavailable('Specialist observation unavailable');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }
    private static function one(PDO $db,string $sql,array $args):?array
    {
        $r=self::rows($db,$sql,$args);
        if(count($r)>1)throw SifException::conflict('Ambiguous specialist evidence');
        return $r[0]??null;
    }
    private static function roles(array $actor,array $allowed):bool
    {
        return (bool)array_intersect(array_map('strtoupper',array_map('trim',$actor['roles']??[])),
            array_map('strtoupper',array_map('trim',$allowed)));
    }
    private static function authorize(PDO $db,array $cfg,array $actor):void
    {
        ManualLinkedCollectionCommand::authorize($db,$cfg,$actor,false);
        if(($cfg['env']??null)!=='development'||getenv('SIF_ENV')!=='development')throw SifException::unavailable('Specialist workspace DEV only');
    }
    private static function canWrite(array $cfg,array $actor,string $operation,string $kind='USOC'):bool
    {
        if($kind==='REGAL')return in_array($operation,['ISSUE','COLLECT'],true)&&ManualLinkedRuntime::devWriteEnabled('SPECIALIST',$cfg)
            &&self::roles($actor,(array)($cfg['invoice_issue']['write_roles']??[]))
            &&self::roles($actor,(array)($cfg['payments']['reconcile_roles']??[]));
        return ManualLinkedRuntime::devWriteEnabled('SPECIALIST',$cfg)
            &&self::roles($actor,(array)($cfg['usoc']['manage_roles']??[]))
            &&($operation==='ISSUE'
                ?self::roles($actor,(array)($cfg['invoice_issue']['write_roles']??[]))
                :self::roles($actor,(array)($cfg['payments']['reconcile_roles']??[])));
    }
    private static function scope(PDO $db,PDO $web,string $kind,int $id):array
    {
        $items=(new ManualInvoiceSpecialistReader())->read($web,$db,[['kind'=>$kind,'id'=>$id]]);
        if(count($items)!==1)throw SifException::conflict('Specialist scope unavailable');
        return $items[0];
    }
    /** Read or lock the existing staged commercial owner, not a second gift.
     * Any TPV history must be resolved by its original bank owner. */
    private static function giftOwner(PDO $db,int $id,string $net,bool $locked=false):?array
    {
        $suffix=$locked?' FOR UPDATE':'';
        RedsysGiftPaymentIntentService::assertNoCoveredPurchase($db,$id);
        $op=self::one($db,"SELECT UUID_OPERATION, IDEMPOTENCY_KEY, STATUS, NET_AMOUNT, CURRENCY, UUID_FACTURA, UUID_PAYMENT, UUID_INTENT
            FROM commercial_operation WHERE SOURCE_TYPE='REGAL' AND SOURCE_ID=? AND OPERATION_TYPE='GIFT_PURCHASE' LIMIT 2".$suffix,[(string)$id]);
        if(!$op){(new SignedDeniedGiftIntentRetirement())->assertAllRetired($db,$id,null);return null;}
        if(!self::uuid($op['UUID_OPERATION'])||$op['STATUS']!=='READY_FOR_PAYMENT'||$op['NET_AMOUNT']!==$net
            ||$op['IDEMPOTENCY_KEY']!=='GIFT|PURCHASE|REGAL:'.$id||$op['CURRENCY']!=='EUR'||$op['UUID_FACTURA']!==null||$op['UUID_PAYMENT']!==null||$op['UUID_INTENT']!==null
            ||self::rows($db,"SELECT UUID_ENTITLEMENT FROM commercial_entitlement WHERE ORIGIN_UUID_OPERATION=? LIMIT 1".$suffix,[$op['UUID_OPERATION']]))
            throw SifException::conflict('Original gift owner or bank history requires reconciliation');
        (new SignedDeniedGiftIntentRetirement())->assertAllRetired($db,$id,$op['UUID_OPERATION']);
        $line=self::one($db,"SELECT UUID_LINE,NET_AMOUNT,PRODUCT_TYPE FROM commercial_operation_line WHERE UUID_OPERATION=? LIMIT 2".$suffix,[$op['UUID_OPERATION']]);
        if(!$line||!self::uuid($line['UUID_LINE'])||$line['NET_AMOUNT']!==$net||$line['PRODUCT_TYPE']!=='REGAL')
            throw SifException::conflict('Original gift commercial line differs');
        return ['uuid'=>$op['UUID_OPERATION'],'line_uuid'=>$line['UUID_LINE']];
    }
    /** Existing full fiscal gift coverage, not a new gift or a second F1.
     * Pending rights, original bank attempts and adjustments remain fenced. */
    public static function giftCollectOwner(PDO $db,int $id,string $invoice,string $net,array $gift,bool $locked=false):array
    {
        $suffix=$locked?' FOR UPDATE':'';
        $op=self::one($db,"SELECT UUID_OPERATION,UUID_FACTURA,UUID_PAYMENT,UUID_INTENT,STATUS,NET_AMOUNT,CURRENCY,IDEMPOTENCY_KEY,PRICE_SNAPSHOT_JSON
            FROM commercial_operation WHERE SOURCE_TYPE='REGAL' AND SOURCE_ID=? AND OPERATION_TYPE='GIFT_PURCHASE' LIMIT 2".$suffix,[(string)$id]);
        if(!$op||$op['UUID_FACTURA']!==$invoice||$op['STATUS']!=='INVOICED'||$op['NET_AMOUNT']!==$net||$op['CURRENCY']!=='EUR'
            ||$op['IDEMPOTENCY_KEY']!=='GIFT|PURCHASE|REGAL:'.$id||$op['UUID_PAYMENT']!==null
            ||self::rows($db,'SELECT UUID_ENTITLEMENT FROM commercial_entitlement WHERE ORIGIN_UUID_OPERATION=? LIMIT 1'.$suffix,[$op['UUID_OPERATION']]))
            throw SifException::conflict('Gift invoice has no unpaid original commercial owner');
        GiftFirstCardInstallment::assertOriginalHistory($db,$id,$invoice,$op['UUID_INTENT'],$locked);
        $price=json_decode($op['PRICE_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        if(($price['legacy_gift_id']??null)!==$id||($price['face_value']??null)!==$net
            ||($price['gift_code_hash']??null)!==hash('sha256',(string)($gift['CODI']??''))
            ||trim((string)($gift['CODI']??''))===''||($price['legacy_course_code']??null)!==(strtoupper(trim((string)($gift['CCURS']??'GIFT')))?:'GIFT'))
            throw SifException::conflict('Original gift price or code differs');
        $f=self::one($db,'SELECT TOTAL,TIPUS_FACTURA,TIPUS_SERIE,ESTAT_FACTURA FROM factura WHERE UUID_FACTURA=?'.$suffix,[$invoice]);
        if(!$f||$f['TOTAL']!==$net||$f['TIPUS_FACTURA']!=='F1'||$f['TIPUS_SERIE']!=='A'||$f['ESTAT_FACTURA']!=='ISSUED'
            ||self::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1'.$suffix,[$invoice]))
            throw SifException::conflict('Gift invoice has changed');
        $lines=self::rows($db,"SELECT fl.UUID_FACTURA,l.LINKED_AMOUNT FROM commercial_operation_line col
            JOIN operation_line_invoice_link l ON l.UUID_LINE=col.UUID_LINE JOIN factura_linia fl ON fl.ID=l.FACTURA_LINE_ID
            WHERE col.UUID_OPERATION=? AND l.LINK_TYPE='MATERIALISED_AS'".$suffix,[$op['UUID_OPERATION']]);
        if(count($lines)!==1||$lines[0]['UUID_FACTURA']!==$invoice||$lines[0]['LINKED_AMOUNT']!==$net)
            throw SifException::conflict('Gift original fiscal line unavailable');
        return ['uuid'=>$op['UUID_OPERATION'],'balance'=>GiftValidityPolicy::manualInstallmentEvidence($db,$invoice,$net)];
    }

    private static function case(PDO $db,int $id):array
    {
        $r=self::one($db,'SELECT * FROM usoc_financing_case WHERE ID_INSC=? LIMIT 2',[$id]);
        if(!$r||!self::uuid($r['UUID_STUDENT_INVOICE']??null)|| (int)$r['IDPAG']<1)
            throw SifException::conflict('Original USOC case unavailable');
        return $r;
    }
    private static function invoice(PDO $db,string $kind,int $id,?array $case):array
    {
        $r=self::one($db,"SELECT DISTINCT f.UUID_FACTURA FROM factura f JOIN fact_rels r ON r.UUID_FACTURA=f.UUID_FACTURA
            WHERE r.SOURCE_TYPE=? AND r.SOURCE_ID=? AND f.ESTAT_FACTURA='ISSUED' AND f.TIPUS_FACTURA='F1'
            AND (r.RELATION_TYPE='USOC_ENTITY' OR ?='REGAL') LIMIT 2",[$kind==='REGAL'?'REGAL':'INSCRIPCIO',$id,$kind]);
        if(!$r||($kind==='USOC'&&$r['UUID_FACTURA']!==($case['UUID_ENTITY_INVOICE']??null)))
            throw SifException::conflict('Original specialist invoice unavailable');
        return (new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$r['UUID_FACTURA']);
    }
    private static function transfer(array $collection):array
    {
        $c=ManualLinkedSettlementPolicy::request($collection);
        if($c['mode']!=='TRANSFER')throw SifException::validation('Original bank transfer required');
        return ['amount'=>$c['amount'],'movement_date'=>$c['date'],'method'=>'TRANSFERENCIA','reference'=>$c['reference'],'bank'=>$c['bank']];
    }
    private function prepare(PDO $db,PDO $web,array $cfg,array $actor,string $kind,int $id,string $operation,array $billing,array $collection,?ManualExternalTpvFirstIssue $external=null):array
    {
        self::authorize($db,$cfg,$actor);
        $scope=self::scope($db,$web,$kind,$id);
        $student=$kind==='USOC'&&$scope['state']==='STUDENT_INSTALLMENT';
        $case=$kind==='USOC'&&!$student?self::case($db,$id):null;
        if($external!==null){
            if($operation!=='ISSUE'||$collection!==['mode'=>'NONE'])throw SifException::conflict('External first issue requires its private scope');
            $external->specialistScope($kind,$id,$student,$kind==='REGAL'?null:($student?(int)(ManualUsocStudentInstallment::observe($db,$web,$id)['snapshot']['payment']['idpag']??0):(int)$case['IDPAG']));
        }
        $input=[];$frozen=null;$giftCollection=null;$studentEvidence=null;
        if($operation==='ISSUE'){
            $billing=CourseBillingConfirmationPolicy::normalizeBilling($billing);
            if($kind==='REGAL'){
                if($scope['state']!=='AWAITING_PAYMENT_EVIDENCE')throw SifException::conflict('Gift requires original payment evidence');
                $input=($external===null?self::transfer($collection):$external->paymentInput())+['manual_billing_confirmation'=>['gift_id'=>$id,'billing'=>$billing],'created_by'=>$actor['actor_id']];
                $snapshot=(new LegacyGiftSnapshotRepository())->loadById($web,$id,true);
                $owner=self::giftOwner($db,$id,$scope['net']);
                if($owner!==null)$snapshot['operation']=$owner;
                $payload=(new ManualGiftInvoicePayloadBuilder())->buildFromSnapshot($snapshot,$input,true,$external);
            }elseif($student){
                $input=$external===null?self::transfer($collection):$external->paymentInput();
                $studentEvidence=ManualUsocStudentInstallment::prepare($db,$web,$id,$billing,$input,$actor['actor_id'],$external);
                $payload=$studentEvidence['payload'];
            }else{
                if($scope['state']!=='PENDING_ENTITY_INVOICE'||$collection!==['mode'=>'NONE']||($billing['country']??null)!=='ES'
                    ||($billing['id_type']??'NIF')!=='NIF')throw SifException::conflict('USOC entity invoice requires original financing and domestic fiscal recipient');
                $input=['id_insc'=>$id,'idpag'=>(int)$case['IDPAG'],'student_amount'=>(string)$case['STUDENT_AMOUNT'],
                    'amount'=>(string)$case['ENTITY_AMOUNT'],'student_invoice_uuid'=>$case['UUID_STUDENT_INVOICE'],'billing'=>$billing];
                (new UsocStudentInvoiceLinkRepository())->assertMatches($db,$input['student_invoice_uuid'],$id,$input['idpag'],$input['student_amount']);
                $snapshot=(new LegacyUsocSnapshotRepository())->loadByIdpag($web,$input['idpag'],$input['student_amount'],$input['amount'],$id);
                $payload=(new LegacyUsocInvoicePayloadBuilder())->buildEntityPayload($snapshot,$input);
            }
        }elseif($operation==='COLLECT'){
            if($billing!==[]||$scope['state']!=='FISCAL_BALANCE'||$scope['pending']===null)
                throw SifException::conflict('Existing original fiscal debt required');
            $input=self::transfer($collection);
            if(ManualLinkedSettlementPolicy::cents($input['amount'])>ManualLinkedSettlementPolicy::cents($scope['pending']))
                throw SifException::conflict('Transfer exceeds original debt');
            $frozen=self::invoice($db,$kind,$id,$case);
            $payload=$frozen['payload'];
            if($kind==='REGAL'){
                $snapshot=(new LegacyGiftSnapshotRepository())->loadById($web,$id,true);
                if(!empty($snapshot['gift']['USAT']))throw SifException::conflict('Gift has already been used');
                $giftCollection=self::giftCollectOwner($db,$id,$frozen['invoice']['uuid_factura'],$scope['net'],$snapshot['gift']);
                if($giftCollection['balance']['pending']!==$scope['pending'])
                    throw SifException::conflict('Gift prior collection differs from original ledger');
            }
        }else throw SifException::validation('Unknown specialist operation');
        if($operation==='ISSUE')$payload=(new InvoicePayloadValidator())->validate($payload);
        if(self::scope($db,$web,$kind,$id)!==$scope)throw SifException::conflict('Specialist scope changed');
        $preview=['ok'=>true,'status'=>'SPECIALIST_FISCAL_PREVIEW','kind'=>$kind,'id'=>$id,'operation'=>$operation,
            'billing'=>$payload['billing'],'lines'=>$payload['lines'],'total'=>$payload['totals']['total'],'totals'=>$payload['totals'],
            'collection_amount'=>$external!==null?$external->amount():($operation==='COLLECT'||$kind==='REGAL'||$student?$input['amount']:null),
            'uuid_factura'=>$frozen['invoice']['uuid_factura']??null,'execution_available'=>self::canWrite($cfg,$actor,$operation,$kind)&&(!($student||$external!==null)||self::roles($actor,(array)($cfg['payments']['reconcile_roles']??[]))),
            'creates_invoice'=>false,'creates_payment'=>false];
        $preview['fingerprint']=hash('sha256',json_encode([$scope,$input,$payload,$frozen['record']['hash']??null,$kind==='REGAL'?hash('sha256',json_encode($snapshot,JSON_THROW_ON_ERROR)):null,...($giftCollection!==null?[$giftCollection]:[]),...($studentEvidence!==null?[$studentEvidence]:[])],JSON_THROW_ON_ERROR));
        if($operation==='ISSUE')$preview['mail_previews']=ManualWorkspaceInvoiceMail::draftPreviews($preview['billing'],$preview['lines'],$preview['total'],'Factura',$preview['collection_amount']===null?'v10':'v9');
        return ['preview'=>$preview,'input'=>$input,'payload'=>$payload,'scope'=>$scope,'gift_snapshot'=>$kind==='REGAL'?$snapshot:null,'gift_collection'=>$giftCollection,'student_evidence'=>$studentEvidence];
    }
    public function preview(PDO $db,PDO $web,array $cfg,array $actor,array $r,?ManualExternalTpvFirstIssue $external=null):array
    {
        return $this->prepare($db,$web,$cfg,$actor,$r['kind'],$r['id'],$r['operation'],$r['billing'],$r['collection'],$external)['preview'];
    }
    /** Read the original specialist intent and recover only a missing
     * canonical queue job. No manual fiscal reissue. */
    private function orderData(PDO $db,PDO $web,array $cfg,array $actor,string $kind,int $id,string $order,bool $locked=false):array
    {
        self::authorize($db,$cfg,$actor);self::scope($db,$web,$kind,$id);
        ManualLinkedSettlementPolicy::request(['mode'=>'TPV','reference'=>$order]);
        $i=self::one($db,'SELECT * FROM redsys_payment_intent WHERE DS_ORDER=? LIMIT 2'.($locked?' FOR UPDATE':''),[$order]);
        if(!$i||$i['DS_ORDER']!==$order||$i['SOURCE_TYPE']!==($kind==='REGAL'?'REGAL':'USOC_ALUMNE')||(string)$i['SOURCE_ID']!==(string)$id
            ||($kind==='USOC'&&(int)$i['IDPAG']!==(int)(self::one($web,'SELECT IDPAG FROM inscripcions WHERE ID=? LIMIT 2',[$id])['IDPAG']??0)))
            throw SifException::conflict('Order is not bound to selected specialist');
        $job=self::one($db,'SELECT STATUS,UUID_FACTURA,UUID_PAYMENT FROM redsys_callback_queue WHERE UUID_INTENT=? LIMIT 2'.($locked?' FOR UPDATE':''),[$i['UUID_INTENT']]);
        $out=['ok'=>true,'status'=>'SPECIALIST_ORDER_STATUS','order'=>$order,'intent_status'=>$i['STATUS'],
            'queue_status'=>$job['STATUS']??null,'expected_amount'=>$i['EXPECTED_AMOUNT'],'execution_available'=>false];
        if($job!==null||$i['STATUS']!=='PENDING'||!ManualLinkedRuntime::devWriteEnabled('TPV',$cfg)
            ||!self::roles($actor,(array)($cfg['payments']['reconcile_roles']??[])))return $out;
        if($kind==='REGAL'){
            if(getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED')!=='1'||getenv('SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED')!=='1')return $out;
            $op=self::one($db,"SELECT UUID_OPERATION,UUID_FACTURA,UUID_PAYMENT,UUID_INTENT,NET_AMOUNT,STATUS FROM commercial_operation
                WHERE SOURCE_TYPE='REGAL' AND SOURCE_ID=? AND OPERATION_TYPE='GIFT_PURCHASE' LIMIT 2".($locked?' FOR UPDATE':''),[(string)$id]);
            if(!$op||$op['UUID_INTENT']!==$i['UUID_INTENT']||$op['UUID_FACTURA']!==null||$op['UUID_PAYMENT']!==null
                ||$op['STATUS']!=='INTENT_CREATED')return $out;
            $snapshot=SignedDeniedGiftIntentRetirement::frozenGift($i,$id,$op['UUID_OPERATION']);
            if($op['NET_AMOUNT']!==$snapshot['gift']['IMPORT'])return $out;
            if(isset($snapshot['gift_first_charge']))GiftFirstCardInstallment::signed($db,$i,$snapshot);
            GiftCheckoutFiscalEvidence::confirmationHash($snapshot);
            if(self::rows($db,"SELECT ID FROM fact_rels WHERE SOURCE_TYPE='REGAL' AND SOURCE_ID=? LIMIT 1",[$id])!==[])return $out;
        }else{
            // The original USOC student intent owns only the student share,
            // never the entity share. Do not recover across existing money,
            // an issued invoice, a financing case or another bank order.
            if(!self::roles($actor,(array)($cfg['usoc']['manage_roles']??[])))return $out;
            $snapshot=json_decode($i['SNAPSHOT_JSON'],true,64,JSON_THROW_ON_ERROR);
            $idpag=(int)$i['IDPAG'];
            (new UsocIntentSnapshotValidator())->validate($snapshot,$idpag,(string)$id,$i['EXPECTED_AMOUNT']);
            $original=self::one($web,"SELECT ID,IDPAG,`ANY`,MES,CURS,A_PAGAR,PAGAMENT,TIPUS_DESC,VALID_DESC,USOC_PAYMENT_MODEL,ENTITAT,DATA_BAIXA,`INSC CURS` AS STATE FROM inscripcions WHERE ID=? LIMIT 2",[$id]);
            if(!$original||!self::usocOrderScope($original,$snapshot,$id,$idpag,$i['EXPECTED_AMOUNT']))return $out;
            $suffix=$locked?' FOR UPDATE':'';
            $studentLedger=null;
            if(isset($snapshot['student_installment'])){
                if(!ManualUsocStudentInstallment::cardEnabled())return $out;
                $observed=ManualUsocStudentInstallment::observe($db,$web,$id,$locked,$order);
                $studentLedger=$observed['ledger'];$pending=$studentLedger['pending_card']??[];
                if(($pending['uuid_intent']??null)!==$i['UUID_INTENT']
                    ||($pending['uuid_operation']??null)!==($snapshot['operation']['uuid']??null)
                    ||($pending['ledger_hash']??null)!==ManualUsocStudentInstallment::fingerprint($studentLedger))return $out;
                $op=self::one($db,'SELECT UUID_OPERATION,UUID_FACTURA,UUID_PAYMENT,UUID_INTENT,NET_AMOUNT,STATUS FROM commercial_operation WHERE UUID_OPERATION=?'.$suffix,[$pending['uuid_operation']]);
                if(!$op||$op['STATUS']!=='INTENT_CREATED'||$op['UUID_INTENT']!==$i['UUID_INTENT']||$op['UUID_FACTURA']!==null||$op['UUID_PAYMENT']!==null
                    ||$op['NET_AMOUNT']!==$i['EXPECTED_AMOUNT'])return $out;
            }else{
            if(self::rows($db,'SELECT ID_INSC FROM usoc_financing_case WHERE ID_INSC=? OR IDPAG=? LIMIT 1'.$suffix,[$id,$idpag])
                ||self::rows($db,"SELECT ID FROM fact_rels WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=? LIMIT 1".$suffix,[$id])
                ||self::rows($db,'SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG=? LIMIT 1'.$suffix,[$idpag])
                ||self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? LIMIT 1'.$suffix,[$id,$id])
                ||self::rows($db,"SELECT UUID_INTENT FROM redsys_payment_intent WHERE (IDPAG=? OR (SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID=?)) AND UUID_INTENT<>? LIMIT 1".$suffix,[$idpag,(string)$id,$i['UUID_INTENT']]))return $out;
            $op=self::one($db,"SELECT UUID_OPERATION,UUID_FACTURA,UUID_PAYMENT,UUID_INTENT,NET_AMOUNT,STATUS FROM commercial_operation
                WHERE SOURCE_TYPE='USOC_ALUMNE' AND SOURCE_ID=? AND OPERATION_TYPE='USOC_STUDENT_INVOICE' LIMIT 2".$suffix,['ID_INSC:'.$id.'|IDPAG:'.$idpag]);
            if($op&&($op['UUID_FACTURA']!==null||$op['UUID_PAYMENT']!==null||($op['UUID_INTENT']!==null&&$op['UUID_INTENT']!==$i['UUID_INTENT'])
                ||$op['NET_AMOUNT']!==$i['EXPECTED_AMOUNT']||!in_array($op['STATUS'],['READY_FOR_PAYMENT','INTENT_CREATED'],true)))return $out;
            }
        }
        $n=(new \Prisma\Sif\Repository\RedsysNotificationRepository())->findByDsOrder($db,$order,$locked);
        $e=self::one($db,'SELECT DS_ORDER,PAYLOAD_HASH,IMPORT,RESPONSE_CODE,STATUS FROM redsys_signed_callback_evidence WHERE DS_ORDER=? LIMIT 2'.($locked?' FOR UPDATE':''),[$order]);
        if(!$n||!$e||$n['DS_ORDER']!==$order||$e['DS_ORDER']!==$order||$n['STATUS']!=='VALIDATED'||(int)$n['SIGNATURE_VALID']!==1
            ||$e['STATUS']!=='CAPTURED'||!is_string($e['PAYLOAD_HASH'])||!preg_match('/^[a-f0-9]{64}$/D',$e['PAYLOAD_HASH'])
            ||$e['PAYLOAD_HASH']!==$n['PAYLOAD_HASH']||$e['IMPORT']!==$n['IMPORT']||$e['IMPORT']!==$i['EXPECTED_AMOUNT']
            ||$e['RESPONSE_CODE']!==$n['RESPONSE_CODE']||!ctype_digit((string)$n['RESPONSE_CODE'])||(int)$n['RESPONSE_CODE']>99
            ||($kind==='USOC'&&(string)($n['IDPAG']??'')!==(string)$i['IDPAG'])
            ||$i['CURRENCY']!=='EUR'||$n['CURRENCY_CODE']!=='978'||(string)$i['TERMINAL']!==(string)$n['TERMINAL']
            ||(int)$n['ID']<1)return $out;
        (new \Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository())->assertWorkerMaySettle($db,$order);
        $repo=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
        foreach(['ds_order','reference','provider_ref'] as $key)if($repo->findByExternalReceipt($db,[$key=>$order],$locked)!==null)return $out;
        if($locked&&$kind==='REGAL')(new SignedDeniedGiftIntentRetirement())->assertPrior($db,$id,$op['UUID_OPERATION'],$i['UUID_INTENT']);
        // Never expose the frozen gift code or callback payload.
        return array_replace($out,['execution_available'=>true,'fingerprint'=>hash('sha256',json_encode([$i['UUID_INTENT'],$op,$e,$n['ID'],hash('sha256',$i['SNAPSHOT_JSON']),...(!empty($studentLedger)?[$studentLedger]:[])],JSON_THROW_ON_ERROR)),
            'intent_uuid'=>$i['UUID_INTENT'],'notification_id'=>(int)$n['ID'],'signed_hash'=>$e['PAYLOAD_HASH']]);
    }
    public static function usocOrderScope(array $row,array $snapshot,int $id,int $idpag,string $amount):bool
    {
        $frozen=$snapshot['inscription']??[];
        try{return (string)($row['ID']??'')===(string)$id&&(string)($row['IDPAG']??'')===(string)$idpag
            &&$id>0&&$idpag>0&&[(string)($row['ANY']??''),(string)($row['MES']??''),(string)($row['CURS']??'')]
                ===[(string)($frozen['ANY']??''),(string)($frozen['MES']??''),(string)($frozen['CURS']??'')]
            &&(string)($row['TIPUS_DESC']??'')==='4'&&(string)($row['VALID_DESC']??'')==='1'
            &&($row['USOC_PAYMENT_MODEL']??null)===UsocCheckoutModelPolicy::ENTITY_FINANCING&&strtoupper(trim($row['ENTITAT']??''))==='USOC'
            &&array_key_exists('DATA_BAIXA',$row)&&in_array($row['DATA_BAIXA'],[null,'','0000-00-00','0000-00-00 00:00:00'],true)
            &&in_array($row['STATE']??null,['0','1','M'],true)
            &&ManualLinkedSettlementPolicy::cents((string)($row['A_PAGAR']??''))===ManualLinkedSettlementPolicy::cents(isset($snapshot['student_installment'])?$snapshot['usoc']['student_amount']:$amount)
            &&ManualLinkedSettlementPolicy::cents((string)($row['PAGAMENT']??''))===($snapshot['student_installment']['before_cents']??0)
            &&(!isset($snapshot['student_installment'])||ManualLinkedSettlementPolicy::cents($amount)>0
                &&$snapshot['student_installment']['before_cents']+ManualLinkedSettlementPolicy::cents($amount)<=ManualLinkedSettlementPolicy::cents($snapshot['usoc']['student_amount']));
        }catch(\Throwable){return false;}
    }
    public function order(PDO $db,PDO $web,array $cfg,array $actor,string $kind,int $id,string $order):array
    {
        $r=$this->orderData($db,$web,$cfg,$actor,$kind,$id,$order);
        unset($r['intent_uuid'],$r['notification_id'],$r['signed_hash']);return $r;
    }
    public function enqueueOrder(PDO $db,PDO $web,array $cfg,array $actor,string $kind,int $id,string $order,string $fingerprint):array
    {
        if($kind==='USOC')return $this->enqueueUsocOrder($db,$web,$cfg,$actor,$id,$order,$fingerprint);
        if($kind!=='REGAL'||!ManualLinkedRuntime::active('TPV',true))throw SifException::unavailable('Specialist queue recovery disabled');
        $name='uc017_gift_intent_'.$id;
        if((int)(self::one($db,'SELECT GET_LOCK(?,5) AS acquired',[$name])['acquired']??0)!==1)
            throw SifException::unavailable('Gift source lock unavailable');
        $locks=[];
        try{
            $locks=SignedDeniedGiftIntentRetirement::acquireOrders($db,$id);
            (new TransactionRunner($db))->run(function(PDO $tx)use($web,$cfg,$actor,$kind,$id,$order,$fingerprint):void{
                $r=$this->orderData($tx,$web,$cfg,$actor,$kind,$id,$order,true);
                if(!$r['execution_available']||!hash_equals($r['fingerprint'],$fingerprint))
                    throw SifException::conflict('Original gift order changed; review');
                $job=(new \Prisma\Sif\Repository\RedsysCallbackQueueRepository(new UuidGenerator()))->enqueue($tx,$r['notification_id'],$r['intent_uuid']);
                if(($job['UUID_INTENT']??null)!==$r['intent_uuid']||($job['STATUS']??null)!=='QUEUED')
                    throw SifException::conflict('Original gift queue changed');
                (new SifAuditEventRepository())->append($tx,['request_id'=>$actor['request_id'],'correlation_id'=>$job['UUID_JOB'],
                    'action'=>'TPV_QUEUE_RECOVERY','result'=>'SUCCEEDED','resource_type'=>'REDSYS_CALLBACK_JOB','resource_id'=>$job['UUID_JOB'],
                    'source_environment'=>ManualLinkedRuntime::auditEnvironment(),'source_channel'=>'INTRANET','actor_type'=>'HUMAN','actor_id'=>$actor['actor_id'],
                    'reason_code'=>'MANUAL_SPECIALIST_GIFT_RECOVERY','changeset'=>['intent'=>$r['intent_uuid'],'signed_hash'=>$r['signed_hash']]]);
            });
        }finally{
            try{SignedDeniedGiftIntentRetirement::releaseOrders($db,$locks);}
            finally{self::one($db,'SELECT RELEASE_LOCK(?) AS released',[$name]);}
        }
        return $this->order($db,$web,$cfg,$actor,$kind,$id,$order);
    }
    private function enqueueUsocOrder(PDO $db,PDO $web,array $cfg,array $actor,int $id,string $order,string $fingerprint):array
    {
        if(!ManualLinkedRuntime::active('TPV',true)||!preg_match('/^[a-f0-9]{64}$/D',$fingerprint))
            throw SifException::unavailable('USOC queue recovery disabled');
        $initial=$this->orderData($db,$web,$cfg,$actor,'USOC',$id,$order);
        if(!$initial['execution_available']||!hash_equals($initial['fingerprint'],$fingerprint))
            throw SifException::conflict('Original student order changed; review');
        $intent=self::one($db,'SELECT IDPAG,SNAPSHOT_JSON FROM redsys_payment_intent WHERE UUID_INTENT=?',[$initial['intent_uuid']]);
        $snapshot=json_decode($intent['SNAPSHOT_JSON'],true,64,JSON_THROW_ON_ERROR);
        $lock=RedsysOrderCriticalSection::acquire($db,$order);
        try{
            CourseCancellationIngressFence::withEnrollment($db,$web,$id,(int)$intent['IDPAG'],$snapshot['inscription'],function()use($db,$web,$cfg,$actor,$id,$order,$fingerprint):void{
                if($db->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED')===false)
                    throw SifException::unavailable('USOC queue recovery isolation unavailable');
                (new TransactionRunner($db))->run(function(PDO $tx)use($web,$cfg,$actor,$id,$order,$fingerprint):void{
                    SensitiveDiscountPaymentFence::lockAndAssertIds($tx,[$id]);
                    (new TransitionalEnrollmentPaymentProjection())->assertNoPending($tx,[$id]);
                    TransitionalProjectionIngress::assertNoForeignOwner($tx,$id);
                    $r=$this->orderData($tx,$web,$cfg,$actor,'USOC',$id,$order,true);
                    if(!$r['execution_available']||!hash_equals($r['fingerprint'],$fingerprint))
                        throw SifException::conflict('Original student order changed; review');
                    $job=(new \Prisma\Sif\Repository\RedsysCallbackQueueRepository(new UuidGenerator()))->enqueue($tx,$r['notification_id'],$r['intent_uuid']);
                    if(($job['UUID_INTENT']??null)!==$r['intent_uuid']||($job['STATUS']??null)!=='QUEUED')
                        throw SifException::conflict('Original student queue changed');
                    (new SifAuditEventRepository())->append($tx,['request_id'=>$actor['request_id'],'correlation_id'=>$job['UUID_JOB'],
                        'action'=>'TPV_QUEUE_RECOVERY','result'=>'SUCCEEDED','resource_type'=>'REDSYS_CALLBACK_JOB','resource_id'=>$job['UUID_JOB'],
                        'source_environment'=>ManualLinkedRuntime::auditEnvironment(),'source_channel'=>'INTRANET','actor_type'=>'HUMAN','actor_id'=>$actor['actor_id'],
                        'reason_code'=>'MANUAL_SPECIALIST_USOC_RECOVERY','changeset'=>['intent'=>$r['intent_uuid'],'signed_hash'=>$r['signed_hash'],'id_insc'=>$id]]);
                });
            });
        }finally{RedsysOrderCriticalSection::release($db,$lock);}
        return $this->order($db,$web,$cfg,$actor,'USOC',$id,$order);
    }
    private static function audit(array $actor,string $id,string $hash,string $action,string $result,array $data):array
    {
        return ['request_id'=>$id,'correlation_id'=>$id,'resource_type'=>self::RESOURCE,'resource_id'=>$id,'action'=>$action,
            'result'=>$result,'source_environment'=>ManualLinkedRuntime::auditEnvironment(),'source_channel'=>'INTRANET',
            'actor_type'=>'HUMAN','actor_id'=>$actor['actor_id'],'reason_code'=>'MANUAL_SPECIALIST_WORKSPACE','after_hash'=>$hash,'changeset'=>$data];
    }
    private static function journal(PDO $db,array $actor,string $id,string $action,string $result):?array
    {
        return self::one($db,"SELECT AFTER_HASH,CHANGESET_JSON FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND REQUEST_ID=? AND BINARY ACTOR_ID=BINARY ?
            AND SOURCE_CHANNEL='INTRANET' AND SOURCE_ENVIRONMENT=? AND ACTION=? AND RESULT=? LIMIT 2",
            [self::RESOURCE,$id,$id,$actor['actor_id'],ManualLinkedRuntime::auditEnvironment(),$action,$result]);
    }
    public function execute(PDO $db,PDO $web,array $cfg,array $actor,array $r,?ManualExternalTpvFirstIssue $external=null):array
    {
        self::authorize($db,$cfg,$actor);
        if(!in_array($r['kind'],['USOC','REGAL'],true)||!self::uuid($r['command_id'])||$r['confirmed']!==true||!self::canWrite($cfg,$actor,$r['operation'],$r['kind'])
            ||!ManualLinkedRuntime::active('SPECIALIST',true))throw SifException::unavailable('Specialist terminal not released');
        $id=$r['command_id'];$anchor=$r['id'];$operation=$r['operation'];$kind=$r['kind'];$actor['request_id']=$id;
        // Same named lock as REGAL intent/retirement/worker, not an unrelated mutex.
        $lock=$kind==='REGAL'?'uc017_gift_intent_'.$anchor:'manual_specialist_usoc_'.$anchor;
        if((int)(self::one($db,'SELECT GET_LOCK(?,5) AS acquired',[$lock])['acquired']??0)!==1)
            throw SifException::unavailable('Specialist command lock unavailable');
        $orderLocks=[];
        try{
            if($kind==='REGAL')$orderLocks=SignedDeniedGiftIntentRetirement::acquireOrders($db,$anchor);
            if(self::journal($db,$actor,$id,'DISPATCH','REQUESTED'))return $this->status($db,$cfg,$actor,$id);
            $x=$this->prepare($db,$web,$cfg,$actor,$kind,$anchor,$operation,$r['billing'],$r['collection'],$external);
            $p=$x['preview'];$input=$x['input'];
            if(!hash_equals($p['fingerprint'],$r['fingerprint']))throw SifException::conflict('Specialist preview changed');
            $delivery=$operation==='ISSUE'?ManualWorkspaceInvoiceMail::confirmSelection($p,$r['delivery'],'Factura',$p['collection_amount']===null?'before':'linked'):null;
            if($operation==='COLLECT'&&$r['delivery']!==null)throw SifException::validation('Payment is not invoice delivery');
            // Block another unresolved command for the same source, irrespective of operator.
            $prior=self::rows($db,"SELECT a.RESOURCE_ID FROM sif_audit_event a WHERE a.RESOURCE_TYPE=? AND a.ACTION='DISPATCH' AND a.RESULT='REQUESTED'
                AND JSON_UNQUOTE(JSON_EXTRACT(a.CHANGESET_JSON,'$.anchor'))=? AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(a.CHANGESET_JSON,'$.kind')),'USOC')=? AND NOT EXISTS
                (SELECT 1 FROM sif_audit_event b WHERE b.RESOURCE_TYPE=a.RESOURCE_TYPE AND b.RESOURCE_ID=a.RESOURCE_ID AND b.ACTION='COMPLETE' AND b.RESULT='SUCCEEDED') LIMIT 1",
                [self::RESOURCE,(string)$anchor,$kind]);
            if($prior!==[])throw SifException::conflict('Recover original specialist command');
            if(($x['student_evidence']!==null||$external!==null)&&!self::roles($actor,(array)($cfg['payments']['reconcile_roles']??[])))
                throw SifException::forbidden('USOC installment requires payment reconciliation role');
            if($operation==='COLLECT'||$kind==='REGAL'||$x['student_evidence']!==null){
                $repo=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
                if($repo->findByExternalReceipt($db,['reference'=>$input['reference']])!==null)
                    throw SifException::conflict('Original bank reference already registered; recover receipt');
            }
            if($kind==='REGAL'&&$operation==='ISSUE'){
                // A manual purchase may have no staged checkout yet. Stage
                // only after explicit confirmation and under the bank lock;
                // this transaction creates no fiscal document or money.
                $snapshot=$x['gift_snapshot'];
                $owner=(new TransactionRunner($db))->run(function(PDO $tx)use($anchor,$snapshot,$x,$actor):array{
                    SignedDeniedGiftIntentRetirement::assertSourceLock($tx,$anchor);
                    $prior=self::giftOwner($tx,$anchor,$x['scope']['net'],true);
                    if($prior!==($snapshot['operation']??null))throw SifException::conflict('Gift commercial scope changed');
                    $stage=(new GiftPurchaseCommercialStager(new UuidGenerator()))->stage($tx,$snapshot['gift'],$actor['actor_id']);
                    $owner=self::giftOwner($tx,$anchor,$x['scope']['net'],true);
                    if(!$owner||$owner['uuid']!==$stage['uuid_operation']||$owner['line_uuid']!==$stage['uuid_operation_line'])
                        throw SifException::conflict('Gift commercial staging could not be verified');
                    return $owner;
                });
                $snapshot['operation']=$owner;
                $x['gift_snapshot']=$snapshot;
                $x['payload']=(new InvoicePayloadValidator())->validate((new ManualGiftInvoicePayloadBuilder())->buildFromSnapshot($snapshot,$input,true,$external));
            }
            $journal=['anchor'=>$anchor,'kind'=>$kind,'operation'=>$operation,'delivery'=>$delivery,'invoice_key'=>$x['payload']['idempotency_key']??null,
                'invoice'=>$p['uuid_factura'],'amount'=>$operation==='ISSUE'?$p['total']:$p['collection_amount']];
            if($kind==='REGAL'&&$operation==='ISSUE'&&$p['collection_amount']!==$p['total'])$journal['first_installment']=$p['collection_amount'];
            if($x['student_evidence']!==null){
                $e=$x['student_evidence'];
                $journal['student_installment']=['idpag'=>(int)$e['snapshot']['payment']['idpag'],'cap'=>$e['snapshot']['usoc']['student_amount'],'before'=>$e['ledger']['paid']];
            }
            $events=new SifAuditEventRepository(new UuidGenerator());
            $events->append($db,self::audit($actor,$id,$p['fingerprint'],'DISPATCH','REQUESTED',$journal));
            $runner=new TransactionRunner($db);$cases=new UsocFinancingCaseRepository(new UuidGenerator());
            $payments=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
            if($kind==='REGAL'&&$operation==='COLLECT'){
                $command=(new ManualPaymentPayloadBuilder())->forExistingInvoice($p['uuid_factura'],$input);
                $ctx=(new PaymentAuditContextFactory())->build($cfg,$actor,['idempotency_key'=>$command['idempotency_key'],'correlation_id'=>$id],'CREATE','INTRANET','UC017_REGAL_INSTALLMENT');
                $gateway=new PaymentActionGateway($db,$runner,new PaymentActionEventRepository(new UuidGenerator()));
                $attempt=$gateway->begin($ctx);
                $gateway->runStarted($attempt,function(PDO $tx)use($web,$x,$anchor,$p,$actor,$id,$events,$command,$runner,$payments):array{
                    SignedDeniedGiftIntentRetirement::assertSourceLock($tx,$anchor);
                    $snapshot=(new LegacyGiftSnapshotRepository())->loadById($web,$anchor,true);
                    if($snapshot['gift']!==$x['gift_snapshot']['gift']||!empty($snapshot['gift']['USAT'])
                        ||self::giftCollectOwner($tx,$anchor,$p['uuid_factura'],$x['scope']['net'],$snapshot['gift'],true)!==$x['gift_collection'])
                        throw SifException::conflict('Gift receipt scope changed');
                    $registered=(new PaymentService($runner,new PaymentPayloadValidator(),$payments))->registerPaymentInTransaction($tx,$command);
                    if(!self::uuid($registered['uuid_payment']??null)||($registered['idempotency_reused']??null)!==false)
                        throw SifException::conflict('Original gift transfer already registered');
                    $balance=GiftValidityPolicy::manualInstallmentEvidence($tx,$p['uuid_factura'],$x['scope']['net']);
                    $before=ManualLinkedSettlementPolicy::cents($x['gift_collection']['balance']['paid']);
                    if(ManualLinkedSettlementPolicy::cents($balance['paid'])!==$before+ManualLinkedSettlementPolicy::cents($p['collection_amount']))
                        throw SifException::conflict('Gift installment ledger changed');
                    $ent=null;
                    if($balance['pending']==='0.00'){
                        $ent=(new GiftEntitlementIssuerService(new UuidGenerator(),new \Prisma\Sif\Repository\CommercialEntitlementRepository(new UuidGenerator())))
                            ->issue($tx,$snapshot['gift'],['uuid_factura'=>$p['uuid_factura'],'uuid_payment'=>$registered['uuid_payment']],
                                'MANUAL-'.hash('sha256',$command['idempotency_key']),'INTRANET',$actor['actor_id'],true,true);
                        if($ent['uuid_operation']!==$x['gift_collection']['uuid']||$ent['expires_at']!==$balance['expires_at'])
                            throw SifException::conflict('Gift completion entitlement differs from original scope');
                    }
                    $events->append($tx,self::audit($actor,$id,$p['fingerprint'],'COMPLETE','SUCCEEDED',[
                        'uuid_factura'=>$p['uuid_factura'],'uuid_payment'=>$registered['uuid_payment'],'uuid_operation'=>$x['gift_collection']['uuid'],
                        'uuid_entitlement'=>$ent['uuid_entitlement']??null,'gift_balance'=>$balance]));
                    return $registered;
                });
                $done=$this->status($db,$cfg,$actor,$id);
                if($done['status']!=='SPECIALIST_COMMITTED')throw SifException::conflict('Gift receipt outcome requires original command recovery');
                return self::giftSummaryEnabled($cfg,$actor)?$this->projectGiftSummary($db,$web,$cfg,$actor,$id,$done):$done;
            }elseif($kind==='REGAL'){
                // The fiscal issue, unique original receipt, operation link,
                // gift entitlement and command ACK share one COMMIT.
                $snapshot=$x['gift_snapshot'];$payload=$x['payload'];
                $payload['created_by']=$actor['actor_id'];
                $invoices=new InvoiceService($runner,new InvoicePayloadValidator(),new FiscalSequenceRepository(),
                    new InvoiceRepository(new UuidGenerator(),new HashCalculator()),new PaymentPayloadValidator(),$payments);
                $invoices->issueInvoice($payload,function(PDO $tx,array $created)use($web,$snapshot,$anchor,$p,$actor,$id,$events,$payload,$external):void{
                    SignedDeniedGiftIntentRetirement::assertSourceLock($tx,$anchor);
                    $current=(new LegacyGiftSnapshotRepository())->loadById($web,$anchor,true);
                    if($current['gift']!==$snapshot['gift']||!empty($current['gift']['FACT_REL'])
                        ||!self::uuid($created['uuid_payment']??null)||($created['idempotency_reused']??null)!==false)
                        throw SifException::conflict('Original gift or receipt changed');
                    (new SignedDeniedGiftIntentRetirement())->assertAllRetired($tx,$anchor,$snapshot['operation']['uuid']);
                    $op=self::one($tx,'SELECT UUID_FACTURA,UUID_PAYMENT,UUID_INTENT,STATUS FROM commercial_operation WHERE UUID_OPERATION=? FOR UPDATE',[$snapshot['operation']['uuid']]);
                    if(!$op||$op['UUID_FACTURA']!==$created['uuid_factura']||$op['UUID_PAYMENT']!==null||$op['UUID_INTENT']!==null)
                        throw SifException::conflict('Gift invoice not bound to staged purchase');
                    if($p['collection_amount']!==$p['total']){
                        if($op['STATUS']==='READY_FOR_PAYMENT'){
                            $change=$tx->prepare("UPDATE commercial_operation SET STATUS='INVOICED',UPDATED_AT=CURRENT_TIMESTAMP WHERE UUID_OPERATION=? AND UUID_FACTURA=? AND STATUS='READY_FOR_PAYMENT' AND UUID_PAYMENT IS NULL AND UUID_INTENT IS NULL");
                            if(!$change||!$change->execute([$snapshot['operation']['uuid'],$created['uuid_factura']])||$change->rowCount()!==1)
                                throw SifException::conflict('Original gift pending fiscal state changed');
                        }
                        $owner=self::giftCollectOwner($tx,$anchor,$created['uuid_factura'],$p['total'],$current['gift'],true);
                        if($owner['uuid']!==$snapshot['operation']['uuid']||$owner['balance']['paid']!==$p['collection_amount']||$owner['balance']['receipt_ids']!==[$created['uuid_payment']]||$owner['balance']['expires_at']!==null)
                            throw SifException::conflict('First gift installment not bound to the original fiscal owner');
                        $events->append($tx,self::audit($actor,$id,$p['fingerprint'],'COMPLETE','SUCCEEDED',[
                            'uuid_factura'=>$created['uuid_factura'],'uuid_payment'=>$created['uuid_payment'],'uuid_operation'=>$owner['uuid'],
                            'uuid_entitlement'=>null,'gift_balance'=>$owner['balance']]));
                        return;
                    }
                    if($external!==null&&$op['STATUS']==='READY_FOR_PAYMENT'){
                        InvoicePaymentLinkService::execute($tx,"UPDATE commercial_operation SET STATUS='INVOICED',UPDATED_AT=CURRENT_TIMESTAMP WHERE UUID_OPERATION=? AND UUID_FACTURA=? AND STATUS='READY_FOR_PAYMENT' AND UUID_PAYMENT IS NULL AND UUID_INTENT IS NULL",[$snapshot['operation']['uuid'],$created['uuid_factura']],1);
                    }
                    $ent=(new GiftEntitlementIssuerService(new UuidGenerator(),new \Prisma\Sif\Repository\CommercialEntitlementRepository(new UuidGenerator())))
                        ->issue($tx,$snapshot['gift'],$created,$external===null?'MANUAL-'.hash('sha256',$payload['idempotency_key']):$external->order(),$external===null?'INTRANET':'RECONCILIATION',$actor['actor_id'],true,$external!==null,false,$external!==null);
                    if($ent['uuid_operation']!==$snapshot['operation']['uuid']||!self::uuid($ent['uuid_entitlement']??null))
                        throw SifException::conflict('Gift entitlement not materialized against original owner');
                    $events->append($tx,self::audit($actor,$id,$p['fingerprint'],'COMPLETE','SUCCEEDED',[
                        'uuid_factura'=>$created['uuid_factura'],'uuid_payment'=>$created['uuid_payment'],
                        'uuid_entitlement'=>$ent['uuid_entitlement'],'uuid_operation'=>$ent['uuid_operation']]));
                });
                $done=$this->status($db,$cfg,$actor,$id);
                if($done['status']!=='SPECIALIST_COMMITTED')throw SifException::conflict('Gift outcome requires original command recovery');
                if($external===null&&self::giftSummaryEnabled($cfg,$actor))$done=$this->projectGiftSummary($db,$web,$cfg,$actor,$id,$done);
                ManualWorkspaceInvoiceMail::continueCommitted($db,$cfg,$actor,'SPECIALIST',$id,$done['uuid_factura']);
                return $done;
            }elseif($x['student_evidence']!==null){
                $e=$x['student_evidence'];$idpag=$journal['student_installment']['idpag'];
                $issuer=new InvoiceService($runner,new InvoicePayloadValidator(),new FiscalSequenceRepository(),
                    new InvoiceRepository(new UuidGenerator(),new HashCalculator()),new PaymentPayloadValidator(),$payments);
                $ctx=(new PaymentAuditContextFactory())->build($cfg,$actor,['idempotency_key'=>$e['payload']['payment']['idempotency_key'],'correlation_id'=>$id],'CREATE','INTRANET','UC019A_USOC_STUDENT_INSTALLMENT');
                $gateway=new PaymentActionGateway($db,$runner,new PaymentActionEventRepository(new UuidGenerator()));
                CourseCancellationIngressFence::withCurrentEnrollment($db,$web,$anchor,$idpag,function()use($db,$web,$cfg,$actor,$id,$anchor,$p,$input,$e,$issuer,$ctx,$gateway,$events,$external):void{
                    $lock='sif:uc014:course:'.$anchor;
                    if((int)(self::one($db,'SELECT GET_LOCK(?,5) AS acquired',[$lock])['acquired']??0)!==1)
                        throw SifException::conflict('Original student checkout in progress');
                    try{
                        $gateway->run($ctx,function(PDO $tx)use($web,$cfg,$actor,$id,$anchor,$p,$input,$e,$issuer,$events,$external):array{
                            $issued=$issuer->issueManualUsocStudentInTransaction($tx,$web,$cfg,$anchor,$e,$e['payload']['billing'],$input,$actor['actor_id'],$id,$external);
                            $events->append($tx,self::audit($actor,$id,$p['fingerprint'],'COMPLETE','SUCCEEDED',[
                                'uuid_factura'=>$issued['uuid_factura'],'uuid_payment'=>$issued['uuid_payment'],'paid_after'=>$issued['student_ledger']['paid']]));
                            return $issued;
                        });
                    }finally{self::one($db,'SELECT RELEASE_LOCK(?) AS released',[$lock]);}
                });
                $done=$this->status($db,$cfg,$actor,$id);
                if($done['status']!=='SPECIALIST_COMMITTED')throw SifException::conflict('USOC student outcome requires original command recovery');
                if($external===null&&self::studentProjectionEnabled($cfg,$actor))$done=$this->projectStudent($db,$cfg,$actor,$id,$done);
                ManualWorkspaceInvoiceMail::continueCommitted($db,$cfg,$actor,'SPECIALIST',$id,$done['uuid_factura']);
                return $done;
            }elseif($operation==='ISSUE'){
                $service=new UsocEntityInvoiceService(new LegacyUsocSnapshotRepository(),new LegacyUsocInvoicePayloadBuilder(),
                    new InvoiceService($runner,new InvoicePayloadValidator(),new FiscalSequenceRepository(),new InvoiceRepository(new UuidGenerator(),new HashCalculator()),new PaymentPayloadValidator(),$payments),
                    new UsocStudentInvoiceLinkRepository(),$cases);
                $result=$service->issueEntityFromExplicitInput($db,$web,$input+['created_by'=>$actor['actor_id'],'correlation_id'=>$id],
                    function(PDO $tx,array $issued,array $case)use($events,$actor,$id,$p,$anchor,$external):void{
                        if((int)$case['ID_INSC']!==$anchor||$case['UUID_ENTITY_INVOICE']!==$issued['uuid_factura']
                            ||($case['CORRELATION_ID']??null)!==$id||($issued['idempotency_reused']??null)!==false)
                            throw SifException::conflict('USOC entity invoice command binding changed');
                        $payment=$external===null?null:$external->entityPayment($tx,$issued['uuid_factura'],$case)['uuid_payment'];
                        $events->append($tx,self::audit($actor,$id,$p['fingerprint'],'COMPLETE','SUCCEEDED',[
                            'uuid_factura'=>$issued['uuid_factura'],'uuid_payment'=>$payment]));
                    });
                $done=['uuid_factura'=>$result['uuid_factura'],'uuid_payment'=>null];
            }else{
                $ctx=(new PaymentAuditContextFactory())->build($cfg,$actor,[],'CREATE','INTRANET','UC086_USOC_ENTITY');
                $gateway=new PaymentActionGateway($db,$runner,new PaymentActionEventRepository(new UuidGenerator()));
                $attempt=$gateway->begin($ctx);
                try{
                    $service=new UsocEntityPaymentService($cases,new ManualPaymentService(new ManualPaymentInvoiceRepository(),new ManualPaymentPayloadBuilder(),
                        new PaymentService($runner,new PaymentPayloadValidator(),$payments)),new UsocCaseReconciler($cases),
                        novicePostcommit:NovicePromotionUsocPostcommit::fromConfig($cfg));
                    $result=$service->registerFencedEntityInvoice($db,$web,$p['uuid_factura'],$input,$ctx,$attempt,
                        function(PDO $tx,array $registered,array $case)use($events,$actor,$id,$p,$anchor):void{
                            if((int)$case['ID_INSC']!==$anchor||$case['UUID_ENTITY_INVOICE']!==$p['uuid_factura']
                                ||!self::uuid($registered['uuid_payment']??null)||($registered['idempotency_reused']??null)!==false)
                                throw SifException::conflict('USOC entity receipt command binding changed');
                            $events->append($tx,self::audit($actor,$id,$p['fingerprint'],'COMPLETE','SUCCEEDED',[
                                'uuid_factura'=>$p['uuid_factura'],'uuid_payment'=>$registered['uuid_payment'],
                                'reconciliation_pending'=>true,'atomic_receipt_ack'=>true]));
                        });
                }catch(\Throwable $e){$attempt->fail($e);throw $e;}
                $done=['uuid_factura'=>$p['uuid_factura'],'uuid_payment'=>$result['uuid_payment'],'reconciliation_pending'=>$result['reconciliation_pending']??true];
            }
            // Both native USOC owners have already persisted COMPLETE atomically.
            // Report the delivery reservation independently of the fiscal ACK.
            $mail=$operation==='ISSUE'?ManualWorkspaceInvoiceMail::continueCommitted($db,$cfg,$actor,'SPECIALIST',$id,$done['uuid_factura']):null;
            return $this->status($db,$cfg,$actor,$id)+($mail===null?[]:['mail_reservation'=>$mail]);
        }finally{try{SignedDeniedGiftIntentRetirement::releaseOrders($db,$orderLocks);}finally{self::one($db,'SELECT RELEASE_LOCK(?) AS released',[$lock]);}}
    }
    /** Recover only a verified original gift invoice/receipt. UC047 owns
     * the versioned WEB summary and its durable journal. No fiscal writes. */
    private static function giftSummaryEnabled(array $cfg,array $actor):bool
    {
        return getenv('SIF_UC047_WEB_WRITE_ENABLED')==='1'&&self::canWrite($cfg,$actor,'ISSUE','REGAL');
    }
    public static function giftSummaryMatches(array $entry,string $invoice,string $payment,int $anchor):bool
    {
        $p=$entry['payload']??[];$relations=$p['relations']??null;
        return ($entry['STATUS']??null)==='VERIFIED'&&($p['uuid_factura']??null)===$invoice&&($p['uuid_payment']??null)===$payment
            &&($p['version']??null)===2&&is_array($relations)&&array_is_list($relations)&&count($relations)===1
            &&($relations[0]['source_type']??null)==='REGAL'&&(string)($relations[0]['source_id']??'')===(string)$anchor
            &&in_array($p['estat_cobrament']??null,['PENDING','PARTIAL','PAID','OVERPAID','REFUNDED','PARTIALLY_REFUNDED'],true);
    }
    private static function giftSummaryVerified(PDO $db,string $invoice,string $payment,int $anchor):bool
    {
        try{
            $rows=self::rows($db,"SELECT PROJECTION_KEY FROM sif_legacy_summary_projection
                WHERE UUID_FACTURA=? AND UUID_PAYMENT=? AND STATUS='VERIFIED' ORDER BY UPDATED_AT DESC LIMIT 20",[$invoice,$payment]);
            $journal=new \Prisma\Sif\Repository\LegacySummaryProjectionJournal();
            foreach($rows as $row){
                $e=$journal->load($db,$row['PROJECTION_KEY']);
                if(self::giftSummaryMatches($e,$invoice,$payment,$anchor))return true;
            }
        }catch(\Throwable){/* Missing projection schema or evidence is not an ACK. */}
        return false;
    }
    private function projectGiftSummary(PDO $db,PDO $web,array $cfg,array $actor,string $id,array $done):array
    {
        if(($done['status']??null)!=='SPECIALIST_COMMITTED'||($done['kind']??null)!=='REGAL'||!in_array($done['operation']??null,['ISSUE','COLLECT'],true)
            ||!self::giftSummaryEnabled($cfg,$actor)||!ManualLinkedRuntime::active('SPECIALIST',true))
            throw SifException::unavailable('Gift summary recovery unavailable');
        if(($done['web_projection_status']??null)==='PROJECTED')return $done;
        $dispatch=self::journal($db,$actor,$id,'DISPATCH','REQUESTED');
        $j=json_decode($dispatch['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        SignedDeniedGiftIntentRetirement::assertSourceLock($db,$j['anchor']);
        try{
            $writer=\Prisma\Sif\Database\Uc047LegacyWebWriterConnection::open($cfg,$web);
            (new LegacySummaryRecoveryService(new LegacySyncPostCommitVerifier(new \Prisma\Sif\Repository\LegacySyncRepository())))
                ->refresh($db,$writer,$done['uuid_factura'],$done['uuid_payment']);
        }catch(\Throwable){/* SIF already committed: return recoverable pending, never redispatch money. */}
        return $this->status($db,$cfg,$actor,$id);
    }
    private static function studentProjectionEnabled(array $cfg,array $actor):bool
    {
        return getenv('SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED')==='1'
            &&self::canWrite($cfg,$actor,'ISSUE','USOC')&&self::roles($actor,(array)($cfg['payments']['reconcile_roles']??[]));
    }
    private function projectStudent(PDO $db,array $cfg,array $actor,string $id,array $done):array
    {
        if(($done['status']??null)!=='SPECIALIST_COMMITTED'||!isset($done['student_balance'])
            ||!self::studentProjectionEnabled($cfg,$actor)||!ManualLinkedRuntime::active('SPECIALIST',true))
            throw SifException::unavailable('USOC student projection recovery unavailable');
        if($done['web_projection_status']==='PROJECTED')return $done;
        $d=self::journal($db,$actor,$id,'DISPATCH','REQUESTED');$j=json_decode($d['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        try{
            $writer=\Prisma\Sif\Database\ConnectionFactory::makeLegacy(Uc002WebPaymentProjectionRuntime::writerConfig($cfg));
            $ledger=ManualUsocStudentInstallment::project($db,$writer,$j['anchor'],$j['student_installment']['idpag'],$j['student_installment']['cap'],$done['uuid_factura'],$done['uuid_payment']);
            (new SifAuditEventRepository(new UuidGenerator()))->append($db,self::audit($actor,$id,$d['AFTER_HASH'],'PROJECT','SUCCEEDED',[
                'uuid_factura'=>$done['uuid_factura'],'uuid_payment'=>$done['uuid_payment'],'paid'=>$ledger['paid']]));
        }catch(\Throwable){/* Committed money is never repeated; recover the original projection. */}
        return $this->status($db,$cfg,$actor,$id);
    }

    public function recoverGiftSummary(PDO $db,PDO $web,array $cfg,array $actor,string $id):array
    {
        $done=$this->status($db,$cfg,$actor,$id);
        if(isset($done['student_balance'])){
            $dispatch=self::journal($db,$actor,$id,'DISPATCH','REQUESTED');
            $j=json_decode($dispatch['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
            $lock='manual_specialist_usoc_'.$j['anchor'];
            if((int)(self::one($db,'SELECT GET_LOCK(?,5) AS acquired',[$lock])['acquired']??0)!==1)
                throw SifException::unavailable('USOC student projection lock unavailable');
            try{return $this->projectStudent($db,$cfg,$actor,$id,$this->status($db,$cfg,$actor,$id));}
            finally{self::one($db,'SELECT RELEASE_LOCK(?) AS released',[$lock]);}
        }
        if(($done['status']??null)!=='SPECIALIST_COMMITTED'||($done['kind']??null)!=='REGAL'||!in_array($done['operation']??null,['ISSUE','COLLECT'],true)
            ||!self::giftSummaryEnabled($cfg,$actor)||!ManualLinkedRuntime::active('SPECIALIST',true))
            throw SifException::unavailable('Gift summary recovery unavailable');
        $dispatch=self::journal($db,$actor,$id,'DISPATCH','REQUESTED');
        $j=json_decode($dispatch['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        $lock='uc017_gift_intent_'.$j['anchor'];
        if((int)(self::one($db,'SELECT GET_LOCK(?,5) AS acquired',[$lock])['acquired']??0)!==1)
            throw SifException::unavailable('Gift summary lock unavailable');
        try{return $this->projectGiftSummary($db,$web,$cfg,$actor,$id,$this->status($db,$cfg,$actor,$id));}
        finally{self::one($db,'SELECT RELEASE_LOCK(?) AS released',[$lock]);}
    }
    /** FAC044 student ISSUE: absence of dispatch and a still-eligible native
     * student installment allow a fresh explicit review, never a replay. */
    public function canReviewUndispatchedUsocStudent(PDO $db,PDO $web,array $cfg,array $actor,string $id,int $anchor):bool
    {
        self::authorize($db,$cfg,$actor);
        if(!self::uuid($id)||$anchor<1||$db->inTransaction()||$web->inTransaction()
            ||!self::canWrite($cfg,$actor,'ISSUE','USOC')||!self::roles($actor,(array)($cfg['payments']['reconcile_roles']??[]))
            ||!ManualLinkedRuntime::active('SPECIALIST',true))return false;
        $lock='manual_specialist_usoc_'.$anchor;
        if((int)(self::one($db,'SELECT GET_LOCK(?,5) AS acquired',[$lock])['acquired']??0)!==1)return false;
        try{
            if(self::rows($db,"SELECT RESOURCE_ID FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? LIMIT 1",
                [self::RESOURCE,$id])!==[])return false;
            if(self::rows($db,"SELECT a.RESOURCE_ID FROM sif_audit_event a WHERE a.RESOURCE_TYPE=? AND a.ACTION='DISPATCH' AND a.RESULT='REQUESTED'
                AND JSON_UNQUOTE(JSON_EXTRACT(a.CHANGESET_JSON,'$.anchor'))=? AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(a.CHANGESET_JSON,'$.kind')),'USOC')='USOC'
                AND NOT EXISTS (SELECT 1 FROM sif_audit_event b WHERE b.RESOURCE_TYPE=a.RESOURCE_TYPE AND b.RESOURCE_ID=a.RESOURCE_ID
                AND b.ACTION='COMPLETE' AND b.RESULT='SUCCEEDED') LIMIT 1",[self::RESOURCE,(string)$anchor])!==[])return false;
            // Do not infer absence from an empty F1 search. The native
            // reader checks the approved quote, original IDPAG, bank
            // history, WEB projection and actual student ledger.
            return self::scope($db,$web,'USOC',$anchor)['state']==='STUDENT_INSTALLMENT'
                &&ManualUsocStudentInstallment::observe($db,$web,$anchor)['ledger']['pending']!=='0.00';
        }finally{self::one($db,'SELECT RELEASE_LOCK(?) AS released',[$lock]);}
    }

    /** FAC044 entity ISSUE only: distinguish an unsubmitted command from a
     * potentially committed one under the same native lock as execute().
     * No dispatch, fiscal effect, or permission to replay is created here. */
    public function canReviewUndispatchedUsocEntity(PDO $db,array $cfg,array $actor,string $id,int $anchor):bool
    {
        self::authorize($db,$cfg,$actor);
        if(!self::uuid($id)||$anchor<1||$db->inTransaction()
            ||!self::canWrite($cfg,$actor,'ISSUE','USOC')||!ManualLinkedRuntime::active('SPECIALIST',true))return false;
        $lock='manual_specialist_usoc_'.$anchor;
        if((int)(self::one($db,'SELECT GET_LOCK(?,5) AS acquired',[$lock])['acquired']??0)!==1)return false;
        try{
            // The native command records DISPATCH before any fiscal mutation.
            // A partial/ambiguous journal is not evidence that nothing happened.
            if(self::rows($db,"SELECT RESOURCE_ID FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? LIMIT 1",
                [self::RESOURCE,$id])!==[])return false;
            $case=self::case($db,$anchor);
            if($case['UUID_ENTITY_INVOICE']!==null)return false;
            return self::rows($db,"SELECT a.RESOURCE_ID FROM sif_audit_event a WHERE a.RESOURCE_TYPE=? AND a.ACTION='DISPATCH' AND a.RESULT='REQUESTED'
                AND JSON_UNQUOTE(JSON_EXTRACT(a.CHANGESET_JSON,'$.anchor'))=? AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(a.CHANGESET_JSON,'$.kind')),'USOC')='USOC'
                AND NOT EXISTS (SELECT 1 FROM sif_audit_event b WHERE b.RESOURCE_TYPE=a.RESOURCE_TYPE AND b.RESOURCE_ID=a.RESOURCE_ID
                AND b.ACTION='COMPLETE' AND b.RESULT='SUCCEEDED') LIMIT 1",[self::RESOURCE,(string)$anchor])===[];
        }finally{self::one($db,'SELECT RELEASE_LOCK(?) AS released',[$lock]);}
    }

    public function status(PDO $db,array $cfg,array $actor,string $id):array
    {
        self::authorize($db,$cfg,$actor);
        if(!self::uuid($id))throw SifException::validation('Invalid specialist command');
        $unknown=['ok'=>true,'status'=>'SPECIALIST_OUTCOME_UNCERTAIN','command_id'=>$id,'can_repeat'=>false];
        $d=self::journal($db,$actor,$id,'DISPATCH','REQUESTED');$c=self::journal($db,$actor,$id,'COMPLETE','SUCCEEDED');
        if(!$d||!$c||$d['AFTER_HASH']!==$c['AFTER_HASH'])return $unknown;
        $j=json_decode($d['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        $done=json_decode($c['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        if(!self::uuid($done['uuid_factura']??null))return $unknown;
        $kind=$j['kind']??'USOC';
        if($kind==='REGAL'&&($j['operation']==='COLLECT'||isset($j['first_installment']))){
            if(!self::uuid($done['uuid_operation']??null)||!self::uuid($done['uuid_payment']??null)||!is_array($done['gift_balance']??null))return $unknown;
            $gift=self::one($db,"SELECT UUID_FACTURA,NET_AMOUNT,UUID_PAYMENT FROM commercial_operation WHERE UUID_OPERATION=? AND SOURCE_TYPE='REGAL' AND SOURCE_ID=? LIMIT 2",[$done['uuid_operation'],(string)$j['anchor']]);
            if(!$gift||$gift['UUID_FACTURA']!==$done['uuid_factura'])return $unknown;
            try{$balance=GiftValidityPolicy::manualInstallmentEvidence($db,$done['uuid_factura'],$gift['NET_AMOUNT']);}catch(\Throwable){return $unknown;}
            if(!in_array($done['uuid_payment'],$balance['receipt_ids'],true)||array_diff($done['gift_balance']['receipt_ids']??[],$balance['receipt_ids']))return $unknown;
            if(isset($j['first_installment'])&&($done['gift_balance']['paid']!==$j['first_installment']||$done['gift_balance']['pending']==='0.00'))return $unknown;
            if($done['gift_balance']['pending']==='0.00'){
                $e=self::one($db,'SELECT UUID_ENTITLEMENT,EXPIRES_AT FROM commercial_entitlement WHERE ORIGIN_UUID_OPERATION=? LIMIT 2',[$done['uuid_operation']]);
                if(!$e||$e['UUID_ENTITLEMENT']!==($done['uuid_entitlement']??null)||$e['EXPIRES_AT']!==$done['gift_balance']['expires_at']||$gift['UUID_PAYMENT']!==$done['uuid_payment'])return $unknown;
            }elseif(($done['uuid_entitlement']??null)!==null)return $unknown;
        }elseif($kind==='REGAL'){
            if($j['operation']!=='ISSUE'||!self::uuid($done['uuid_payment']??null)||!self::uuid($done['uuid_operation']??null)||!self::uuid($done['uuid_entitlement']??null))return $unknown;
            $gift=self::one($db,"SELECT o.UUID_OPERATION,o.UUID_FACTURA,o.UUID_PAYMENT,o.NET_AMOUNT,e.UUID_ENTITLEMENT,e.FACE_VALUE
                FROM commercial_operation o JOIN commercial_entitlement e ON e.ORIGIN_UUID_OPERATION=o.UUID_OPERATION
                WHERE o.UUID_OPERATION=? AND o.SOURCE_TYPE='REGAL' AND o.SOURCE_ID=? AND e.ENTITLEMENT_TYPE='GIFT' LIMIT 2",[$done['uuid_operation'],(string)$j['anchor']]);
            if(!$gift||$gift['UUID_FACTURA']!==$done['uuid_factura']||$gift['UUID_PAYMENT']!==$done['uuid_payment']||$gift['UUID_ENTITLEMENT']!==$done['uuid_entitlement']
                ||$gift['NET_AMOUNT']!==$j['amount']||$gift['FACE_VALUE']!==$j['amount'])return $unknown;
            try{GiftValidityPolicy::fromCommittedCharge($db,$done['uuid_payment'],$done['uuid_factura'],$j['amount']);}catch(\Throwable){return $unknown;}
        }elseif($kind==='USOC'&&isset($j['student_installment'])){
            $s=$j['student_installment'];
            try{
                $ledger=ManualUsocStudentInstallment::ledger($db,$j['anchor'],$s['idpag'],$s['cap'],false,true);
                $ix=array_search($done['uuid_factura'],$ledger['invoices'],true);
                if($ix===false||$ledger['payments'][$ix]!==($done['uuid_payment']??null)
                    ||ManualLinkedSettlementPolicy::cents($done['paid_after'])!==ManualLinkedSettlementPolicy::cents($s['before'])+ManualLinkedSettlementPolicy::cents($j['amount'])
                    ||ManualLinkedSettlementPolicy::cents($ledger['paid'])<ManualLinkedSettlementPolicy::cents($done['paid_after']))return $unknown;
                $project=self::journal($db,$actor,$id,'PROJECT','SUCCEEDED');
                $proof=$project?json_decode($project['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR):null;
                $projected=$project&&$project['AFTER_HASH']===$d['AFTER_HASH']&&($proof['uuid_factura']??null)===$done['uuid_factura']
                    &&($proof['uuid_payment']??null)===$done['uuid_payment']&&ManualLinkedSettlementPolicy::cents($proof['paid'])>=ManualLinkedSettlementPolicy::cents($done['paid_after']);
                if(!$projected){
                    $receipt=self::one($db,'SELECT IDEMPOTENCY_KEY FROM payment_transaction WHERE UUID_PAYMENT=?',[$done['uuid_payment']]);
                    if(str_starts_with((string)($receipt['IDEMPOTENCY_KEY']??''),ManualExternalTpvInvoiceReceipt::PREFIX)){
                        $ext=ManualExternalTpvInvoiceReceipt::verified($db,$done['uuid_payment']);$origin=$ext['plan']['first_issue']??[];
                        $projected=$ext['row']['PROJECTED_AT']!==null&&($origin['kind']??null)==='USOC_STUDENT'
                            &&($origin['anchor']??null)===$j['anchor']&&($origin['idpag']??null)===$s['idpag']&&$ext['row']['UUID_FACTURA']===$done['uuid_factura'];
                    }
                }
            }catch(\Throwable){return $unknown;}
        }elseif($kind==='USOC'){
            $case=self::case($db,$j['anchor']);
            if($case['UUID_ENTITY_INVOICE']!==$done['uuid_factura'])return $unknown;
        }else return $unknown;
        $f=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$done['uuid_factura']);
        if($f['invoice']['invoice_status']!=='ISSUED'||$f['invoice']['type']!=='F1')return $unknown;
        if($j['operation']==='ISSUE'){
            $row=self::one($db,'SELECT IDEMPOTENCY_KEY,TOTAL,CREATED_BY FROM factura WHERE UUID_FACTURA=? LIMIT 2',[$done['uuid_factura']]);
            if(!$row||$row['IDEMPOTENCY_KEY']!==$j['invoice_key']||$row['TOTAL']!==$j['amount']||$row['CREATED_BY']!==$actor['actor_id'])return $unknown;
            if(isset($j['first_installment'])){
                $receipt=self::one($db,"SELECT IMPORT FROM payment_transaction WHERE UUID_PAYMENT=? AND ESTAT='CONFIRMED' AND TIPUS_MOVIMENT='CHARGE'",[$done['uuid_payment']]);
                if(!$receipt||$receipt['IMPORT']!==$j['first_installment'])return $unknown;
            }
        }else{
            if($j['operation']!=='COLLECT'||$j['invoice']!==$done['uuid_factura']||!self::uuid($done['uuid_payment']??null))return $unknown;
            $p=self::one($db,"SELECT p.IMPORT,a.IMPORT_ASSIGNAT FROM payment_transaction p JOIN payment_allocation a ON a.UUID_PAYMENT=p.UUID_PAYMENT
                WHERE p.UUID_PAYMENT=? AND a.UUID_FACTURA=? AND p.ESTAT='CONFIRMED' AND p.TIPUS_MOVIMENT='CHARGE' LIMIT 2",[$done['uuid_payment'],$done['uuid_factura']]);
            if(!$p||$p['IMPORT']!==$j['amount']||$p['IMPORT_ASSIGNAT']!==$j['amount'])return $unknown;
        }
        // Do not mistake a receipt acknowledgement for a reconciliation ACK.
        // Query the current native case and both invoice states; no writes or
        // guessed pointer, even when the response was lost after COMMIT.
        if($kind==='USOC'&&$j['operation']==='COLLECT'&&($done['atomic_receipt_ack']??false)===true){
            $state=self::one($db,"SELECT s.ESTAT_COBRAMENT AS STUDENT_STATUS,e.ESTAT_COBRAMENT AS ENTITY_STATUS,
                s.TOTAL AS STUDENT_TOTAL,e.TOTAL AS ENTITY_TOTAL,s.IDEMPOTENCY_KEY AS STUDENT_KEY
                FROM factura s JOIN factura e ON e.UUID_FACTURA=? WHERE s.UUID_FACTURA=? LIMIT 2",
                [$case['UUID_ENTITY_INVOICE'],$case['UUID_STUDENT_INVOICE']]);
            if($state&&Fac044UsocStudentTransfer::isKey($state['STUDENT_KEY'])){
                try{
                    Fac044UsocStudentTransfer::assertPaid($db,$case['UUID_STUDENT_INVOICE'],(int)$case['ID_INSC'],(int)$case['IDPAG'],$case['STUDENT_AMOUNT']);
                    $state['STUDENT_TOTAL']=$case['STUDENT_AMOUNT'];
                }catch(\Throwable){$state=null;}
            }elseif($state&&ManualUsocStudentInstallment::isKey($state['STUDENT_KEY'])){
                try{
                    ManualUsocStudentInstallment::assertComplete($db,$case['UUID_STUDENT_INVOICE'],(int)$case['ID_INSC'],(int)$case['IDPAG'],$case['STUDENT_AMOUNT']);
                    $state['STUDENT_TOTAL']=$case['STUDENT_AMOUNT'];$state['STUDENT_STATUS']='PAID';
                }catch(\Throwable){$state=null;}
            }
            $done['reconciliation_pending']=!self::usocReconciliationMatches($case,$state);
        }
        return ['ok'=>true,'status'=>'SPECIALIST_COMMITTED','command_id'=>$id,'can_repeat'=>false,'kind'=>$kind,'operation'=>$j['operation'],
            'uuid_factura'=>$done['uuid_factura'],'uuid_payment'=>$done['uuid_payment'],'num_visible'=>$f['invoice']['num_visible'],
            'total'=>$j['amount'],'reconciliation_pending'=>$done['reconciliation_pending']??false]
            +($kind==='REGAL'&&($j['operation']==='COLLECT'||isset($j['first_installment']))?['gift_balance'=>$balance]:[])
            +(isset($j['student_installment'])?['student_balance'=>['paid'=>$ledger['paid'],'pending'=>$ledger['pending']],
                'web_projection_status'=>$projected?'PROJECTED':'PENDING','postcommit_recovery_available'=>self::studentProjectionEnabled($cfg,$actor)]:[])
            +($kind==='REGAL'?['web_projection_status'=>self::giftSummaryVerified($db,$done['uuid_factura'],$done['uuid_payment'],$j['anchor'])?'PROJECTED':'PENDING',
                'postcommit_recovery_available'=>self::giftSummaryEnabled($cfg,$actor)]:[]);
    }
    public static function usocReconciliationMatches(array $case,?array $state):bool
    {
        if(!$state||!is_string($case['STUDENT_AMOUNT']??null)||!is_string($case['ENTITY_AMOUNT']??null)
            ||($state['STUDENT_STATUS']??null)!=='PAID'
            ||($case['STUDENT_PAYMENT_STATUS']??null)!=='PAID'
            ||($state['STUDENT_TOTAL']??null)!==($case['STUDENT_AMOUNT']??null)
            ||($state['ENTITY_TOTAL']??null)!==($case['ENTITY_AMOUNT']??null)
            ||($state['ENTITY_STATUS']??null)!==($case['ENTITY_PAYMENT_STATUS']??null))return false;
        $expected=match($state['ENTITY_STATUS']??null){
            'PARTIAL'=>'ENTITY_PARTIAL','PAID'=>'FINANCING_RECONCILED',default=>null};
        return $expected!==null&&($case['STATUS']??null)===$expected;
    }
    public function recent(PDO $db,array $cfg,array $actor):array
    {
        self::authorize($db,$cfg,$actor);
        $r=self::rows($db,"SELECT RESOURCE_ID FROM sif_audit_event WHERE RESOURCE_TYPE=? AND BINARY ACTOR_ID=BINARY ? AND SOURCE_ENVIRONMENT=?
            AND SOURCE_CHANNEL='INTRANET' AND ACTION='DISPATCH' AND RESULT='REQUESTED' ORDER BY ID DESC LIMIT 20",
            [self::RESOURCE,$actor['actor_id'],ManualLinkedRuntime::auditEnvironment()]);
        return array_map(fn($x)=>$this->status($db,$cfg,$actor,$x['RESOURCE_ID']),$r);
    }
}

