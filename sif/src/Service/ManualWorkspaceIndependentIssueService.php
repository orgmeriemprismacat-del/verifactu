<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentFiscalConfirmationRepository;
use Prisma\Sif\Domain\StrictMoneyCents;

/**
 * SIF-only independent, bank-reviewed invoice issuer. CURS/PACK/GRUP and
 * UC004 invoices cannot reach this service. All fiscal work goes through
 * InvoiceService. HMAC, role checks and DEV-only gates are required.
 */
final class ManualWorkspaceIndependentIssueService
{
    /** Read-only exact bank reference check: no recipient, ownership, amounts or reusable payment ID. */
    public function checkBankReference(PDO $sif,array $config,array $actor,array $request):array
    {
        if(getenv('SIF_ENV')!=='development'||($config['env']??null)!=='development'
            ||$sif->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev')
            throw SifException::unavailable('Manual bank reference check is DEV-only');
        (new InternalInvoiceIssueScopeResolver((array)($config['invoice_issue']['write_roles']??[])))->resolve($actor);
        if(array_keys($request)!==['action','term']||$request['action']!=='CHECK_BANK_REFERENCE'
            ||!is_string($request['term'])||trim($request['term'])!==$request['term']
            ||$request['term']===''||strlen($request['term'])>120||preg_match('//u',$request['term'])!==1
            ||preg_match('/[\x00-\x1f\x7f]/',$request['term'])!==0)
            throw SifException::validation('Invalid bank reference search');
        try {
            $position=$this->existingBankPayment($sif,$request['term'])===null?'NOT_FOUND':'FOUND';
        } catch(SifException $error) {
            if($error->getCode()!==409)throw $error;
            $position='REVIEW_REQUIRED';
        }
        return ['ok'=>true,'status'=>'BANK_REFERENCE_CHECK','position'=>$position,'no_fiscal_write'=>true];
    }

    public function handle(PDO $sif, PDO $intranet, array $config, array $actor, array $request): array
    {
        $env=(string)(getenv('SIF_ENV')?:'');
        if ($env!=='development' || ($config['env']??null)!=='development'
            || $sif->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev'
            || $intranet->query('SELECT DATABASE()')->fetchColumn()!=='intra_dev') {
            throw SifException::unavailable('Manual invoice workspace is DEV-only');
        }
        $actor=(new InternalInvoiceIssueScopeResolver(
            (array)($config['invoice_issue']['write_roles']??[])
        ))->resolve($actor);
        // factura.CREATED_BY is VARCHAR(80). Reject an oversized HMAC
        // actor before any preview/issue/transaction; never let MySQL
        // truncate the fiscal owner or break STATUS ownership.
        if (!is_string($actor['actor_id']??null)
            || strlen($actor['actor_id'])>80) {
            throw SifException::forbidden('Manual invoice operator identity exceeds fiscal storage');
        }
        if (!is_array($request) || array_is_list($request)
            || !is_string($request['action']??null)
            || !is_string($request['command_id']??null)
            || !in_array($request['action'],['PREVIEW','ISSUE','STATUS','SEND_OPTIONAL','LOOKUP_RECEIPT'],true)) {
            throw SifException::validation('Invalid SIF manual invoice command');
        }
        $action=$request['action'];
        $keys=match($action) {
            'PREVIEW'=>['action','command_id','draft'],
            'LOOKUP_RECEIPT'=>['action','command_id','entity_id','term'],
            'ISSUE'=>['action','command_id','draft','expected_fingerprint',
                'confirmed_fiscal_snapshot','bank_reviewed'],
            'STATUS'=>['action','command_id'],
            'SEND_OPTIONAL'=>['action','command_id','destination'],
        };
        if (array_keys($request)!==$keys
            || preg_match(
                '/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di',
                $request['command_id']
            )!==1) {
            throw SifException::validation('Manual invoice command has missing or extra fields');
        }
        $commandId=strtolower($request['command_id']);
        if ($action==='LOOKUP_RECEIPT') {
            return ['ok'=>true,'status'=>'RECEIPT_LOOKUP','no_fiscal_write'=>true,
                'receipt'=>(new ManualWorkspaceExistingReceiptReadModel())->lookup(
                    $sif,$intranet,$request['entity_id'],$request['term']
                )];
        }
        if ($action==='SEND_OPTIONAL') {
            return $this->queueOptionalEmail(
                $sif,$commandId,(string)$actor['actor_id'],(string)$request['destination']
            );
        }
        if ($action==='STATUS') {
            // Reconciliation uses a durable SIF key; NEVER reconstruct
            // current entity, lines or bank details after possible COMMIT.
            $existing=$this->findInvoice($sif,'INTRANET|INDEPENDENT|'.$commandId);
            if ($existing!==null
                && ($existing['CREATED_BY']??null)!==$actor['actor_id']) {
                throw SifException::forbidden('Manual invoice belongs to another operator');
            }
            return $existing===null
                ? ['ok'=>true,'status'=>'NOT_ISSUED','can_repeat_issue'=>false,
                    'command_id'=>$commandId]
                : ['ok'=>true,'status'=>'ISSUED','can_repeat_issue'=>false,
                    'uuid_factura'=>$existing['UUID_FACTURA'],
                    'num_visible'=>$existing['NUM_VISIBLE'],
                    'command_id'=>$commandId,
                    'fiscal_status'=>$existing['ESTAT_AEAT']??null,
                    'aeat_transmission_enabled'=>getenv('SIF_AEAT_ENABLED')==='0'?false:(getenv('SIF_AEAT_ENABLED')==='1'?true:null),
                    'document_status'=>$this->pdfStatus($sif,$existing['UUID_FACTURA']),
                    'pdf_document_id'=>$this->readyPdfDocumentId($sif,$existing['UUID_FACTURA']),
                    'resguard_status'=>$this->resguardStatus($sif,$commandId,$existing['UUID_FACTURA']),
                    'primary_mail'=>$this->primaryMailStatus($sif,$commandId,$existing['UUID_FACTURA']),
                    'receipt_mode'=>(int)($existing['EMESA_ABANS_COBRAMENT']??0)===1?'NONE':'BANK_DECLARED',
                    'payment_status'=>$existing['ESTAT_COBRAMENT']??null,
                    'economic_position'=>$this->economicPosition($sif,$existing)];
        }
        if (!is_array($request['draft']??null)) {
            throw SifException::validation('Manual invoice fiscal draft missing');
        }
        $builder=new ManualWorkspaceIndependentInvoiceBuilder();
        $payload=$builder->build($intranet,$request['draft'],$commandId);
        $fiscal=isset($payload['payment'])
            ? (new InternalInvoiceIssuePayloadPolicy())->prepare($payload,$actor)
            : (new ManualIndependentPendingInvoiceIssuePolicy())->prepare(
                $payload,$actor,$request['draft']['operation']
            );
        // A fresh request ID from HMAC is not part of the frozen commercial
        // identity. Replays must retain the original explicit command UUID.
        $reason=(string)$request['draft']['operation']['reference'];
        $mailChoice=$request['draft']['send_preference']??null;
        $mailSelected=in_array($mailChoice,['CONTACT','GESTIO'],true);
        if (!$mailSelected && !in_array($mailChoice,['ASK_AFTER_READY','NO_OPTIONAL_SEND'],true)) {
            throw SifException::validation('Unsupported manual invoice mail choice');
        }
        $mailEmail=$mailChoice==='CONTACT'?(string)$payload['billing']['email']:'gestio@prisma.cat';
        if ($mailSelected && (filter_var($mailEmail,FILTER_VALIDATE_EMAIL)===false
            || ($mailChoice==='CONTACT' && $mailEmail==='gestio@prisma.cat'))) {
            throw SifException::conflict('Select an authorized invoice mail recipient');
        }
        $fingerprint=$this->fingerprint($payload,(string)$actor['actor_id'],$commandId,$reason,$mailChoice);
        $existing=$this->findInvoice($sif,$payload['idempotency_key']);
        if ($existing!==null
            && ($existing['CREATED_BY']??null)!==$actor['actor_id']) {
            throw SifException::forbidden('Manual invoice command belongs to a different operator');
        }
        if ($existing!==null && $mailSelected) {
            $primary=$this->primaryMailStatus($sif,$commandId,(string)$existing['UUID_FACTURA']);
            if ($primary===null || $primary['destination']!==$mailChoice) {
                throw SifException::conflict('Issued invoice mail recipient cannot be changed');
            }
        }
        $receipt=$payload['payment']??null;
        $paid=is_array($receipt);
        $review=$paid ? $this->bankReviewRow($sif,$commandId,$receipt['reference']) : null;
        if ($review!==null
            && (!$this->sameReview($review,$commandId,$fingerprint,$actor,$receipt,$reason)
                || ($existing!==null && $review['UUID_FACTURA']!==$existing['UUID_FACTURA']))) {
            throw SifException::conflict('Bank reference belongs to a different manual invoice command');
        }

        if ($action==='PREVIEW') {
            // A preview is a read-only fiscal contract. An existing CHARGE on
            // this bank reference must never silently become a new invoice.
            $payment=$paid ? $this->existingBankPayment($sif,$receipt['reference']) : null;
            $blocked=$paid && $existing===null && $payment!==null;
            $modeFlag=$paid?'SIF_MANUAL_INVOICE_INDEPENDENT_DEV_ENABLED':'SIF_MANUAL_INVOICE_UNPAID_DEV_ENABLED';
            $blockingFlags=array_values(array_filter(
                [$modeFlag,'SIF_MANUAL_INVOICE_OPTIONAL_MAIL_DEV_ENABLED'],
                static fn(string $flag):bool=>getenv($flag)!=='1'
            ));
            $draftPdf=null;
            if(!$blocked&&$mailChoice==='ASK_AFTER_READY'){
                try{$draftPdf=$this->draftPdf($config,$payload);}
                catch(\Throwable $error){error_log('SIF_MANUAL_DRAFT_PDF_UNAVAILABLE type='.get_class($error));}
            }
            return ['ok'=>true,'status'=>$blocked?'BANK_RECEIPT_ALREADY_RECORDED':'SIF_PREVIEW_VALID',
                'draft_pdf_available'=>$draftPdf!==null,'draft_pdf_base64'=>$draftPdf,
                'aeat_transmission_enabled'=>getenv('SIF_AEAT_ENABLED')==='0'?false:(getenv('SIF_AEAT_ENABLED')==='1'?true:null),
                'command_id'=>$commandId,
                'fingerprint'=>$fingerprint,
                'total'=>$payload['totals']['total'],
                'tax_regime'=>$payload['totals']['iva_regim'],
                'recipient'=>$payload['billing']['name'],
                'eligible_for_issue'=>!$blocked && $mailSelected
                    && getenv('SIF_MANUAL_INVOICE_OPTIONAL_MAIL_DEV_ENABLED')==='1' && getenv(
                    $paid?'SIF_MANUAL_INVOICE_INDEPENDENT_DEV_ENABLED'
                         :'SIF_MANUAL_INVOICE_UNPAID_DEV_ENABLED'
                )==='1',
                'blocking_flags'=>$blockingFlags,
                'requires_human_bank_check'=>$paid,
                'receipt_mode'=>$paid?'BANK_DECLARED':'NONE',
                'already_issued'=>$existing!==null,
                'uuid_factura'=>$existing['UUID_FACTURA']??null,
                'no_fiscal_write'=>true];
        }

        if (getenv($paid?'SIF_MANUAL_INVOICE_INDEPENDENT_DEV_ENABLED'
                :'SIF_MANUAL_INVOICE_UNPAID_DEV_ENABLED')!=='1'
            || ($existing===null && (!$mailSelected
                || getenv('SIF_MANUAL_INVOICE_OPTIONAL_MAIL_DEV_ENABLED')!=='1'))
            || ($mailSelected && getenv('SIF_MANUAL_INVOICE_OPTIONAL_MAIL_DEV_ENABLED')!=='1')
            || $request['confirmed_fiscal_snapshot']!==true
            || $request['bank_reviewed']!==$paid
            || !is_string($request['expected_fingerprint'])
            || !hash_equals($fingerprint,$request['expected_fingerprint'])) {
            throw SifException::conflict('Manual invoice issue is disabled or fiscal/bank confirmation is stale');
        }
        if ($paid && $existing===null && $this->existingBankPayment($sif,$receipt['reference'])!==null) {
            throw SifException::conflict('Bank receipt is already registered: reconcile original SIF payment');
        }

        if (!$paid) {
            // An independent F1 for a service already performed has NO
            // payment at issuance. The generic UC004 INSCRIPCIO route is
            // deliberately not reused and its hard-503 remains untouched.
            $confirmation=$this->fiscalConfirmation(
                $fiscal,$actor,$commandId,$fingerprint,$reason,
                (int)$request['draft']['entity_id']
            );
            return $this->issuePending(
                $sif,$fiscal,$actor,$confirmation,$commandId,$fingerprint,
                $reason,(string)$payload['operation_date'],$mailChoice,$mailEmail
            );
        }

        // This is a human bank-online attestation; do not present it as a bank
        // signature or a connector confirmation. Persistent in same F1+CHARGE
        // transaction and unique by bank reference.
        $auditContext=(new PaymentAuditContextFactory())->build(
            $config,$actor,[],'CREATE','SIF_API','UC086_INVOICE_WITH_PAYMENT'
        );
        $auditContext['changeset']=[
            'scope'=>'INDEPENDENT_MANUAL_INVOICE_BANK_CHECK',
            'execution_boundary'=>'ATOMIC'
        ];
        // The actor explicitly confirmed the SIF fiscal preview before ISSUE.
        // Freeze that approval as the UC069 invoice-bound snapshot in the
        // SAME transaction as the original F1 and its bank receipt.
        $confirmation=$this->fiscalConfirmation(
            $fiscal,$actor,$commandId,$fingerprint,$reason,
            (int)$request['draft']['entity_id']
        );
        $paymentAction=new PaymentActionGateway(
            $sif,new TransactionRunner($sif),
            new PaymentActionEventRepository(new UuidGenerator())
        );
        $attempt=$paymentAction->begin($auditContext);
        $invoices=new InvoiceService(
            new TransactionRunner($sif),
            new InvoicePayloadValidator(),
            new FiscalSequenceRepository(),
            new InvoiceRepository(new UuidGenerator(),new HashCalculator()),
            new PaymentPayloadValidator(),
            new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator())
        );
        // PaymentActionGateway owns fail/complete; never wrap with a second
        // failure transition after a timeout (COMMIT might have succeeded).
        $result=$paymentAction->runStartedWithCommitHook(
            $attempt,
            function (callable $complete) use (
                $invoices,$fiscal,$fingerprint,$commandId,$actor,$receipt,$reason,$confirmation,$mailChoice,$mailEmail
            ):array {
                return $invoices->issueInvoice(
                    $fiscal,
                    function(PDO $tx,array $result) use (
                        $fingerprint,$commandId,$actor,$receipt,$reason,$confirmation,$complete,$mailChoice,$mailEmail
                    ):void {
                        $this->attest($tx,$result,$fingerprint,$commandId,$actor,$receipt,$reason);
                        $profile=new InvoiceBeforePaymentFiscalConfirmationRepository();
                        $profile->record($tx,$confirmation,$result);
                        $profile->assertRecorded($tx,$result,$confirmation['snapshot_hash']);
                        // No issued F1+CHARGE may commit without its durable
                        // resguard notice. SMTP happens only after COMMIT/PDF READY.
                        ManualIndependentInvoiceNotice::enqueue($tx,$result,$commandId,$reason);
                        $this->enqueuePrimaryMail($tx,$result,$commandId,$reason,$mailChoice,$mailEmail,$confirmation);
                        $complete($tx,$result);
                    }
                );
            }
        );
        if (!is_array($result)
            || !is_string($result['uuid_factura']??null)
            || !is_string($result['uuid_payment']??null)
            || !is_string($result['num_visible']??null)) {
            throw SifException::unavailable('Manual issue ACK is uncertain; inspect original command');
        }
        return [
            'ok'=>true,'status'=>'SIF_INDEPENDENT_MANUAL_INVOICE_ISSUED',
            'uuid_factura'=>$result['uuid_factura'],
            'uuid_payment'=>$result['uuid_payment'],
            'num_visible'=>$result['num_visible'],
            'idempotency_reused'=>(bool)($result['idempotency_reused']??false),
            'aeat_status'=>$result['aeat_status']??'PENDING',
            'aeat_transmission_enabled'=>getenv('SIF_AEAT_ENABLED')==='0'?false:(getenv('SIF_AEAT_ENABLED')==='1'?true:null),
            'document_status'=>$result['document_status']??'PENDING',
            'pdf_status'=>$result['pdf_status']??'PENDING',
            'pdf_document_id'=>$this->readyPdfDocumentId($sif,$result['uuid_factura']),
            'resguard_status'=>$this->resguardStatus($sif,$commandId,$result['uuid_factura']),
            'primary_mail'=>$this->primaryMailStatus($sif,$commandId,$result['uuid_factura']),
            'receipt_mode'=>'BANK_DECLARED',
            'economic_position'=>$this->economicPosition(
                $sif,$this->findInvoice($sif,'INTRANET|INDEPENDENT|'.$commandId)
            ),
            'command_id'=>$commandId,
        ];
    }

    /**
     * Dedicated F1 for an independent, already performed service. This is not
     * the UC004 academic issuer: no INSCRIPCIO origin, no initial CHARGE.
     */
    private function issuePending(
        PDO $sif,array $fiscal,array $actor,array $confirmation,
        string $commandId,string $fingerprint,string $reason,string $operationDate,
        string $mailChoice,string $mailEmail
    ):array {
        if (getenv('SIF_MANUAL_INVOICE_UNPAID_DEV_ENABLED')!=='1'
            || isset($fiscal['payment'])
            || ($fiscal['emesa_abans_cobrament']??null)!==1
            || !is_string($fiscal['operation_date']??null)
            || $operationDate!==$fiscal['operation_date']) {
            throw SifException::conflict('Unpaid manual invoice not authorized');
        }
        // The dedicated policy already authorized the pending flag on
        // the signed, server-revalidated SIF draft. Do not set it here.
        $invoiceService=new InvoiceService(
            new TransactionRunner($sif),
            new InvoicePayloadValidator(),
            new FiscalSequenceRepository(),
            new InvoiceRepository(new UuidGenerator(),new HashCalculator())
        );
        $result=$invoiceService->issueInvoice(
            $fiscal,
            function(PDO $tx,array $issued) use(
                $commandId,$fingerprint,$reason,$operationDate,$actor,$confirmation,$fiscal,$mailChoice,$mailEmail
            ):void {
                if (isset($issued['uuid_payment'])) {
                    throw SifException::conflict('Unpaid F1 may not create initial payment');
                }
                $this->attestPending($tx,$issued,$commandId,$fingerprint,
                    $reason,$operationDate,$actor,(string)$fiscal['totals']['total']);
                $profile=new InvoiceBeforePaymentFiscalConfirmationRepository();
                $profile->record($tx,$confirmation,$issued);
                $profile->assertRecorded($tx,$issued,$confirmation['snapshot_hash']);
                ManualIndependentInvoiceNotice::enqueue(
                    $tx,$issued+['uuid_payment'=>null],$commandId,$reason
                );
                $this->enqueuePrimaryMail($tx,$issued+['uuid_payment'=>null],$commandId,$reason,$mailChoice,$mailEmail,$confirmation);
            }
        );
        if (!is_string($result['uuid_factura']??null)
            || !is_string($result['num_visible']??null)
            || isset($result['uuid_payment'])) {
            throw SifException::unavailable('Unpaid manual F1 ACK requires original-command reconciliation');
        }
        return [
            'ok'=>true,'status'=>'SIF_INDEPENDENT_MANUAL_INVOICE_ISSUED',
            'uuid_factura'=>$result['uuid_factura'],
            'uuid_payment'=>null,
            'num_visible'=>$result['num_visible'],
            'idempotency_reused'=>(bool)($result['idempotency_reused']??false),
            'aeat_status'=>$result['aeat_status']??'PENDING',
            'aeat_transmission_enabled'=>getenv('SIF_AEAT_ENABLED')==='0'?false:(getenv('SIF_AEAT_ENABLED')==='1'?true:null),
            'document_status'=>$result['document_status']??'PENDING',
            'pdf_status'=>$result['pdf_status']??'PENDING',
            'pdf_document_id'=>$this->readyPdfDocumentId($sif,$result['uuid_factura']),
            'resguard_status'=>$this->resguardStatus($sif,$commandId,$result['uuid_factura']),
            'primary_mail'=>$this->primaryMailStatus($sif,$commandId,$result['uuid_factura']),
            'receipt_mode'=>'NONE',
            'payment_status'=>$result['status']['payment']??'PENDING',
            'economic_position'=>$this->economicPosition(
                $sif,$this->findInvoice($sif,'INTRANET|INDEPENDENT|'.$commandId)
            ),
            'command_id'=>$commandId,
        ];
    }

    private function attestPending(
        PDO $db,array $invoice,string $commandId,string $fingerprint,
        string $reason,string $date,array $actor,string $total
    ):void {
        if (!$db->inTransaction() || !is_string($invoice['uuid_factura']??null)
            || isset($invoice['uuid_payment'])) {
            throw SifException::conflict('Unpaid manual audit requires invoice-only transaction');
        }
        $uuid=$invoice['uuid_factura'];
        $bank=$db->prepare(
            'SELECT COMMAND_ID FROM manual_invoice_independent_bank_audit'
            . ' WHERE COMMAND_ID=? LIMIT 2 FOR UPDATE'
        );
        $bank->execute([$commandId]);
        if ($bank->fetchColumn()!==false) {
            throw SifException::conflict('Command already belongs to a bank-paid manual F1');
        }
        $stmt=$db->prepare(
            'SELECT COMMAND_ID,UUID_FACTURA,OPERATION_REASON,OPERATION_DATE,TOTAL,'
            . ' DRAFT_SHA256,ACTOR_ID,ATTESTATION_SOURCE'
            . ' FROM manual_invoice_independent_pending_audit'
            . ' WHERE COMMAND_ID=? OR UUID_FACTURA=? LIMIT 2 FOR UPDATE'
        );
        $stmt->execute([$commandId,$uuid]);
        $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)>1) {
            throw SifException::conflict('Pending manual fiscal command is ambiguous');
        }
        if ($rows!==[]) {
            $record=$rows[0];
            if ($record['COMMAND_ID']!==$commandId
                || $record['UUID_FACTURA']!==$uuid
                || $record['OPERATION_REASON']!==$reason
                || (string)$record['OPERATION_DATE']!==$date
                || (string)$record['TOTAL']!==$total
                || !hash_equals((string)$record['DRAFT_SHA256'],$fingerprint)
                || $record['ACTOR_ID']!==(string)$actor['actor_id']
                || $record['ATTESTATION_SOURCE']!=='HUMAN_SERVICE_COMPLETED') {
                throw SifException::conflict('Pending manual F1 replay has changed');
            }
            return;
        }
        if (($invoice['idempotency_reused']??null)===true) {
            throw SifException::conflict('Previous unpaid F1 has no audit evidence');
        }
        $insert=$db->prepare(
            'INSERT INTO manual_invoice_independent_pending_audit'
            . ' (COMMAND_ID,UUID_FACTURA,OPERATION_REASON,OPERATION_DATE,TOTAL,'
            . ' DRAFT_SHA256,ACTOR_ID,ATTESTATION_SOURCE)'
            . ' VALUES (?,?,?,?,?,?,?,?)'
        );
        if (!$insert->execute([
            $commandId,$uuid,$reason,$date,$total,$fingerprint,
            (string)$actor['actor_id'],'HUMAN_SERVICE_COMPLETED'
        ]) || $insert->rowCount()!==1) {
            throw SifException::unavailable('Pending manual F1 audit not committed');
        }
    }

    /**
     * A confirmed fiscal PREVIEW is the only source for this UC069 evidence.
     * No retroactive consent is manufactured on replay or by an SMTP worker.
     */
    private function fiscalConfirmation(
        array $invoice,array $actor,string $commandId,
        string $fingerprint,string $reason,int $entityId
    ):array {
        $actorId=(string)($actor['actor_id']??'');
        $actorRole=(string)($actor['invoice_issue_role']??'');
        if ($actorId==='' || $actorRole==='' || $entityId<1
            || !is_array($invoice['billing']??null)
            || !is_array($invoice['lines']??null)
            || !is_array($invoice['totals']??null)
            || preg_match('/^[a-f0-9]{64}$/D',$fingerprint)!==1) {
            throw SifException::forbidden('Manual invoice fiscal confirmation identity missing');
        }
        $snapshot=[
            'billing'=>$invoice['billing'],
            'lines'=>$invoice['lines'],
            'totals'=>$invoice['totals'],
            'operation_kind'=>'INDEPENDENT',
            'operation_reason_sha256'=>hash('sha256',$reason),
            'confirmed_preview_fingerprint'=>$fingerprint,
        ];
        return [
            'snapshot'=>$snapshot,
            'snapshot_hash'=>(new PayloadIdempotencyValidator())->calculateHash($snapshot),
            'actor_id'=>$actorId,
            'actor_role'=>$actorRole,
            'entity_id'=>$entityId,
            'inscription_ids'=>[],
            'request_id'=>$commandId,
            'correlation_id'=>'MANUAL_INDEPENDENT|'.$commandId,
            'idempotency_key'=>(string)$invoice['idempotency_key'],
        ];
    }

    /**
     * Operator-triggered optional copy of a committed F1. A browser cannot
     * nominate an email or invoke a second fiscal/payment operation.
     */
    private function queueOptionalEmail(PDO $db,string $commandId,string $actor,string $destination):array
    {
        if (getenv('SIF_MANUAL_INVOICE_OPTIONAL_MAIL_DEV_ENABLED') !== '1') {
            throw SifException::forbidden('Manual optional invoice mail is disabled');
        }
        if (!in_array($destination,['CONTACT','GESTIO'],true)) {
            throw SifException::validation('Unsupported manual invoice email destination');
        }
        $verifiedContact=null;
        if ($destination==='CONTACT') {
            $candidate=$this->findInvoice($db,'INTRANET|INDEPENDENT|'.$commandId);
            if ($candidate===null || ($candidate['CREATED_BY']??null)!==$actor
                || $candidate['TIPUS_SERIE']!=='A' || $candidate['TIPUS_FACTURA']!=='F1'
                || $candidate['SOURCE_CHANNEL']!=='INTRANET') {
                throw SifException::forbidden('Invoice is not owned by this operator and circuit');
            }
            $verifiedContact=(new Uc049FiscalMailRecipientResolver())->revalidate(
                $db,(string)$candidate['UUID_FACTURA'],
                hash('sha256',strtolower(trim((string)($candidate['BILLING_EMAIL']??''))))
            );
        }
        // Serialize the one optional choice on the immutable invoice row.
        // Different recipient keys must not race to create two copies.
        return (new TransactionRunner($db))->run(function(PDO $db) use ($commandId,$actor,$destination,$verifiedContact):array {
        $existing=$this->findInvoice($db,'INTRANET|INDEPENDENT|'.$commandId,true);
        if ($existing===null) {
            throw SifException::notFound('Manual invoice not yet issued');
        }
        if (($existing['CREATED_BY']??null)!==$actor
            || $existing['TIPUS_SERIE']!=='A' || $existing['TIPUS_FACTURA']!=='F1'
            || $existing['SOURCE_CHANNEL']!=='INTRANET') {
            throw SifException::forbidden('Invoice is not owned by this operator and circuit');
        }
        $uuid=(string)$existing['UUID_FACTURA'];
        // A voluntary fiscal email must never bypass the mandatory internal
        // resguard record of the original F1; repair that workflow first.
        $archive=$this->resguardStatus($db,$commandId,$uuid);
        if (!in_array($archive,['PENDING','SENDING','SENT'],true)) {
            throw SifException::conflict('Manual invoice resguard is not reliably queued');
        }
        if (!in_array($this->pdfStatus($db,$uuid),['READY','ARCHIVED'],true)) {
            return ['ok'=>true,'status'=>'WAIT_DOCUMENT','queued'=>false,'sent'=>false];
        }
        $unpaid=(int)($existing['EMESA_ABANS_COBRAMENT']??0)===1;
        $stmt=$db->prepare($unpaid
            ? 'SELECT UUID_FACTURA,OPERATION_REASON'
                . ' FROM manual_invoice_independent_pending_audit'
                . ' WHERE COMMAND_ID=? LIMIT 2'
            : 'SELECT UUID_FACTURA,UUID_PAYMENT,OPERATION_REASON'
                . ' FROM manual_invoice_independent_bank_audit'
                . ' WHERE COMMAND_ID=? LIMIT 2'
        );
        if (!$stmt->execute([$commandId])) {
            throw SifException::unavailable('Manual invoice fiscal review is unavailable');
        }
        $records=$stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($records) || count($records)!==1
            || ($records[0]['UUID_FACTURA']??null)!==$uuid) {
            throw SifException::conflict('Independent invoice issue evidence missing');
        }
        $email=$destination==='GESTIO' ? 'gestio@prisma.cat'
            : strtolower(trim((string)($existing['BILLING_EMAIL']??'')));
        if ($destination==='CONTACT'
            && (($verifiedContact['invoice_uuid']??null)!==$uuid
                || ($verifiedContact['recipient_hash']??null)!==hash('sha256',$email))) {
            throw SifException::conflict('Confirmed fiscal contact changed before enqueue');
        }
        $selection=$db->prepare(
            'SELECT IDEMPOTENCY_KEY,UUID_FACTURA,TEMPLATE_CODE,RECIPIENT_TYPE'
            . ' FROM notification_outbox WHERE UUID_FACTURA=?'
            . " AND TEMPLATE_CODE='MANUAL_INDEPENDENT_F1_OPTIONAL'"
            . ' LIMIT 2 FOR UPDATE'
        );
        if (!$selection instanceof \PDOStatement || !$selection->execute([$uuid])) {
            throw SifException::unavailable('Cannot verify manual optional mail selection');
        }
        $rows=$selection->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows)) {
            throw SifException::unavailable('Manual optional mail selection is unavailable');
        }
        ManualIndependentInvoiceNotice::assertSingleOptionalDestination(
            $rows,$commandId,$destination,$uuid
        );
        $message=ManualIndependentInvoiceNotice::optionalMessage(
            ['uuid_factura'=>$uuid,
             'uuid_payment'=>$unpaid?null:(string)$records[0]['UUID_PAYMENT']],
            $commandId,(string)$records[0]['OPERATION_REASON'],$destination,$email
        );
        $queued=(new NotificationOutboxRepository(new UuidGenerator()))->enqueue($db,$message);
        $outcome=ManualIndependentInvoiceNotice::optionalDeliveryOutcome(
            (string)$queued['status']
        );
        return [
            'ok'=>true,'status'=>$outcome,'queued'=>$outcome==='QUEUED_OR_REUSED',
            'sent'=>false,'delivery_status'=>$queued['status'],
            'uuid_notification'=>$queued['uuid_notification'],
            'idempotency_reused'=>$queued['idempotency_reused'],
        ];
        });
    }

    private function attest(
        PDO $db,array $invoice,string $fingerprint,string $commandId,
        array $actor,array $payment,string $reason
    ):void {
        if (!$db->inTransaction()) {
            throw SifException::conflict('Bank review must join the fiscal transaction');
        }
        $uuid=$invoice['uuid_factura']??null;
        $uuidPayment=$invoice['uuid_payment']??null;
        if (!is_string($uuid) || !is_string($uuidPayment)) {
            throw SifException::conflict('Manual bank review lacks fiscal and payment identity');
        }
        $prior=$this->bankReviewRow($db,$commandId,$payment['reference'],true);
        if($prior!==null){
            if (!$this->sameReview($prior,$commandId,$fingerprint,$actor,$payment,$reason)
                || $prior['UUID_FACTURA']!==$uuid
                || $prior['UUID_PAYMENT']!==$uuidPayment) {
                throw SifException::conflict('Conflicting manual bank review or replay');
            }
            return;
        }
        $stmt=$db->prepare(
            'INSERT INTO manual_invoice_independent_bank_audit '
            . '(COMMAND_ID,BANK_REFERENCE,BANK_NAME,OPERATION_REASON,AMOUNT,MOVEMENT_DATE,'
            . 'DRAFT_SHA256,ACTOR_ID,UUID_FACTURA,UUID_PAYMENT,ATTESTATION_SOURCE) '
            . 'VALUES (?,?,?,?,?,?,?,?,?,?,?)'
        );
        $stmt->execute([
            $commandId,$payment['reference'],$payment['bank'],$reason,
            $payment['amount'],$payment['movement_date'],
            $fingerprint,$actor['actor_id'],$uuid,$uuidPayment,
            'HUMAN_BANK_VIEWED'
        ]);
        if($stmt->rowCount()!==1)throw SifException::unavailable('Bank review was not committed');
    }

    private function sameReview(
        array $review,string $commandId,string $fingerprint,array $actor,array $payment,string $reason
    ):bool {
        return $review['COMMAND_ID']===$commandId
            && hash_equals((string)$review['DRAFT_SHA256'],$fingerprint)
            && $review['ACTOR_ID']===$actor['actor_id']
            && $review['BANK_REFERENCE']===$payment['reference']
            && $review['BANK_NAME']===$payment['bank']
            && $review['OPERATION_REASON']===$reason
            && (string)$review['AMOUNT']===$payment['amount']
            && (string)$review['MOVEMENT_DATE']===$payment['movement_date']
            && ($review['ATTESTATION_SOURCE']??null)==='HUMAN_BANK_VIEWED';
    }

    private function bankReviewRow(PDO $db,string $commandId,string $reference,bool $lock=false):?array
    {
        $sql='SELECT COMMAND_ID,BANK_REFERENCE,BANK_NAME,OPERATION_REASON,AMOUNT,MOVEMENT_DATE,'
            . 'DRAFT_SHA256,ACTOR_ID,UUID_FACTURA,UUID_PAYMENT,ATTESTATION_SOURCE '
            . 'FROM manual_invoice_independent_bank_audit '
            . 'WHERE COMMAND_ID=? OR BANK_REFERENCE=? LIMIT 2';
        if($lock)$sql.=' FOR UPDATE';
        $stmt=$db->prepare($sql);$stmt->execute([$commandId,$reference]);
        $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)>1)throw SifException::conflict('Bank review identity is ambiguous');
        return $rows[0]??null;
    }

    private function findInvoice(PDO $db,string $key,bool $lock=false):?array
    {
        $sql='SELECT UUID_FACTURA,NUM_VISIBLE,CREATED_BY,ESTAT_AEAT,'
            . ' TIPUS_SERIE,TIPUS_FACTURA,SOURCE_CHANNEL,BILLING_EMAIL,TOTAL,'
            . ' EMESA_ABANS_COBRAMENT,ESTAT_COBRAMENT '
            . 'FROM factura WHERE IDEMPOTENCY_KEY=? LIMIT 2';
        if ($lock) $sql.=' FOR UPDATE';
        $s=$db->prepare($sql);
        $s->execute([$key]);$r=$s->fetchAll(PDO::FETCH_ASSOC);
        if(count($r)>1)throw SifException::conflict('Manual invoice key has multiple F1');
        return $r[0]??null;
    }

    /** Request-scoped draft only. No numbering, QR, persistence, archive or fiscal job. */
    private function draftPdf(array $config,array $payload):string
    {
        $docs=$config['documents']??[];
        if(($docs['pdf_engine']??'tfpdf')!=='tfpdf')throw SifException::unavailable('Branded draft PDF requires canonical tFPDF engine');
        $issuer=$config['issuer']??[];
        $name=trim((string)($issuer['name']??''));
        $nif=trim((string)($issuer['nif']??''));
        $address=trim((string)getenv('SIF_ISSUER_ADDRESS'));
        $postal=trim((string)getenv('SIF_ISSUER_POSTAL_CODE'));
        $city=trim((string)getenv('SIF_ISSUER_CITY'));
        $province=trim((string)getenv('SIF_ISSUER_PROVINCE'));
        $country=trim((string)getenv('SIF_ISSUER_COUNTRY'));
        if($name===''||$nif===''||$address===''||$postal===''||$city===''||$country==='')
            throw SifException::unavailable('Issuer draft PDF settings incomplete');
        $e=static fn($value):string=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $b=$payload['billing'];$t=$payload['totals'];
        $issuerLines=[$name,'NIF: '.$nif,$address,$postal.' '.$city];
        if($province!==''&&strcasecmp($province,$city)!==0)$issuerLines[]=$province;
        if(strtoupper($country)!=='ES')$issuerLines[]=$country;
        $recipient=[$b['name'],$b['nif'],$b['address'],trim($b['cp'].' '.$b['city'].(($b['province']??'')!==''&&strcasecmp($b['province'],$b['city'])!==0?' ('.$b['province'].')':''))];
        if(strtoupper($b['country']??'ES')!=='ES')$recipient[]=$b['country'];
        $rows='';
        foreach($payload['lines'] as $line){
            $concept=(string)$line['concept'];$detail=trim((string)($line['detail']??''));
            if($detail!==''&&$detail!==$concept)$concept.="\n".$detail;
            $rows.='<tr><td>'.nl2br($e($concept)).'</td><td>'.$e($line['quantity']).'</td><td>'.$e($line['unit_price']).'</td><td>'.$e($line['total']).'</td></tr>';
        }
        $tax=['Base imposable: '.$t['taxable_base'].' €','Quota IVA: '.$t['iva_import'].' €','Règim IVA: '.$t['iva_regim']];
        if(($t['exemption_reason']??'')!=='')$tax[]='Exempció: '.$t['exemption_reason'];
        $html='<html><body data-prisma-fiscal="v2" data-prisma-draft="1" data-invoice-number="MOSTRA NO EMESA" data-invoice-type="F1" data-fiscal-qr="0">'
            .'<div class="invoice-issuer">'.implode('<br>',array_map($e,$issuerLines)).'</div>'
            .'<div class="invoice-recipient">'.implode('<br>',array_map($e,$recipient)).'</div>'
            .'<div class="invoice-dates">Data d’emissió pendent</div>'
            .'<div class="invoice-tax">'.implode('<br>',array_map($e,$tax)).'</div>'
            .'<table><tbody>'.$rows.'</tbody></table><strong>Total factura: '.$e($t['total']).' €</strong>'
            .'<p class="invoice-exemption-law">Previsualització no fiscal. No acredita cap emissió, cobrament o registre AEAT.</p></body></html>';
        $bytes=PdfEngineFactory::fromConfig($docs)->renderHtml($html);
        if(!str_starts_with($bytes,'%PDF-')||strlen($bytes)>4500000)throw SifException::unavailable('Draft PDF unavailable');
        return base64_encode($bytes);
    }

    private function existingBankPayment(PDO $db,string $reference):?array
    {
        // Reuse the canonical external-receipt claim resolver: it checks
        // both the durable aliases and the payment table, not just a
        // possibly-empty REFERENCIA_BANCARIA column.
        return (new PaymentRepository(
            new UuidGenerator(), new PaymentStatusCalculator()
        ))->findByExternalReceipt($db,['reference'=>$reference],false);
    }

    /** An outbox state is NOT proof the recipient's inbox received the email. */
    /** Informational only: never authorize a new CHARGE from this read. */
    private function economicPosition(PDO $db,?array $invoice):array
    {
        if (!is_array($invoice)
            || !is_string($invoice['UUID_FACTURA']??null)
            || !is_string($invoice['TOTAL']??null)) {
            throw SifException::unavailable('Manual invoice balance source unavailable');
        }
        $q=$db->prepare(
            "SELECT COALESCE(SUM(CASE"
            . " WHEN pt.TIPUS_MOVIMENT IN ('CHARGE','COMPENSATION')"
            . " THEN pa.IMPORT_ASSIGNAT"
            . " WHEN pt.TIPUS_MOVIMENT='REFUND' THEN -pa.IMPORT_ASSIGNAT"
            . " ELSE 0 END),0) AS NET_AMOUNT"
            . " FROM payment_allocation AS pa"
            . " JOIN payment_transaction AS pt ON pt.UUID_PAYMENT=pa.UUID_PAYMENT"
            . " WHERE pa.UUID_FACTURA=? AND pt.ESTAT='CONFIRMED'"
        );
        if (!$q->execute([$invoice['UUID_FACTURA']])) {
            throw SifException::unavailable('Manual invoice allocations unavailable');
        }
        $sum=$q->fetchColumn();
        if (!is_string($sum) && !is_int($sum)) {
            throw SifException::unavailable('Manual invoice balance amount unavailable');
        }
        $total=StrictMoneyCents::parse($invoice['TOTAL']);
        $net=StrictMoneyCents::parse((string)$sum);
        if ($total<1 || $net<0 || $net>$total) {
            throw SifException::conflict('Manual invoice monetary balance needs reconciliation');
        }
        $money=static fn(int $cents):string=>
            intdiv($cents,100).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT);
        return [
            'total'=>$money($total),
            'paid_amount'=>$money($net),
            'outstanding_amount'=>$money($total-$net),
            'read_only'=>true,
            'snapshot_consistent'=>false,
        ];
    }

    /**
     * New primary mail is staged in the same invoice transaction, after
     * UC069 confirmation and the fixed internal resguard. UC049 requires
     * committed autocommit reads, so the existing composer revalidates the
     * frozen recipient after COMMIT and waits for the verified PDF.
     * Legacy replays intentionally do not create a new destination.
     */
    private function enqueuePrimaryMail(PDO $tx,array $issued,string $commandId,string $reason,
        string $destination,string $email,array $confirmation):void
    {
        if (!in_array($destination,['CONTACT','GESTIO'],true)) return;
        if (!$tx->inTransaction()) {
            throw SifException::conflict('Primary invoice mail must join fiscal COMMIT');
        }
        $uuid=(string)$issued['uuid_factura'];
        if ($destination==='CONTACT'
            && ($confirmation['snapshot']['billing']['email']??null)!==$email) {
            throw SifException::conflict('Invoice mail recipient differs from confirmed fiscal snapshot');
        }
        $q=$tx->prepare('SELECT IDEMPOTENCY_KEY,UUID_FACTURA,TEMPLATE_CODE,RECIPIENT_TYPE'
            . ' FROM notification_outbox WHERE UUID_FACTURA=? AND TEMPLATE_CODE=? LIMIT 2 FOR UPDATE');
        if (!$q->execute([$uuid,ManualIndependentInvoiceNotice::OPTIONAL_TEMPLATE])) {
            throw SifException::unavailable('Manual invoice mail choice cannot be locked');
        }
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows)) throw SifException::unavailable('Manual invoice mail choice unavailable');
        ManualIndependentInvoiceNotice::assertSingleOptionalDestination($rows,$commandId,$destination,$uuid);
        (new NotificationOutboxRepository(new UuidGenerator()))->enqueue(
            $tx,ManualIndependentInvoiceNotice::optionalMessage($issued,$commandId,$reason,$destination,$email)
        );
    }

    /** Read only the chosen destination type and durable delivery state. */
    private function primaryMailStatus(PDO $db,string $commandId,string $invoice):?array
    {
        $q=$db->prepare('SELECT IDEMPOTENCY_KEY,UUID_FACTURA,TEMPLATE_CODE,RECIPIENT_TYPE,STATUS'
            . ' FROM notification_outbox WHERE UUID_FACTURA=? AND TEMPLATE_CODE=? LIMIT 2');
        if (!$q->execute([$invoice,ManualIndependentInvoiceNotice::OPTIONAL_TEMPLATE])) {
            throw SifException::unavailable('Manual invoice mail status unavailable');
        }
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows)>1) throw SifException::conflict('Ambiguous invoice mail state');
        if ($rows===[]) return null;
        $destination=match($rows[0]['RECIPIENT_TYPE']??null) {
            'FISCAL_CONTACT'=>'CONTACT','GESTIO'=>'GESTIO',
            default=>throw SifException::conflict('Unverified invoice mail recipient'),
        };
        ManualIndependentInvoiceNotice::assertSingleOptionalDestination($rows,$commandId,$destination,$invoice);
        return ['destination'=>$destination,'status'=>(string)($rows[0]['STATUS']??'')];
    }

    private function resguardStatus(PDO $db,string $commandId,string $invoice):?string
    {
        $q=$db->prepare('SELECT STATUS,TEMPLATE_CODE,UUID_FACTURA,RECIPIENT_TYPE'
            . ' FROM notification_outbox WHERE IDEMPOTENCY_KEY=? LIMIT 2');
        if (!$q->execute(['MANUAL_INDEPENDENT_RESGUARD|'.$commandId])) {
            throw SifException::unavailable('Manual resguard status unavailable');
        }
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows)>1) {
            throw SifException::conflict('Manual resguard outbox ambiguous');
        }
        if ($rows===[]) return null;
        $row=$rows[0];
        if (($row['UUID_FACTURA']??null)!==$invoice
            || ($row['TEMPLATE_CODE']??null)!==ManualIndependentInvoiceNotice::TEMPLATE
            || ($row['RECIPIENT_TYPE']??null)!=='GESTIO_RESGUARD') {
            throw SifException::conflict('Resguard belongs to another invoice');
        }
        return (string)$row['STATUS'];
    }

    /** Metadata only. The existing UC080 endpoint independently checks ACL,
     * PDF custody, immutable hash and audit before any document bytes leave SIF. */
    private function readyPdfDocumentId(PDO $db,string $invoice):?int
    {
        $stmt=$db->prepare("SELECT ID,ESTAT FROM factura_documents WHERE UUID_FACTURA=? "
            . "AND TIPUS='PDF' ORDER BY ID DESC LIMIT 1");
        if (!$stmt->execute([$invoice])) throw SifException::unavailable('Manual PDF metadata unavailable');
        $row=$stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || !in_array($row['ESTAT']??null,['READY','ARCHIVED'],true)) return null;
        $id=(string)($row['ID']??'');
        return preg_match('/^[1-9][0-9]{0,9}$/D',$id)===1 && (int)$id<=2147483647?(int)$id:null;
    }

    private function pdfStatus(PDO $db,string $invoice):?string
    {
        $stmt=$db->prepare(
            "SELECT ESTAT FROM factura_documents WHERE UUID_FACTURA=? "
            . "AND TIPUS='PDF' ORDER BY ID DESC LIMIT 1"
        );
        $stmt->execute([$invoice]);
        return $stmt->fetchColumn()?:null;
    }

    private function fingerprint(array $payload,string $actor,string $commandId,string $reason,
        string $mailChoice='ASK_AFTER_READY'):string
    {
        // Do not include volatile HMAC nonce/request id.
        $fields=[
            'command_id'=>$commandId,
            'actor'=>$actor,
            'operation_reason'=>$reason,
            'billing'=>$payload['billing'],
            'lines'=>$payload['lines'],
            'totals'=>$payload['totals'],
            'receipt'=>$payload['payment']??null,
            'operation_date'=>$payload['operation_date']??null,
        ];
        // Preserve the fingerprint of legacy issued commands. New issuance
        // requires a selected recipient and includes it in the frozen scope.
        if (in_array($mailChoice,['CONTACT','GESTIO'],true)) $fields['mail_destination']=$mailChoice;
        return hash('sha256',json_encode($fields,
            JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    }
}

