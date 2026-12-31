<?php
declare(strict_types=1);

/**
 * UC-014 DEV PAY/SIF gate. Read-only, CLI-only, safe for existing sif_dev.
 * php sif/scripts/preflight-uc014-dev.php
 */
if (PHP_SAPI !== 'cli' && !defined('PRISMA_DEV_PREFLIGHT_HTTP_VALIDATED')) {
    http_response_code(404);
    exit(2);
}

$root = dirname(__DIR__);
$checks = [];
// Resolve the host-local PRIVATE runtime-secrets.ini before inspecting env
// variables: config/sif.php is the canonical loader for SIF, WEB and INTRANET
// credential groups. Never expose their values in this JSON.
$config = null;
$configurationErrorCode = null;
if (is_file($root . '/config/sif.php')) {
    try {
        $config = require $root . '/config/sif.php';
    } catch (Throwable $exception) {
        $config = null;
        // Expose ONLY our known fixed error codes, never paths/DSNs/secrets.
        $message = $exception->getMessage();
        $configurationErrorCode = preg_match(
            '/^SIF_DB_(?:ENVIRONMENT_UNKNOWN|WRONG_ENVIRONMENT_[A-Z_]+|CREDENTIAL_CONFIGURATION_(?:INVALID|INCOMPLETE)_[A-Z_]+|PASSWORD_REUSED_ACROSS_DATABASES)$/D',
            $message
        ) === 1 ? $message : 'SIF_DATABASE_CONFIG_LOAD_FAILED';
    }
}
$checks['database_config_loadable'] = is_array($config);
$environment = strtolower(trim((string) getenv('SIF_ENV')));
$checks['environment_is_dev'] = $environment === 'development';
$checks['php_8_2_plus'] = PHP_VERSION_ID >= 80200;
$checks['pdo_mysql_extension'] = in_array('mysql', PDO::getAvailableDrivers(), true);
$checks['configuration_present'] = is_file($root . '/config/sif.php');
$checks['source_repository_present'] = is_file($root . '/src/Repository/LegacyCourseSnapshotRepository.php');
$checks['course_intent_endpoint_present'] = is_file($root . '/public/api/redsys/course-intent.php');

// A 500 at CONNECT_WEB_DB can actually be a PHP Error in one of the
// constructors that historically shared that phase. Read-only class/signature
// probe against the *deployed* src/ tree, with no checkout, SQL or bank writes.
// Only these fixed logical component names are ever returned; never disclose
// absolute hosting paths, runtime credentials or exception messages.
$courseRuntime = [
    'CONNECTION_FACTORY' => \Prisma\Sif\Database\ConnectionFactory::class,
    'PAY_CHECKOUT_WEB_READER' => \Prisma\Sif\Database\PayCheckoutWebReader::class,
    'UUID_GENERATOR' => \Prisma\Sif\Domain\UuidGenerator::class,
    'REDSYS_INTENT_REPOSITORY' => \Prisma\Sif\Repository\RedsysPaymentIntentRepository::class,
    'REDSYS_INTENT_SERVICE' => \Prisma\Sif\Service\RedsysPaymentIntentService::class,
    'COURSE_SNAPSHOT_VALIDATOR' => \Prisma\Sif\Service\CourseIntentSnapshotValidator::class,
    'LEGACY_COURSE_REPOSITORY' => \Prisma\Sif\Repository\LegacyCourseSnapshotRepository::class,
    'LEGACY_STUDENT_HISTORY' => \Prisma\Sif\Repository\LegacyPrismaStudentHistoryRepository::class,
    'STUDENT_DISCOUNT_POLICY' => \Prisma\Sif\Domain\PrismaStudentDiscountPolicy::class,
    'PRISMA_STUDENT_SERVICE' => \Prisma\Sif\Service\PrismaStudentCourseCheckoutService::class,
    'PRISMA_STUDENT_PRICES' => \Prisma\Sif\Service\LegacyPrismaStudentPriceSnapshotResolver::class,
    'USOC_PRICES' => \Prisma\Sif\Service\LegacyUsocPriceSnapshotResolver::class,
    'USOC_PAYLOAD_BUILDER' => \Prisma\Sif\Service\LegacyUsocInvoicePayloadBuilder::class,
    'USOC_COMMERCIAL_STAGER' => \Prisma\Sif\Service\UsocCommercialStager::class,
    'FISCAL_YEAR_RESOLVER' => \Prisma\Sif\Service\FiscalYearResolver::class,
    'COMMERCIAL_OPERATION_REPOSITORY' => \Prisma\Sif\Repository\CommercialOperationRepository::class,
    'COMMERCIAL_PARTY_REPOSITORY' => \Prisma\Sif\Repository\CommercialOperationPartyRepository::class,
    'COMMERCIAL_LINE_REPOSITORY' => \Prisma\Sif\Repository\CommercialOperationLineRepository::class,
    'DISCOUNT_VALIDATION_REPOSITORY' => \Prisma\Sif\Repository\DiscountValidationRepository::class,
    'OPERATIONAL_EVENT_REPOSITORY' => \Prisma\Sif\Repository\OperationalEventRepository::class,
    'COURSE_SERVICE' => \Prisma\Sif\Service\RedsysCoursePaymentIntentService::class,
    'COURSE_ORDER_GENERATOR' => \Prisma\Sif\Service\RedsysDsOrderGenerator::class,
];
$courseRuntimeMissing = [];
try {
    if (!is_file($root . '/src/autoload.php')) {
        $courseRuntimeMissing[] = 'AUTOLOADER';
    } else {
        require_once $root . '/src/autoload.php';
        foreach ($courseRuntime as $logicalName => $className) {
            if (!class_exists($className)) {
                $courseRuntimeMissing[] = $logicalName;
            }
        }
    }
} catch (Throwable) {
    $courseRuntimeMissing[] = 'AUTOLOAD_ERROR';
}
$checks['course_intent_runtime_classes_loadable'] = $courseRuntimeMissing === [];
$checks['course_intent_legacy_factory_available'] = false;
$checks['course_intent_named_constructor_compatible'] = false;
if ($courseRuntimeMissing === []) {
    $checks['course_intent_legacy_factory_available'] =
        method_exists(\Prisma\Sif\Database\ConnectionFactory::class, 'makeLegacy')
        && method_exists(\Prisma\Sif\Database\ConnectionFactory::class, 'makePayCheckoutWebReader');
    try {
        $constructor = new ReflectionMethod(
            \Prisma\Sif\Service\RedsysCoursePaymentIntentService::class, '__construct'
        );
        $names = array_map(
            static fn (ReflectionParameter $p): string => $p->getName(),
            $constructor->getParameters()
        );
        $checks['course_intent_named_constructor_compatible'] =
            array_diff(['usocPrices', 'usocPayloads', 'usocCommercialStager'], $names) === [];
    } catch (ReflectionException) {
        $checks['course_intent_named_constructor_compatible'] = false;
    }
}
unset($courseRuntime);

$checks['course_callback_endpoint_present'] = is_file($root . '/public/api/redsys/callback.php');
$checks['callback_worker_present'] = is_file($root . '/scripts/process-redsys-callback-queue.php');
$checks['course_outbox_consumer_present'] = is_file($root . '/scripts/process-course-notification-outbox.php');
// Report each deployed PHPMailer dependency separately. Never disclose a
// physical path: the FTP operator can verify the canonical htdocs/vendor layout.
$phpMailer = $root . '/vendor/phpmailer/src';
$checks['sif_course_mailer_exception_php_present'] = is_file($phpMailer . '/Exception.php');
$checks['sif_course_mailer_phpmailer_php_present'] = is_file($phpMailer . '/PHPMailer.php');
$checks['sif_course_mailer_smtp_php_present'] = is_file($phpMailer . '/SMTP.php');
$checks['sif_course_mailer_ftp_dependencies_present'] =
    $checks['sif_course_mailer_exception_php_present']
    && $checks['sif_course_mailer_phpmailer_php_present']
    && $checks['sif_course_mailer_smtp_php_present'];


$dsn = trim((string) getenv('SIF_DB_DSN'));
$legacyDsn = trim((string) getenv('SIF_LEGACY_DB_DSN'));
$checks['sif_dev_dsn_only'] = preg_match('/(?:^|;)dbname=sif_dev(?:;|$)/i', $dsn) === 1;
$checks['web_dev_legacy_dsn_only'] = preg_match('/(?:^|;)dbname=web_dev(?:;|$)/i', $legacyDsn) === 1;

$intranetDsn = trim((string) getenv('SIF_LEGACY_INTRANET_DB_DSN'));
$checks['intra_dev_legacy_dsn_only'] =
    preg_match('/(?:^|;)dbname=intra_dev(?:;|$)/i', $intranetDsn) === 1;

// These are three physically separate databases. The two references to
// web_dev (WEB runtime and SIF legacy reader) may use DIFFERENT database
// users; never take either secret from SIF_DB_PASSWORD.
$sifPassword = getenv('SIF_DB_PASSWORD');
$webPassword = getenv('SIF_LEGACY_DB_PASSWORD');
$intranetPassword = getenv('SIF_LEGACY_INTRANET_DB_PASSWORD');
$checks['sif_dev_password_configured'] = is_string($sifPassword) && $sifPassword !== '';
$checks['web_dev_reader_password_configured'] = is_string($webPassword) && $webPassword !== '';
$checks['intra_dev_reader_password_configured'] = is_string($intranetPassword) && $intranetPassword !== '';
$checks['sif_and_web_passwords_distinct'] =
    $checks['sif_dev_password_configured']
    && $checks['web_dev_reader_password_configured']
    && !hash_equals($sifPassword, $webPassword);
$checks['three_database_passwords_distinct'] =
    $checks['sif_and_web_passwords_distinct']
    && $checks['intra_dev_reader_password_configured']
    && !hash_equals($sifPassword, $intranetPassword)
    && !hash_equals($webPassword, $intranetPassword);
unset($sifPassword, $webPassword, $intranetPassword);

$checks['aeat_not_live'] = getenv('SIF_AEAT_PRODUCTION_ENABLED') !== '1'
    && in_array(strtolower(trim((string) getenv('SIF_AEAT_MODE') ?: 'disabled')),
        ['disabled', 'test', 'mock'], true);
$checks['promo_snapshot_reader_enabled'] = getenv('SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED') === '1';
$testInbox = trim((string) getenv('SIF_DEV_SMTP_TEST_RECIPIENT'));
$checks['sif_dev_test_inbox_valid'] = $testInbox !== ''
    && filter_var($testInbox, FILTER_VALIDATE_EMAIL) !== false
    && strpbrk($testInbox, "\r\n") === false;
if (is_file($root . '/src/autoload.php')) require_once $root . '/src/autoload.php';
$checks['sif_dev_mail_transport_configured'] = is_array($config)
    && class_exists(\Prisma\Sif\Service\WorkerSmtpProfile::class)
    && \Prisma\Sif\Service\WorkerSmtpProfile::inspect($config, 'COURSE_PAYMENT')['ready'];
$checks['browser_preflight_token_configured'] =
    strlen((string) getenv('SIF_DEV_PREFLIGHT_TOKEN')) >= 32;

// The WEB/PAY checkout guard accepts both legacy process-level
// REDSYS_GATEWAY_URL and private SIF_REDSYS_PAYMENT_URL. Require at least one
// explicit value and reject ANY conflicting gateway (including LIVE in DEV).
// Never claim an actual Redsys payment or callback test from this config check.
$gatewayUrls = array_values(array_filter([
    trim((string) getenv('REDSYS_GATEWAY_URL')),
    trim((string) getenv('SIF_REDSYS_PAYMENT_URL')),
], static fn (string $url): bool => $url !== ''));
$checks['redsys_sandbox_only'] = $gatewayUrls !== []
    && count(array_filter(
        $gatewayUrls,
        static fn (string $url): bool =>
            $url === 'https://sis-t.redsys.es:25443/sis/realizarPago'
    )) === count($gatewayUrls);
$checks['gateway_expected_host'] = strtolower(trim((string) getenv('SIF_REDSYS_EXPECTED_GATEWAY_HOST'))) === 'sis-t.redsys.es';

$callbackUrl = trim((string) getenv('SIF_REDSYS_CALLBACK_URL'));
$callbackParts = parse_url($callbackUrl);
$checks['callback_dev_url'] = is_array($callbackParts)
    && ($callbackParts['scheme'] ?? '') === 'https'
    && ($callbackParts['host'] ?? '') === 'pay-dev.prisma.cat'
    && ($callbackParts['path'] ?? '') === '/api/redsys/callback.php';

$checks['sif_dev_connects'] = false;
$checks['web_dev_connects'] = false;
$checks['intra_dev_connects'] = false;
$tables = [];
if ($checks['environment_is_dev'] && $checks['sif_dev_dsn_only']
    && $checks['pdo_mysql_extension'] && $checks['configuration_present']) {
    try {
        require_once $root . '/src/autoload.php';
        if (!is_array($config)) {
            throw new RuntimeException('SIF_DATABASE_CONFIGURATION_INVALID');
        }
        $db = \Prisma\Sif\Database\ConnectionFactory::make($config);
        $checks['sif_dev_connects'] = true;
        foreach ([
            'factura', 'factura_linia', 'payment_transaction',
            'payment_allocation', 'redsys_callback_queue',
            'redsys_notifications', 'fiscal_chain_state',
            'notification_outbox', 'fact_rels',
        ] as $table) {
            $query = $db->prepare(
                'SELECT ENGINE FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
            );
            $query->execute([$table]);
            $tables[$table] = strtoupper((string) ($query->fetchColumn() ?: ''));
        }
        $db = null;
    } catch (Throwable) {
        $checks['sif_dev_connects'] = false;
    }
}
if ($checks['environment_is_dev'] && $checks['web_dev_legacy_dsn_only']
    && $checks['pdo_mysql_extension'] && $checks['configuration_present']) {
    try {
        if (!is_array($config)) {
            throw new RuntimeException('WEB_DATABASE_CONFIGURATION_INVALID');
        }
        require_once $root . '/src/autoload.php';
        $legacyDb = \Prisma\Sif\Database\ConnectionFactory::makeLegacy($config);
        $checks['web_dev_connects'] = (string) $legacyDb->query('SELECT DATABASE()')->fetchColumn() === 'web_dev';
        $legacyDb = null;
    } catch (Throwable) {
        $checks['web_dev_connects'] = false;
    }
}

// PAY-DEV browser checkout uses its own WEB DB credentials, separate from
// SIF_LEGACY_DB_* (the fiscal reader). Existing preflight web_dev_connects
// checks only the latter; validate the effective browser credentials too.
// All fields below are booleans or fixed error codes, never credential values.
$payCheckoutWebDbProbe = [
    'runtime_secrets_loaded' => getenv('SIF_RUNTIME_SECRETS_LOADED') === '1',
    'private_checkout_present' => false,
    'router_bridge_wired' => false,
    'bridge_class_present' => is_file($root . '/src/Http/PayCheckoutWebDatabaseEnvironment.php'),
    'alias_present' => [],
    'web_before_bridge_present' => [],
    'web_after_bridge_present' => [],
    'configuration_valid' => false,
    'connection_verified' => false,
    'error_code' => 'NOT_CHECKED',
];
$requiredCheckoutFields = ['HOST', 'NAME', 'USER', 'PASSWORD', 'PORT'];
foreach ($requiredCheckoutFields as $field) {
    $payCheckoutWebDbProbe['alias_present'][$field] = getenv('SIF_PAY_WEB_DB_' . $field) !== false;
    $payCheckoutWebDbProbe['web_before_bridge_present'][$field] = getenv('WEB_DB_' . $field) !== false;
}
$checkoutRootConfigured = trim((string) getenv('SIF_PAY_WEB_ROOT'));
$checkoutRoot = $checkoutRootConfigured === '' ? false : realpath($checkoutRootConfigured);
$checkoutPublic = realpath($root . '/public');
$payCheckoutWebDbProbe['private_checkout_present'] = $checkoutRoot !== false
    && $checkoutRoot !== $checkoutPublic
    && $checkoutPublic !== false
    && !str_starts_with($checkoutRoot . '/', $checkoutPublic . '/');
$checkoutRouter = $root . '/public/pay-web.php';
$routerSource = is_file($checkoutRouter) ? @file_get_contents($checkoutRouter) : false;
$payCheckoutWebDbProbe['router_bridge_wired'] = is_string($routerSource)
    && str_contains($routerSource, 'PayCheckoutWebDatabaseEnvironment::apply()');
unset($routerSource);

// PR #1848 can only diagnose the SIF/PHP half of CURS. This separate
// read-only check finds the other half: a PAY page may load successfully
// while its allowlisted JS returns 503 because FTP omitted the PRIVATE file.
// Manifest hashes prevent a mixed checkout version from being marked ready.
// Never expose hosting paths, bank tokens, PHP content or private configuration.
$privatePayFlowFiles = [
    'CURS' => [
        'pagina_pagament_automatic.php',
        'ajax/mostrar_pagina_pagament_automatic.php',
        'pagina_confirmar_facturacio_automatic.php',
        'pagina_efectuar_pagament_automatic.php',
        'respostaOkPagamentAutomatic.php',
        'js1619773569/mostrarPagamentAutomatic.min.js',
        'js1619773569/mostrarConfirmacioInscripcioAutomatic.min.js',
        'js1619773569/mostrarEfectuarPagamentAutomatic.js',
        'js1619773569/pay-billing-confirmation-shell.js',
        'js1619773569/prisma-fiscal-province.js',
        'js1619773569/prisma-autocomplete-off.js',
        'js1619773569/prisma-email-reentry.js',
        'inc/FiscalProvinceProposal.php',
        'js1619773569/pay-course-return.js',
        'js1619773569/prisma-pay.js',
        'js1619773569/pay-browser-privacy.js',
    ],
    'PACK_GRUP' => [
        'pagina_pagament_grup_automatic.php',
        'ajax/mostrar_pagina_pagament_grup_automatic.php',
        'pagina_confirmar_facturacio_pack.php',
        'pagina_confirmar_facturacio_grup.php',
        'pagina_confirmar_facturacio_receptor.php',
        'respostaPagamentReceptor.php',
        'js1619773569/mostrarPagamentGrupAutomatic.min.js',
        'js1619773569/mostrarConfirmacioPagamentGrupAutomatic.min.js',
        'js1619773569/pay-recipient-return.js',
        'js1619773569/prisma-fiscal-province.js',
        'js1619773569/pay-recipient-fiscal-choice.js',
        'js1619773569/pay-billing-confirmation-shell.js',
        'js1619773569/prisma-autocomplete-off.js',
        'js1619773569/prisma-email-reentry.js',
        'js1619773569/fresh-paid-access-code.js',
        'inc/FiscalProvinceProposal.php',
    ],
    // Diagnostic for the remaining fiscal draft, not a feature gate.
    'REGAL_FISCAL' => [
        'pagina_confirmar_facturacio_regal.php',
        'inc/FiscalProvinceProposal.php',
        'js1619773569/prisma-fiscal-province.js',
        'js1619773569/pay-billing-confirmation-shell.js',
    ],
];
$privatePayAssetRouter = null;
try {
    require_once $root . '/src/Http/PayWebRouter.php';
    $privatePayRoutes = require $root . '/config/pay-web-routes.php';
    if (is_array($privatePayRoutes)) {
        $privatePayAssetRouter = new \Prisma\Sif\Http\PayWebRouter($privatePayRoutes);
    }
} catch (Throwable) {
    // Invalid/missing allowlist is evidence of deployment drift, not consent.
}
$privatePayManifestStatus = 'MISSING';
$privatePayManifestHashes = [];
if ($payCheckoutWebDbProbe['private_checkout_present']) {
    $privateManifestPath = $checkoutRoot . '/release-manifest.json';
    $manifestBytes = is_file($privateManifestPath)
        && is_readable($privateManifestPath)
        && filesize($privateManifestPath) <= 1048576
        ? file_get_contents($privateManifestPath) : false;
    if (is_string($manifestBytes)) {
        $privateManifest = json_decode($manifestBytes, true);
        if (is_array($privateManifest) && is_array($privateManifest['files'] ?? null)
            && ($privateManifest['environment'] ?? null) === 'development') {
            $privatePayManifestStatus = 'OK';
            foreach ($privateManifest['files'] as $manifestEntry) {
                $relative = is_array($manifestEntry) ? ($manifestEntry['path'] ?? null) : null;
                $sha = is_array($manifestEntry) ? ($manifestEntry['sha256'] ?? null) : null;
                if (!is_string($relative) || !is_string($sha)
                    || preg_match('~^[A-Za-z0-9][A-Za-z0-9_./-]*$~D', $relative) !== 1
                    || str_contains($relative, '..')
                    || preg_match('/^[a-f0-9]{64}$/D', $sha) !== 1
                    || isset($privatePayManifestHashes[$relative])) {
                    $privatePayManifestStatus = 'INVALID';
                    break;
                }
                $privatePayManifestHashes[$relative] = $sha;
            }
        } else {
            $privatePayManifestStatus = 'INVALID';
        }
    }
}
$privatePayReadiness = ['manifest' => $privatePayManifestStatus, 'flows' => []];
foreach ($privatePayFlowFiles as $flow => $requiredFiles) {
    $faults = [];
    foreach ($requiredFiles as $relative) {
        if (str_starts_with($relative, 'js1619773569/')) {
            try {
                $resolved = $privatePayAssetRouter?->resolve('/' . $relative, 'GET');
            } catch (Throwable) {
                $resolved = null;
            }
            if (($resolved['status'] ?? null) !== 200
                || ($resolved['file'] ?? null) !== $relative
                || ($resolved['type'] ?? null) !== 'application/javascript; charset=utf-8') {
                $faults[$relative] = 'ROUTE_NOT_READY';
                continue;
            }
        }
        $physical = $payCheckoutWebDbProbe['private_checkout_present']
            ? realpath($checkoutRoot . '/' . $relative) : false;
        if ($physical === false || !str_starts_with(
                $physical, $checkoutRoot . DIRECTORY_SEPARATOR)
            || !is_file($physical) || !is_readable($physical)) {
            $faults[$relative] = 'FILE_NOT_READY';
            continue;
        }
        if ($privatePayManifestStatus !== 'OK'
            || !isset($privatePayManifestHashes[$relative])) {
            $faults[$relative] = 'MANIFEST_NOT_READY';
            continue;
        }
        $actualHash = hash_file('sha256', $physical);
        if (!is_string($actualHash)
            || !hash_equals($privatePayManifestHashes[$relative], $actualHash)) {
            $faults[$relative] = 'VERSION_MISMATCH';
        }
    }
    $privatePayReadiness['flows'][$flow] = [
        'required_count' => count($requiredFiles),
        'ready' => $faults === [],
        'faults' => $faults, // fixed relative allowlist paths, never absolute paths
    ];
}
$checks['pay_course_private_files_ready'] =
    $privatePayReadiness['flows']['CURS']['ready'];
$checks['pay_pack_group_private_files_ready'] =
    $privatePayReadiness['flows']['PACK_GRUP']['ready'];
// Informational only: UC014/UC088 verdicts keep their existing bounds.
$checks['pay_gift_fiscal_private_files_ready'] = $privatePayReadiness['flows']['REGAL_FISCAL']['ready'];
unset($privateManifest, $manifestBytes, $privatePayManifestHashes, $privatePayFlowFiles);

if ($checks['environment_is_dev']) {
    try {
        if (!$payCheckoutWebDbProbe['private_checkout_present']) {
            throw new RuntimeException('PAY_PREFLIGHT_CHECKOUT_ROOT_UNAVAILABLE');
        }
        if (!$payCheckoutWebDbProbe['bridge_class_present']
            || !$payCheckoutWebDbProbe['router_bridge_wired']) {
            throw new RuntimeException('PAY_PREFLIGHT_CHECKOUT_BRIDGE_NOT_DEPLOYED');
        }
        // Same bridge and same WEB config source as the private PAY router.
        require_once $root . '/src/Http/PayCheckoutWebDatabaseEnvironment.php';
        \Prisma\Sif\Http\PayCheckoutWebDatabaseEnvironment::apply();
        $checkoutWebDbConfigSource = $checkoutRoot . '/inc/WebDatabaseConfig.php';
        if (!is_file($checkoutWebDbConfigSource)
            || !str_starts_with(realpath($checkoutWebDbConfigSource) ?: '', $checkoutRoot . '/')) {
            throw new RuntimeException('PAY_PREFLIGHT_WEB_DB_CONFIG_NOT_DEPLOYED');
        }
        require_once $checkoutWebDbConfigSource;
        $checkoutWebDbConfig = \WebDatabaseConfig::read();
        $payCheckoutWebDbProbe['configuration_valid'] = $checkoutWebDbConfig['name'] === 'web_dev';
        if (!$payCheckoutWebDbProbe['configuration_valid']) {
            throw new RuntimeException('PAY_PREFLIGHT_WEB_DB_CONFIG_INVALID');
        }
        if (!extension_loaded('mysqli')) {
            throw new RuntimeException('PAY_PREFLIGHT_MYSQLI_UNAVAILABLE');
        }
        // Read-only connectivity; this performs no enrollment or payment work.
        $checkoutConnection = new \mysqli(
            $checkoutWebDbConfig['host'], $checkoutWebDbConfig['user'],
            $checkoutWebDbConfig['password'], $checkoutWebDbConfig['name'],
            $checkoutWebDbConfig['port']
        );
        try {
            $checkoutNameResult = $checkoutConnection->query('SELECT DATABASE()');
            $checkoutDatabaseName = $checkoutNameResult ? $checkoutNameResult->fetch_row()[0] ?? '' : '';
            if ($checkoutNameResult) $checkoutNameResult->free();
            $payCheckoutWebDbProbe['connection_verified'] = $checkoutDatabaseName === 'web_dev';
        } finally {
            $checkoutConnection->close();
        }
        $payCheckoutWebDbProbe['error_code'] = $payCheckoutWebDbProbe['connection_verified']
            ? 'OK' : 'PAY_PREFLIGHT_WEB_DB_IDENTITY_MISMATCH';
    } catch (Throwable $checkoutError) {
        $knownCheckoutErrors = [
            'PAY_WEB_DB_RUNTIME_INCOMPLETE',
            'PAY_WEB_DB_RUNTIME_INVALID',
            'PAY_WEB_DB_RUNTIME_CONFLICT',
            'PAY_WEB_DB_RUNTIME_ENVIRONMENT_MISMATCH',
            'WEB_DATABASE_CONFIGURATION_INVALID',
            'PAY_PREFLIGHT_CHECKOUT_ROOT_UNAVAILABLE',
            'PAY_PREFLIGHT_CHECKOUT_BRIDGE_NOT_DEPLOYED',
            'PAY_PREFLIGHT_WEB_DB_CONFIG_NOT_DEPLOYED',
            'PAY_PREFLIGHT_WEB_DB_CONFIG_INVALID',
            'PAY_PREFLIGHT_MYSQLI_UNAVAILABLE',
        ];
        $payCheckoutWebDbProbe['error_code'] = in_array($checkoutError->getMessage(), $knownCheckoutErrors, true)
            ? $checkoutError->getMessage() : 'PAY_PREFLIGHT_WEB_DB_CONNECTION_FAILED';
    }
}
foreach ($requiredCheckoutFields as $field) {
    $payCheckoutWebDbProbe['web_after_bridge_present'][$field] = getenv('WEB_DB_' . $field) !== false;
}
unset($checkoutWebDbConfig, $checkoutConnection, $checkoutWebDbConfigSource);
$checks['pay_checkout_web_db_configuration_valid'] = $payCheckoutWebDbProbe['configuration_valid'];
$checks['pay_checkout_web_db_connects'] = $payCheckoutWebDbProbe['connection_verified'];

// Optional non-mutating connectivity for the third DEV database.
// This never blocks a CURS-only WEB/SIF smoke, but is required before
// declaring an intranet-dependent test ready.
if ($checks['environment_is_dev'] && $checks['intra_dev_legacy_dsn_only']
    && $checks['pdo_mysql_extension'] && is_array($config)
    && $checks['intra_dev_reader_password_configured']) {
    try {
        require_once $root . '/src/autoload.php';
        $intranetDb = \Prisma\Sif\Database\ConnectionFactory::makeLegacyIntranet($config);
        $checks['intra_dev_connects'] =
            (string) $intranetDb->query('SELECT DATABASE()')->fetchColumn() === 'intra_dev';
        $intranetDb = null;
    } catch (Throwable) {
        $checks['intra_dev_connects'] = false;
    }
}

$requiredSifTables = [
    'factura', 'factura_linia', 'payment_transaction', 'payment_allocation',
    'redsys_callback_queue', 'redsys_notifications', 'fiscal_chain_state',
    'notification_outbox', 'fact_rels',
];
foreach ($requiredSifTables as $table) {
    $checks['sif_table_' . $table] = ($tables[$table] ?? '') === 'INNODB';
}
$required = [
    'environment_is_dev', 'php_8_2_plus', 'pdo_mysql_extension',
    'configuration_present', 'source_repository_present',
    'course_intent_endpoint_present', 'course_callback_endpoint_present',
    'course_intent_runtime_classes_loadable', 'course_intent_legacy_factory_available',
    'course_intent_named_constructor_compatible',
    'callback_worker_present', 'course_outbox_consumer_present',
    'sif_dev_dsn_only', 'web_dev_legacy_dsn_only', 'aeat_not_live',
    'database_config_loadable', 'sif_dev_password_configured',
    'web_dev_reader_password_configured', 'sif_and_web_passwords_distinct',
    'sif_dev_connects', 'web_dev_connects',
];
$tablesRequired = array_map(static fn ($t) => 'sif_table_' . $t, $requiredSifTables);
$meets = static function (array $names) use ($checks): bool {
    foreach ($names as $name) {
        if (($checks[$name] ?? false) !== true) return false;
    }
    return true;
};
$answer = [
    'scope' => 'UC014_PAY_DEV_READ_ONLY',
    'environment' => $environment,
    'checks' => $checks,
    'course_intent_missing_runtime_classes' => $courseRuntimeMissing,
    'configuration_error_code' => $configurationErrorCode,
    'pay_checkout_web_db' => $payCheckoutWebDbProbe,
    'pay_checkout_private_release' => $privatePayReadiness,
    'gates' => [
        'GO_UPLOAD_SIF_CODE_DEV' => $meets([
            'environment_is_dev', 'php_8_2_plus', 'configuration_present',
            'aeat_not_live', 'source_repository_present',
        ]),
        'GO_INTERNAL_SIF_SMOKE_DEV' => $meets(array_merge($required, $tablesRequired)),
        'GO_REDSYS_SANDBOX_CONFIG_DEV' => $meets(array_merge($required, $tablesRequired,
            ['redsys_sandbox_only', 'gateway_expected_host', 'callback_dev_url'])),
        'GO_SIF_COURSE_EMAIL_TEST_DEV' => $meets(array_merge(
            $required, $tablesRequired,
            ['sif_dev_test_inbox_valid', 'sif_dev_mail_transport_configured',
             'sif_course_mailer_ftp_dependencies_present']
        )),
        'GO_INTRANET_DB_READ_DEV' => $meets([
            'environment_is_dev', 'database_config_loadable',
            'intra_dev_legacy_dsn_only', 'intra_dev_reader_password_configured',
            'three_database_passwords_distinct', 'intra_dev_connects',
        ]),
        'GO_PAY_COURSE_BROWSER_WEB_DB_DEV' => $checks['environment_is_dev']
            && $checks['pay_checkout_web_db_configuration_valid']
            && $checks['pay_checkout_web_db_connects'],
        'GO_PAY_COURSE_BROWSER_READY_DEV' => $checks['environment_is_dev']
            && $checks['pay_checkout_web_db_configuration_valid']
            && $checks['pay_checkout_web_db_connects']
            && $checks['pay_course_private_files_ready']
            && $checks['course_intent_runtime_classes_loadable']
            && $checks['course_intent_legacy_factory_available']
            && $checks['course_intent_named_constructor_compatible'],
        'GO_PAY_PACK_GROUP_BROWSER_FILES_DEV' => $checks['environment_is_dev']
            && $checks['pay_pack_group_private_files_ready'],
        'GO_REAL_CREDIT_SPENDING' => false,
        'GO_PRODUCTION' => false,
    ],
    'notes' => [
        'Never enable production AEAT for DEV.',
        'PAY sandbox readiness is configuration only, not a successful card/callback settlement.',
        'Credit compensation needs a separate verified atomic flow; this script never authorizes it.',
    ],
];
echo json_encode($answer, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($answer['gates']['GO_UPLOAD_SIF_CODE_DEV'] ? 0 : 1);
