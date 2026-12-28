<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\StrictMoneyCents;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** Subsequent receipt on an original independent F1, not a fiscal issuer.
 * The command lock covers both dispatch and explicit recovery/closure.
 * No WEB, Redsys, new invoice, academic allocation or new feature flag. */
final class ManualIndependentTransferService
{
    private const RESOURCE = 'MANUAL_INDEPENDENT_TRANSFER';
    public const ACTIONS = ['INDEPENDENT_TRANSFER_PREVIEW','INDEPENDENT_TRANSFER_CONFIRM','INDEPENDENT_TRANSFER_RECOVER'];

    public static function enabled(array $config): bool
    {
        return ($config['env']??null)==='development' && getenv('SIF_ENV')==='development'
            && getenv('SIF_MANUAL_INVOICE_PENDING_SETTLEMENT_DEV_ENABLED')==='1'
            && getenv('SIF_UC002_ORDINARY_CORE_ENABLED')==='1';
    }

    private static function uuid(mixed $value, bool $command=false): string
    {
        $pattern=$command?'/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D'
            :'/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D';
        if(!is_string($value)||!preg_match($pattern,$value))throw SifException::validation('Invalid independent transfer identity');
        return $value;
    }

    public static function paymentKey(string $command): string
    {
        return 'INTRANET|PAGAMENT|COMMAND:'.self::uuid($command,true);
    }

    /** Browser choices are data, never allocation authority. */
    public static function payload(string $invoice,string $command,array $transfer): array
    {
        self::uuid($invoice);
        if(array_keys($transfer)!==['bank','reference','date','amount']
            ||!in_array($transfer['bank'],['BBVA','CAIXA'],true)
            ||!is_string($transfer['reference'])||trim($transfer['reference'])!==$transfer['reference']
            ||$transfer['reference']===''||strlen($transfer['reference'])>120
            ||preg_match('//u',$transfer['reference'])!==1||preg_match('/[\x00-\x1f\x7f<>]/',$transfer['reference'])!==0
            ||!is_string($transfer['date'])||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$transfer['date'])
            ||!checkdate((int)substr($transfer['date'],5,2),(int)substr($transfer['date'],8,2),(int)substr($transfer['date'],0,4))
            ||$transfer['date']>(new \DateTimeImmutable('today',new \DateTimeZone('Europe/Madrid')))->format('Y-m-d')
            ||!is_string($transfer['amount'])||!preg_match('/^[0-9]{1,9}\.\d{2}$/D',$transfer['amount'])
            ||StrictMoneyCents::parse($transfer['amount'])<1)
            throw SifException::validation('Invalid independent transfer details');
        $amount=InvoicePaymentLinkService::money(StrictMoneyCents::parse($transfer['amount']));
        return ['idempotency_key'=>self::paymentKey($command),'movement_type'=>'CHARGE',
            'method'=>'TRANSFERENCIA','source_channel'=>'INTRANET','amount'=>$amount,
            'movement_date'=>$transfer['date'],'bank'=>$transfer['bank'],'reference'=>$transfer['reference'],
            'allocations'=>[['uuid_factura'=>$invoice,'allocation_type'=>'INVOICE_PAYMENT','amount'=>$amount]]];
    }

    private static function fingerprint(array $payload,string $actor,string $outstanding): string
    {
        return hash('sha256',InvoicePaymentLinkService::json([$payload,$actor,$outstanding]));
    }

    private static function repo(): PaymentRepository
    {
        return new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
    }

    private static function terminal(PDO $db,string $command): ?array
    {
        return InvoicePaymentLinkService::one($db,
            "SELECT ACTOR_ID, RESULT, CHANGESET_JSON FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND ACTION=? LIMIT 2 FOR UPDATE",
            [self::RESOURCE,$command,self::RESOURCE]);
    }

    private static function append(PDO $db,array $context,string $command,string $result,array $proof): void
    {
        (new SifAuditEventRepository())->append($db,array_replace($context,[
            'action'=>self::RESOURCE,'result'=>$result,'resource_type'=>self::RESOURCE,
            'resource_id'=>$command,'changeset'=>$proof,
        ]));
    }

    /** A terminal journal entry is returned only with its original receipt and exact allocation. */
    private static function recovered(PDO $db,array $event,string $invoice,string $command,string $actor,?string $fingerprint,?array $payload=null): array
    {
        $proof=json_decode($event['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR);
        if($event['ACTOR_ID']!==$actor||($proof['invoice_uuid']??null)!==$invoice)
            throw SifException::conflict('Original transfer command belongs to another scope');
        $payment=self::repo()->findByIdempotencyKey($db,self::paymentKey($command),true);
        if($event['RESULT']==='CLOSED' && $payment===null)
            return ['ok'=>true,'status'=>'TRANSFER_CLOSED','invoice_uuid'=>$invoice,'command_id'=>$command];
        if($event['RESULT']!=='COMMITTED'||!$payment
            ||($fingerprint!==null&&(($proof['fingerprint']??null)!==$fingerprint||$payload===null
                ||self::fingerprint($payload,$actor,(string)($proof['outstanding']??''))!==$fingerprint))
            ||($proof['uuid_payment']??null)!==$payment['UUID_PAYMENT']
            ||$payment['TIPUS_MOVIMENT']!=='CHARGE'||$payment['METODE']!=='TRANSFERENCIA'
            ||$payment['SOURCE_CHANNEL']!=='INTRANET'||$payment['ESTAT']!=='CONFIRMED'||$payment['IDPAG']!==null
            ||$payment['IMPORT']!==($proof['amount']??null)
            ||hash('sha256',(string)$payment['REFERENCIA_BANCARIA'])!==($proof['reference_sha256']??null)
            ||$payment['BANK_NAME']!==($proof['bank']??null)
            ||substr((string)$payment['DATA_MOVIMENT'],0,10)!==($proof['date']??null))
            throw SifException::conflict('Independent transfer terminal requires reconciliation');
        $a=InvoicePaymentLinkService::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? FOR UPDATE',[$payment['UUID_PAYMENT']]);
        if(count($a)!==1||$a[0]['UUID_FACTURA']!==$invoice||$a[0]['TIPUS_ASSIGNACIO']!=='INVOICE_PAYMENT'
            ||$a[0]['IMPORT_ASSIGNAT']!==$payment['IMPORT'])
            throw SifException::conflict('Independent transfer allocation differs');
        return ['ok'=>true,'status'=>'TRANSFER_COMMITTED','invoice_uuid'=>$invoice,'command_id'=>$command,
            'uuid_payment'=>$payment['UUID_PAYMENT'],'num_visible'=>$proof['num_visible'],'amount'=>$proof['amount'],
            'remaining'=>$proof['remaining'],'idempotency_reused'=>true];
    }

    public static function handle(PDO $db,array $config,array $actor,array $request):array
    {
        TransitionalBusinessRuntime::assertDatabase($db,'sif');
        if(($config['env']??null)!=='development'||getenv('SIF_ENV')!=='development')
            throw SifException::unavailable('Independent transfer is DEV-only');
        $roles=$config['manual_workspace_acl_roles']??[];
        if(!is_array($roles)||$roles===[])throw SifException::forbidden('Manual workspace DB ACL required');
        $actor=(new InternalInvoiceIssueScopeResolver($roles))->resolve($actor);
        if(strlen($actor['actor_id'])>80)throw SifException::forbidden('Invalid independent transfer operator');
        $actor['effective_role']=$actor['invoice_issue_role'];
        $action=$request['action']??null;
        $keys=match($action){
            'INDEPENDENT_TRANSFER_PREVIEW'=>['action','invoice_uuid','command_id','transfer'],
            'INDEPENDENT_TRANSFER_CONFIRM'=>['action','invoice_uuid','command_id','transfer','fingerprint','bank_reviewed'],
            'INDEPENDENT_TRANSFER_RECOVER'=>['action','invoice_uuid','command_id'],
            default=>throw SifException::validation('Invalid independent transfer action'),
        };
        if(array_keys($request)!==$keys)throw SifException::validation('Invalid independent transfer fields');
        $invoice=self::uuid($request['invoice_uuid']);$command=self::uuid($request['command_id'],true);
        $recover=$action==='INDEPENDENT_TRANSFER_RECOVER';$confirm=$action==='INDEPENDENT_TRANSFER_CONFIRM';
        $payload=$recover?[]:self::payload($invoice,$command,is_array($request['transfer'])?$request['transfer']:[]);
        if(!$recover&&(!self::enabled($config)||!Uc002OrdinaryPilotPolicy::enabled($config,$payload)))
            throw SifException::unavailable('Independent transfer settlement disabled');
        if($confirm&&(($request['bank_reviewed']??null)!==true||!is_string($request['fingerprint'])
            ||!preg_match('/^[a-f0-9]{64}$/D',$request['fingerprint'])))
            throw SifException::validation('Explicit bank review and preview required');
        $context=(new PaymentAuditContextFactory())->build($config,$actor,
            ['idempotency_key'=>self::paymentKey($command),'correlation_id'=>$command],
            'CREATE','INTRANET','UC002_MANUAL_INDEPENDENT_TRANSFER');
        return ManualIndependentTpvService::withCommand($db,$command,function()use($db,$actor,$invoice,$command,$recover,$confirm,$context,$payload,$request):array{
            $tx=new TransactionRunner($db);
            // Check terminal and collision before any new payment. Recovery of
            // an absent command closes it durably so a delayed CONFIRM cannot execute.
            $prior=$tx->run(function(PDO $db)use($actor,$invoice,$command,$recover,$confirm,$context,$request,$payload):?array{
                $event=self::terminal($db,$command);
                if($event)return self::recovered($db,$event,$invoice,$command,$actor['actor_id'],$confirm?$request['fingerprint']:null,$confirm?$payload:null);
                if(self::repo()->findByIdempotencyKey($db,self::paymentKey($command),true)!==null)
                    throw SifException::conflict('Independent transfer command collision');
                if(!$recover)return null;
                if(!InvoicePaymentLinkService::one($db,'SELECT UUID_FACTURA FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]))
                    throw SifException::notFound('Independent invoice not found');
                self::append($db,$context,$command,'CLOSED',['invoice_uuid'=>$invoice]);
                return ['ok'=>true,'status'=>'TRANSFER_CLOSED','invoice_uuid'=>$invoice,'command_id'=>$command];
            });
            if($prior!==null)return $prior;

            $operation=function(PDO $db)use($actor,$invoice,$command,$confirm,$context,$payload,$request):array{
                $f=ManualIndependentTpvService::invoice($db,$invoice);
                InvoicePaymentReservationGuard::assertAvailable($db,$invoice);
                $outstanding=ManualIndependentTpvService::outstanding($db,$f);
                if(StrictMoneyCents::parse($payload['amount'])>StrictMoneyCents::parse($outstanding))
                    throw SifException::conflict('Independent transfer exceeds current outstanding amount');
                // The locked invoice helper proves immutable independent scope
                // for both phases. Only CONFIRM carries the human attestation.
                (new PaymentRegistrationReceiptGuard())->assertPresent($payload);
                (new PaymentEnrollmentFundAllocationService(new EnrollmentFundMovementRepository(new UuidGenerator())))->assertAttributionContract($payload,$db);
                (new PaymentPayloadValidator())->validate($payload);
                $repo=self::repo();
                try{
                    $reference=$repo->findByExternalReceipt($db,$payload,true)===null?'NOT_FOUND':'FOUND';
                }catch(SifException $error){
                    if($error->getCode()!==409)throw $error;
                    $reference='REVIEW_REQUIRED';
                }
                if($reference!=='NOT_FOUND'){
                    if($confirm)throw SifException::conflict('Bank reference is already registered or ambiguous; reconcile original receipt');
                    return ['ok'=>true,'status'=>'TRANSFER_REFERENCE_CHECK','invoice_uuid'=>$invoice,'command_id'=>$command,
                        'reference_status'=>$reference,'no_money_write'=>true];
                }
                $fingerprint=self::fingerprint($payload,$actor['actor_id'],$outstanding);
                $remaining=InvoicePaymentLinkService::money(StrictMoneyCents::parse($outstanding)-StrictMoneyCents::parse($payload['amount']));
                $result=['ok'=>true,'invoice_uuid'=>$invoice,'command_id'=>$command,'num_visible'=>$f['NUM_VISIBLE'],
                    'amount'=>$payload['amount'],'outstanding'=>$outstanding,'remaining'=>$remaining,'fingerprint'=>$fingerprint];
                if(!$confirm)return ['status'=>'TRANSFER_PREVIEW','reference_status'=>'NOT_FOUND','no_money_write'=>true]+$result;
                if(!hash_equals($fingerprint,$request['fingerprint']))
                    throw SifException::conflict('Transfer details or balance changed; preview again');
                $reviewed=$payload+['bank_reviewed'=>true]; // Explicit true already validated at ingress.
                if((new Uc002ManualInvoiceScopeGuard())->assertOrdinary($db,$reviewed)!=='MANUAL_INDEPENDENT')
                    throw SifException::conflict('Independent UC002 scope required');
                (new ManualIndependentPendingPaymentScope())->assertNoBypass($db,$reviewed,true,true);
                $payment=(new PaymentService(new TransactionRunner($db),new PaymentPayloadValidator(),$repo))->registerPaymentInTransaction($db,$reviewed);
                if(($payment['idempotency_reused']??null)!==false)
                    throw SifException::conflict('Existing receipt must be recovered, not assigned again');
                if(ManualIndependentTpvService::outstanding($db,$f)!==$remaining)
                    throw SifException::conflict('Independent balance differs after charge');
                self::append($db,$context,$command,'COMMITTED',[
                    'invoice_uuid'=>$invoice,'uuid_payment'=>$payment['uuid_payment'],'num_visible'=>$f['NUM_VISIBLE'],
                    'amount'=>$payload['amount'],'outstanding'=>$outstanding,'remaining'=>$remaining,'fingerprint'=>$fingerprint,
                    'date'=>$payload['movement_date'],
                    'bank'=>$payload['bank'],'reference_sha256'=>hash('sha256',$payload['reference']),
                ]);
                $payment=ManualIndependentPendingPaymentScope::withBankReviewAudit($payment,$reviewed);
                return ['status'=>'TRANSFER_COMMITTED']+$result+$payment;
            };
            if(!$confirm)return $tx->run($operation);
            $result=(new PaymentActionGateway($db,$tx,new PaymentActionEventRepository(new UuidGenerator())))->run($context,$operation);
            unset($result['payment_audit_changeset'],$result['fingerprint']);
            return $result;
        });
    }
}
