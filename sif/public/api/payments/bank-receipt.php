<?php

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\BankReceiptPaymentService;
use Prisma\Sif\Service\CourseCancellationIngressFence;
use Prisma\Sif\Repository\ManualSharedGlobalInvoiceScopeRepository;
use Prisma\Sif\Service\ManualSharedIntranetReceiptAdapter;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\PaymentActionGateway;
use Prisma\Sif\Service\PaymentAuditContextFactory;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\PaymentService;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}

$rawBody = file_get_contents('php://input');
if ($rawBody === false) {
    JsonResponse::send(['ok' => false, 'error' => 'Could not read request body'], 400);
    return;
}

try {
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $db = ConnectionFactory::make($config);

    $internalApi = $config['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator(
        $db,
        new InternalApiRequestRepository(),
        (string) ($internalApi['key_id'] ?? ''),
        (string) ($internalApi['secret'] ?? ''),
        (int) ($internalApi['max_clock_skew_seconds'] ?? 300)
    ))->authenticate(
        $_SERVER,
        $rawBody,
        'POST',
        (string) (
            $internalApi['bank_receipt_signed_path']
                ?? '/api/payments/bank-receipt.php'
        )
    );

    $payload = json_decode($rawBody, true);
    $roles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($actor['roles'] ?? [])
    )));
    $allowedRoles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($config['payments']['reconcile_roles'] ?? [])
    )));
    $input = is_array($payload) ? $payload : [];
    $receiptType = $input['external_receipt_type'] ?? '';
    $receiptId = $input['external_receipt_id'] ?? $input['receipt_id'] ?? '';
    $auditKey = 'BANK_RECEIPT|AUDIT:'
        . (is_string($receiptType) ? trim($receiptType) : '') . ':'
        . (is_string($receiptId) || is_int($receiptId) ? trim((string) $receiptId) : '');
    if (mb_strlen($auditKey, 'UTF-8') > 120) {
        $auditKey = 'BANK_RECEIPT|AUDIT_HASH:' . hash('sha256', $auditKey);
    }
    $auditContext = (new PaymentAuditContextFactory())->build(
        $config, $actor, ['idempotency_key' => $auditKey], 'CREATE', 'INTRANET'
    );
    $gateway=new PaymentActionGateway(
        $db,new TransactionRunner($db),new PaymentActionEventRepository(new UuidGenerator())
    );
    $attempt=$gateway->begin($auditContext);
    $service=new BankReceiptPaymentService(new ManualPaymentInvoiceRepository(),
        new PaymentService(new TransactionRunner($db),new PaymentPayloadValidator(),
            new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator())));
    $web=null;
    $perform=static function(callable $verifyCoverage,?array $frozenScope=null,?array $globalScope=null)use(
        $gateway,$attempt,$service,$payload,$actor,$roles,$allowedRoles,&$web):array {
        return $gateway->runStarted($attempt,static function(\PDO $txDb)use(
            $service,$payload,$actor,$roles,$allowedRoles,$verifyCoverage,$frozenScope,$globalScope,&$web):array {
            if (!is_array($payload)) { throw SifException::validation('Invalid JSON'); }
            $action = strtolower(trim((string) ($payload['action'] ?? 'register')));
            if (!in_array($action, ['register', 'ordered_shared'], true)) {
                throw SifException::validation('Unknown bank receipt operation');
            }
            if ($allowedRoles === [] || array_intersect($roles, $allowedRoles) === []) {
                throw SifException::forbidden(
                    'Bank receipt reconciliation role is not authorized'
                );
            }

            if ($action === 'register') {
                $payload['created_by'] = (string) ($actor['actor_id'] ?? '');
            }
            if ($globalScope!==null) {
                $operation=strtolower(trim((string)$payload['uuid_operation']));
                if ((new ManualSharedGlobalInvoiceScopeRepository())->discover($txDb,$operation)!==$globalScope)
                    throw SifException::conflict('Original shared bank receipt operation changed');
            }
            $result=$action==='ordered_shared'
                ? (new ManualSharedIntranetReceiptAdapter($service))->register($txDb,$payload,$actor)
                : $service->register($txDb,$payload,$frozenScope,$web);
            // Original audit gateway commits only after this recheck. For the
            // shared writer, preserve its own canonical CURS/FLOW lock order
            // before locking fiscal rows for the edition proof.
            $verifyCoverage($txDb);
            return $result;
        });
    };
    try {
        $action=is_array($payload)?strtolower(trim((string)($payload['action']??'register'))):'';
        if (getenv('SIF_ENV')==='development' && $allowedRoles!==[]
            && array_intersect($roles,$allowedRoles)!==[] && in_array($action,['register','ordered_shared'],true)) {
            $connect=static function()use($config,&$web){return $web??=ConnectionFactory::makeLegacy($config);};
            if ($action==='register') {
                $scope=$service->invoiceScope($db,$payload);
                $result=CourseCancellationIngressFence::withInvoiceDebt($db,array_values($scope),$connect,
                    fn($verify)=>$perform($verify,$scope));
            } else {
                // Discovery is read-only and requires its own transaction.
                // All invoices of the original operation, including those
                // not selected for payment, participate in global ordering.
                $operation=strtolower(trim((string)($payload['uuid_operation']??'')));
                $global=(new TransactionRunner($db))->run(
                    fn(\PDO $tx)=>(new ManualSharedGlobalInvoiceScopeRepository())->discover($tx,$operation));
                $result=CourseCancellationIngressFence::withInvoiceDebt($db,$global['invoices'],$connect,
                    fn($verify)=>$perform($verify,null,$global));
            }
        } else {
            $result=$perform(static fn()=>null);
        }
    } catch (\Throwable $e) {
        $attempt->fail($e);throw $e;
    }

    if(isset($result['uc004_multiline_projection'])&&$web!==null){
        $result['projection_status']='APPLIED';
        foreach((array)$result['uc004_multiline_projection'] as $invoice){
            try{
                (new \Prisma\Sif\Service\Uc004MultilineWebProjection())->sync($db,$web,$invoice);
                $result['projection_by_invoice'][$invoice]='APPLIED';
            }catch(\Throwable $e){
                // Native receipt has committed; retry only projection, never cash.
                $result['projection_status']='RECOVERY_REQUIRED';
                $result['projection_by_invoice'][$invoice]='RECOVERY_REQUIRED';
                error_log('SIF_UC004_MULTILINE_WEB_PROJECTION_PENDING');
            }
        }
    }
    $result['actor_id'] = (string) ($actor['actor_id'] ?? '');
    $result['request_id'] = (string) ($actor['request_id'] ?? '');

    JsonResponse::send($result);
} catch (\Throwable $exception) {
    JsonResponse::fromThrowable($exception);
}
