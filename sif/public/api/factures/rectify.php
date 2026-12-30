<?php

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\DocumentJobRepository;
use Prisma\Sif\Repository\FiscalCorrectionDecisionRepository;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\RectificationRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\AeatRectificationMapper;
use Prisma\Sif\Service\FiscalCorrectionDecisionGuard;
use Prisma\Sif\Service\FiscalCorrectionDecisionResolver;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\InternalRectificationScopeResolver;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Service\InvoiceService;
use Prisma\Sif\Service\ManualRectificationPayloadBuilder;
use Prisma\Sif\Service\ManualRectificationService;
use Prisma\Sif\Service\PayloadIdempotencyValidator;
use Prisma\Sif\Service\RectificationCommandService;
use Prisma\Sif\Service\FiscalCorrectionApprovalService;
use Prisma\Sif\Service\FiscalCorrectionPolicyVersionGuard;
use Prisma\Sif\Service\InternalFiscalCorrectionScopeResolver;
use Prisma\Sif\Service\FiscalCorrectionSourceGuard;
use Prisma\Sif\Service\FiscalCorrectionSourceFingerprint;
use Prisma\Sif\Service\FiscalRectificationTypeCompatibility;
use Prisma\Sif\Service\RectificationDecisionFingerprint;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}

$rawBody = file_get_contents('php://input', false, null, 0, 1048577);
if (is_string($rawBody) && strlen($rawBody) > 1048576) {
    JsonResponse::send(['ok' => false, 'error' => 'Request too large'], 413);
    return;
}
if ($rawBody === false) {
    JsonResponse::send(['ok' => false, 'error' => 'Could not read request body'], 400);
    return;
}

try {
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $rectificationConfig = $config['rectification'] ?? [];
    $fiscalCorrectionConfig = $config['fiscal_correction'] ?? [];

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
            $internalApi['rectification_signed_path']
            ?? '/api/factures/rectify.php'
        )
    );

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid JSON');
    }

    $action = strtolower(trim((string) ($payload['action'] ?? '')));
    $workspace=($payload['manual_workspace']??null)===true;
    if(array_key_exists('manual_workspace',$payload)){
        if(!$workspace)throw SifException::validation('Invalid manual workspace contract');
        unset($payload['manual_workspace']);
        $workspaceMutation=in_array($action,['confirm','approve_proposal','propose_recipient_correction','propose_grouped_correction'],true);
        // Keep DEV proposal preview read-only until its own operation is enabled.
        if (getenv('SIF_ENV')!=='development' || ($workspaceMutation
            && (!in_array($action,['propose_recipient_correction','propose_grouped_correction'],true) || \Prisma\Sif\Service\ManualLinkedRuntime::writeEnabled('RECTIFICATION',$config))))
            \Prisma\Sif\Service\ManualLinkedRuntime::begin($config,$db,$actor,'RECTIFICATION',$workspaceMutation);
        \Prisma\Sif\Service\ManualWorkspaceRectificationGate::assert($db,$config,$action);
    }
    $workspaceWrite=$workspace&&\Prisma\Sif\Service\ManualWorkspaceRectificationGate::enabled($config);

    if (in_array($action, ['grouped_members','propose_grouped_correction','propose_recipient_correction', 'approve_proposal', 'proposal_status', 'approved_rectification_context'], true)) {
        if ($action === 'approved_rectification_context') {
            if (($rectificationConfig['enabled'] ?? false) !== true) {
                throw SifException::forbidden('UC-005 rectification is disabled');
            }
            $fiscalActor = (new InternalRectificationScopeResolver(
                (array) ($rectificationConfig['write_roles'] ?? [])
            ))->resolve($actor);
        } else {
            if (($fiscalCorrectionConfig['enabled'] ?? false) !== true) {
                throw SifException::forbidden('UC-074 fiscal classification is disabled');
            }
            $fiscalActor = $workspace
                ? InternalFiscalCorrectionScopeResolver::resolveForRectification($config, $actor)
                : (new InternalFiscalCorrectionScopeResolver(
                    (array) ($fiscalCorrectionConfig['write_roles'] ?? [])
                ))->resolve($actor);
        }
        $allowed = match ($action) {
            'propose_recipient_correction' => ['action', 'uuid_factura', 'billing', 'facts'],
            'propose_grouped_correction'=>['action','uuid_factura','members','mode','type','facts'],
            'approve_proposal' => ['action', 'uuid_factura', 'proposal_uuid', 'confirmed'],
            'approved_rectification_context' => ['action','uuid_factura','classification_event_uuid'],
            default => ['action', 'uuid_factura'],
        };
        if (array_diff(array_keys($payload), $allowed) !== []
            || !is_string($payload['uuid_factura'] ?? null)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $payload['uuid_factura']) !== 1) {
            throw SifException::validation('Invalid UC074 proposal request');
        }
        $uuid = strtolower($payload['uuid_factura']);
        $classifier = new \Prisma\Sif\Service\FiscalCorrectionClassifier(
            $db, new TransactionRunner($db), new ManualPaymentInvoiceRepository(),
            new FiscalCorrectionDecisionRepository(), new SifAuditEventRepository(new UuidGenerator()),
            new FiscalCorrectionDecisionGuard(), new ManualRectificationPayloadBuilder(),
            new RectificationDecisionFingerprint(), (string) ($config['env'] ?? ''),
            (string) ($fiscalCorrectionConfig['policy_version'] ?? '')
        );
        if($action==='grouped_members'){
            JsonResponse::send($classifier->groupedMembers($fiscalActor,$uuid));
        }elseif($action==='propose_grouped_correction'){
            if(!is_array($payload['members']??null)||!is_string($payload['mode']??null)||!is_string($payload['type']??null)||!is_string($payload['facts']??null))throw SifException::validation('Invalid grouped correction request');
            $proposal=$classifier->proposeGroupedCorrection($fiscalActor,$uuid,$payload['members'],$payload['mode'],$payload['type'],$payload['facts'],$workspace&&!$workspaceWrite);
            if($workspace){
                $mail=\Prisma\Sif\Service\ManualWorkspaceInvoiceMail::rectificationMailPreview($proposal,['billing'=>$proposal['billing']]);
                $proposal+=\Prisma\Sif\Service\ManualWorkspaceDraftPdf::rectificationFields($config,$proposal);
                $proposal['mail_previews']=\Prisma\Sif\Service\ManualWorkspaceInvoiceMail::draftPreviews($mail['billing'],$mail['lines'],$mail['total'],'Factura rectificativa');
            }
            JsonResponse::send($proposal);
        }elseif ($action === 'propose_recipient_correction') {
            if (!is_array($payload['billing'] ?? null) || !is_string($payload['facts'] ?? null)) {
                throw SifException::validation('Recipient facts and billing are required');
            }
            $proposal=$classifier->proposeRecipientCorrection($fiscalActor,$uuid,$payload['billing'],$payload['facts'],$workspace&&!$workspaceWrite);
            if($workspace){
                $mail=\Prisma\Sif\Service\ManualWorkspaceInvoiceMail::rectificationMailPreview($proposal,['billing'=>$payload['billing']]);
                $proposal+=\Prisma\Sif\Service\ManualWorkspaceDraftPdf::rectificationFields($config,$proposal);
                $proposal['mail_previews']=\Prisma\Sif\Service\ManualWorkspaceInvoiceMail::draftPreviews($mail['billing'],$mail['lines'],$mail['total'],'Factura rectificativa');
            }
            JsonResponse::send($proposal);
        } elseif ($action === 'approve_proposal') {
            if (($payload['confirmed'] ?? false) !== true || !is_string($payload['proposal_uuid'] ?? null)) {
                throw SifException::validation('Explicit proposal confirmation is required');
            }
            JsonResponse::send($classifier->approveProposal($fiscalActor, $uuid, $payload['proposal_uuid']));
        } elseif ($action === 'approved_rectification_context') {
            $eventUuid = $payload['classification_event_uuid'] ?? null;
            if ($eventUuid !== null && (!is_string($eventUuid)
                || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $eventUuid) !== 1)) {
                throw SifException::validation('Invalid approval context');
            }
            $result=$classifier->approvedRectificationContext($fiscalActor,$uuid,$eventUuid === null ? null : strtolower($eventUuid));
            if($workspace){
                $result['workspace_execution_available']=$workspaceWrite;
                $issued=$result['execution']['uuid_factura_rectificativa']??null;
                if(is_string($issued)){
                    // Recover the exact committed fiscal family, not a second issuer.
                    $q=$db->prepare('SELECT f.UUID_FACTURA,f.NUM_VISIBLE,f.TOTAL
                        FROM factura f JOIN factura_rectificacio r ON r.UUID_FACTURA_RECTIFICATIVA=f.UUID_FACTURA
                        WHERE f.UUID_FACTURA=? AND r.UUID_FACTURA_RECTIFICADA=? LIMIT 2');
                    $q->execute([$issued,$uuid]);$rows=$q->fetchAll(\PDO::FETCH_ASSOC);
                    if(count($rows)!==1)throw SifException::conflict('Original rectification relationship unavailable');
                    $info=['uuid_factura'=>$issued,'num_visible'=>$rows[0]['NUM_VISIBLE'],'total'=>$rows[0]['TOTAL'],
                        'document_status'=>'PENDING_OR_REVIEW','pdf_document_id'=>null];
                    try{
                        $q=$db->prepare("SELECT ID,UUID_FACTURA,TIPUS,ESTAT FROM factura_documents
                            WHERE UUID_FACTURA=? AND TIPUS='PDF' ORDER BY ID DESC LIMIT 1");
                        $q->execute([$issued]);$doc=$q->fetch(\PDO::FETCH_ASSOC);
                        $info=array_replace($info,\Prisma\Sif\Service\ManualLinkedInvoiceResultReadModel::document(is_array($doc)?$doc:null,$issued));
                    }catch(\Throwable){}
                    $result['workspace_result']=$info;
                }
            }
            JsonResponse::send($result);
        } else {
            $status=$classifier->proposalStatus($fiscalActor,$uuid);
            if($workspace&&($status['state']??null)==='PROPOSED'&&is_array($status['preview']??null)){
                $preview=$status['preview']+['classification'=>$status['classification']];
                $mail=\Prisma\Sif\Service\ManualWorkspaceInvoiceMail::rectificationMailPreview($preview,$status['correction']);
                $preview+=\Prisma\Sif\Service\ManualWorkspaceDraftPdf::rectificationFields($config,$preview);
                $preview['mail_previews']=\Prisma\Sif\Service\ManualWorkspaceInvoiceMail::draftPreviews($mail['billing'],$mail['lines'],$mail['total'],'Factura rectificativa');
                $status['preview']=$preview;
                $status['workspace_execution_available']=$workspaceWrite;
            }
            JsonResponse::send($status);
        }
        return;
    }

    if ($action === 'approve_classification') {
        $fiscalConfig = (array) ($config['fiscal_correction'] ?? []);
        if (($fiscalConfig['enabled'] ?? false) !== true) {
            throw SifException::forbidden('UC-074 fiscal classification approval is disabled');
        }
        $fiscalActor = (new InternalFiscalCorrectionScopeResolver(
            (array) ($fiscalConfig['write_roles'] ?? [])
        ))->resolve($actor);
        if (trim((string) ($payload['approval_request_id'] ?? '')) === '') {
            throw SifException::validation('UC-074 approval_request_id is required');
        }
        foreach (['correction', 'classification', 'approval_evidence'] as $field) {
            if (!is_array($payload[$field] ?? null)) {
                throw SifException::validation('UC-074 requires ' . $field);
            }
        }
        // The alternate approval path accepts a client-submitted policy version.
        // It must agree with the version owned by this SIF environment.
        (new FiscalCorrectionPolicyVersionGuard())->assertCurrent(
            $payload['classification'],
            (string) ($fiscalConfig['policy_version'] ?? '')
        );
        JsonResponse::send((new FiscalCorrectionApprovalService(
            new ManualPaymentInvoiceRepository(),
            new SifAuditEventRepository(new UuidGenerator()),
            new FiscalCorrectionDecisionGuard(),
            new FiscalRectificationTypeCompatibility(),
            new FiscalCorrectionSourceGuard(),
            new FiscalCorrectionSourceFingerprint(),
            new RectificationDecisionFingerprint(),
            (string) ($config['env'] ?? 'unknown')
        ))->approve(
            $db,
            $fiscalActor,
            trim((string) ($payload['uuid_factura'] ?? '')),
            $payload['correction'],
            $payload['classification'],
            $payload['approval_evidence'],
            trim((string) ($payload['approval_request_id'] ?? ''))
        ));
        return;
    }

    if (($rectificationConfig['enabled'] ?? false) !== true) {
        throw SifException::forbidden('UC-005 rectification execution is disabled');
    }
    $actor = (new InternalRectificationScopeResolver(
        (array) ($rectificationConfig['write_roles'] ?? [])
    ))->resolve($actor);

    $uuidFactura = trim((string) ($payload['uuid_factura'] ?? ''));
    $correction = $payload['correction'] ?? null;
    $classificationEventUuid = trim((string) (
        $payload['classification_event_uuid'] ?? ''
    ));

    if (!is_array($correction)) {
        throw SifException::validation('Rectification correction block is required');
    }
    if ($classificationEventUuid === '') {
        throw SifException::validation('Rectification UC-74 classification event UUID is required');
    }

    $fingerprints = new PayloadIdempotencyValidator();
    $rectificationInvoices = new ManualPaymentInvoiceRepository();
    $invoiceService = new InvoiceService(
        new TransactionRunner($db),
        new InvoicePayloadValidator(),
        new FiscalSequenceRepository(),
        new InvoiceRepository(new UuidGenerator(), new HashCalculator()),
        null,
        null,
        $fingerprints
    );

    $manualRectification = new ManualRectificationService(
        $rectificationInvoices,
        new RectificationRepository(),
        new ManualRectificationPayloadBuilder(),
        $invoiceService
    );

    $classification = (new FiscalCorrectionDecisionResolver(
        new FiscalCorrectionDecisionRepository(),
        new FiscalCorrectionDecisionGuard(),
        null,
        (string) ($fiscalCorrectionConfig['policy_version'] ?? ''),
        (string) ($config['env'] ?? ''),
        true // Fail closed: UC-074 approval must bind to immutable fiscal source
    ))->resolve(
        $db,
        $classificationEventUuid,
        $uuidFactura,
        $correction
    );

    $environment = strtoupper(trim((string) ($config['env'] ?? 'local')));
    $issuer = $config['issuer'] ?? [];
    $aeat = $config['aeat'] ?? [];
    $aeatMapper = new AeatRectificationMapper(
        $rectificationInvoices,
        (string) ($issuer['nif'] ?? ''),
        (string) ($issuer['name'] ?? ''),
        [
            'system_name' => (string) ($aeat['system_name'] ?? ''),
            'system_id' => (string) ($aeat['system_id'] ?? ''),
            'system_version' => (string) ($aeat['system_version'] ?? ''),
            'installation_id' => (string) ($aeat['installation_id'] ?? ''),
        ],
        in_array($environment, ['PROD', 'PRODUCTION', 'PREPROD', 'PREPRODUCTION'], true)
    );

    $documents = $config['documents'] ?? [];
    $commands = new RectificationCommandService(
        $db,
        $rectificationInvoices,
        new ManualRectificationPayloadBuilder(),
        $manualRectification,
        new FiscalCorrectionDecisionGuard(),
        $fingerprints,
        new SifAuditEventRepository(new UuidGenerator()),
        new OperationalEventRepository(new UuidGenerator()),
        (string) ($config['env'] ?? 'unknown'),
        $aeatMapper,
        new DocumentJobRepository(new UuidGenerator()),
        (string) ($documents['generator_version'] ?? 'invoice-documents-v1'),
        true // Revalidate approved immutable source under the original invoice lock
    );

    $context = [
        'correlation_id' => $payload['correlation_id'] ?? ($actor['request_id'] ?? null),
        'causation_id' => $payload['causation_id'] ?? null,
    ];

    $action = strtolower(trim((string) ($payload['action'] ?? '')));

    if ($action === 'preview') {
        $result=$commands->preview($actor,$uuidFactura,$correction,$classification,$context);
        if($workspace){
            $mail=\Prisma\Sif\Service\ManualWorkspaceInvoiceMail::rectificationMailPreview($result,$correction);
            $result+=\Prisma\Sif\Service\ManualWorkspaceDraftPdf::rectificationFields($config,$result);
            $result+=['workspace_execution_available'=>$workspaceWrite,
                'mail_previews'=>\Prisma\Sif\Service\ManualWorkspaceInvoiceMail::draftPreviews(
                    $mail['billing'],$mail['lines'],$mail['total'],'Factura rectificativa')];
        }
        JsonResponse::send($result);
        return;
    }

    if ($action === 'confirm') {
        if($workspace)$context['manual_workspace_delivery']=$payload['delivery']??null;
        $result=$commands->confirm($actor,$uuidFactura,$correction,$classification,
            (string)($payload['expected_fingerprint']??''),$context);
        if(\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$uuidFactura)!==null){
            try{(new \Prisma\Sif\Service\Uc004MultilineWebProjection())->sync($db,ConnectionFactory::makeLegacy($config),$uuidFactura);$result['projection_status']='APPLIED';}
            catch(\Throwable){$result['projection_status']='RECOVERY_REQUIRED';error_log('SIF_UC004_MULTILINE_WEB_PROJECTION_PENDING');}
        }
        if($workspace&&is_string($result['uuid_factura']??null))
            \Prisma\Sif\Service\ManualWorkspaceInvoiceMail::continueCommitted($db,$config,$actor,'RECTIFICATION',$classificationEventUuid,$result['uuid_factura']);
        JsonResponse::send($result);
        return;
    }

    throw SifException::validation('Unknown rectification action');
} catch (\Throwable $exception) {
    if(($workspace??false)===true&&isset($actor,$action)){
        // The signed workspace is an internal consumer. Correlate an exact
        // failure with PAY without returning a SQL string, filesystem path,
        // personal data or raw exception to the operator.
        $ref=bin2hex(random_bytes(8));
        $status=$exception->getCode();
        $status=is_int($status)&&$status>=400&&$status<=599?$status:500;
        $safeAction=in_array($action,['grouped_members','proposal_status','approved_rectification_context','preview',
            'propose_grouped_correction','propose_recipient_correction','approve_proposal','confirm'],true)?$action:'unknown';
        $reason=match($exception->getMessage()){
            'UC074_ORDINARY_SCOPE_REVIEW'=>'ORDINARY_SCOPE_REVIEW',
            'UC-074 requires an immutable fiscal record for the original invoice','Original invoice has no immutable AEAT snapshot for UC-074',
            'Original fiscal record payload is malformed'=>'SOURCE_RECORD_REQUIRED',
            'AEAT state divergence must be reconciled before fiscal correction'=>'AEAT_STATE_DIVERGENCE',
            'UC-005 requires the current original fiscal record to be an ALTA','Rejected AEAT invoice requires subsanation, not UC-005 rectification',
            'Historical NO_VERIFACTU invoice is outside UC-005 rectification'=>'SOURCE_STATE_REVIEW',
            'UC-074 fiscal classification is disabled','UC-005 rectification is disabled','Manual rectification terminal disabled'=>'FISCAL_GATE',
            'UC-074 requires resolved fiscal correction approval scope','Fiscal correction classification role is not authorized'=>'FISCAL_UC074_PERMISSION',
            'Rectification write role is not authorized'=>'FISCAL_UC005_PERMISSION',
            'Fiscal correction classification write roles are not configured'=>'FISCAL_UC074_ROLES_CONFIG',
            'Rectification write roles are not configured','Rectification internal write roles are not configured'=>'FISCAL_UC005_ROLES_CONFIG',
            'UC-074 policy version is not configured'=>'FISCAL_POLICY',
            'UC-074 source environment is not configured','Manual rectification workspace requires DEV','Business target unknown'=>'FISCAL_ENVIRONMENT',
            default=>$exception instanceof \PDOException?'PAY_DATABASE_FAILURE':($status>=500?'PAY_RUNTIME_FAILURE':'PAY_REVIEW')
        };
        $errno=$exception instanceof \PDOException&&is_numeric($exception->errorInfo[1]??null)?(int)$exception->errorInfo[1]:0;
        $sqlstate=$exception instanceof \PDOException&&preg_match('/^[A-Z0-9]{5}$/D',(string)($exception->errorInfo[0]??''))?$exception->errorInfo[0]:'-';
        $source=basename($exception->getFile()).':'.$exception->getLine();
        error_log('SIF_UC005_RECTIFICATION_FAIL ref='.$ref.' action='.$safeAction.' http='.$status
            .' reason='.$reason.' type='.get_class($exception).' sqlstate='.$sqlstate.' mysql_errno='.$errno.' source='.$source);
        JsonResponse::send(['ok'=>false,'error'=>$reason,'reference'=>$ref],$status);
        return;
    }
    JsonResponse::fromThrowable($exception);
}
