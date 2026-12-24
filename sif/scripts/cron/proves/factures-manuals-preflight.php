<?php
declare(strict_types=1);

/**
 * Manual invoice DEV-only inspection. Read-only; no DDL/CHARGE/F1/SMTP/AEAT.
 * Runs as one no-argument private Comvive job and writes its status through
 * the same PostPaymentCronResultRecorder as other trusted cron workers.
 * A green result is NOT an authorization to release any financial endpoint.
 */
if (PHP_SAPI !== 'cli' || (($cliArgv = $argv ?? ($_SERVER['argv'] ?? null)) !== null
    && (!is_array($cliArgv) || count($cliArgv) !== 1))) {
    if (PHP_SAPI !== 'cli') http_response_code(404);
    else fwrite(STDERR, "MANUAL_INVOICE_PREFLIGHT_NO_ARGUMENTS\n");
    exit(1);
}
$root=dirname(__DIR__,3);
$recorder=null;
$armed=false;
try {
    require_once $root.'/src/Service/PostPaymentCronResultRecorder.php';
    $recorder=\Prisma\Sif\Service\PostPaymentCronResultRecorder::class;
    $config=require $root.'/config/sif.php';
    require_once $root.'/src/autoload.php';
    if (($config['env']??null)!=='development' || getenv('SIF_ENV')!=='development') {
        $recorder::blocked($root,'MANUAL_INVOICE_PREFLIGHT','MANUAL_PREFLIGHT_DEV_ONLY');
        exit(1);
    }
    if (!$recorder::arm($root,'MANUAL_INVOICE_PREFLIGHT')) {
        throw new RuntimeException('Manual preflight private report unavailable');
    }
    $armed=true;

    $requiredClasses=[
        \Prisma\Sif\Service\ManualWorkspaceIndependentIssueService::class,
        \Prisma\Sif\Service\ManualWorkspaceIndependentInvoiceBuilder::class,
        \Prisma\Sif\Service\InvoiceService::class,
        \Prisma\Sif\Service\PaymentPayloadValidator::class,
        \Prisma\Sif\Repository\PaymentRepository::class,
        \Prisma\Sif\Service\ManualIndependentPendingPaymentScope::class,
        \Prisma\Sif\Service\ManualIndependentPendingInvoiceIssuePolicy::class,
        \Prisma\Sif\Service\ManualIndependentInvoiceNotice::class,
        \Prisma\Sif\Service\ManualIndependentInvoiceResguardMailComposer::class,
        \Prisma\Sif\Service\Uc002ManualInvoiceScopeGuard::class,
        \Prisma\Sif\Service\PrivatePaymentNotificationWorker::class,
        \Prisma\Sif\Repository\InvoiceBeforePaymentFiscalConfirmationRepository::class,
    ];
    $missingClasses=[];
    foreach($requiredClasses as $class) {
        if (!class_exists($class)) $missingClasses[]=$class;
    }
    $manifestPath=$root.'/config/pay-domain-deployment.json';
    $manifest=is_file($manifestPath)
        ? json_decode((string)file_get_contents($manifestPath),true,64) : null;
    $needed=[
        'src/Service/ManualWorkspaceIndependentIssueService.php',
        'src/Service/InvoiceService.php',
        'src/Service/PaymentPayloadValidator.php',
        'src/Repository/PaymentRepository.php',
        'src/Service/ManualWorkspaceIndependentInvoiceBuilder.php',
        'src/Service/ManualIndependentPendingPaymentScope.php',
        'src/Service/ManualIndependentPendingInvoiceIssuePolicy.php',
        'src/Service/ManualIndependentInvoiceNotice.php',
        'src/Service/ManualIndependentInvoiceResguardMailComposer.php',
        'public/api/factures/manual-workspace.php',
        'scripts/comvive-manual-invoice-mail.php',
        'scripts/cron/correus-factures-manuals.php',
        'scripts/cron/proves/factures-manuals-preflight.php',
        'scripts/cron/proves/factures-manuals-qa-pura.php',
    ];
    $declared=is_array($manifest['sifFiles']??null)?$manifest['sifFiles']:[];
    $missingManifest=array_values(array_diff($needed,$declared));
    $duplicateManifestCount=count($declared)-count(array_unique($declared));
    $missingFiles=array_values(array_filter($needed,
        static fn(string $p):bool=>!is_file($root.'/'.$p)
    ));
    $sif=\Prisma\Sif\Database\ConnectionFactory::make($config);
    $intra=\Prisma\Sif\Database\ConnectionFactory::makeLegacyIntranet($config);
    $sifName=(string)$sif->query('SELECT DATABASE()')->fetchColumn();
    $intraName=(string)$intra->query('SELECT DATABASE()')->fetchColumn();
    if ($sifName!=='sif_dev' || $intraName!=='intra_dev') {
        throw new RuntimeException('Manual preflight database environment mismatch');
    }
    $sifTables=[
        'factura','factura_linia','factura_registres','factura_documents',
        'payment_transaction','payment_allocation','payment_external_receipt_claim',
        'payment_action_event',
        'manual_invoice_independent_bank_audit',
        'manual_invoice_independent_pending_audit','notification_outbox',
        'billing_profile_history','sif_audit_event',
    ];
    $intraTables=[
        'apartats','rols','entitats','entitats_resp',
        'intra_manual_invoice_entity_fiscal',
    ];
    $inspect=static function(\PDO $db,string $schema,array $required):array {
        $q=$db->prepare('SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=?');
        if (!$q->execute([$schema])) throw new RuntimeException('Schema inspection failed');
        $available=[];
        foreach($q->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $available[(string)$row['TABLE_NAME']]=strtoupper((string)$row['ENGINE']);
        }
        $missing=[];$nonInno=[];
        foreach($required as $table){
            if(!isset($available[$table]))$missing[]=$table;
            elseif($available[$table]!=='INNODB')$nonInno[]=$table;
        }
        return ['missing'=>$missing,'not_innodb'=>$nonInno];
    };
    $sifSchema=$inspect($sif,'sif_dev',$sifTables);
    $intraSchema=$inspect($intra,'intra_dev',$intraTables);
    // These names are consumed by the current SIF issuer, fiscal-confirmation
    // repository, manual-mail worker and settled-payment guard. Check before
    // enabling any DEV mutation flag to avoid irreversible partial writes.
    $neededColumns=[
        'factura'=>[
            'UUID_FACTURA','IDEMPOTENCY_KEY','TIPUS_SERIE','TIPUS_FACTURA',
            'SOURCE_CHANNEL','CREATED_BY','EMESA_ABANS_COBRAMENT',
            'DATA_OPERACIO','ESTAT_FACTURA','ESTAT_COBRAMENT',
            'TOTAL','BILLING_EMAIL',
        ],
        'factura_linia'=>[
            'UUID_FACTURA','CONCEPTE','DETALL','TOTAL','SOURCE_TYPE','SOURCE_ID',
        ],
        'factura_documents'=>[
            'UUID_FACTURA','TIPUS','PATH_FITXER','STORAGE_REF',
            'HASH_FITXER','ESTAT',
        ],
        'payment_transaction'=>[
            'UUID_PAYMENT','IDEMPOTENCY_KEY','TIPUS_MOVIMENT',
            'METODE','SOURCE_CHANNEL','BANK_NAME','REFERENCIA_BANCARIA','ESTAT',
        ],
        'payment_allocation'=>[
            'UUID_PAYMENT','UUID_FACTURA','IMPORT_ASSIGNAT','TIPUS_ASSIGNACIO',
        ],
        'payment_external_receipt_claim'=>['RECEIPT_KEY','UUID_PAYMENT'],
        'manual_invoice_independent_pending_audit'=>[
            'COMMAND_ID','UUID_FACTURA','OPERATION_REASON','OPERATION_DATE',
            'TOTAL','DRAFT_SHA256','ACTOR_ID','ATTESTATION_SOURCE',
        ],
        'manual_invoice_independent_bank_audit'=>[
            'COMMAND_ID','BANK_REFERENCE','BANK_NAME','MOVEMENT_DATE',
            'OPERATION_REASON','AMOUNT','DRAFT_SHA256','ACTOR_ID',
            'UUID_FACTURA','UUID_PAYMENT','ATTESTATION_SOURCE',
        ],
        'notification_outbox'=>[
            'UUID_NOTIFICATION','IDEMPOTENCY_KEY','TEMPLATE_CODE','TEMPLATE_VERSION',
            'UUID_FACTURA','UUID_PAYMENT','RECIPIENT_TYPE','RECIPIENT_HASH',
            'PAYLOAD_JSON','CORRELATION_ID','STATUS','NEXT_ATTEMPT_AT',
        ],
        'billing_profile_history'=>[
            'SUBJECT_TYPE','SUBJECT_ID','VERSION_NO',
            'BILLING_SNAPSHOT_JSON','SNAPSHOT_HASH',
        ],
        'sif_audit_event'=>[
            'RESOURCE_TYPE','RESOURCE_ID','ACTION','RESULT','AFTER_HASH',
        ],
    ];
    $q=$sif->prepare('SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=?');
    if (!$q->execute(['sif_dev'])) throw new RuntimeException('Columns inspection failed');
    $columnNames=[];
    foreach($q->fetchAll(\PDO::FETCH_ASSOC) as $r){
        $columnNames[(string)$r['TABLE_NAME']][(string)$r['COLUMN_NAME']]=true;
    }
    $missingColumns=[];
    foreach($neededColumns as $table=>$columns){
        foreach($columns as $column){
            if(!isset($columnNames[$table][$column]))$missingColumns[]=$table.'.'.$column;
        }
    }
    // Never enable flags automatically. An active mutation flag during a
    // supposedly preparatory preflight requires explicit operator review.
    $mutationFlags=[
        'SIF_MANUAL_INVOICE_INDEPENDENT_DEV_ENABLED',
        'SIF_MANUAL_INVOICE_UNPAID_DEV_ENABLED',
        'SIF_MANUAL_INVOICE_PENDING_SETTLEMENT_DEV_ENABLED',
        'SIF_MANUAL_INVOICE_OPTIONAL_MAIL_DEV_ENABLED',
        'SIF_MANUAL_INVOICE_MAIL_SMTP_DEV_ENABLED',
        // UC002 is a separate gate: its active state must not be hidden
        // by a manual-invoice-only preflight report.
        'SIF_UC002_ORDINARY_CORE_ENABLED',
    ];
    $activeFlags=[];
    foreach($mutationFlags as $flag) {
        if (getenv($flag)==='1') $activeFlags[]=$flag;
    }
    // The PDF/QR worker must have a private readable document root
    // before any manual F1 is enabled. Never print or store the path.
    $documentRoot=(string)($config['documents']['root']??'');
    $documentRootReady=$documentRoot!==''
        && is_dir($documentRoot) && !is_link($documentRoot)
        && realpath($documentRoot)!==false
        && is_readable($documentRoot);
    $ready=$documentRootReady && $missingClasses===[] && $missingManifest===[] && $duplicateManifestCount===0
        && $missingFiles===[] && $sifSchema['missing']===[] && $sifSchema['not_innodb']===[]
        && $intraSchema['missing']===[] && $intraSchema['not_innodb']===[]
        && $missingColumns===[] && $activeFlags===[];
    echo json_encode([
        'ok'=>$ready,
        'status'=>$ready?'READY_FOR_TEST_ONLY':'REVIEW_REQUIRED',
        'safe_to_deploy'=>false,
        'missing_class_count'=>count($missingClasses),
        'missing_manifest_count'=>count($missingManifest),
        'duplicate_manifest_count'=>$duplicateManifestCount,
        // Intranet is a different process with its own private runtime.
        // This SIF-only job cannot audit its active feature flag.
        'intranet_runtime_checked'=>false,
        'missing_file_count'=>count($missingFiles),
        'missing_table_count'=>count($sifSchema['missing'])+count($intraSchema['missing']),
        'non_innodb_count'=>count($sifSchema['not_innodb'])+count($intraSchema['not_innodb']),
        'missing_column_count'=>count($missingColumns),
        'active_flag_count'=>count($activeFlags),
        'document_root_ready'=>$documentRootReady,
        'error_stage'=>!$documentRootReady?'DOCUMENT_ROOT_NOT_READY':null,
    ],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),PHP_EOL;
    exit($ready?0:1);
} catch(\Throwable) {
    if (!$armed && $recorder!==null) {
        $recorder::blocked($root,'MANUAL_INVOICE_PREFLIGHT','MANUAL_PREFLIGHT_SETUP_FAILED');
    }
    if($armed){
        echo json_encode([
            'ok'=>false,'status'=>'REVIEW_REQUIRED',
            'safe_to_deploy'=>false,'error_stage'=>'MANUAL_INVOICE_PREFLIGHT',
        ],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),PHP_EOL;
    }
    fwrite(STDERR,"MANUAL_INVOICE_PREFLIGHT_FAILED\n");
    exit(1);
}
