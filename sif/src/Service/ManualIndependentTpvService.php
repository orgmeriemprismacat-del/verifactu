<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\StrictMoneyCents;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentFiscalConfirmationRepository;

/** Independent manual invoices: only an original, signed native Redsys
 * authorization may create a card receipt. No enrollment/WEB projection,
 * arbitrary DS_ORDER association, or operator-declared card receipt. */
final class ManualIndependentTpvService implements RedsysIntentHandler
{
    public const ISSUE='MANUAL_TPV_ISSUE';
    public const COLLECT='MANUAL_TPV_COLLECT';
    private static ?array $nativeIssue=null;

    public function __construct(private string $source=self::ISSUE,private ?InvoiceService $invoices=null) {}
    public function sourceType():string {return $this->source;}
    public static function isNativeIssue(array $payload):bool {
        return self::$nativeIssue!==null && self::$nativeIssue===[$payload['idempotency_key']??null,$payload['payment']['ds_order']??null]
            && ($payload['payment']['method']??null)==='REDSYS' && ($payload['payment']['source_channel']??null)==='REDSYS';
    }
    private static function uuid(mixed $id):string {
        if(!is_string($id)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$id))throw SifException::validation('Invalid independent TPV identity');
        return $id;
    }
    public static function withCommand(PDO $db,string $id,callable $run):array {
        self::uuid($id);
        $lock='sif:manual:'.hash('sha1',$id);
        $q=$db->prepare('SELECT GET_LOCK(?,10)');$q->execute([$lock]);
        if((int)$q->fetchColumn()!==1)throw SifException::unavailable('Manual command lock unavailable');
        $q->closeCursor();
        try{return $run();}finally{$q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);$q->closeCursor();}
    }
    private static function enabled(string $source):bool {
        return getenv('SIF_ENV')==='development' && getenv($source===self::ISSUE
            ?'SIF_MANUAL_INVOICE_INDEPENDENT_DEV_ENABLED':'SIF_MANUAL_INVOICE_PENDING_SETTLEMENT_DEV_ENABLED')==='1'
            && ($source!==self::ISSUE||getenv('SIF_MANUAL_INVOICE_OPTIONAL_MAIL_DEV_ENABLED')==='1');
    }
    private static function rows(PDO $db,string $source,string $id,bool $lock=false):array {
        return InvoicePaymentLinkService::rows($db,'SELECT * FROM redsys_payment_intent WHERE SOURCE_TYPE=? AND SOURCE_ID=? ORDER BY DS_ORDER'.($lock?' FOR UPDATE':''),[$source,$id]);
    }
    public static function hasIssueIntent(PDO $db,string $id):bool {return self::rows($db,self::ISSUE,$id)!==[];}
    public static function invoice(PDO $db,string $id):array {
        $f=InvoicePaymentLinkService::one($db,'SELECT * FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$id]);
        if(!$f)throw SifException::notFound('Independent invoice not found');
        (new ManualIndependentPendingPaymentScope())->assertOriginal($db,$f,$id);
        return $f;
    }
    public static function outstanding(PDO $db,array $f):string {
        $rows=InvoicePaymentLinkService::rows($db,"SELECT a.IMPORT_ASSIGNAT,p.TIPUS_MOVIMENT,p.ESTAT FROM payment_allocation a JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT WHERE a.UUID_FACTURA=? FOR UPDATE",[$f['UUID_FACTURA']]);
        $net=0;foreach($rows as $r){
            if($r['ESTAT']!=='CONFIRMED'||$r['TIPUS_MOVIMENT']!=='CHARGE')throw SifException::conflict('Independent invoice requires financial reconciliation');
            $net+=StrictMoneyCents::parse($r['IMPORT_ASSIGNAT']);
        }
        $total=StrictMoneyCents::parse($f['TOTAL']);if($net<0||$net>$total)throw SifException::conflict('Invalid independent balance');
        return InvoicePaymentLinkService::money($total-$net);
    }
    /** Exact settled receipt, never inferred from an equal amount. */
    public static function settled(PDO $db,array $i):?array {
        $sql="SELECT p.UUID_PAYMENT,a.UUID_FACTURA,f.NUM_VISIBLE FROM payment_transaction p
            JOIN payment_allocation a ON a.UUID_PAYMENT=p.UUID_PAYMENT
            JOIN factura f ON f.UUID_FACTURA=a.UUID_FACTURA
            JOIN redsys_notifications n ON BINARY n.DS_ORDER=BINARY p.DS_ORDER
            JOIN redsys_signed_callback_evidence e ON BINARY e.DS_ORDER=BINARY n.DS_ORDER AND e.PAYLOAD_HASH=n.PAYLOAD_HASH
            WHERE BINARY p.DS_ORDER=BINARY ? AND p.METODE='REDSYS' AND p.ESTAT='CONFIRMED' AND p.TIPUS_MOVIMENT='CHARGE'
            AND p.IDPAG IS NULL AND p.SOURCE_CHANNEL='REDSYS' AND p.IMPORT=? AND a.IMPORT_ASSIGNAT=p.IMPORT AND a.TIPUS_ASSIGNACIO='INVOICE_PAYMENT'
            AND n.STATUS='VALIDATED' AND n.SIGNATURE_VALID=1 AND n.IMPORT=p.IMPORT AND e.STATUS='CAPTURED' AND e.IMPORT=p.IMPORT AND n.CURRENCY_CODE='978'
            AND (SELECT COUNT(*) FROM redsys_signed_callback_evidence j WHERE BINARY j.DS_ORDER=BINARY p.DS_ORDER)=1
            AND (SELECT COUNT(*) FROM payment_allocation x WHERE x.UUID_PAYMENT=p.UUID_PAYMENT)=1";
        $args=[$i['DS_ORDER'],$i['EXPECTED_AMOUNT']];
        if($i['SOURCE_TYPE']===self::COLLECT){$sql.=' AND f.UUID_FACTURA=?';$args[]=$i['SOURCE_ID'];}
        else{$sql.=' AND f.IDEMPOTENCY_KEY=?';$args[]='INTRANET|INDEPENDENT|'.$i['SOURCE_ID'];}
        $done=InvoicePaymentLinkService::one($db,$sql,$args);
        return $done??ManualIndependentHistoricalTpvService::settled($db,$i);
    }
    /** Every old order remains an immutable barrier unless its proof still holds. */
    private static function activeIssue(PDO $db,string $id):array {
        if(!$db->inTransaction())throw new \LogicException('Locked issue history required');
        $active=[];$retired=[];
        foreach(self::rows($db,self::ISSUE,$id,true) as $i){
            if($i['STATUS']==='CANCELLED'){ManualIndependentTpvRetirement::assertRetired($db,$i);$retired[]=$i;}
            else $active[]=$i;
        }
        if(count($active)>1)throw SifException::conflict('Ambiguous independent TPV command');
        return [$active[0]??null,$retired];
    }
    public static function assertIssueAttempt(PDO $db,array $i):void
    {
        [$active]=self::activeIssue($db,$i['SOURCE_ID']);
        if(!$active||$active['UUID_INTENT']!==$i['UUID_INTENT']||$active['DS_ORDER']!==$i['DS_ORDER'])
            throw SifException::conflict('Original issue TPV history changed');
    }
    public static function retryIssue(PDO $db,string $id,string $actor):array {
        TransitionalBusinessRuntime::assertDatabase($db,'sif');
        if(!self::enabled(self::ISSUE))throw SifException::conflict('Independent TPV issuance disabled');
        return self::withCommand($db,$id,fn()=>(new TransactionRunner($db))->run(function(PDO $tx)use($id,$actor):array{
            [$active,$retired]=self::activeIssue($tx,$id);
            if($active!==null){$result=self::status($tx,$active,$actor);if($result['status']==='TPV_SETTLED')throw SifException::conflict('Original command already settled; consult status');return $result;}
            if(!$retired||InvoicePaymentLinkService::one($tx,'SELECT UUID_FACTURA FROM factura WHERE IDEMPOTENCY_KEY=? FOR UPDATE',['INTRANET|INDEPENDENT|'.$id]))
                throw SifException::conflict('No retired independent command available');
            $first=$retired[0];$snapshot=json_decode($first['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
            unset($snapshot['merchant_identity'],$snapshot['merchant_code']);
            foreach($retired as $old){
                $other=json_decode($old['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
                unset($other['merchant_identity'],$other['merchant_code']);
                if($old['CREATED_BY']!==$actor||$old['EXPECTED_AMOUNT']!==$first['EXPECTED_AMOUNT']||$other!==$snapshot)
                    throw SifException::conflict('Retired frozen command differs');
            }
            return self::reserve($tx,self::ISSUE,$id,$actor,$first['EXPECTED_AMOUNT'],$snapshot);
        }));
    }
    /** Mail and recovery only consume the committed, exact signed receipt. */
    public static function issueProof(PDO $db,string $command):?array {
        if(!$db->inTransaction())return (new TransactionRunner($db))->run(fn(PDO $tx)=>['proof'=>self::issueProof($tx,$command)])['proof'];
        [$i,$retired]=self::activeIssue($db,$command);
        if($i===null){if($retired===[])return null;throw SifException::conflict('Independent TPV command retired');}
        $done=self::settled($db,$i);
        if($done===null)throw SifException::conflict('Independent signed TPV receipt is not settled');
        $snap=json_decode($i['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        return $done+['OPERATION_REASON'=>$snap['reason'],'ACTOR_ID'=>$i['CREATED_BY'],'AMOUNT'=>$i['EXPECTED_AMOUNT'],'DS_ORDER'=>$i['DS_ORDER']];
    }
    /** Called under the same invoice-row mutex used by rectifications/payments. */
    public static function assertAvailable(PDO $db,string $invoice,?string $order):void {
        $f=InvoicePaymentLinkService::one($db,'SELECT IDEMPOTENCY_KEY FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        if(str_starts_with((string)($f['IDEMPOTENCY_KEY']??''),'INTRANET|INDEPENDENT|')){
            ManualIndependentHistoricalTpvService::assertInvoiceHistory($db,$invoice);
            $command=substr($f['IDEMPOTENCY_KEY'],strlen('INTRANET|INDEPENDENT|'));
            foreach(self::rows($db,self::ISSUE,$command,true) as $prior)if($prior['STATUS']==='CANCELLED')ManualIndependentTpvRetirement::assertRetired($db,$prior);
        }
        foreach(self::rows($db,self::COLLECT,$invoice,true) as $i){
            if($i['STATUS']==='CANCELLED'){ManualIndependentTpvRetirement::assertRetired($db,$i);continue;}
            if(self::settled($db,$i)!==null)continue;
            if(InvoicePaymentReservationGuard::isSettlingOn($db,$invoice,$i['DS_ORDER'])&&$order===$i['DS_ORDER'])continue;
            throw SifException::conflict('Independent TPV authorization still requires reconciliation');
        }
    }
    public function prepare(PDO $db,PDO $intra,array $config,array $actor,array $request):array {
        TransitionalBusinessRuntime::assertDatabase($db,'sif');
        TransitionalBusinessRuntime::assertDatabase($intra,'intranet');
        if(getenv('SIF_ENV')!=='development'||($config['env']??null)!=='development'||!is_string($actor['actor_id']??null)||strlen($actor['actor_id'])>80)throw SifException::forbidden('Independent TPV operator or environment differs');
        $id=self::uuid(strtolower((string)($request['command_id']??'')));
        $action=$request['action']??null;
        $draft=$request['draft']??null;
        if(!is_array($draft)||!in_array($action,['PREVIEW','ISSUE'],true))throw SifException::validation('Invalid native TPV command');
        $payload=(new ManualWorkspaceIndependentInvoiceBuilder())->build($intra,$draft,$id,true);
        $reason=$draft['operation']['reference'];
        $choice=$draft['send_preference']??null;
        if(!in_array($choice,['CONTACT','GESTIO','ASK_AFTER_READY','NO_OPTIONAL_SEND'],true))throw SifException::validation('Invalid delivery choice');
        $selected=in_array($choice,['CONTACT','GESTIO'],true);
        $email=$choice==='CONTACT'?$payload['billing']['email']:'gestio@prisma.cat';
        if($selected&&(!filter_var($email,FILTER_VALIDATE_EMAIL)||($choice==='CONTACT'&&$email==='gestio@prisma.cat')))throw SifException::validation('Invalid delivery destination');
        $fp=(new PayloadIdempotencyValidator())->calculateHash(['mode'=>self::ISSUE,'draft'=>$payload,'actor'=>$actor['actor_id'],'choice'=>$choice,'entity'=>$draft['entity_id']]);
        $existing=InvoicePaymentLinkService::one($db,'SELECT UUID_FACTURA FROM factura WHERE IDEMPOTENCY_KEY=?',[$payload['idempotency_key']]);
        $intents=self::rows($db,self::ISSUE,$id);
        if($action==='PREVIEW'){
            $pdf=null;try{$pdf=ManualWorkspaceDraftPdf::render($config,$payload);}catch(\Throwable){}
            $ready=self::enabled(self::ISSUE)&&$selected&&$existing===null&&$intents===[];
            if($ready){try{self::merchant();}catch(\Throwable){$ready=false;}}
            return ['ok'=>true,'status'=>'SIF_PREVIEW_VALID','fingerprint'=>$fp,'total'=>$payload['totals']['total'],
                'receipt_mode'=>'TPV_INTENT','eligible_for_issue'=>$ready,'already_issued'=>$existing!==null||$intents!==[],
                'no_fiscal_write'=>true,'requires_human_bank_check'=>false,'draft_pdf_base64'=>$pdf,
                'draft_pdf_available'=>$pdf!==null,'mail_previews'=>ManualIndependentInvoiceResguardMailComposer::draftPreviews($payload,$reason,false),
                'aeat_transmission_enabled'=>getenv('SIF_AEAT_ENABLED')==='1','blocking_flags'=>[]];
        }
        if(!self::enabled(self::ISSUE)||!$selected||($request['confirmed_fiscal_snapshot']??null)!==true
            ||($request['bank_reviewed']??null)!==false||!is_string($request['expected_fingerprint']??null)
            ||!hash_equals($fp,$request['expected_fingerprint']))throw SifException::conflict('Native TPV confirmation disabled or stale');
        if($intents!==[]){return (new TransactionRunner($db))->run(function(PDO $tx)use($id,$fp,$actor):array{
            [$active,$retired]=self::activeIssue($tx,$id);$i=$active??end($retired);
            if(!$i)throw SifException::conflict('Original command unavailable');
            $prior=json_decode($i['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
            if(($prior['confirmation']['snapshot']['confirmed_preview_fingerprint']??null)!==$fp)throw SifException::conflict('Original TPV draft differs');
            return self::status($tx,$i,$actor['actor_id']);});}
        if($existing!==null)throw SifException::conflict('Manual invoice already issued');
        $actor['request_id']=$id;
        $fiscal=(new InternalInvoiceIssuePayloadPolicy())->prepare($payload,$actor);
        $confirmation=(new ManualWorkspaceIndependentIssueService())->fiscalConfirmation($fiscal,$actor,$id,$fp,$reason,$draft['entity_id']);
        return (new TransactionRunner($db))->run(fn(PDO $tx)=>self::reserve($tx,self::ISSUE,$id,$actor['actor_id'],$payload['totals']['total'],
            ['command_id'=>$id,'fiscal'=>$fiscal,'confirmation'=>$confirmation,'reason'=>$reason,'mail_choice'=>$choice,'mail_email'=>$email]));
    }
    public static function issueStatus(PDO $db,string $id,string $actor):?array {
        return (new TransactionRunner($db))->run(function(PDO $tx)use($id,$actor):array{
            [$active,$retired]=self::activeIssue($tx,$id);
            $i=$active??end($retired);
            return ['result'=>$i?self::status($tx,$i,$actor):null];
        })['result'];
    }
    /** Exact visible F1 number, not a technical identifier or a partial match. */
    public static function collectionInvoiceNumber(mixed $value):string {
        if(!is_string($value)||!preg_match('/^[A-Za-z0-9._\/-]{1,30}$/D',$value))
            throw SifException::validation('Invalid original invoice number');
        return $value;
    }
    public static function collection(PDO $db,array $actor,array $request,array $config=[]):array {
        TransitionalBusinessRuntime::assertDatabase($db,'sif');
        if(getenv('SIF_ENV')!=='development'||!is_string($actor['actor_id']??null)||strlen($actor['actor_id'])>80)throw SifException::forbidden('Independent collection operator or environment differs');
        $action=$request['action']??null;
        if(!in_array($action,['TPV_COLLECTION_LOOKUP','TPV_COLLECTION_STATUS','TPV_COLLECTION_START'],true))
            throw SifException::validation('Invalid independent collection action');
        $lookup=$action==='TPV_COLLECTION_LOOKUP';
        $identity=$lookup?self::collectionInvoiceNumber($request['invoice_number']??null):self::uuid($request['invoice_uuid']??null);
        $command=$lookup?null:self::uuid($request['command_id']??null);
        return (new TransactionRunner($db))->run(function(PDO $tx)use($actor,$request,$action,$lookup,$identity,$command,$config):array{
            if($lookup){
                // Use the indexed visible number, then demand byte-exact identity.
                $matches=InvoicePaymentLinkService::rows($tx,'SELECT UUID_FACTURA,NUM_VISIBLE FROM factura WHERE NUM_VISIBLE=? AND BINARY NUM_VISIBLE=BINARY ? LIMIT 2 FOR UPDATE',[$identity,$identity]);
                if(count($matches)!==1||$matches[0]['NUM_VISIBLE']!==$identity)
                    throw SifException::notFound('Original independent invoice not found');
                $invoice=self::uuid($matches[0]['UUID_FACTURA']);
            }else $invoice=$identity;
            $f=self::invoice($tx,$invoice);
            $metadata=['invoice_uuid'=>$invoice,'num_visible'=>$f['NUM_VISIBLE'],'invoice_total'=>$f['TOTAL'],'execution_available'=>false,'transfer_available'=>false];
            $rows=self::rows($tx,self::COLLECT,$invoice,true);
            foreach($rows as $i){$s=json_decode($i['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
                if(!$lookup&&($s['command_id']??null)===$command){
                    if($action==='TPV_COLLECTION_START'&&($request['amount']??null)!==$i['EXPECTED_AMOUNT'])throw SifException::conflict('Original TPV amount differs');
                    return self::status($tx,$i,$actor['actor_id'])+$metadata;
                }
            }
            if($action!=='TPV_COLLECTION_START'){
                $unresolved=[];
                foreach($rows as $i){
                    if($i['STATUS']==='CANCELLED'){ManualIndependentTpvRetirement::assertRetired($tx,$i);continue;}
                    if(self::settled($tx,$i)!==null)continue;
                    $unresolved[]=$i;
                }
                if(count($unresolved)>1)return ['ok'=>true,'status'=>'TPV_REVIEW']+$metadata;
                if(count($unresolved)===1){
                    $i=$unresolved[0];
                    if($i['CREATED_BY']===$actor['actor_id'])return self::status($tx,$i,$actor['actor_id'])+$metadata;
                    return ['ok'=>true,'status'=>'TPV_REVIEW','ds_order'=>$i['DS_ORDER'],'amount'=>$i['EXPECTED_AMOUNT']]+$metadata;
                }
                $outstanding=self::outstanding($tx,$f);
                if(StrictMoneyCents::parse($outstanding)>0){
                    try{
                        InvoicePaymentReservationGuard::assertAvailable($tx,$invoice);
                        $metadata['transfer_available']=ManualIndependentTransferService::enabled($config);
                        if(self::enabled(self::COLLECT)){
                            self::merchant();
                            $metadata['execution_available']=true;
                        }
                    }catch(SifException $e){
                        // No reservation is created by a lookup. Existing fences
                        // and the merchant gate are checked again on START.
                        if(!in_array($e->getCode(),[409,503],true))throw $e;
                    }
                }
                return ['ok'=>true,'status'=>'NOT_RESERVED','outstanding'=>$outstanding]+$metadata;
            }
            if(!self::enabled(self::COLLECT)||($request['confirmed']??null)!==true)throw SifException::conflict('Independent TPV collection disabled');
            InvoicePaymentReservationGuard::assertAvailable($tx,$invoice);
            $amount=$request['amount']??null;
            if(!is_string($amount)||!preg_match('/^[0-9]{1,9}\.\d{2}$/D',$amount)
                ||StrictMoneyCents::parse($amount)<1||StrictMoneyCents::parse($amount)>StrictMoneyCents::parse(self::outstanding($tx,$f)))throw SifException::conflict('Invalid independent TPV amount');
            return self::reserve($tx,self::COLLECT,$invoice,$actor['actor_id'],$amount,['command_id'=>$command,'invoice_uuid'=>$invoice])+$metadata;
        });
    }
    private static function merchant():array {
        $m=InvoicePaymentLinkRuntime::merchant();
        $callbackKey=trim((string)getenv('SIF_REDSYS_MERCHANT_KEY'));
        $callbackCode=trim((string)(getenv('SIF_REDSYS_MERCHANT_CODE')?:getenv('REDSYS_MERCHANT_CODE')));
        $v2=static fn(string $k):string=>str_pad(substr(trim($k),0,16),16,'0');
        if($callbackKey===''||$callbackCode!==$m['merchant']||!hash_equals($v2($callbackKey),$v2($m['key'])))throw SifException::unavailable('Independent TPV callback merchant credentials differ');
        require_once dirname(__DIR__,2).'/private/checkout-release/inc/apiRedsys.php';
        if(!class_exists('RedsysAPI')||!method_exists('RedsysAPI','createMerchantSignatureV2'))throw SifException::unavailable('Native TPV signer unavailable');
        return $m;
    }
    private static function merchantIdentity(array $m):string {
        return hash('sha256',InvoicePaymentLinkService::json([$m['merchant'],$m['terminal'],$m['gateway'],$m['callback']]));
    }
    private static function bank(array $i,bool $public=false):array {
        $m=self::merchant();$snapshot=json_decode($i['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        if($i['TERMINAL']!==$m['terminal']||($snapshot['merchant_identity']??null)!==self::merchantIdentity($m))throw SifException::conflict('Reserved merchant identity changed');
        $api=new \RedsysAPI();
        foreach(['DS_MERCHANT_AMOUNT'=>StrictMoneyCents::parse($i['EXPECTED_AMOUNT']),'DS_MERCHANT_ORDER'=>$i['DS_ORDER'],
            'DS_MERCHANT_MERCHANTCODE'=>$m['merchant'],'DS_MERCHANT_CURRENCY'=>'978','DS_MERCHANT_TRANSACTIONTYPE'=>'0',
            'DS_MERCHANT_TERMINAL'=>$m['terminal'],'DS_MERCHANT_MERCHANTURL'=>$m['callback'],
            'DS_MERCHANT_URLOK'=>$public?'https://pay-dev.prisma.cat'.InvoicePaymentLinkService::PUBLIC_PATH:'https://intranet-dev.prisma.cat/facturacio/factures/crear-factura-manual/',
            'DS_MERCHANT_URLKO'=>$public?'https://pay-dev.prisma.cat'.InvoicePaymentLinkService::PUBLIC_PATH:'https://intranet-dev.prisma.cat/facturacio/factures/crear-factura-manual/',
            'DS_MERCHANT_PRODUCTDESCRIPTION'=>'Factura PrisMa','DS_MERCHANT_MERCHANTDATA'=>'MANUALINDEPENDENT'] as $k=>$v)$api->setParameter($k,$v);
        return ['gateway'=>$m['gateway'],'params'=>$api->createMerchantParametersV2(),'signature'=>$api->createMerchantSignatureV2($m['key'])];
    }
    private static function reserve(PDO $db,string $source,string $id,string $actor,string $amount,array $snapshot,bool $public=false):array {
        $m=self::merchant();$order=(new RedsysDsOrderGenerator())->generate();
        $snapshot['merchant_identity']=self::merchantIdentity($m);$snapshot['merchant_code']=$m['merchant'];
        $row=['UUID_INTENT'=>(new UuidGenerator())->generate(),'DS_ORDER'=>$order,'SOURCE_TYPE'=>$source,'SOURCE_ID'=>$id,
            'EXPECTED_AMOUNT'=>$amount,'TERMINAL'=>$m['terminal'],'CREATED_BY'=>$actor,'STATUS'=>'PENDING',
            'EXPIRES_AT'=>gmdate('Y-m-d H:i:s',time()+1800),'SNAPSHOT_JSON'=>InvoicePaymentLinkService::json($snapshot)];
        $bank=self::bank($row,$public);
        (new RedsysPaymentIntentRepository())->insert($db,['uuid_intent'=>$row['UUID_INTENT'],'ds_order'=>$order,'idpag'=>null,
            'source_type'=>$source,'source_id'=>$id,'expected_amount'=>$amount,'currency'=>'EUR','terminal'=>$m['terminal'],
            'snapshot_json'=>InvoicePaymentLinkService::json($snapshot),'status'=>'PENDING','created_by'=>$actor,'expires_at'=>$row['EXPIRES_AT']]);
        return ['ok'=>true,'status'=>'TPV_PENDING','ds_order'=>$order,'amount'=>$amount,'checkout'=>$bank,'command_id'=>$snapshot['command_id'],'payment_url'=>$public?null:self::publicUrl($row)];
    }
    private static function status(PDO $db,array $i,string $actor,bool $public=false):array {
        if($i['CREATED_BY']!==$actor)throw SifException::forbidden('Independent TPV belongs to another operator');
        $done=self::settled($db,$i);$snapshot=json_decode($i['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        $result=['ok'=>true,'ds_order'=>$i['DS_ORDER'],'amount'=>$i['EXPECTED_AMOUNT'],'command_id'=>$snapshot['command_id']];
        if($i['STATUS']==='CANCELLED'){ManualIndependentTpvRetirement::assertRetired($db,$i);return $result+['status'=>'TPV_RETIRED'];}
        if($done!==null)return $result+['status'=>'TPV_SETTLED','uuid_factura'=>$done['UUID_FACTURA'],'uuid_payment'=>$done['UUID_PAYMENT'],'num_visible'=>$done['NUM_VISIBLE']];
        $note=(new RedsysNotificationRepository())->findByDsOrder($db,$i['DS_ORDER']);
        $archived=InvoicePaymentLinkService::rows($db,'SELECT STATUS FROM redsys_signed_callback_evidence WHERE BINARY DS_ORDER=BINARY ?',[$i['DS_ORDER']]);
        if(($note['STATUS']??null)==='VALIDATED' && $i['STATUS']==='PENDING')return $result+['status'=>'TPV_PENDING','checkout'=>null];
        if($note!==null||$archived!==[]||$i['STATUS']!=='PENDING'||strtotime($i['EXPIRES_AT'].' UTC')<=time())return $result+['status'=>'TPV_REVIEW'];
        return $result+['status'=>'TPV_PENDING','checkout'=>self::enabled($i['SOURCE_TYPE'])?self::bank($i,$public):null]+($public?[]:['payment_url'=>self::publicUrl($i)]);
    }
    /** Public invitation for an already operator-authorized native intent.
     * Same existing signing key, separate token domain, no new flags,
     * no new order, no amount, recipient or actor supplied by the browser. */
    public static function publicAvailable():bool
    {
        if(!self::enabled(self::ISSUE)&&!self::enabled(self::COLLECT))return false;
        try{InvoicePaymentLinkRuntime::key();return true;}catch(\Throwable){return false;}
    }
    private static function publicUrl(array $i):?string
    {
        if(!self::publicAvailable()||!self::enabled($i['SOURCE_TYPE']))return null;
        $expires=strtotime($i['EXPIRES_AT'].' UTC');
        if($expires===false||$expires<=time())return null;
        $body='mi1.'.str_replace('-','',$i['UUID_INTENT']).'.'.$expires;
        return 'https://pay-dev.prisma.cat'.InvoicePaymentLinkService::PUBLIC_PATH.'#'.$body.'.'
            .hash_hmac('sha256',$body,InvoicePaymentLinkRuntime::key());
    }
    public static function verifyPublicToken(string $token,string $key,int $now):array
    {
        if(!preg_match('/^((?:mi1|mi2)\.([a-f0-9]{32})\.([1-9][0-9]{9}))\.([a-f0-9]{64})$/D',$token,$m)
            ||!hash_equals(hash_hmac('sha256',$m[1],$key),$m[4])||(int)$m[3]<=$now)
            throw SifException::forbidden('Independent payment invitation invalid or expired');
        $hex=$m[2];
        return ['kind'=>substr($m[1],0,3),'uuid'=>substr($hex,0,8).'-'.substr($hex,8,4).'-'.substr($hex,12,4).'-'.substr($hex,16,4).'-'.substr($hex,20),'expires'=>(int)$m[3]];
    }
    public static function publicCheckout(PDO $db,string $token,bool $start,?string $reviewedAmount=null):array
    {
        TransitionalBusinessRuntime::assertDatabase($db,'sif');
        if(!self::publicAvailable())throw SifException::unavailable('Independent payment invitation unavailable');
        $identity=self::verifyPublicToken($token,InvoicePaymentLinkRuntime::key(),time());
        if($identity['kind']==='mi2')return self::publicInvoiceCheckout($db,$identity,$start,$reviewedAmount);
        $original=InvoicePaymentLinkService::one($db,'SELECT SOURCE_TYPE,SOURCE_ID FROM redsys_payment_intent WHERE UUID_INTENT=?',[$identity['uuid']]);
        if(!$original||!in_array($original['SOURCE_TYPE'],[self::ISSUE,self::COLLECT],true)
            ||!self::enabled($original['SOURCE_TYPE']))throw SifException::forbidden('Independent payment invitation unavailable');
        $run=fn()=>(new TransactionRunner($db))->run(function(PDO $tx)use($original,$identity,$start):array{
            $source=$original['SOURCE_TYPE'];$id=$original['SOURCE_ID'];
            $f=$source===self::COLLECT?self::invoice($tx,$id):null;
            $rows=self::rows($tx,$source,$id,true);
            $i=null;foreach($rows as $row)if($row['UUID_INTENT']===$identity['uuid'])$i=$row;
            if(!$i||strtotime($i['EXPIRES_AT'].' UTC')!==$identity['expires']||$identity['expires']<=time()
                ||!self::enabled($source))throw SifException::conflict('Independent payment invitation changed');
            if($source===self::ISSUE)self::assertIssueAttempt($tx,$i);
            elseif(StrictMoneyCents::parse(self::outstanding($tx,$f))<StrictMoneyCents::parse($i['EXPECTED_AMOUNT']))
                throw SifException::conflict('Independent payment balance changed');
            $status=self::status($tx,$i,$i['CREATED_BY'],true);
            if($status['status']!=='TPV_PENDING'||!is_array($status['checkout']??null))
                throw SifException::conflict('Independent payment already confirmed or under reconciliation');
            $number=$f['NUM_VISIBLE']??'Pendent d’emissió';
            $result=['invoice_number'=>$number,'invoice_numbers'=>$f?[$number]:[],'amount'=>$i['EXPECTED_AMOUNT'],'independent_issue'=>$source===self::ISSUE,'resumed'=>true];
            if(!$start){
                $payload=$source===self::ISSUE?json_decode($i['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR)['fiscal']
                    :(new \Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository())->loadFrozen($tx,$id)['payload'];
                $result+=self::publicDescription($payload);
            }
            return $start?$result+['checkout'=>$status['checkout']]:$result;
        });
        return $original['SOURCE_TYPE']===self::ISSUE?self::withCommand($db,$original['SOURCE_ID'],$run):$run();
    }

    /** A pending issued F1 can be invited for 30 days from its original
     * issue date. The signer is the owner, not the browser; this read does
     * not reserve a TPV or write anything to SIF. */
    public static function publicInvoiceUrl(PDO $db,string $invoice):?string
    {
        if(!self::enabled(self::COLLECT)||!self::publicAvailable())return null;
        try{
            $result=(new TransactionRunner($db))->run(function(PDO $tx)use($invoice):array{
                $f=self::invoice($tx,$invoice);$expires=self::invoiceExpiry($f);
                if($expires<=time()||StrictMoneyCents::parse(self::outstanding($tx,$f))<=0)return ['url'=>null];
                InvoicePaymentReservationGuard::assertAvailable($tx,$invoice);
                $body='mi2.'.str_replace('-','',$invoice).'.'.$expires;
                return ['url'=>'https://pay-dev.prisma.cat'.InvoicePaymentLinkService::PUBLIC_PATH.'#'.$body.'.'
                    .hash_hmac('sha256',$body,InvoicePaymentLinkRuntime::key())];
            });
            return $result['url'];
        }catch(SifException $e){if($e->getCode()===409)return null;throw $e;}
    }
    private static function invoiceExpiry(array $f):int
    {
        $day=substr((string)($f['DATA_EMISSIO']??''),0,10);
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$day,new \DateTimeZone('Europe/Madrid'));
        if(!$date||$date->format('Y-m-d')!==$day)throw SifException::conflict('Invalid independent invoice issue date');
        return $date->modify('+30 days')->getTimestamp();
    }
    private static function publicInvoiceCheckout(PDO $db,array $identity,bool $start,?string $reviewedAmount):array
    {
        if(!self::enabled(self::COLLECT))throw SifException::unavailable('Independent collection invitation disabled');
        return (new TransactionRunner($db))->run(function(PDO $tx)use($identity,$start,$reviewedAmount):array{
            $invoice=$identity['uuid'];$f=self::invoice($tx,$invoice);
            if(self::invoiceExpiry($f)!==$identity['expires']||$identity['expires']<=time()
                ||!is_string($f['CREATED_BY']??null)||$f['CREATED_BY']==='')
                throw SifException::conflict('Independent invoice invitation changed');
            $balance=self::outstanding($tx,$f);
            if($start&&$reviewedAmount!==$balance)throw SifException::conflict('Payment amount changed; open the invitation again');
            if(StrictMoneyCents::parse($balance)<=0)throw SifException::conflict('Invoice has no outstanding amount');
            // Stable command per signed invitation. A retired or uncertain
            // attempt must be reconciled by staff, not replaced by a click.
            $h=hash('sha256','MANUAL_INDEPENDENT_PUBLIC|'.$invoice.'|'.$identity['expires']);
            $command=substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-8'.substr($h,17,3).'-'.substr($h,20,12);
            $result=['invoice_number'=>$f['NUM_VISIBLE'],'invoice_numbers'=>[$f['NUM_VISIBLE']],'amount'=>$balance];
            if(!$start)$result+=self::publicDescription((new \Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository())->loadFrozen($tx,$invoice)['payload']);
            foreach(self::rows($tx,self::COLLECT,$invoice,true) as $i){
                $snap=json_decode($i['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
                if(($snap['command_id']??null)!==$command)continue;
                $status=self::status($tx,$i,$f['CREATED_BY'],true);
                if($status['status']!=='TPV_PENDING'||!is_array($status['checkout']??null)||$i['EXPECTED_AMOUNT']!==$balance)
                    throw SifException::conflict('Original public payment must be reconciled');
                return $result+['resumed'=>true]+($start?['checkout'=>$status['checkout']]:[]);
            }
            InvoicePaymentReservationGuard::assertAvailable($tx,$invoice);
            if(!$start)return $result;
            $reserved=self::reserve($tx,self::COLLECT,$invoice,$f['CREATED_BY'],$balance,['command_id'=>$command,'invoice_uuid'=>$invoice],true);
            return $result+['checkout'=>$reserved['checkout']];
        });
    }

    private static function publicDescription(array $payload):array
    {
        return ['billing_name'=>(string)($payload['billing']['name']??''),
            'formation_lines'=>array_map(static fn(array $line):array=>['concept'=>(string)($line['concept']??''),
                'detail'=>str_starts_with((string)($line['detail']??''),'Realitzat per: ')?explode("\n",(string)$line['detail'],2)[0]:''],
                $payload['lines']??[])];
    }

    public function issueFromIntentSnapshot(PDO $db,string $order,array $snapshot):array {
        TransitionalBusinessRuntime::assertDatabase($db,'sif');
        if(getenv('SIF_ENV')!=='development')throw SifException::unavailable('Independent TPV DEV only');
        $i=(new RedsysPaymentIntentRepository())->findByDsOrder($db,$order);
        $note=(new RedsysNotificationRepository())->findByDsOrder($db,$order);
        $hash=new PayloadIdempotencyValidator();
        if(!$i||!$note||$i['SOURCE_TYPE']!==$this->source||$i['STATUS']!=='PENDING'||$i['IDPAG']!==null||$i['CURRENCY']!=='EUR'
            ||$note['IDPAG']!==null||$note['STATUS']!=='VALIDATED'||(int)$note['SIGNATURE_VALID']!==1
            ||$note['IMPORT']!==$i['EXPECTED_AMOUNT']||(string)$note['TERMINAL']!==(string)$i['TERMINAL']||(string)$note['CURRENCY_CODE']!=='978'
            ||$hash->calculateHash($snapshot)!==$hash->calculateHash(json_decode($i['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR)))
            throw SifException::conflict('Independent TPV evidence differs');
        // New source never admits pre-journal legacy callbacks.
        if(count(InvoicePaymentLinkService::rows($db,'SELECT STATUS FROM redsys_signed_callback_evidence WHERE BINARY DS_ORDER=BINARY ?',[$order]))!==1)throw SifException::conflict('Missing signed TPV custody');
        (new RedsysSignedCallbackEvidenceRepository())->assertWorkerMaySettle($db,$order);
        $signed=json_decode((string)($note['RAW_PAYLOAD_JSON']??''),true,32,JSON_THROW_ON_ERROR);
        if(!is_string($snapshot['merchant_code']??null)||($signed['merchant_code']??null)!==$snapshot['merchant_code']
            ||(string)($signed['transaction_type']??'')!=='0'||($note['SIGNATURE_VERSION']??null)!=='HMAC_SHA512_V2')throw SifException::conflict('Independent TPV signed merchant or operation differs');
        $date=(new ConfirmedRedsysReceiptDate())->fromNotification($note);
        if($date===null)throw SifException::conflict('Signed receipt date required');
        $recovered=ManualIndependentHistoricalTpvService::settled($db,$i);
        if($recovered!==null)return ['ok'=>true,'idempotency_reused'=>true,'uuid_factura'=>$recovered['UUID_FACTURA'],
            'uuid_payment'=>$recovered['UUID_PAYMENT'],'num_visible'=>$recovered['NUM_VISIBLE'],'no_new_invoice'=>true];
        $payment=['idempotency_key'=>'PAYMENT|REDSYS|MANUAL:'.$order,'movement_type'=>'CHARGE','method'=>'REDSYS','source_channel'=>'REDSYS',
            'amount'=>$i['EXPECTED_AMOUNT'],'movement_date'=>$date,'provider_ref'=>$order,'ds_order'=>$order];
        if($this->source===self::ISSUE){
            $f=$snapshot['fiscal']??[];
            if($this->invoices===null||($f['idempotency_key']??null)!=='INTRANET|INDEPENDENT|'.$i['SOURCE_ID']
                ||($f['created_by']??null)!==$i['CREATED_BY']||($f['totals']['total']??null)!==$i['EXPECTED_AMOUNT']
                ||!empty($f['relations'])||isset($f['payment']))throw SifException::conflict('Invalid frozen independent invoice');
            $f['operation_date']??=substr($date,0,10);$f['payment']=$payment+['allocation_type'=>'INVOICE_PAYMENT'];
            self::$nativeIssue=[$f['idempotency_key'],$order];
            try{return $this->invoices->issueInvoice($f,function(PDO $tx,array $issued)use($snapshot,$i):void{
                [$active]=self::activeIssue($tx,$i['SOURCE_ID']);
                if(!$active||$active['UUID_INTENT']!==$i['UUID_INTENT'])throw SifException::conflict('Issue TPV history changed');
                $confirmation=$snapshot['confirmation'];$repo=new InvoiceBeforePaymentFiscalConfirmationRepository();
                $repo->record($tx,$confirmation,$issued);$repo->assertRecorded($tx,$issued,$confirmation['snapshot_hash']);
                ManualIndependentInvoiceNotice::enqueue($tx,$issued,$i['SOURCE_ID'],$snapshot['reason']);
                (new ManualWorkspaceIndependentIssueService())->enqueuePrimaryMail($tx,$issued,$i['SOURCE_ID'],$snapshot['reason'],$snapshot['mail_choice'],$snapshot['mail_email'],$confirmation);
            });}finally{self::$nativeIssue=null;}
        }
        $invoice=$i['SOURCE_ID'];if(($snapshot['invoice_uuid']??null)!==$invoice)throw SifException::conflict('Collection target differs');
        return InvoicePaymentReservationGuard::duringVerifiedSettlement($db,$invoice,$order,fn()=>(new TransactionRunner($db))->run(function(PDO $tx)use($invoice,$payment,$i):array{
            $done=self::settled($tx,$i);
            if($done!==null)return ['ok'=>true,'uuid_factura'=>$invoice,'uuid_payment'=>$done['UUID_PAYMENT'],'num_visible'=>$done['NUM_VISIBLE'],'idempotency_reused'=>true,'no_new_invoice'=>true];
            $f=self::invoice($tx,$invoice);
            if(StrictMoneyCents::parse($payment['amount'])>StrictMoneyCents::parse(self::outstanding($tx,$f)))throw SifException::conflict('Independent outstanding balance changed');
            $result=(new PaymentService(new TransactionRunner($tx),new PaymentPayloadValidator(),new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator())))
                ->registerPaymentInTransaction($tx,$payment+['allocations'=>[['uuid_factura'=>$invoice,'amount'=>$payment['amount'],'allocation_type'=>'INVOICE_PAYMENT']]]);
            return $result+['uuid_factura'=>$invoice,'num_visible'=>$f['NUM_VISIBLE'],'no_new_invoice'=>true];
        }));
    }
}
