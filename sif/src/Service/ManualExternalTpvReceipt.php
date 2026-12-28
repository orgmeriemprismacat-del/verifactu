<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\PrivatePaymentRecoveryAccess;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\ManualLinkedSettlementReader;
use Prisma\Sif\Repository\PaymentRepository;

/** Reviewed external bank capture, not a notification, intent or fiscal command.
 * Private PAY recovery or the signed analyzer/manual workspace can originate a
 * CHARGE with an unattributed fiscal root. The historical fiscal owner assigns it afterwards. */
final class ManualExternalTpvReceipt
{
    private const TABLE='manual_external_tpv_receipt';
    public const PREFIX='PAYMENT|EXTERNAL_TPV|';
    private static ?array $creating=null;
    private function __construct(private PDO $owner,private array $row) {}

    private static function hash(array $v):string{return (new PayloadIdempotencyValidator())->calculateHash($v);}
    private static function need(bool $ok):void{if(!$ok)throw SifException::conflict('External TPV evidence or ownership requires review');}
    public static function present(PDO $db):bool
    {
        return (int)$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".self::TABLE."'")->fetchColumn()===1;
    }
    private static function enabled(array $config):bool
    {
        return ManualLinkedRuntime::devWriteEnabled('HISTORICAL_FISCAL',$config)
            &&ManualLinkedRuntime::devWriteEnabled('HISTORICAL_RECEIPT',$config)
            &&SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled();
    }
    public static function validate(array $p):void
    {
        $keys=['ds_order','recipient_nif','operation_reference','amount','movement_date','merchant_code','terminal','bank_reference',
            'bank_hash','commercial_hash','verified_at','bank_settled','commercial_confirmed','inscription_id','idpag'];
        self::need(count($p)===count($keys)&&array_diff(array_keys($p),$keys)===[]);
        ManualIndependentHistoricalTpvService::validate($p,false);
        self::need(preg_match('/^(?:0|[1-9][0-9]{0,8})\.\d{2}$/D',$p['amount'])===1
            &&preg_match('/[<>]/',$p['operation_reference'])===0&&preg_match('//u',$p['operation_reference'])===1);
        foreach(['inscription_id','idpag'] as $k)self::need(is_int($p[$k])&&$p[$k]>0&&$p[$k]<=2147483647);
    }
    private static function orderRow(PDO $db,string $order):?array
    {
        return InvoicePaymentLinkService::one($db,'SELECT * FROM '.self::TABLE.' WHERE ORDER_KEY=?'.($db->inTransaction()?' FOR UPDATE':''),[ManualIndependentHistoricalAuthorization::orderKey($order)]);
    }
    public static function assertNotReserved(PDO $db,string $order,?string $bank=null,?string $commercial=null):void
    {
        ManualExternalTpvInvoiceReceipt::assertNotReserved($db,$order,$bank,$commercial);
        if(!self::present($db))return;
        if(self::orderRow($db,$order))throw SifException::conflict('External linked TPV already registered');
        if($bank!==null&&InvoicePaymentLinkService::rows($db,'SELECT DS_ORDER FROM '.self::TABLE.' WHERE BANK_REFERENCE=? OR COMMERCIAL_EVIDENCE_SHA256=?'.($db->inTransaction()?' FOR UPDATE':''),[$bank,$commercial]))
            throw SifException::conflict('External linked TPV proof already registered');
    }
    /** Guard both the reserved key and original order aliases against any
     * unrelated economic writer, including a callback arriving late. */
    public static function assertPaymentOwner(PDO $db,array $p):void
    {
        ManualExternalTpvInvoiceReceipt::assertPaymentOwner($db,$p);
        $key=$p['idempotency_key']??null;$order=$p['ds_order']??null;
        if(is_string($key)&&str_starts_with(strtoupper($key),ManualExternalTpvInvoiceReceipt::PREFIX))return;
        $owned=self::$creating!==null&&self::$creating===[$db,$key,$order];
        if(is_string($key)&&str_starts_with(strtoupper($key),self::PREFIX)){self::need($owned);return;}
        if(($p['movement_type']??null)!=='CHARGE')return;
        $aliases=array_unique(array_filter([$order,$p['provider_ref']??null],static fn($candidate)=>is_string($candidate)&&preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$candidate)===1));
        $bank=$p['reference']??null;
        if(($aliases===[]&&(!is_string($bank)||$bank===''))||!self::present($db))return;
        foreach($aliases as $alias)self::assertNotReserved($db,$alias);
        if(is_string($bank)&&$bank!==''&&InvoicePaymentLinkService::rows($db,'SELECT DS_ORDER FROM '.self::TABLE.' WHERE BANK_REFERENCE=?'.($db->inTransaction()?' FOR UPDATE':''),[$bank]))
            throw SifException::conflict('External linked TPV already owns this bank reference');
    }
    public static function acquireAliasLock(PDO $db,string $order):string
    {
        return RedsysOrderCriticalSection::acquire($db,'EXT'.substr(hash('sha256',ManualIndependentHistoricalAuthorization::orderKey($order)),0,36));
    }
    public static function assertOriginalUnclaimed(PDO $db,PDO $history,array $p):void
    {self::aliases($db,$history,$p);self::assertNotReserved($db,$p['ds_order'],$p['bank_reference'],$p['commercial_hash']);}
    private static function aliases(PDO $db,PDO $history,array $p,?array $bound=null):void
    {
        self::need($history->query('SELECT DATABASE()')->fetchColumn()==='gestio_dev');
        $aliases=ManualIndependentHistoricalAuthorization::aliases($p['ds_order']);
        $in=implode(',',array_fill(0,count($aliases),'?'));
        $numeric=ctype_digit($p['ds_order']);$args=$numeric?$aliases:[strtoupper($p['ds_order'])];
        $condition=$numeric?"DS_ORDER IN ($in)":"UPPER(DS_ORDER)=?";
        $historyCondition=$numeric?"CAST(num_comanda AS CHAR) IN ($in)":"UPPER(CAST(num_comanda AS CHAR))=?";
        self::need(!InvoicePaymentLinkService::rows($history,"SELECT id FROM factures WHERE $historyCondition LIMIT 1",$args));
        $intents=InvoicePaymentLinkService::rows($db,"SELECT UUID_INTENT,DS_ORDER FROM redsys_payment_intent WHERE $condition FOR UPDATE",$args);
        self::need($bound===null?$intents===[]:count($intents)===1&&$intents[0]['UUID_INTENT']===$bound['uuid_intent']&&$intents[0]['DS_ORDER']===$p['ds_order']);
        foreach(['redsys_notifications','redsys_signed_callback_evidence','fact_rels',
            'course_payment_fiscal_link','shared_receipt_verified_owner','invoice_payment_link','manual_independent_tpv_reconciliation','manual_independent_tpv_authorization'] as $table)
            self::need(!InvoicePaymentLinkService::rows($db,"SELECT DS_ORDER FROM $table WHERE $condition FOR UPDATE",$args));
        foreach(['manual_independent_tpv_reconciliation','manual_independent_tpv_authorization'] as $table)
            self::need(!InvoicePaymentLinkService::rows($db,"SELECT DS_ORDER FROM $table WHERE BANK_REFERENCE=? OR COMMERCIAL_EVIDENCE_SHA256=? FOR UPDATE",[$p['bank_reference'],$p['commercial_hash']]));
        $ref=str_replace('DS_ORDER','PROVIDER_REF',$condition);
        self::need(!InvoicePaymentLinkService::rows($db,"SELECT UUID_PAYMENT FROM payment_transaction WHERE ($condition) OR ($ref) OR REFERENCIA_BANCARIA=? FOR UPDATE",[...$args,...$args,$p['bank_reference']]));
        $claim=str_replace('DS_ORDER','RECEIPT_VALUE',$condition);
        self::need(!InvoicePaymentLinkService::rows($db,"SELECT UUID_PAYMENT FROM payment_external_receipt_claim WHERE (RECEIPT_TYPE IN ('DS_ORDER','PROVIDER_REF') AND ($claim)) OR RECEIPT_VALUE=? FOR UPDATE",[...$args,$p['bank_reference']]));
    }
    /** An uncharged intention is not a receipt. Admit only the original
     * exact order, never another attempt or an alias of it. The snapshot
     * and original operation are bound to the durable bank authorization. */
    public static function pendingIntentIdentity(array $p,array $intent,array $op):array
    {
        $f=json_decode((string)($intent['SNAPSHOT_JSON']??''),true,64,JSON_THROW_ON_ERROR);
        $pay=$f['payment']??[];$i=$f['inscription']??[];
        self::need(is_string($intent['UUID_INTENT']??null)&&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$intent['UUID_INTENT'])===1
            &&is_string($op['UUID_OPERATION']??null)&&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$op['UUID_OPERATION'])===1
            &&($intent['DS_ORDER']??null)===$p['ds_order']
            &&($intent['SOURCE_TYPE']??null)==='CURS'&&(string)($intent['SOURCE_ID']??'')===(string)$p['inscription_id']
            &&(int)($intent['IDPAG']??0)===$p['idpag']&&($intent['CURRENCY']??null)==='EUR'
            &&($intent['EXPECTED_AMOUNT']??null)===$p['amount']
            &&ctype_digit((string)($intent['TERMINAL']??''))&&ctype_digit($p['terminal'])
            &&(int)$intent['TERMINAL']===(int)$p['terminal']
            &&($op['UUID_INTENT']??null)===$intent['UUID_INTENT']
            &&($op['UUID_OPERATION']??null)===($f['operation']['uuid']??null)
            &&(int)($i['ID']??0)===$p['inscription_id']&&(int)($pay['idpag']??0)===$p['idpag']
            &&($pay['amount']??null)===$p['amount']&&($pay['paid_before']??null)==='0.00'
            &&($pay['before_payment_invoice_uuid']??null)===null
            &&($i['DNI']??null)===$p['recipient_nif']);
        $billing=$f['confirmed_billing']??(new LegacyCourseInvoicePayloadBuilder())->build($f)['billing'];
        self::need(($billing['nif']??null)===$p['recipient_nif']);
        $scope=(new CourseCommercialReceiptScope())->resolve($op,$p['inscription_id'],$p['idpag'],$p['amount']);
        self::need(($scope['contract_total']??null)===($pay['contract_total']??null));
        return ['uuid_intent'=>$intent['UUID_INTENT'],'uuid_operation'=>$op['UUID_OPERATION'],'order'=>$p['ds_order'],'contract_total'=>$scope['contract_total'],
            'snapshot_sha256'=>hash('sha256',$intent['SNAPSHOT_JSON']),
            'operation_sha256'=>Uc023ManualCommercialSnapshotProducer::immutableDigest($op)];
    }
    private static function matchingIntent(PDO $db,array $p,?array $bound=null):?array
    {
        $intents=$bound===null?InvoicePaymentLinkService::rows($db,"SELECT * FROM redsys_payment_intent WHERE IDPAG=? OR (SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID=?) LIMIT 2 FOR UPDATE",[$p['idpag'],(string)$p['inscription_id']]):InvoicePaymentLinkService::rows($db,'SELECT * FROM redsys_payment_intent WHERE UUID_INTENT=? FOR UPDATE',[$bound['uuid_intent']]);
        if($intents===[]&&$bound===null)return null;
        self::need(count($intents)===1);
        $intent=$intents[0];
        $op=InvoicePaymentLinkService::one($db,'SELECT * FROM commercial_operation WHERE UUID_INTENT=? FOR UPDATE',[$intent['UUID_INTENT']]);
        self::need($op!==null);
        $identity=self::pendingIntentIdentity($p,$intent,$op);
        if($bound===null){
            $owners=InvoicePaymentLinkService::rows($db,"SELECT UUID_OPERATION FROM commercial_operation WHERE (SOURCE_TYPE='CURS' AND SOURCE_ID=?) OR (SOURCE_TYPE='CURS_PAYMENT' AND SOURCE_ID LIKE CONCAT('ID_INSC:',?,'|IDPAG:%')) LIMIT 2 FOR UPDATE",[(string)$p['inscription_id'],(string)$p['inscription_id']]);
            self::need(count($owners)===1&&$owners[0]['UUID_OPERATION']===$op['UUID_OPERATION']);
            self::need(!InvoicePaymentLinkService::rows($db,'SELECT UUID_INTENT FROM redsys_payment_intent_revocation WHERE UUID_INTENT=? FOR UPDATE',[$intent['UUID_INTENT']]));
            self::need(in_array($intent['STATUS'],['CREATED','PENDING'],true)&&$op['STATUS']==='INTENT_CREATED'
                &&$op['UUID_PAYMENT']===null&&$op['UUID_FACTURA']===null
                &&!InvoicePaymentLinkService::rows($db,'SELECT UUID_JOB FROM redsys_callback_queue WHERE UUID_INTENT=? FOR UPDATE',[$intent['UUID_INTENT']]));
        }else self::need(self::hash($identity)===self::hash($bound));
        return $identity;
    }
    /** Only the authorized external owner's exact immutable intent can be
     * reused. A later signature is additional evidence, not a second payment. */
    private static function assertBoundBankEvidence(PDO $db,array $p,array $bound):void
    {
        self::matchingIntent($db,$p,$bound);
        $n=InvoicePaymentLinkService::rows($db,'SELECT * FROM redsys_notifications WHERE DS_ORDER=? FOR UPDATE',[$p['ds_order']]);
        $signed=InvoicePaymentLinkService::rows($db,'SELECT DS_ORDER,PAYLOAD_HASH,IMPORT,RESPONSE_CODE,STATUS,SIGNED_PAYLOAD_JSON FROM redsys_signed_callback_evidence WHERE DS_ORDER=? FOR UPDATE',[$p['ds_order']]);
        if($n===[]&&$signed===[])return;
        self::need(count($n)===1&&count($signed)===1);
        $signedPayload=json_decode($signed[0]['SIGNED_PAYLOAD_JSON'],true,32,JSON_THROW_ON_ERROR);
        self::need(($signedPayload['merchant_code']??null)===$p['merchant_code']);
        $intent=InvoicePaymentLinkService::one($db,'SELECT * FROM redsys_payment_intent WHERE UUID_INTENT=? FOR UPDATE',[$bound['uuid_intent']]);
        (new \Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository())->assertWorkerMaySettle($db,$p['ds_order']);
        ManualWorkspaceTpvRecovery::evidence(['kind'=>'CURS','member_ids'=>[$p['inscription_id']],'idpag'=>$p['idpag']],$intent,$n[0],$signed[0],$p['ds_order']);
        $day=(new ConfirmedRedsysReceiptDate())->fromNotification($n[0]);
        self::need($day===null||substr($day,0,10)===substr($p['movement_date'],0,10));
    }
    private static function webRow(PDO $web,int $idpag):array
    {
        $r=InvoicePaymentLinkService::rows($web,'SELECT ID,IDPAG,DNI,TIPUS_INSC,CAST(A_PAGAR AS CHAR) AS A_PAGAR,CAST(PAGAMENT AS CHAR) AS PAGAMENT,DATA_BAIXA,`INSC CURS` AS state,`DATA PAG` AS paid_date,`ANY`,MES,CURS FROM inscripcions WHERE IDPAG=? LIMIT 2'.($web->inTransaction()?' FOR UPDATE':''),[$idpag]);
        self::need(count($r)===1);$r=$r[0];
        self::need($r['TIPUS_INSC']==='I'&&in_array((string)$r['state'],['0','1','M'],true)&&in_array((string)$r['DATA_BAIXA'],['','0000-00-00','0000-00-00 00:00:00'],true));
        return ['id'=>(int)$r['ID'],'idpag'=>(int)$r['IDPAG'],'nif'=>$r['DNI'],'contract_cents'=>ManualLinkedSettlementPolicy::cents($r['A_PAGAR']),
            'paid_cents'=>ManualLinkedSettlementPolicy::cents($r['PAGAMENT']),'state'=>(string)$r['state'],'paid_date'=>$r['paid_date'],'edition'=>$r['ANY'].':'.$r['MES'].':'.$r['CURS']];
    }
    private static function baseline(PDO $db,PDO $web,array $p):array
    {
        $id=$p['inscription_id'];SensitiveDiscountPaymentFence::lockAndAssertIds($db,[$id]);
        TransitionalProjectionIngress::assertNoForeignOwner($db,$id);
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($db,[$id]);
        $obs=(new ManualLinkedSettlementReader())->readLockedCourse($web,$db,$id,['mode'=>'NONE']);
        $a=self::webRow($web,$p['idpag']);
        self::need($obs['scope']['member_ids']===[$id]&&$obs['scope']['idpag']===$p['idpag']
            &&$obs['coverage_state']==='RECONCILED_OBSERVATION'&&$a['id']===$id&&$a['nif']===$p['recipient_nif']
            &&$a['paid_cents']===ManualLinkedSettlementPolicy::cents($obs['scope']['paid'])
            &&$a['contract_cents']===ManualLinkedSettlementPolicy::cents($obs['scope']['net'])
            &&ManualLinkedSettlementPolicy::cents($p['amount'])<=$a['contract_cents']-$a['paid_cents']);
        $bound=self::matchingIntent($db,$p);
        if($bound!==null){self::need($a['paid_cents']===0&&$obs['related_invoice_ids']===[]
            &&ManualLinkedSettlementPolicy::cents($bound['contract_total'])===$a['contract_cents']);$a['prior_intent']=$bound;}
        else Uc023ManualCommercialSnapshotProducer::assertNoIntent($db,$id,$p['idpag'],true);
        foreach($obs['related_invoice_ids'] as $f){
            InvoicePaymentReservationGuard::assertAvailable($db,$f);
            $invoice=InvoicePaymentLinkService::one($db,'SELECT BILLING_NIF_CIF FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$f]);
            self::need($invoice!==null&&$invoice['BILLING_NIF_CIF']===$p['recipient_nif']);
        }
        $repo=new EnrollmentFundMovementRepository(new UuidGenerator());
        self::need(ManualLinkedSettlementPolicy::cents($repo->availableAmountForInscription($db,$id,true))===$a['paid_cents']);
        return $a;
    }
    public static function register(PDO $db,PDO $web,PDO $history,array $config,array $actor,array $p,bool $apply,?string $expected=null):array
    {
        PrivatePaymentRecoveryAccess::assertAllowed($actor);
        return self::registerOwned($db,$web,$history,$config,$actor,$p,$apply,$expected);
    }

    /** Separate, narrowly scoped normal-workspace entry. It accepts only the
     * server-held report row, not private arbitrary proof fields. Both
     * current database ACLs are verified again, including on recovery. */
    public static function registerReport(PDO $db,PDO $web,PDO $history,array $config,array $actor,array $report,bool $apply,?string $expected=null):array
    {
        ManualWorkspaceSectionAcl::roles($config,$db,$actor,ManualWorkspaceSectionAcl::MANUAL);
        ManualWorkspaceSectionAcl::roles($config,$db,$actor,ManualWorkspaceSectionAcl::TPV_ANALYZER,false);
        self::need(is_int($report['anchor']??null)&&$report['anchor']>0);
        $merchant=trim((string)(getenv('SIF_REDSYS_MERCHANT_CODE')?:getenv('REDSYS_MERCHANT_CODE')));
        if(!preg_match('/^\d{1,20}$/D',$merchant))throw SifException::unavailable('Redsys merchant configuration unavailable');
        $rows=InvoicePaymentLinkService::rows($web,'SELECT ID,IDPAG,DNI,TIPUS_INSC FROM inscripcions WHERE ID=?',[$report['anchor']]);
        self::need(count($rows)===1);
        $p=ManualExternalTpvWorkspace::linkedReportProof($report,$rows[0],$merchant);
        return self::registerOwned($db,$web,$history,$config,$actor,$p,$apply,$expected);
    }

    private static function registerOwned(PDO $db,PDO $web,PDO $history,array $config,array $actor,array $p,bool $apply,?string $expected):array
    {
        TransitionalBusinessRuntime::assertDatabase($db,'sif');TransitionalBusinessRuntime::assertDatabase($web,'web');
        self::validate($p);
        if(!self::present($db)||!ManualLinkedRuntime::fenceEnabled()||$db->inTransaction()||$web->inTransaction()||strlen($actor['actor_id'])>80)
            throw SifException::unavailable('External TPV registration unavailable');
        if($apply&&!self::enabled($config))throw SifException::unavailable('External TPV registration remains disabled');
        if($apply)\Prisma\Sif\Database\TransitionalWebGrantBoundary::assertSession($web,'web','redsys_projection');
        $normalized=self::acquireAliasLock($db,$p['ds_order']);
        try{$lock=RedsysOrderCriticalSection::acquire($db,$p['ds_order']);
        try{return CourseCancellationIngressFence::withIdpag($db,$web,$p['idpag'],function()use($db,$web,$history,$config,$actor,$p,$apply,$expected,$lock):array{
            $result=(new TransactionRunner($db))->run(function(PDO $tx)use($web,$history,$config,$actor,$p,$apply,$expected):array{
                $old=self::orderRow($tx,$p['ds_order']);
                if($old){
                    self::need($old['DS_ORDER']===$p['ds_order']&&hash_equals($old['PROOF_SHA256'],self::hash($p)));
                    $proof=self::projectionProof($tx,$old['UUID_AUTHORIZATION']);
                    $operation=hash('sha256',json_encode(['EXTERNAL_TPV_CHARGE',[$proof['row']['UUID_MOVEMENT']]],JSON_THROW_ON_ERROR));
                    $state=(new TransitionalEnrollmentPaymentProjection())->load($tx,$operation);
                    $projected=$state!==null&&($state['acknowledged']??false)===true
                        &&($state['plan']['external_tpv_id']??null)===$proof['row']['UUID_AUTHORIZATION'];
                    return ['status'=>'REGISTERED','uuid_payment'=>$old['UUID_PAYMENT'],'proof'=>$proof,'projection_complete'=>$projected,'execution_available'=>self::enabled($config)];
                }
                $a=self::baseline($tx,$web,$p);
                self::aliases($tx,$history,$p,$a['prior_intent']??null);self::assertNotReserved($tx,$p['ds_order'],$p['bank_reference'],$p['commercial_hash']);
                $fingerprint=self::hash([$p,$a]);
                if(!$apply)return ['status'=>'ELIGIBLE','fingerprint'=>$fingerprint,'execution_available'=>self::enabled($config),'amount'=>$p['amount']];
                self::need(is_string($expected)&&hash_equals($fingerprint,$expected));
                $id=(new UuidGenerator())->generate();
                InvoicePaymentLinkService::execute($tx,'INSERT INTO '.self::TABLE.' (UUID_AUTHORIZATION,DS_ORDER,ORDER_KEY,BANK_REFERENCE,COMMERCIAL_EVIDENCE_SHA256,ID_INSC,IDPAG,PROOF_JSON,PROOF_SHA256,BASELINE_JSON,BASELINE_SHA256,AUTHORIZED_BY) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                    [$id,$p['ds_order'],ManualIndependentHistoricalAuthorization::orderKey($p['ds_order']),$p['bank_reference'],$p['commercial_hash'],$p['inscription_id'],$p['idpag'],json_encode($p,JSON_THROW_ON_ERROR),self::hash($p),json_encode($a,JSON_THROW_ON_ERROR),self::hash($a),$actor['actor_id']],1);
                $row=self::orderRow($tx,$p['ds_order']);$owner=new self($tx,$row);
                $service=new PaymentService(new TransactionRunner($tx),new PaymentPayloadValidator(),new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator()));
                $payment=$service->registerExternalTpvInTransaction($tx,$owner);
                $root=(new EnrollmentFundMovementRepository(new UuidGenerator()))->insertExternalTpvRoot($tx,$owner,$payment);
                InvoicePaymentLinkService::execute($tx,'UPDATE '.self::TABLE.' SET UUID_PAYMENT=?,UUID_MOVEMENT=? WHERE UUID_AUTHORIZATION=? AND UUID_PAYMENT IS NULL AND UUID_MOVEMENT IS NULL',[$payment,$root,$id],1);
                $proof=self::projectionProof($tx,$id);
                (new TransitionalEnrollmentPaymentProjection())->prepareExternalTpvCharge($tx,$id);
                return ['status'=>'REGISTERED','uuid_payment'=>$payment,'proof'=>$proof];
            });
            if($result['status']!=='REGISTERED'||!$apply)return array_diff_key($result,['proof'=>true]);
            $proof=$result['proof'];$a=$proof['baseline'];$id=$proof['row']['UUID_AUTHORIZATION'];
            $op=hash('sha256',json_encode(['EXTERNAL_TPV_CHARGE',[$proof['row']['UUID_MOVEMENT']]],JSON_THROW_ON_ERROR));
            $lease=static function(PDO $s,PDO $w,array $plan)use($db,$web,$a,$id,$lock,$config):bool{
                if($s!==$db||$w!==$web||!self::enabled($config)||($plan['external_tpv_id']??null)!==$id)return false;
                foreach([[$s,$lock],[$s,\Prisma\Sif\Repository\EditionCancellationManifestRepository::editionLock($a['edition'])],[$w,CrossChannelEnrollmentLease::names([$a['id']])[0]]] as [$conn,$name]){
                    $r=InvoicePaymentLinkService::one($conn,'SELECT IS_USED_LOCK(?)=CONNECTION_ID() AS owned',[$name]);if((int)($r['owned']??0)!==1)return false;
                }return true;
            };
            $ack=(new TransitionalEnrollmentPaymentProjection())->recover($db,$web,$op,self::audit($proof['row']),$lease,null,$lease);
            self::need(($ack['status']??null)==='ACKNOWLEDGED');
            return ['status'=>'PROJECTED','uuid_payment'=>$result['uuid_payment']];
        });}finally{RedsysOrderCriticalSection::release($db,$lock);}}finally{RedsysOrderCriticalSection::release($db,$normalized);}
    }

    /** Only the process-local private owner can create this unallocated payment. */
    public function create(PDO $db,PaymentRepository $repo):string
    {
        $p=$this->commands($db);self::need(self::$creating===null);
        self::$creating=[$db,$p['idempotency_key'],$p['ds_order']];
        try{return $repo->createPayment($db,$p)['uuid_payment'];}finally{self::$creating=null;}
    }
    public function commands(PDO $db):array
    {
        self::need($db===$this->owner&&$db->inTransaction()&&$this->row['UUID_PAYMENT']===null);
        $p=json_decode($this->row['PROOF_JSON'],true,32,JSON_THROW_ON_ERROR);self::validate($p);
        self::need(hash_equals($this->row['PROOF_SHA256'],self::hash($p)));
        return self::payload($p);
    }
    public static function payload(array $p):array
    {
        self::validate($p);
        return ['idempotency_key'=>self::PREFIX.ManualIndependentHistoricalAuthorization::orderKey($p['ds_order']),
            'movement_type'=>'CHARGE','method'=>'REDSYS','source_channel'=>'RECONCILIATION','amount'=>$p['amount'],'movement_date'=>$p['movement_date'],
            'ds_order'=>$p['ds_order'],'provider_ref'=>$p['ds_order'],'reference'=>$p['bank_reference'],'idpag'=>$p['idpag'],'allocations'=>[]];
    }
    public function root(PDO $db,string $payment):array
    {
        $p=$this->commands($db);$proof=json_decode($this->row['PROOF_JSON'],true,32,JSON_THROW_ON_ERROR);
        $pay=InvoicePaymentLinkService::one($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$payment]);
        self::assertCharge($p,$pay);return ['id'=>$proof['inscription_id'],'amount'=>$p['amount'],'key'=>'EXTERNAL_TPV|'.$this->row['UUID_AUTHORIZATION'],'authorization'=>$this->row['UUID_AUTHORIZATION']];
    }
    private static function assertCharge(array $p,?array $pay):void
    {
        self::need($pay!==null&&$pay['IDEMPOTENCY_KEY']===$p['idempotency_key']&&$pay['ESTAT']==='CONFIRMED'&&$pay['TIPUS_MOVIMENT']==='CHARGE'
            &&$pay['METODE']==='REDSYS'&&$pay['SOURCE_CHANNEL']==='RECONCILIATION'&&$pay['IMPORT']===$p['amount']
            &&$pay['DATA_MOVIMENT']===$p['movement_date']&&$pay['DS_ORDER']===$p['ds_order']&&$pay['PROVIDER_REF']===$p['provider_ref']
            &&$pay['REFERENCIA_BANCARIA']===$p['reference']&&(int)$pay['IDPAG']===$p['idpag']
            &&hash_equals($pay['PAYLOAD_HASH'],self::hash($p)));
    }
    public static function projectionProof(PDO $db,string $id):array
    {
        self::need($db->inTransaction());
        $r=InvoicePaymentLinkService::one($db,'SELECT * FROM '.self::TABLE.' WHERE UUID_AUTHORIZATION=? FOR UPDATE',[$id]);self::need($r!==null);
        $p=json_decode($r['PROOF_JSON'],true,32,JSON_THROW_ON_ERROR);$a=json_decode($r['BASELINE_JSON'],true,32,JSON_THROW_ON_ERROR);
        self::validate($p);self::need(hash_equals($r['PROOF_SHA256'],self::hash($p))&&hash_equals($r['BASELINE_SHA256'],self::hash($a))
            &&$r['DS_ORDER']===$p['ds_order']&&$r['ORDER_KEY']===ManualIndependentHistoricalAuthorization::orderKey($p['ds_order'])
            &&$r['BANK_REFERENCE']===$p['bank_reference']&&$r['COMMERCIAL_EVIDENCE_SHA256']===$p['commercial_hash']
            &&(int)$r['ID_INSC']===$p['inscription_id']&&(int)$r['IDPAG']===$p['idpag']&&$a['id']===$p['inscription_id']&&$a['idpag']===$p['idpag']&&$a['nif']===$p['recipient_nif']);
        $pay=InvoicePaymentLinkService::one($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$r['UUID_PAYMENT']]);
        self::assertCharge(self::payload($p),$pay);
        $repo=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
        $claimed=$repo->findByExternalReceipt($db,self::payload($p),true);
        self::need($claimed!==null&&$claimed['UUID_PAYMENT']===$r['UUID_PAYMENT']);
        $root=InvoicePaymentLinkService::one($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=? FOR UPDATE',[$r['UUID_PAYMENT']]);
        self::need($root!==null&&$root['UUID_MOVEMENT']===$r['UUID_MOVEMENT']&&$root['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION'
            &&$root['ID_INSC_ORIGEN']===null&&$root['UUID_CREDIT']===null&&$root['UUID_FACTURA']===null&&$root['ID_FACTURA_LINIA']===null
            &&(int)$root['ID_INSC_DESTI']===$a['id']&&$root['IMPORT']===$p['amount']&&$root['CURRENCY']==='EUR'
            &&$root['IDEMPOTENCY_KEY']==='EXTERNAL_TPV|'.$id&&$root['CORRELATION_ID']===$id);
        self::need(!InvoicePaymentLinkService::rows($db,"SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? FOR UPDATE",[$root['UUID_MOVEMENT']]));
        if(isset($a['prior_intent']))self::assertBoundBankEvidence($db,$p,$a['prior_intent']);
        else self::assertNoLateBankEvidence($db,$p['ds_order']);
        return ['row'=>$r,'proof'=>$p,'baseline'=>$a];
    }
    public static function assertNoLateBankEvidence(PDO $db,string $order):void
    {
        $aliases=ManualIndependentHistoricalAuthorization::aliases($order);
        $args=ctype_digit($order)?$aliases:[strtoupper($order)];
        $condition=ctype_digit($order)?'DS_ORDER IN ('.implode(',',array_fill(0,count($args),'?')).')':'UPPER(DS_ORDER)=?';
        foreach(['redsys_payment_intent','redsys_notifications','redsys_signed_callback_evidence'] as $table)
            self::need(!InvoicePaymentLinkService::rows($db,"SELECT DS_ORDER FROM $table WHERE $condition FOR UPDATE",$args));
    }

    private static function acknowledged(PDO $db,array $proof,array $scope):array
    {
        $a=$proof['baseline'];$r=$proof['row'];
        self::need($scope['kind']==='CURS'&&$scope['idpag']===$a['idpag']&&$scope['member_ids']===[$a['id']]);
        $op=hash('sha256',json_encode(['EXTERNAL_TPV_CHARGE',[$r['UUID_MOVEMENT']]],JSON_THROW_ON_ERROR));
        $state=(new TransitionalEnrollmentPaymentProjection())->load($db,$op);
        self::need($state!==null&&$state['acknowledged']===true&&$state['plan']['external_tpv_id']===$r['UUID_AUTHORIZATION']);
        return ['proof_sha256'=>$r['PROOF_SHA256'],'recipient_nif'=>$proof['proof']['recipient_nif'],'authorization'=>$r['UUID_AUTHORIZATION']]+(isset($a['prior_intent'])?['prior_intent'=>$a['prior_intent']]:[]);
    }

    /** Existing receipt family (including assignment to an existing invoice)
     * must prove the original external owner and durable WEB ACK. */
    public static function fiscalEvidence(PDO $db,array $payment,array $scope):?array
    {
        if(!str_starts_with((string)($payment['IDEMPOTENCY_KEY']??''),self::PREFIX))return null;
        $run=static function(PDO $tx)use($payment,$scope):array{
            $row=self::orderRow($tx,$payment['DS_ORDER']);
            self::need($row!==null&&$row['UUID_PAYMENT']===$payment['UUID_PAYMENT']);
            $proof=self::projectionProof($tx,$row['UUID_AUTHORIZATION']);
            return self::acknowledged($tx,$proof,$scope);
        };
        return $db->inTransaction()?$run($db):(new TransactionRunner($db))->run($run);
    }

    /** Recognize the registered receipt without fabricating a signature/job. */
    /** Callback admission may keep an expired order VALIDATED only where
     * an independently authorized, real CHARGE already owns that intention.
     * This never changes the ordinary checkout/renewal policy. */
    public static function ownsCallbackIntent(PDO $db,array $intent,array $signedData):bool
    {
        if(($intent['SOURCE_TYPE']??null)!=='CURS'||!self::present($db))return false;
        $r=self::orderRow($db,$intent['DS_ORDER']);
        if($r===null)return false;
        $p=json_decode($r['PROOF_JSON'],true,32,JSON_THROW_ON_ERROR);
        $a=json_decode($r['BASELINE_JSON'],true,32,JSON_THROW_ON_ERROR);
        $bound=$a['prior_intent']??null;
        if(!is_array($bound)||!in_array($intent['STATUS']??null,['CREATED','PENDING'],true))return false;
        self::need(!InvoicePaymentLinkService::rows($db,'SELECT UUID_INTENT FROM redsys_payment_intent_revocation WHERE UUID_INTENT=? FOR UPDATE',[$intent['UUID_INTENT']]));
        self::need(hash_equals($r['PROOF_SHA256'],self::hash($p))&&hash_equals($r['BASELINE_SHA256'],self::hash($a))
            &&$bound['uuid_intent']===$intent['UUID_INTENT']&&$r['DS_ORDER']===$intent['DS_ORDER']
            &&($signedData['merchant_code']??null)===$p['merchant_code']);
        self::matchingIntent($db,$p,$bound);
        self::assertCharge(self::payload($p),InvoicePaymentLinkService::one($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$r['UUID_PAYMENT']]));
        return true;
    }

    /** The worker already owns the order lease and checked the genuine
     * signed receipt. ACK the existing completed fiscal graph instead of
     * invoking the native payment, invoice, WEB or mail writers again. */
    public static function acknowledgeCallback(PDO $db,array $job):?array
    {
        if(($job['SOURCE_TYPE']??null)!=='CURS'||!self::present($db))return null;
        $run=static function(PDO $tx)use($job):?array{
            $r=self::orderRow($tx,$job['DS_ORDER']);if(!$r)return null;
            $proof=self::projectionProof($tx,$r['UUID_AUTHORIZATION']);
            $a=$proof['baseline'];$p=$proof['proof'];$bound=$a['prior_intent']??null;
            self::need(is_array($bound)&&$bound['uuid_intent']===$job['UUID_INTENT']
                &&$bound['snapshot_sha256']===hash('sha256',$job['SNAPSHOT_JSON'])
                &&$bound['order']===$job['DS_ORDER']);
            $notification=InvoicePaymentLinkService::one($tx,'SELECT ID FROM redsys_notifications WHERE DS_ORDER=? FOR UPDATE',[$job['DS_ORDER']]);
            self::need($notification!==null&&(int)$notification['ID']===(int)$job['NOTIFICATION_ID']);
            $projection=(new TransitionalEnrollmentPaymentProjection())->load($tx,hash('sha256',json_encode(['EXTERNAL_TPV_CHARGE',[$r['UUID_MOVEMENT']]],JSON_THROW_ON_ERROR)));
            if(($projection['acknowledged']??false)!==true)throw SifException::unavailable('External TPV waiting for WEB projection');
            self::acknowledged($tx,$proof,['kind'=>'CURS','idpag'=>$a['idpag'],'member_ids'=>[$a['id']]]);
            $rows=InvoicePaymentLinkService::rows($tx,"SELECT a.UUID_FACTURA,a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO,f.NUM_VISIBLE,f.BILLING_NIF_CIF,f.TIPUS_FACTURA,f.ESTAT_FACTURA,
                EXISTS (SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=a.UUID_FACTURA AND r.IDPAG=? AND r.SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT') AND r.SOURCE_ID=?) AS OWNED,
                NOT EXISTS (SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=a.UUID_FACTURA AND r.SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT') AND (r.IDPAG IS NULL OR r.IDPAG<>? OR r.SOURCE_ID IS NULL OR r.SOURCE_ID<>?)) AS EXCLUSIVE_SCOPE,
                (SELECT COUNT(*) FROM factura_registres g WHERE g.UUID_FACTURA=a.UUID_FACTURA AND g.TIPUS_REGISTRE='ALTA') AS FISCAL_ALTA
                FROM payment_allocation a JOIN factura f ON f.UUID_FACTURA=a.UUID_FACTURA WHERE a.UUID_PAYMENT=? ORDER BY a.ID FOR UPDATE",
                [$a['idpag'],(string)$a['id'],$a['idpag'],(string)$a['id'],$r['UUID_PAYMENT']]);
            $sum=0;$allocations=[];$gross=ManualLinkedSettlementPolicy::cents($p['amount']);
            foreach($rows as $line){
                $n=ManualLinkedSettlementPolicy::cents($line['IMPORT_ASSIGNAT']);
                self::need($n>0&&in_array($line['TIPUS_ASSIGNACIO'],['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'],true)
                    &&$line['BILLING_NIF_CIF']===$p['recipient_nif']&&$line['TIPUS_FACTURA']==='F1'&&$line['ESTAT_FACTURA']==='ISSUED'
                    &&(int)$line['OWNED']===1&&(int)$line['EXCLUSIVE_SCOPE']===1&&(int)$line['FISCAL_ALTA']===1);
                $sum+=$n;$allocations[]=['uuid_factura'=>$line['UUID_FACTURA'],'amount'=>$line['IMPORT_ASSIGNAT']];
            }
            self::need($sum<=$gross);
            if($sum!==$gross)throw SifException::unavailable('External TPV already registered; waiting for its fiscal allocation');
            (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($tx,$r['UUID_PAYMENT']);
            $commercial=InvoicePaymentLinkService::one($tx,'SELECT * FROM commercial_operation WHERE UUID_OPERATION=? FOR UPDATE',[$bound['uuid_operation']]);
            self::need($commercial!==null&&count($rows)===1&&$commercial['UUID_FACTURA']===$rows[0]['UUID_FACTURA']);
            $effective=null;
            ManualWorkspaceHistoricalFiscalCommand::firstCourseFiscal($tx,array_replace($commercial,['BILLING_NIF_CIF'=>$p['recipient_nif']]),$a['id'],$a['idpag'],$commercial['UUID_FACTURA'],$r['UUID_PAYMENT'],$p['amount'],$effective);
            $tax=json_decode($effective['TAX_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
            $price=json_decode($effective['PRICE_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
            $classification=($tax['fiscal_classification']??null)==='ADVANCE'?'ADVANCE':($price['contract_total']===$p['amount']?'FULL_PAYMENT_INVOICE':'INSTALLMENT_INVOICE');
            $allocations[0]['fiscal_type']=$classification;
            $primary=InvoicePaymentLinkService::one($tx,'SELECT NUM_VISIBLE FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$commercial['UUID_FACTURA']]);
            self::need($primary!==null);
            $result=['ok'=>true,'status'=>'PROCESSED','idempotency_reused'=>true,'completion_mode'=>'EXTERNAL_TPV_RECEIPT_ACK',
                'uuid_factura'=>$commercial['UUID_FACTURA'],'num_visible'=>$primary['NUM_VISIBLE'],'uuid_payment'=>$r['UUID_PAYMENT'],
                'invoice_allocations'=>$allocations,'fiscal_payment_type'=>$classification,'legacy_sync_executed'=>false,'no_new_invoice'=>true,
                'payment_registered'=>false,'invoice_created'=>false];
            ManualHistoricalTpvHandoff::courseProjection($tx,['order'=>$p['ds_order'],'member_ids'=>[$a['id']],
                'idpag'=>$a['idpag'],'amount'=>$p['amount'],'contract_total'=>$price['contract_total'],'uuid_payment'=>$r['UUID_PAYMENT']],$result);
            return $result;
        };
        return $db->inTransaction()?$run($db):(new TransactionRunner($db))->run($run);
    }

    /** If the bank notification arrived while the operator prepared F1,
     * close its idle original queue entry using the existing audited ACK
     * owner. A live worker owns its lease; never steal it. */
    public static function completeIdleCallback(PDO $db,array $config,array $actor,array $scope,array $external):void
    {
        if(!isset($external['prior_intent'])||!ManualHistoricalTpvHandoff::enabled($config))return;
        $bound=$external['prior_intent'];
        $intent=InvoicePaymentLinkService::one($db,'SELECT * FROM redsys_payment_intent WHERE UUID_INTENT=? FOR UPDATE',[$bound['uuid_intent']]);
        $n=InvoicePaymentLinkService::one($db,'SELECT * FROM redsys_notifications WHERE DS_ORDER=? FOR UPDATE',[$bound['order']]);
        if($n===null)return;
        $queue=new \Prisma\Sif\Repository\RedsysCallbackQueueRepository(new UuidGenerator());
        $job=$queue->findByNotificationId($db,(int)$n['ID'],true);
        if($job===null||!in_array($job['STATUS'],['INCIDENT','QUEUED','RETRY'],true))return;
        $r=self::orderRow($db,$bound['order']);self::need($r!==null);
        $payment=InvoicePaymentLinkService::one($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$r['UUID_PAYMENT']]);
        $allocations=InvoicePaymentLinkService::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA,ID FOR UPDATE',[$r['UUID_PAYMENT']]);
        $signed=InvoicePaymentLinkService::one($db,'SELECT DS_ORDER,PAYLOAD_HASH,IMPORT,RESPONSE_CODE,STATUS FROM redsys_signed_callback_evidence WHERE DS_ORDER=? FOR UPDATE',[$bound['order']]);
        self::need($intent!==null&&$payment!==null&&$signed!==null);
        $proof=ManualHistoricalTpvHandoff::proof($scope,$intent,$n,$signed,$payment,$job,$allocations,true);
        $result=self::acknowledgeCallback($db,$job+['SOURCE_TYPE'=>$intent['SOURCE_TYPE'],'DS_ORDER'=>$intent['DS_ORDER'],'SNAPSHOT_JSON'=>$intent['SNAPSHOT_JSON']]);
        self::need($result!==null);
        $result['completion_mode']=ManualHistoricalTpvHandoff::ACK_MODE;
        $plan=ManualWorkspaceHistoricalReceiptCommand::allocations($allocations);
        ManualHistoricalTpvHandoff::acknowledgeExisting($db,$config,['proof'=>$proof,'result'=>$result,'plan'=>$plan,
            'fingerprint'=>self::hash([$proof,$plan,$result])],$actor);
    }

    public static function inspect(PDO $db,array $scope,string $order):?array
    {
        if(!self::present($db))return null;
        $run=static function(PDO $tx)use($scope,$order):?array{
            $row=self::orderRow($tx,$order);if(!$row)return null;
            try{
                self::need($row['DS_ORDER']===$order);
                $proof=self::projectionProof($tx,$row['UUID_AUTHORIZATION']);self::acknowledged($tx,$proof,$scope);
                $allocated=0;$gross=ManualLinkedSettlementPolicy::cents($proof['proof']['amount']);
                foreach(InvoicePaymentLinkService::rows($tx,'SELECT a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO,f.BILLING_NIF_CIF,f.TIPUS_FACTURA,f.ESTAT_FACTURA FROM payment_allocation a JOIN factura f ON f.UUID_FACTURA=a.UUID_FACTURA WHERE a.UUID_PAYMENT=? FOR UPDATE',[$row['UUID_PAYMENT']]) as $a){
                    self::need(in_array($a['TIPUS_ASSIGNACIO'],['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'],true)&&$a['BILLING_NIF_CIF']===$proof['proof']['recipient_nif']&&$a['TIPUS_FACTURA']==='F1'&&$a['ESTAT_FACTURA']==='ISSUED');
                    $allocated+=ManualLinkedSettlementPolicy::cents($a['IMPORT_ASSIGNAT']);
                }
                self::need($allocated>=0&&$allocated<=$gross);
                return ['state'=>$allocated===$gross?'RECEIPT_WITH_FISCAL_RESULT':($allocated===0?'RECEIPT_WITHOUT_FISCAL_RESULT':'RECEIPT_PARTIALLY_INVOICED'),'amount'=>$proof['proof']['amount'],'execution_available'=>false];
            }catch(SifException|\DomainException|\JsonException){return ['state'=>'REVIEW_REQUIRED','execution_available'=>false];}
        };
        return $db->inTransaction()?$run($db):(new TransactionRunner($db))->run($run);
    }

    public static function audit(array $r):array
    {
        return ['request_id'=>$r['UUID_AUTHORIZATION'],'source_environment'=>'DEV','source_channel'=>'PAY','actor_type'=>'HUMAN',
            'actor_id'=>$r['AUTHORIZED_BY'],'reason_code'=>'EXTERNAL_TPV_REGISTER'];
    }
    public static function assertRecoveryWeb(PDO $web,array $proof):void
    {
        $a=$proof['baseline'];$current=self::webRow($web,$a['idpag']);
        $target=$a['paid_cents']+ManualLinkedSettlementPolicy::cents($proof['proof']['amount']);
        self::need(in_array($current['paid_cents'],[$a['paid_cents'],$target],true));
        $expected=$a;unset($expected['prior_intent']);
        if($current['paid_cents']===$target){$expected['paid_cents']=$target;
            if($target===$a['contract_cents']){
                if($a['state']==='M')$expected['state']='1';
            }
            Uc002WebPaymentDatePostcondition::assert($a['paid_date'],$current['paid_date'],$target===$a['contract_cents'],$proof['proof']['movement_date']);
            $expected['paid_date']=$current['paid_date'];
        }
        self::need(self::hash($current)===self::hash($expected));
    }
}
