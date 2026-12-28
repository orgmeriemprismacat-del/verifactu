<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\StrictMoneyCents;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\PrivatePaymentRecoveryAccess;
use Prisma\Sif\Repository\PaymentRepository;

/** Human-verified bank settlement + independent commercial evidence.
 * Never synthesize a callback, overwrite a CHARGE or infer attribution by amount. */
final class ManualIndependentHistoricalTpvService
{
    private ?array $assignment=null;
    private static ?array $creating=null;
    private static ?array $issueOwner=null;
    public static function assertReceiptOwner(PDO $db,array $payload):void
    {
        if(str_starts_with((string)($payload['idempotency_key']??''),'PAYMENT|RECONCILIATION|MANUAL:')
            && self::$creating!==[$db,$payload['idempotency_key'],$payload['ds_order']??null])
            throw SifException::forbidden('Independent historical TPV owner required');
    }
    public function assignment(PDO $db):array
    {
        if(!$db->inTransaction()||$this->assignment===null||$this->assignment['db']!==$db)
            throw SifException::forbidden('Independent historical assignment capability unavailable');
        return $this->assignment['command'];
    }

    private static function date(string $value,string $zone):\DateTimeImmutable
    {
        $d=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value,new \DateTimeZone($zone));
        if(!$d||$d->format('Y-m-d H:i:s')!==$value)throw SifException::validation('Invalid historical evidence date');
        return $d;
    }

    public static function validate(array $p,bool $requiresInvoice=true):void
    {
        foreach(array_merge($requiresInvoice?['invoice_uuid']:[],['ds_order','recipient_nif','operation_reference','amount','movement_date','merchant_code','terminal','bank_reference','bank_hash','commercial_hash','verified_at']) as $k){
            if(!is_string($p[$k]??null)||trim($p[$k])!==$p[$k]||$p[$k]===''||preg_match('/[\x00-\x1f\x7f]/',$p[$k])||strlen($p[$k])>120)
                throw SifException::validation('Invalid historical evidence field');
        }
        if(!preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$p['ds_order'])
            ||($requiresInvoice&&!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$p['invoice_uuid']))
            ||!preg_match('/^\d{1,9}\.\d{2}$/D',$p['amount'])||StrictMoneyCents::parse($p['amount'])<=0
            ||!preg_match('/^\d{1,20}$/D',$p['merchant_code'])||!preg_match('/^\d{1,20}$/D',$p['terminal'])
            ||strlen($p['recipient_nif'])>20||strlen($p['operation_reference'])>80
            ||!preg_match('/^[a-f0-9]{64}$/D',$p['bank_hash'])||!preg_match('/^[a-f0-9]{64}$/D',$p['commercial_hash'])
            ||($p['bank_settled']??null)!==true||($p['commercial_confirmed']??null)!==true)
            throw SifException::validation('Independent bank and commercial verification required');
        $movement=self::date($p['movement_date'],getenv('SIF_BUSINESS_TIMEZONE')?:'Europe/Madrid');
        $verified=self::date($p['verified_at'],'UTC');
        if($movement>$verified||$verified->getTimestamp()>time())throw SifException::validation('Historical bank verification must follow receipt');
    }

    public function reconcile(PDO $db,array $actor,array $p,bool $apply):array
    {
        PrivatePaymentRecoveryAccess::assertAllowed($actor);
        return $this->reconcileOwned($db,$actor,$p,$apply,null);
    }
    public function reconcileReport(PDO $db,PDO $history,array $config,array $actor,array $p,bool $apply):array
    {
        ManualExternalTpvWorkspace::authorizeReport($db,$config,$actor);
        // This ordinary path only registers an already existing independent F1,
        // never takes over a frozen native Redsys issue/collection command.
        return $this->reconcileOwned($db,$actor,$p,$apply,$history);
    }
    private function reconcileOwned(PDO $db,array $actor,array $p,bool $apply,?PDO $reportHistory):array
    {
        TransitionalBusinessRuntime::assertDatabase($db,'sif');
        if($db->inTransaction())
            throw SifException::unavailable('Independent collection disabled');
        self::validate($p);
        $q=$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB' AND TABLE_NAME IN ('manual_independent_tpv_reconciliation','payment_transaction','payment_allocation','payment_external_receipt_claim','factura')");
        if(!$q||(int)$q->fetchColumn()!==5)throw SifException::unavailable('Historical receipt custody unavailable');
        $order=$p['ds_order'];$invoice=$p['invoice_uuid'];
        $normalized=ManualExternalTpvReceipt::acquireAliasLock($db,$order);
        try{$lock=RedsysOrderCriticalSection::acquire($db,$order);
        try{
            $intent=InvoicePaymentLinkService::one($db,'SELECT SOURCE_TYPE,SOURCE_ID FROM redsys_payment_intent WHERE DS_ORDER=?',[$order]);
            if($reportHistory!==null&&$intent!==null)throw SifException::conflict('Original native Redsys order requires its own owner');
            if(($intent['SOURCE_TYPE']??null)===ManualIndependentTpvService::ISSUE){
                if($intent['SOURCE_ID']!==$invoice||getenv('SIF_MANUAL_INVOICE_INDEPENDENT_DEV_ENABLED')!=='1'||getenv('SIF_MANUAL_INVOICE_OPTIONAL_MAIL_DEV_ENABLED')!=='1')
                    throw SifException::conflict('Historical original issue command or existing gate differs');
                return ManualIndependentTpvService::withCommand($db,$invoice,fn()=>$this->issue($db,$actor,$p,$apply));
            }
            if(getenv('SIF_MANUAL_INVOICE_PENDING_SETTLEMENT_DEV_ENABLED')!=='1')throw SifException::unavailable('Independent collection disabled');
            return InvoicePaymentReservationGuard::duringVerifiedSettlement($db,$invoice,$order,fn()=>(new TransactionRunner($db))->run(
            fn(PDO $tx)=>$this->locked($tx,$actor,$p,$apply,$reportHistory)
        ));}finally{RedsysOrderCriticalSection::release($db,$lock);}}finally{RedsysOrderCriticalSection::release($db,$normalized);}
    }

    /** The only historical issuance path here: reuse the already confirmed
     * independent fiscal snapshot, never build a new F1 from receipt metadata. */
    private function issue(PDO $db,array $actor,array $p,bool $apply):array
    {
        $plan=(new TransactionRunner($db))->run(fn(PDO $tx)=>$this->issuePlan($tx,$p));
        if(isset($plan['done']))return $plan['done'];
        if(!$apply)return ['ok'=>true,'status'=>'ELIGIBLE','will_issue'=>true,'existing_payment'=>$plan['payment']['UUID_PAYMENT']??null];
        $i=$plan['intent'];$s=$plan['snapshot'];$f=$s['fiscal'];
        $f['operation_date']??=substr($p['movement_date'],0,10);
        $f['payment']=$this->receiptPayload($p)+['allocation_type'=>'INVOICE_PAYMENT'];
        $invoices=new InvoiceService(new TransactionRunner($db),new InvoicePayloadValidator(),
            new \Prisma\Sif\Repository\FiscalSequenceRepository(),
            new \Prisma\Sif\Repository\InvoiceRepository(new UuidGenerator(),new \Prisma\Sif\Domain\HashCalculator()),
            new PaymentPayloadValidator(),new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator()));
        if(self::$issueOwner!==null)throw new \LogicException('Nested historic issue');
        self::$issueOwner=['db'=>$db,'key'=>$f['idempotency_key'],'proof'=>$p,'actor'=>$actor,'owner'=>$this];
        try{
            $issued=$invoices->issueInvoice($f,function(PDO $tx,array $issued)use($i,$s):void{
                ManualIndependentTpvService::assertIssueAttempt($tx,$i);
                $repo=new \Prisma\Sif\Repository\InvoiceBeforePaymentFiscalConfirmationRepository();
                $repo->record($tx,$s['confirmation'],$issued);$repo->assertRecorded($tx,$issued,$s['confirmation']['snapshot_hash']);
                ManualIndependentInvoiceNotice::enqueue($tx,$issued,$i['SOURCE_ID'],$s['reason']);
                (new ManualWorkspaceIndependentIssueService())->enqueuePrimaryMail($tx,$issued,$i['SOURCE_ID'],$s['reason'],$s['mail_choice'],$s['mail_email'],$s['confirmation']);
            });
        }finally{self::$issueOwner=null;}
        if(!is_string($issued['uuid_payment']??null)||!is_string($issued['uuid_factura']??null))throw SifException::unavailable('Historical issue ACK requires recovery');
        return ['ok'=>true,'status'=>'RECONCILED','uuid_factura'=>$issued['uuid_factura'],'uuid_payment'=>$issued['uuid_payment'],'will_issue'=>true];
    }

    /** New fiscal draft for an independently authorized, unassigned receipt. */
    public function prepareAuthorized(PDO $db,PDO $intra,PDO $history,array $config,array $actor,array $request):array
    {
        if(($config['env']??null)!=='development'||getenv('SIF_ENV')!=='development'
            ||!is_string($actor['actor_id']??null)||strlen($actor['actor_id'])>80)
            throw SifException::forbidden('Independent historical invoice operator unavailable');
        $id=strtolower((string)($request['command_id']??''));$draft=$request['draft']??null;$action=$request['action']??null;
        if(!is_array($draft)||!in_array($action,['PREVIEW','ISSUE'],true))throw SifException::validation('Invalid historical fiscal command');
        $payload=(new ManualWorkspaceIndependentInvoiceBuilder())->build($intra,$draft,$id,false,true);
        $order=$draft['receipt']['reference'];
        $lock=RedsysOrderCriticalSection::acquire($db,$order);
        try{
            $plan=(new TransactionRunner($db))->run(fn(PDO $tx)=>ManualIndependentHistoricalAuthorization::plan($tx,$intra,$history,$order,$id));
            $row=$plan['row'];$p=$plan['proof'];$reason=$draft['operation']['reference'];
            if((int)$row['ENTITY_ID']!==$draft['entity_id']||$payload['billing']['nif']!==$p['recipient_nif']
                ||$payload['totals']['total']!==$p['amount']||$reason!==$p['operation_reference']
                ||$draft['operation']['completed']!==$p['service_completed']||$draft['operation']['date']!==$p['service_date'])
                throw SifException::conflict('Fiscal proposal differs from authorized historical receipt');
            $choice=$draft['send_preference']??null;
            if(!in_array($choice,['CONTACT','GESTIO','ASK_AFTER_READY','NO_OPTIONAL_SEND'],true))throw SifException::validation('Invalid delivery choice');
            $selected=in_array($choice,['CONTACT','GESTIO'],true);
            $email=$choice==='CONTACT'?$payload['billing']['email']:'gestio@prisma.cat';
            if($selected&&(!filter_var($email,FILTER_VALIDATE_EMAIL)||($choice==='CONTACT'&&$email==='gestio@prisma.cat')))throw SifException::validation('Invalid delivery destination');
            $payload['operation_date']??=substr($p['movement_date'],0,10);
            $actor['request_id']=$id;
            $fiscal=(new InternalInvoiceIssuePayloadPolicy())->prepare($payload,$actor);
            $fiscal['payment']=self::receiptPayload($p)+['allocation_type'=>'INVOICE_PAYMENT'];
            $fp=(new PayloadIdempotencyValidator())->calculateHash(['mode'=>'TPV_HISTORICAL','draft'=>$payload,'proof'=>$row['PROOF_SHA256'],'actor'=>$actor['actor_id'],'choice'=>$choice,'entity'=>$draft['entity_id']]);
            $enabled=getenv('SIF_MANUAL_INVOICE_INDEPENDENT_DEV_ENABLED')==='1'&&getenv('SIF_MANUAL_INVOICE_OPTIONAL_MAIL_DEV_ENABLED')==='1';
            $already=$row['COMMAND_ID']!==null;
            if($already&&($row['ISSUED_BY']!==$actor['actor_id']||!hash_equals($row['FISCAL_FINGERPRINT'],$fp)))throw SifException::conflict('Original historical fiscal proposal differs');
            if($action==='PREVIEW'){
                $pdf=null;try{$pdf=ManualWorkspaceDraftPdf::render($config,$fiscal);}catch(\Throwable){}
                return ['ok'=>true,'status'=>'SIF_PREVIEW_VALID','fingerprint'=>$fp,'total'=>$payload['totals']['total'],
                    'receipt_mode'=>'TPV_HISTORICAL','eligible_for_issue'=>$enabled&&$selected&&!$already,'already_issued'=>$already,
                    'no_fiscal_write'=>true,'requires_human_bank_check'=>false,'draft_pdf_base64'=>$pdf,
                    'draft_pdf_available'=>$pdf!==null,'mail_previews'=>ManualIndependentInvoiceResguardMailComposer::draftPreviews($fiscal,$reason,false),
                    'aeat_transmission_enabled'=>getenv('SIF_AEAT_ENABLED')==='1','blocking_flags'=>array_values(array_filter(['SIF_MANUAL_INVOICE_INDEPENDENT_DEV_ENABLED','SIF_MANUAL_INVOICE_OPTIONAL_MAIL_DEV_ENABLED'],static fn($flag)=>getenv($flag)!=='1'))];
            }
            if(!$enabled||!$selected||($request['confirmed_fiscal_snapshot']??null)!==true||($request['bank_reviewed']??null)!==false
                ||!is_string($request['expected_fingerprint']??null)||!hash_equals($fp,$request['expected_fingerprint']))
                throw SifException::conflict('Historical fiscal confirmation disabled or stale');
            $workspace=new ManualWorkspaceIndependentIssueService();
            if(!$already){
                $confirmation=$workspace->fiscalConfirmation($fiscal,$actor,$id,$fp,$reason,$draft['entity_id']);
                $invoices=new InvoiceService(new TransactionRunner($db),new InvoicePayloadValidator(),
                    new \Prisma\Sif\Repository\FiscalSequenceRepository(),
                    new \Prisma\Sif\Repository\InvoiceRepository(new UuidGenerator(),new \Prisma\Sif\Domain\HashCalculator()),
                    new PaymentPayloadValidator(),new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator()));
                if(self::$issueOwner!==null)throw new \LogicException('Nested historic issue');
                self::$issueOwner=['db'=>$db,'key'=>$fiscal['idempotency_key'],'proof'=>$p,'actor'=>['actor_id'=>$row['AUTHORIZED_BY']],
                    'owner'=>$this,'authorization'=>$row,'intra'=>$intra,'history'=>$history,'command'=>$id,'issuer'=>$actor['actor_id'],'fingerprint'=>$fp];
                try{$issued=$invoices->issueInvoice($fiscal,function(PDO $tx,array $issued)use($workspace,$confirmation,$id,$reason,$choice,$email):void{
                    $repo=new \Prisma\Sif\Repository\InvoiceBeforePaymentFiscalConfirmationRepository();
                    $repo->record($tx,$confirmation,$issued);$repo->assertRecorded($tx,$issued,$confirmation['snapshot_hash']);
                    ManualIndependentInvoiceNotice::enqueue($tx,$issued,$id,$reason);
                    $workspace->enqueuePrimaryMail($tx,$issued,$id,$reason,$choice,$email,$confirmation);
                });}finally{self::$issueOwner=null;}
            }
            $proof=ManualIndependentHistoricalAuthorization::issueProof($db,$id);
            if(!$proof)throw SifException::unavailable('Historical issue ACK requires recovery');
            $result=$workspace->handle($db,null,$config,$actor,['action'=>'STATUS','command_id'=>$id]);
            return array_replace($result,['status'=>'SIF_INDEPENDENT_MANUAL_INVOICE_ISSUED','uuid_payment'=>$proof['UUID_PAYMENT'],'receipt_mode'=>'TPV_HISTORICAL','idempotency_reused'=>$already]);
        }finally{RedsysOrderCriticalSection::release($db,$lock);}
    }

    public static function receiptPayload(array $p):array
    {
        return ['idempotency_key'=>'PAYMENT|RECONCILIATION|MANUAL:'.$p['ds_order'],'movement_type'=>'CHARGE',
            'method'=>'REDSYS','source_channel'=>'RECONCILIATION','amount'=>$p['amount'],'movement_date'=>$p['movement_date'],
            'ds_order'=>$p['ds_order'],'provider_ref'=>$p['ds_order'],'reference'=>$p['bank_reference']];
    }

    /** Re-check source, ownership, journal and money during preview and inside
     * canonical fiscal transaction (after new F1 row, before CHARGE). */
    private function issuePlan(PDO $db,array $p,?string $newInvoice=null):array
    {
        ManualIndependentHistoricalAuthorization::assertNotReserved($db,$p['ds_order']);
        ManualExternalTpvReceipt::assertNotReserved($db,$p['ds_order'],$p['bank_reference'],$p['commercial_hash']);
        $i=InvoicePaymentLinkService::one($db,'SELECT * FROM redsys_payment_intent WHERE DS_ORDER=? FOR UPDATE',[$p['ds_order']]);
        if(!$i||$i['DS_ORDER']!==$p['ds_order']||$i['SOURCE_TYPE']!==ManualIndependentTpvService::ISSUE||$i['SOURCE_ID']!==$p['invoice_uuid']
            ||$i['IDPAG']!==null||$i['CURRENCY']!=='EUR'||$i['EXPECTED_AMOUNT']!==$p['amount']||$i['TERMINAL']!==$p['terminal']
            ||!in_array($i['STATUS'],['PENDING','REVIEW','PROCESSED'],true))throw SifException::conflict('Historical frozen issue identity differs');
        ManualIndependentTpvService::assertIssueAttempt($db,$i);
        $s=json_decode($i['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);$f=$s['fiscal']??[];
        if(($s['command_id']??null)!==$i['SOURCE_ID']||($s['merchant_code']??null)!==$p['merchant_code']||($s['reason']??null)!==$p['operation_reference']
            ||($f['idempotency_key']??null)!=='INTRANET|INDEPENDENT|'.$i['SOURCE_ID']||($f['created_by']??null)!==$i['CREATED_BY']
            ||($f['billing']['nif']??null)!==$p['recipient_nif']||($f['totals']['total']??null)!==$p['amount']||!empty($f['relations'])||isset($f['payment']))
            throw SifException::conflict('Historical commercial proof does not match frozen issue');
        $old=InvoicePaymentLinkService::one($db,'SELECT * FROM manual_independent_tpv_reconciliation WHERE DS_ORDER=? FOR UPDATE',[$p['ds_order']]);
        if($old){
            $done=self::settled($db,$i);
            if(!$done||!hash_equals($old['PROOF_SHA256'],(new PayloadIdempotencyValidator())->calculateHash($p))||$newInvoice!==null)
                throw SifException::conflict('Historical issue previously reconciled with different proof');
            return ['done'=>['ok'=>true,'status'=>'RECONCILED','will_issue'=>true,'uuid_factura'=>$done['UUID_FACTURA'],'uuid_payment'=>$done['UUID_PAYMENT'],'reused'=>true]];
        }
        $original=InvoicePaymentLinkService::one($db,'SELECT UUID_FACTURA FROM factura WHERE IDEMPOTENCY_KEY=? FOR UPDATE',[$f['idempotency_key']]);
        if(($original['UUID_FACTURA']??null)!==$newInvoice)throw SifException::conflict('Original fiscal command already issued');
        foreach([
            ['SELECT DS_ORDER FROM redsys_notifications WHERE DS_ORDER=? FOR UPDATE',[$p['ds_order']]],
            ['SELECT DS_ORDER FROM redsys_signed_callback_evidence WHERE DS_ORDER=? FOR UPDATE',[$p['ds_order']]],
            ['SELECT UUID_INTENT FROM redsys_callback_queue WHERE UUID_INTENT=? FOR UPDATE',[$i['UUID_INTENT']]],
            ['SELECT DS_ORDER FROM course_payment_fiscal_link WHERE DS_ORDER=? FOR UPDATE',[$p['ds_order']]],
            ['SELECT DS_ORDER FROM manual_independent_tpv_reconciliation WHERE BANK_REFERENCE=? FOR UPDATE',[$p['bank_reference']]],
        ] as [$sql,$args])if(InvoicePaymentLinkService::rows($db,$sql,$args))throw SifException::conflict('Original order requires another settlement owner');
        $repo=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
        $payment=$repo->findByExternalReceipt($db,$this->receiptPayload($p),true);
        if($payment){
            if($payment['DS_ORDER']!==$p['ds_order']||$payment['IDPAG']!==null||$payment['ESTAT']!=='CONFIRMED'||$payment['TIPUS_MOVIMENT']!=='CHARGE'
                ||$payment['METODE']!=='REDSYS'||$payment['IMPORT']!==$p['amount']||$payment['DATA_MOVIMENT']!==$p['movement_date'])
                throw SifException::conflict('Original historical CHARGE differs');
            foreach(['commercial_operation','enrollment_fund_movement','payment_allocation'] as $table)
                if(InvoicePaymentLinkService::rows($db,"SELECT UUID_PAYMENT FROM $table WHERE UUID_PAYMENT=? FOR UPDATE",[$payment['UUID_PAYMENT']]))
                    throw SifException::conflict('Original historical CHARGE already has an owner');
        }
        return ['intent'=>$i,'snapshot'=>$s,'payment'=>$payment];
    }

    public static function ownsInitialIssue(array $f):bool
    {
        return self::$issueOwner!==null&&($f['idempotency_key']??null)===self::$issueOwner['key']
            &&($f['payment']['ds_order']??null)===self::$issueOwner['proof']['ds_order']
            &&($f['payment']['source_channel']??null)==='RECONCILIATION'&&($f['payment']['method']??null)==='REDSYS';
    }

    public static function initialPayment(PDO $db,array $f,array $payload,string $invoice,PaymentRepository $repo):array
    {
        $owner=self::$issueOwner;
        if(!self::ownsInitialIssue($f)||$owner['db']!==$db||!$db->inTransaction())throw SifException::forbidden('Historical fiscal receipt owner unavailable');
        $p=$owner['proof'];$self=$owner['owner'];
        $new=$owner['authorization']??null;
        $plan=$new!==null?ManualIndependentHistoricalAuthorization::plan($db,$owner['intra'],$owner['history'],$p['ds_order'],$owner['command'],$invoice):$self->issuePlan($db,$p,$invoice);
        if($new!==null&&!hash_equals($new['PROOF_SHA256'],$plan['row']['PROOF_SHA256']))throw SifException::conflict('Historical authorization changed during issue');
        $i=$plan['intent']??null;$payment=$plan['payment'];
        if($payload['allocations']!==[['uuid_factura'=>$invoice,'amount'=>$p['amount'],'allocation_type'=>'INVOICE_PAYMENT']])
            throw SifException::conflict('Historical fiscal assignment differs');
        if($payment){
            $uuid=$payment['UUID_PAYMENT'];
            $self->assignment=['db'=>$db,'command'=>['uuid_payment'=>$uuid,'ds_order'=>$p['ds_order'],'allocation'=>$payload['allocations'][0]]];
            try{$repo->appendIndependentHistoricalTpvAllocation($db,$self);}finally{$self->assignment=null;}
            $repo->claimVerifiedExternalReceipts($db,$payload,$uuid);
        }else{
            self::$creating=[$db,$payload['idempotency_key'],$p['ds_order']];
            try{$uuid=$repo->createPayment($db,$payload)['uuid_payment'];}finally{self::$creating=null;}
        }
        $self->record($db,$owner['actor'],$p,$uuid,$invoice,$i['UUID_INTENT']??null);
        if($new!==null)ManualIndependentHistoricalAuthorization::consume($db,$new,$owner['command'],$owner['issuer'],$owner['fingerprint'],$invoice,$uuid);
        return ['uuid_payment'=>$uuid];
    }

    private function record(PDO $db,array $actor,array $p,string $uuid,string $invoice,?string $intent):void
    {
        InvoicePaymentLinkService::execute($db,'INSERT INTO manual_independent_tpv_reconciliation (DS_ORDER,UUID_FACTURA,UUID_PAYMENT,UUID_INTENT,PROOF_SHA256,BANK_EVIDENCE_SHA256,BANK_REFERENCE,COMMERCIAL_EVIDENCE_SHA256,OPERATION_REFERENCE,MERCHANT_CODE,TERMINAL,AMOUNT,MOVEMENT_DATE,BANK_VERIFIED_AT,ACTOR_ID) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [$p['ds_order'],$invoice,$uuid,$intent,(new PayloadIdempotencyValidator())->calculateHash($p),$p['bank_hash'],$p['bank_reference'],$p['commercial_hash'],$p['operation_reference'],$p['merchant_code'],$p['terminal'],$p['amount'],$p['movement_date'],$p['verified_at'],$actor['actor_id']],1);
    }

    private function locked(PDO $db,array $actor,array $p,bool $apply,?PDO $reportHistory=null):array
    {
        $order=$p['ds_order'];$invoice=$p['invoice_uuid'];
        ManualIndependentHistoricalAuthorization::assertNotReserved($db,$order);
        ManualExternalTpvReceipt::assertNotReserved($db,$order,$p['bank_reference'],$p['commercial_hash']);
        $f=InvoicePaymentLinkService::one($db,'SELECT * FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        if(!$f||$f['BILLING_NIF_CIF']!==$p['recipient_nif']||$p['movement_date']<$f['DATA_EMISSIO'])throw SifException::conflict('Independent recipient differs');
        (new ManualIndependentPendingPaymentScope())->assertOriginal($db,$f,$invoice);
        $audit=InvoicePaymentLinkService::one($db,'SELECT OPERATION_REASON FROM manual_invoice_independent_pending_audit WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        if(!$audit||$audit['OPERATION_REASON']!==$p['operation_reference'])throw SifException::conflict('Independent commercial reference differs');
        // This terminal only handles legacy orders with no competing owner, or
        // the exact native collection order of this original F1.
        $old=InvoicePaymentLinkService::one($db,'SELECT * FROM manual_independent_tpv_reconciliation WHERE DS_ORDER=? FOR UPDATE',[$order]);
        if($reportHistory!==null&&$old===null)ManualExternalTpvReceipt::assertOriginalUnclaimed($db,$reportHistory,$p);
        $i=InvoicePaymentLinkService::one($db,'SELECT * FROM redsys_payment_intent WHERE DS_ORDER=? FOR UPDATE',[$order]);
        if($i){
            $s=json_decode($i['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
            if($i['DS_ORDER']!==$order||$i['SOURCE_TYPE']!==ManualIndependentTpvService::COLLECT||$i['SOURCE_ID']!==$invoice||$i['IDPAG']!==null
                ||$i['EXPECTED_AMOUNT']!==$p['amount']||$i['CURRENCY']!=='EUR'||$i['TERMINAL']!==$p['terminal']
                ||($s['merchant_code']??null)!==$p['merchant_code']||($s['invoice_uuid']??null)!==$invoice
                ||!in_array($i['STATUS'],['PENDING','REVIEW','PROCESSED'],true))
                throw SifException::conflict('Historical order belongs to another owner');
            if(!$old&&InvoicePaymentLinkService::rows($db,'SELECT UUID_INTENT FROM redsys_callback_queue WHERE UUID_INTENT=? FOR UPDATE',[$i['UUID_INTENT']]))
                throw SifException::conflict('Native callback settlement belongs to worker');
        }
        // Keep any signed outcome immutable; never turn a denial/conflict into
        // money. Native orders with a signed callback remain the worker's job.
        $notifications=InvoicePaymentLinkService::rows($db,'SELECT * FROM redsys_notifications WHERE DS_ORDER=? FOR UPDATE',[$order]);
        $evidence=InvoicePaymentLinkService::rows($db,'SELECT * FROM redsys_signed_callback_evidence WHERE DS_ORDER=? FOR UPDATE',[$order]);
        if($old)self::assertBankJournal($db,$old);
        if(count($notifications)>1||count($evidence)>1||(!$old&&$i&&($notifications||$evidence)))
            throw SifException::conflict('Bank callback custody requires specialist review');
        if($notifications){
            $n=$notifications[0];
            if($n['DS_ORDER']!==$order||$n['IDPAG']!==null||$n['IMPORT']!==$p['amount']||$n['TERMINAL']!==$p['terminal']
                ||(string)$n['CURRENCY_CODE']!=='978'||$n['STATUS']!=='VALIDATED'||(int)$n['SIGNATURE_VALID']!==1
                ||!preg_match('/^00\d{2}$/D',(string)$n['RESPONSE_CODE']))
                throw SifException::conflict('Historical bank notification differs');
            if($evidence&&($evidence[0]['STATUS']!=='CAPTURED'||$evidence[0]['PAYLOAD_HASH']!==$n['PAYLOAD_HASH']
                ||$evidence[0]['IMPORT']!==$p['amount']||$evidence[0]['RESPONSE_CODE']!==$n['RESPONSE_CODE']))
                throw SifException::conflict('Historical signed evidence differs');
        }elseif($evidence)throw SifException::conflict('Historical signed evidence is orphaned');
        if(InvoicePaymentLinkService::rows($db,'SELECT DS_ORDER FROM course_payment_fiscal_link WHERE DS_ORDER=? FOR UPDATE',[$order]))
            throw SifException::conflict('Historical receipt has an academic fiscal owner');
        $repo=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
        $payload=['idempotency_key'=>'PAYMENT|RECONCILIATION|MANUAL:'.$order,'movement_type'=>'CHARGE','method'=>'REDSYS',
            'source_channel'=>'RECONCILIATION','amount'=>$p['amount'],'movement_date'=>$p['movement_date'],
            'ds_order'=>$order,'provider_ref'=>$order,'reference'=>$p['bank_reference'],'allocations'=>[['uuid_factura'=>$invoice,'amount'=>$p['amount'],'allocation_type'=>'INVOICE_PAYMENT']]];
        $payment=$repo->findByExternalReceipt($db,$payload,true);
        $proofHash=(new PayloadIdempotencyValidator())->calculateHash($p);
        $alloc=[];
        if($payment){
            $uuid=$payment['UUID_PAYMENT'];
            if($payment['DS_ORDER']!==$order||$payment['IDPAG']!==null||$payment['ESTAT']!=='CONFIRMED'||$payment['TIPUS_MOVIMENT']!=='CHARGE'
                ||$payment['METODE']!=='REDSYS'||$payment['IMPORT']!==$p['amount']||$payment['DATA_MOVIMENT']!==$p['movement_date'])
                throw SifException::conflict('Historical charge identity differs');
            foreach(['commercial_operation','enrollment_fund_movement'] as $table)
                if(InvoicePaymentLinkService::rows($db,"SELECT UUID_PAYMENT FROM $table WHERE UUID_PAYMENT=? FOR UPDATE",[$uuid]))
                    throw SifException::conflict('Historical charge already has a commercial or academic owner');
            $alloc=InvoicePaymentLinkService::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? FOR UPDATE',[$uuid]);
            if($alloc!==[]&&$alloc!==[['UUID_FACTURA'=>$invoice,'IMPORT_ASSIGNAT'=>$p['amount'],'TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT']])
                throw SifException::conflict('Historical charge already assigned elsewhere or partially');
        }
        if($old&&(!$payment||$alloc===[]||$old['UUID_PAYMENT']!==$payment['UUID_PAYMENT']||$old['UUID_FACTURA']!==$invoice||!hash_equals($old['PROOF_SHA256'],$proofHash)))
            throw SifException::conflict('Historical reconciliation already exists with different scope');
        if($old)return ['ok'=>true,'status'=>'RECONCILED','uuid_payment'=>$payment['UUID_PAYMENT'],'uuid_factura'=>$invoice,'reused'=>true];
        if(InvoicePaymentLinkService::rows($db,'SELECT DS_ORDER FROM manual_independent_tpv_reconciliation WHERE BANK_REFERENCE=? FOR UPDATE',[$p['bank_reference']]))
            throw SifException::conflict('Bank evidence reference already used');
        InvoicePaymentReservationGuard::assertAvailable($db,$invoice,$order);
        $net=0;
        foreach(InvoicePaymentLinkService::rows($db,'SELECT a.IMPORT_ASSIGNAT,p.ESTAT,p.TIPUS_MOVIMENT FROM payment_allocation a JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT WHERE a.UUID_FACTURA=? FOR UPDATE',[$invoice]) as $r){
            if($r['ESTAT']!=='CONFIRMED'||$r['TIPUS_MOVIMENT']!=='CHARGE')throw SifException::conflict('Independent balance needs specialist review');
            $net+=StrictMoneyCents::parse($r['IMPORT_ASSIGNAT']);
        }
        if($net>StrictMoneyCents::parse($f['TOTAL'])||($alloc===[]&&StrictMoneyCents::parse($p['amount'])>StrictMoneyCents::parse($f['TOTAL'])-$net))
            throw SifException::conflict('Historical receipt exceeds pending balance');
        if(!$apply)return ['ok'=>true,'status'=>'ELIGIBLE','uuid_factura'=>$invoice,'existing_payment'=>$payment['UUID_PAYMENT']??null];
        if(!$payment){
            self::$creating=[$db,$payload['idempotency_key'],$order];
            try{$result=(new PaymentService(new TransactionRunner($db),new PaymentPayloadValidator(),$repo))->registerPaymentInTransaction($db,$payload);}
            finally{self::$creating=null;}
            $uuid=$result['uuid_payment'];
        }else{
            $uuid=$payment['UUID_PAYMENT'];
            if($alloc===[]){
                $this->assignment=['db'=>$db,'command'=>['uuid_payment'=>$uuid,'ds_order'=>$order,'allocation'=>$payload['allocations'][0]]];
                try{$repo->appendIndependentHistoricalTpvAllocation($db,$this);}finally{$this->assignment=null;}
            }
            $repo->claimVerifiedExternalReceipts($db,$payload,$uuid);
        }
        $this->record($db,$actor,$p,$uuid,$invoice,$i['UUID_INTENT']??null);
        return ['ok'=>true,'status'=>'RECONCILED','uuid_payment'=>$uuid,'uuid_factura'=>$invoice,'reused'=>false];
    }

    /** Evidence of a committed native collection recovered from actual bank records. */
    public static function settled(PDO $db,array $i):?array
    {
        // No dependency on the additive table for ordinary native checkouts.
        $q=$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='manual_independent_tpv_reconciliation'");
        if(!$q||(int)$q->fetchColumn()!==1)return null;
        $target=$i['SOURCE_TYPE']===ManualIndependentTpvService::ISSUE?'f.IDEMPOTENCY_KEY=?':'r.UUID_FACTURA=?';
        $identity=$i['SOURCE_TYPE']===ManualIndependentTpvService::ISSUE?'INTRANET|INDEPENDENT|'.$i['SOURCE_ID']:$i['SOURCE_ID'];
        $done=InvoicePaymentLinkService::one($db,"SELECT p.UUID_PAYMENT,f.UUID_FACTURA,f.NUM_VISIBLE FROM manual_independent_tpv_reconciliation r
            JOIN payment_transaction p ON p.UUID_PAYMENT=r.UUID_PAYMENT
            JOIN payment_allocation a ON a.UUID_PAYMENT=p.UUID_PAYMENT AND a.UUID_FACTURA=r.UUID_FACTURA
            JOIN factura f ON f.UUID_FACTURA=r.UUID_FACTURA
            WHERE r.UUID_INTENT=? AND BINARY r.DS_ORDER=BINARY ? AND {$target} AND r.AMOUNT=? AND r.TERMINAL=?
            AND BINARY p.DS_ORDER=BINARY r.DS_ORDER AND p.IDPAG IS NULL AND p.ESTAT='CONFIRMED' AND p.TIPUS_MOVIMENT='CHARGE'
            AND p.METODE='REDSYS' AND p.IMPORT=r.AMOUNT AND p.DATA_MOVIMENT=r.MOVEMENT_DATE
            AND a.IMPORT_ASSIGNAT=p.IMPORT AND a.TIPUS_ASSIGNACIO='INVOICE_PAYMENT'
            AND (SELECT COUNT(*) FROM payment_allocation x WHERE x.UUID_PAYMENT=p.UUID_PAYMENT)=1
",
            [$i['UUID_INTENT'],$i['DS_ORDER'],$identity,$i['EXPECTED_AMOUNT'],$i['TERMINAL']]);
        if(!$done)return null;
        $r=InvoicePaymentLinkService::one($db,'SELECT * FROM manual_independent_tpv_reconciliation WHERE DS_ORDER=?',[$i['DS_ORDER']]);
        if(!$r)return null;
        self::assertBankJournal($db,$r);
        return $done;
    }

    public static function assertBankJournal(PDO $db,array $r,bool $external=false):void
    {
        $suffix=$db->inTransaction()?' FOR UPDATE':'';
        $n=InvoicePaymentLinkService::rows($db,'SELECT * FROM redsys_notifications WHERE DS_ORDER=?'.$suffix,[$r['DS_ORDER']]);
        $e=InvoicePaymentLinkService::rows($db,'SELECT * FROM redsys_signed_callback_evidence WHERE DS_ORDER=?'.$suffix,[$r['DS_ORDER']]);
        if(!$n&&!$e)return;
        if(count($n)!==1||count($e)>1||($r['UUID_INTENT']!==null&&count($e)!==1))throw SifException::conflict('Historical bank custody ambiguous');
        $n=$n[0];
        if($n['DS_ORDER']!==$r['DS_ORDER']||$n['IDPAG']!==null||$n['IMPORT']!==$r['AMOUNT']||$n['TERMINAL']!==$r['TERMINAL']
            ||(string)$n['CURRENCY_CODE']!=='978'||$n['STATUS']!=='VALIDATED'||(int)$n['SIGNATURE_VALID']!==1
            ||!preg_match('/^00\d{2}$/D',(string)$n['RESPONSE_CODE']))
            throw SifException::conflict('Historical bank outcome contradicts reconciliation');
        if($e&&($e[0]['STATUS']!=='CAPTURED'||$e[0]['PAYLOAD_HASH']!==$n['PAYLOAD_HASH']||$e[0]['IMPORT']!==$r['AMOUNT']||$e[0]['RESPONSE_CODE']!==$n['RESPONSE_CODE']))
            throw SifException::conflict('Historical signed evidence changed');
        if($external&&$r['UUID_INTENT']===null){
            $signed=json_decode($n['RAW_PAYLOAD_JSON']??'null',true,32,JSON_THROW_ON_ERROR);
            $date=(new ConfirmedRedsysReceiptDate())->fromNotification($n);
            if((isset($signed['merchant_code'])&&$signed['merchant_code']!==$r['MERCHANT_CODE'])
                ||(isset($signed['transaction_type'])&&(string)$signed['transaction_type']!=='0')
                ||($date!==null&&$date!==$r['MOVEMENT_DATE']))throw SifException::conflict('Historical bank proof contradicts signed evidence');
        }
        if($r['UUID_INTENT']!==null){
            $signed=json_decode($n['RAW_PAYLOAD_JSON']??'',true,32,JSON_THROW_ON_ERROR);
            if(($signed['merchant_code']??null)!==$r['MERCHANT_CODE']||(string)($signed['transaction_type']??'')!=='0'
                ||($n['SIGNATURE_VERSION']??null)!=='HMAC_SHA512_V2'
                ||(new ConfirmedRedsysReceiptDate())->fromNotification($n)!==$r['MOVEMENT_DATE'])throw SifException::conflict('Historical signed payment differs');
        }
    }

    public static function assertInvoiceHistory(PDO $db,string $invoice):void
    {
        $q=$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='manual_independent_tpv_reconciliation'");
        if(!$q||(int)$q->fetchColumn()!==1)return;
        foreach(InvoicePaymentLinkService::rows($db,'SELECT * FROM manual_independent_tpv_reconciliation WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]) as $r)
            self::assertBankJournal($db,$r,ManualIndependentHistoricalAuthorization::present($db)&&InvoicePaymentLinkService::one($db,'SELECT DS_ORDER FROM manual_independent_tpv_authorization WHERE DS_ORDER=?',[$r['DS_ORDER']])!==null);
    }
}
