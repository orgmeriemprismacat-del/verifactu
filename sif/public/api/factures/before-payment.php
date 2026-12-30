<?php
// UC004 transitional DEV only. The AEAT pause must be explicit, not implicit.
$requestId=(string)($_SERVER['HTTP_X_SIF_REQUEST_ID']??'');
$diagnosticRef=preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$requestId)===1
    ? substr(hash('sha256',$requestId),0,16) : bin2hex(random_bytes(8));
$stage='BOOTSTRAP';
$bootstrapFailed=false;
try {
    require_once dirname(__DIR__, 3) . '/config/load-runtime-secrets.php';
    require_once dirname(__DIR__, 3) . '/src/autoload.php';
    $uc004Enabled = getenv('SIF_ENV') === 'development'
        && getenv('SIF_UC004_TRANSITIONAL_DEV_ENABLED') === '1'
        && getenv('SIF_AEAT_ENABLED') === '0'
        && in_array($_SERVER['HTTP_HOST'] ?? '', ['pay-dev.prisma.cat', 'pay-dev.prisma.cat:443'], true)
        && (in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on', '1'], true)
            || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443');
} catch (Throwable $failure) {
    $uc004Enabled = false;
    $bootstrapFailed=true;
}
try {
    $linkedEnabled=!$bootstrapFailed && !$uc004Enabled
        && \Prisma\Sif\Service\ManualLinkedRuntime::writeEnabled('UC004')
        && \Prisma\Sif\Service\TransitionalBusinessRuntime::payRequest($_SERVER);
} catch (Throwable $failure) {
    $linkedEnabled=false;
    $bootstrapFailed=true;
}
if (!$uc004Enabled && !$linkedEnabled) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, max-age=0');
    http_response_code(503);
    $code=$bootstrapFailed?'UC004_BOOTSTRAP_UNAVAILABLE':'UC004_TRANSITIONAL_DEV_REQUIRED';
    error_log('SIF_UC004_FAIL ref='.$diagnosticRef.' stage=ADMISSION http=503 code='.$code);
    echo json_encode(['ok'=>false,'status'=>'UNAVAILABLE','code'=>$code,'reference'=>$diagnosticRef]);
    return;
}

require_once dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\DocumentJobRepository;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentBillingPartyRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentSelectionRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\InternalInvoiceBeforePaymentScopeResolver;
use Prisma\Sif\Service\InvoiceBeforePaymentCommandService;
use Prisma\Sif\Service\InvoiceBeforePaymentIssueReadiness;
use Prisma\Sif\Service\InvoiceBeforePaymentConfirmedRecovery;
use Prisma\Sif\Service\InvoiceBeforePaymentHttpInputValidator;
use Prisma\Sif\Service\InvoiceBeforePaymentLegacyPreparationService;
use Prisma\Sif\Service\InvoiceBeforePaymentPayloadBuilder;
use Prisma\Sif\Service\InvoiceBeforePaymentServerPayloadAssembler;
use Prisma\Sif\Service\InvoiceBeforePaymentService;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Service\InvoiceService;
use Prisma\Sif\Service\PayloadIdempotencyValidator;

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
    $stage='CONFIG';
    $sifSharedDevOwner='UC004';
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $stage='SIF_DB';
    $sifDb = ConnectionFactory::make($config);

    $stage='AUTHENTICATION';
    $internalApi = $config['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator(
        $sifDb,
        new InternalApiRequestRepository(),
        (string) ($internalApi['key_id'] ?? ''),
        (string) ($internalApi['secret'] ?? ''),
        (int) ($internalApi['max_clock_skew_seconds'] ?? 300)
    ))->authenticate(
        $_SERVER,
        $rawBody,
        'POST',
        (string) (
            $internalApi['invoice_before_payment_signed_path']
            ?? '/api/factures/before-payment.php'
        )
    );

    $stage='INPUT';
    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) throw SifException::validation('Invalid JSON');
    $stage='AUTHORIZATION';
    if (($config['env']??null)==='development') {
        $aclRoute=($payload['action']??null)==='CONFIRM_WORKSPACE_UC004'
            ? \Prisma\Sif\Service\ManualWorkspaceSectionAcl::MANUAL : \Prisma\Sif\Service\ManualWorkspaceSectionAcl::UC004;
        $config['invoice_before_payment']['write_roles']=\Prisma\Sif\Service\ManualWorkspaceSectionAcl::roles($config,$sifDb,$actor,$aclRoute);
    }
    if (!class_exists(InternalInvoiceBeforePaymentScopeResolver::class)) {
        throw SifException::unavailable('UC004 authorization dependency unavailable');
    }
    $writeConfig = $config['invoice_before_payment'] ?? [];
    $actor = (new InternalInvoiceBeforePaymentScopeResolver(
        (array) ($writeConfig['write_roles'] ?? [])
    ))->resolve($actor);

    $stage='INPUT';

    // Do not open the independently owned manual-workspace emitter or old HTTP contracts.
    if (getenv('SIF_ENV')!=='development') {
        if (($payload['action']??null)!=='CONFIRM_WORKSPACE_UC004')
            throw SifException::unavailable('Only linked UC004 command allowed');
        \Prisma\Sif\Service\ManualLinkedRuntime::begin($config,$sifDb,$actor,'UC004',true);
    } elseif (($payload['action']??null)==='CONFIRM_WORKSPACE_UC004') {
        \Prisma\Sif\Service\ManualLinkedRuntime::begin($config,$sifDb,$actor,'UC004',true);
    } elseif (!$uc004Enabled) {
        // A linked DEV operation flag must never enable the direct UC004 route.
        throw SifException::unavailable('Direct UC004 transitional release disabled');
    }
    if (($payload['action']??null)!=='CONFIRM_WORKSPACE_UC004') {
        $stage='SIF_IDENTITY';
        // Same DEV schema required by the existing direct delivery reservation,
        // before any preview/recovery/issue can consume fiscal evidence.
        \Prisma\Sif\Service\TransitionalBusinessRuntime::assertDatabase($sifDb,'sif');
        $stage='INPUT';
        if (($payload['action']??null)==='search_coverage') {
            $stage='SEARCH_COVERAGE';
            JsonResponse::send(\Prisma\Sif\Service\Uc004SearchCoverage::read($sifDb,$rawBody,$payload));
            return;
        }
        InvoiceBeforePaymentHttpInputValidator::assertRawJsonSelectionArray($rawBody);
        $validated = InvoiceBeforePaymentHttpInputValidator::normalize($payload);
        $contractVersion = $validated['contract_version'];
        $inscriptionIds = $validated['inscription_ids'];
        $entityId = $validated['entity_id'];
        $context = $validated['context'];
        // The client cannot supply a fiscal confirmation role or request ID.
        // These fields come from the independently authenticated/authorized
        // INTERNAL actor and do not change the commercial preview fingerprint.
        $context['actor_role'] = (string) ($actor['invoice_before_payment_write_role'] ?? '');
        $context['request_id'] = (string) ($actor['request_id'] ?? '');

    }

    // Only the already-admitted direct route: exact signed recovery before
    // mutable source reads or issuer construction. No new fiscal operation.
    if (($validated['action'] ?? null) === 'confirm') {
        $stage='RECOVERY';
        $recovered=(new InvoiceBeforePaymentConfirmedRecovery())->find($sifDb,$validated,(string)$actor['actor_id']);
        if ($recovered !== null) {
            $recovered=InvoiceBeforePaymentCommandService::resumeRecoveredLink($sifDb,$recovered,(string)$actor['actor_id'],
                static fn() => ConnectionFactory::makeLegacy($config));
            $recovered['contract_version']=$contractVersion;
            JsonResponse::send($recovered);
            return;
        }
    }

    $stage='WEB_DB';
    $legacyWebDb = ConnectionFactory::makeLegacy($config);
    $stage='INTRANET_DB';
    $legacyIntranetDb = ConnectionFactory::makeLegacyIntranet($config);
    $fingerprints = new PayloadIdempotencyValidator();

    $preparation = new InvoiceBeforePaymentLegacyPreparationService(
        new InvoiceBeforePaymentSelectionRepository(),
        new InvoiceBeforePaymentBillingPartyRepository(),
        new InvoiceBeforePaymentServerPayloadAssembler(),
        new InvoiceBeforePaymentPayloadBuilder(),
        $fingerprints
    );

    $coverage = new InvoiceBeforePaymentCoverageRepository();
    $documentGeneratorVersion = (string) ($config['documents']['generator_version'] ?? 'uc004-fiscal-pdf-v1');

    // Preview never loads the fiscal issuer/sequence. The shared request-scoped PDF sample is optional and has no fiscal side effects.
    if (($validated['action']??null)==='preview') {
        $stage='PREVIEW';
        $commands = new InvoiceBeforePaymentCommandService(
            $legacyWebDb,$legacyIntranetDb,$preparation,null,$sifDb,$coverage,
            new InvoiceBeforePaymentIssueReadiness($documentGeneratorVersion)
        );
        $preview=$commands->preview($inscriptionIds,$entityId,(string)$actor['actor_id'],$context);
        if (($context['mail_review']??null)===true && ($preview['fiscal_confirmation_ready']??false)===true) {
            $preview += \Prisma\Sif\Service\ManualWorkspaceDraftPdf::fields($config,$preview['payload']);
        }
        unset($preview['payload']);
        $preview['contract_version']=$contractVersion;
        // An HTTP 200 draft can be rejected by an older browser contract. Log
        // only its version, counts and readiness, never source IDs or amounts.
        $schema=$preview['context']['line_schema']??'NONE';
        if (!in_array($schema,['UC004_GROUPED_COURSE_V1','UC004_MULTILINE_V1'],true)) $schema='NONE';
        error_log('SIF_UC004_PREVIEW_REPLY ref='.($preview['preview_reference']??$diagnosticRef)
            .' contract='.$contractVersion.' schema='.$schema
            .' selection_count='.count($preview['selection']['ids']??[])
            .' line_count='.count($preview['lines']??[])
            .' ready='.(($preview['issuance_ready']??false)===true?'1':'0')
            .' owner='.(($preview['initial_issue_owner']??null)==='QUALIFIED_V7'?'QUALIFIED_V7':'NONE'));
        JsonResponse::send($preview);
        return;
    }
    $stage='ISSUER';
    $invoiceService = new InvoiceService(
        new TransactionRunner($sifDb),
        new InvoicePayloadValidator(),
        new FiscalSequenceRepository(),
        new InvoiceRepository(new UuidGenerator(), new HashCalculator()),
        null,
        null,
        $fingerprints,
        $coverage,
        new OperationalEventRepository(new UuidGenerator()),
        documentJobs: new DocumentJobRepository(),
        documentGeneratorVersion: $documentGeneratorVersion
    );

    // The central issuer owns the durable PDF outbox in its fiscal transaction.
    $issuer = new InvoiceBeforePaymentService(new InvoiceBeforePaymentPayloadBuilder(), $invoiceService);
    // The linked workspace must pass its separate signed admission above.
    if (($payload['action']??null)==='CONFIRM_WORKSPACE_UC004') {
        if(array_keys($payload)!==['action','command_id','anchor','billing','fingerprint','confirmed','delivery']
            ||!is_int($payload['anchor'])||!is_array($payload['billing'])||!is_string($payload['fingerprint'])
            ||!is_string($payload['command_id'])||$payload['confirmed']!==true||!is_array($payload['delivery']))
            throw SifException::validation('Invalid UC004 workspace command');
        JsonResponse::send((new \Prisma\Sif\Service\ManualWorkspaceUc004Command())->confirm(
            $sifDb,$legacyWebDb,$legacyIntranetDb,$config,$actor,$payload['anchor'],$payload['billing'],
            $payload['fingerprint'],true,$issuer,$payload['command_id'],$payload['delivery']),200);
        return;
    }
    $commands = new InvoiceBeforePaymentCommandService(
        $legacyWebDb,$legacyIntranetDb,$preparation,$issuer,$sifDb,$coverage
    );

    $action = $validated['action'];

    if ($action === 'confirm') {
        $stage='CONFIRM';
        try {
            $confirmed = $commands->confirm(
                $inscriptionIds,
                $entityId,
                (string) $actor['actor_id'],
                $validated['expected_fingerprint'],
                $context
            );
        } catch (\Throwable $failure) {
            // A concurrent exact confirmation or lost COMMIT acknowledgement
            // may have succeeded. Return only actual committed fiscal proof.
            if ($sifDb->inTransaction()) throw $failure;
            try {
                $confirmed=(new InvoiceBeforePaymentConfirmedRecovery())->find($sifDb,$validated,(string)$actor['actor_id']);
            } catch (\Throwable $recoveryFailure) {
                // A failed reconciliation must not erase the original cause.
                // Do not infer the transaction outcome or disclose the snapshot.
                $originalDiagnostic=method_exists(InvoiceBeforePaymentIssueReadiness::class,'jsonDiagnostic')
                    ? InvoiceBeforePaymentIssueReadiness::jsonDiagnostic($failure)
                    : ['source'=>'UNKNOWN','json_error'=>'NONE','json_op'=>'NONE'];
                error_log('SIF_UC004_CONFIRM_ORIGINAL ref='.$diagnosticRef.' kind='.get_class($failure)
                    .' source='.$originalDiagnostic['source'].' json_error='.$originalDiagnostic['json_error']
                    .' json_op='.$originalDiagnostic['json_op']);
                throw $recoveryFailure;
            }
            if ($confirmed === null) throw $failure;
            $confirmed=InvoiceBeforePaymentCommandService::resumeRecoveredLink($sifDb,$confirmed,(string)$actor['actor_id'],
                static fn() => $legacyWebDb);
        }
        $confirmed['contract_version'] = $contractVersion;
        JsonResponse::send($confirmed);
        return;
    }

    throw SifException::validation('Unknown invoice-before-payment action');
} catch (\Throwable $exception) {
    $status=$exception->getCode();
    $status=is_int($status)&&$status>=400&&$status<=599?$status:500;
    if ($status>=500 || $status===401) {
        $code='UC004_'.$stage.'_UNAVAILABLE';
        $diagnostic=['sqlstate'=>'NONE','mysql_errno'=>null,'phase'=>null];
        $jsonDiagnostic=['source'=>'UNKNOWN','json_error'=>'NONE','json_op'=>'NONE'];
        if (class_exists(InvoiceBeforePaymentIssueReadiness::class)) {
            $diagnostic=InvoiceBeforePaymentIssueReadiness::databaseDiagnostic($exception);
            if (method_exists(InvoiceBeforePaymentIssueReadiness::class,'jsonDiagnostic')) {
                $jsonDiagnostic=InvoiceBeforePaymentIssueReadiness::jsonDiagnostic($exception);
            }
        }
        if ($stage === 'AUTHORIZATION' && $exception instanceof SifException
            && str_starts_with($exception->getMessage(), 'UC004 write roles not configured:')) {
            $code='UC004_WRITE_ROLES_NOT_CONFIGURED';
        } elseif ($stage === 'AUTHORIZATION' && $exception instanceof SifException
            && $exception->getMessage() === 'UC004 authorization dependency unavailable') {
            $code='UC004_AUTHORIZATION_DEPENDENCY_UNAVAILABLE';
        } elseif ($exception instanceof SifException && str_starts_with($exception->getMessage(),'UC004 coverage lookup')) {
            $code='UC004_COVERAGE_UNAVAILABLE';
        } elseif ($exception instanceof SifException && str_starts_with($exception->getMessage(),'UC004 legacy inscription selection')) {
            $code='UC004_WEB_SELECTION_UNAVAILABLE';
        }
        error_log('SIF_UC004_FAIL ref='.$diagnosticRef.' stage='.$stage.' http='.$status.' code='.$code.' kind='.get_class($exception).' sqlstate='.$diagnostic['sqlstate']
            .' mysql_errno='.($diagnostic['mysql_errno']??'NONE').' phase='.($diagnostic['phase']??$stage)
            .' denied_command='.($diagnostic['denied_command']??'NONE').' denied_table='.($diagnostic['denied_table']??'NONE')
            .' source='.$jsonDiagnostic['source'].' json_error='.$jsonDiagnostic['json_error'].' json_op='.$jsonDiagnostic['json_op']);
        JsonResponse::send(['ok'=>false,'code'=>$code,'reference'=>$diagnosticRef,'error'=>'UC004 service unavailable'],$status);
    } elseif ($status===409) {
        $code=InvoiceBeforePaymentIssueReadiness::conflictCode($exception);
        $origin=$exception->getTrace()[0]??[];
        $source=basename((string)($origin['file']??$exception->getFile()));
        if(!preg_match('/^[A-Za-z0-9_-]+\.php$/D',$source))$source='UNKNOWN';
        error_log('SIF_UC004_CONFLICT ref='.$diagnosticRef.' stage='.$stage.' code='.$code
            .' kind='.get_class($exception).' source='.$source.':'.(int)($origin['line']??$exception->getLine())
            .' group_reason='.InvoiceBeforePaymentIssueReadiness::groupConflictReason($exception));
        JsonResponse::send(['ok'=>false,'code'=>$code,'reference'=>$diagnosticRef,'error'=>'UC004 conflict; review before confirming'],409);
    } else {
        JsonResponse::fromThrowable($exception);
    }
}

