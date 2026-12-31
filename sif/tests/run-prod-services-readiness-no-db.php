<?php
declare(strict_types=1);
// No network/DB/PDF: exercise the PROD refusal, safe report and wiring.
define('PRISMA_PRODUCTION_SERVICES_TEST_IMPORT', true);
require dirname(__DIR__) . '/scripts/comvive-production-services-readiness.php';
$root = dirname(__DIR__);
function check(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    echo "PASS $label\n";
}
putenv('SIF_ENV=development');
$denied = ProductionServicesReadiness::inspect($root, ['env' => 'production']);
check($denied['environment_verified'] === false && $denied['ok'] === false
    && $denied['redsys'] === [] && $denied['smtp'] === [] && $denied['pdf'] === [], 'non-PROD cannot probe providers');
putenv('SIF_ENV=production');
$denied = ProductionServicesReadiness::inspect($root, ['env' => 'preproduction']);
check($denied['environment_verified'] === false && $denied['error_code'] === 'CONFIG_ENVIRONMENT_MISMATCH',
    'config/runtime mismatch cannot probe providers');
$tmp = sys_get_temp_dir() . '/prod-services-test-' . bin2hex(random_bytes(5));
mkdir($tmp, 0700); mkdir($tmp . '/private', 0700);
try {
    check(ProductionServicesReadiness::save($tmp, $denied) === 'PRIVATE_LOGS', 'private report created');
    $path = $tmp . '/private/logs/production-services-readiness-last.json';
    $report = json_decode(file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
    check($report['production_authorized'] === false && $report['report_written_to'] === 'PRIVATE_LOGS', 'report is not cutover authorization');
    check((fileperms($path) & 0777) === 0600, 'report permission 0600');
    unlink($path);
    // A symlink target must not be opened or overwritten; fall back privately.
    file_put_contents($tmp . '/sentinel', 'untouched');
    symlink($tmp . '/sentinel', $path);
    check(ProductionServicesReadiness::save($tmp, $denied) === 'PRIVATE_ROOT'
        && file_get_contents($tmp . '/sentinel') === 'untouched', 'no symlink report overwrite');

    require_once $root . '/src/autoload.php';
    // Release evidence remains byte-exact and reports counts, not arbitrary filenames.
    $release = $tmp . '/release'; mkdir($release);
    file_put_contents($release . '/page.php', "<?php\n");
    file_put_contents($release . '/release-manifest.json', json_encode(['files'=>[
        ['path'=>'page.php','sha256'=>hash_file('sha256',$release.'/page.php')]]], JSON_THROW_ON_ERROR));
    check(ProductionServicesReadiness::releaseDetails($release)['status'] === 'READY', 'release bytes match manifest');
    file_put_contents($release . '/page.php', "<?php\r\n");
    file_put_contents($release . '/PRIVATE_UNEXPECTED_NAME', 'dummy');
    $integrity = ProductionServicesReadiness::releaseDetails($release);
    check($integrity['status'] === 'RELEASE_BYTES_MISMATCH' && $integrity['mismatch_count'] === 1
        && $integrity['unexpected_count'] === 1 && !str_contains(json_encode($integrity), 'PRIVATE_UNEXPECTED_NAME'),
        'CRLF mismatch remains denied and unexpected paths redacted');

    foreach (['HOST','FROM_EMAIL','USERNAME','PASSWORD','REPLY_TO','PORT','ENCRYPTION'] as $name) putenv('SIF_SMTP_'.$name);
    check(ProductionServicesReadiness::smtpRuntimeDetails()['status'] === 'SIF_SMTP_HOST_MISSING', 'missing SMTP host identified');
    putenv('SIF_SMTP_HOST=smtp-relay.gmail.com'); putenv('SIF_SMTP_FROM_EMAIL=synthetic@prisma.cat');
    $smtpReady = ProductionServicesReadiness::smtpRuntimeDetails();
    check($smtpReady['status'] === 'READY' && $smtpReady['provider'] === 'WORKSPACE' && !$smtpReady['password_present']
        && !str_contains(json_encode($smtpReady), 'synthetic@'), 'Workspace relay requires no credential, address redacted');
    putenv('SIF_SMTP_REPLY_TO=not-an-address');
    check(ProductionServicesReadiness::smtpRuntimeDetails()['status'] === 'SIF_SMTP_REPLY_TO_INVALID', 'course reply-to validity checked');
    putenv('SIF_SMTP_REPLY_TO'); putenv('SIF_SMTP_HOST=formacio.prisma.cat');
    putenv('SIF_SMTP_FROM_EMAIL=synthetic@formacio.prisma.cat'); putenv('SIF_SMTP_USERNAME=synthetic@formacio.prisma.cat');
    check(ProductionServicesReadiness::smtpRuntimeDetails()['status'] === 'SIF_SMTP_PASSWORD_MISSING', 'Comvive missing password distinguished');
    putenv('SIF_SMTP_PASSWORD=TEST_PASSWORD_DO_NOT_REPORT');
    $smtpReady = ProductionServicesReadiness::smtpRuntimeDetails();
    check($smtpReady['status'] === 'READY' && !str_contains(json_encode($smtpReady), 'TEST_PASSWORD_DO_NOT_REPORT'), 'Comvive synthetic profile ready without disclosure');
    putenv('SIF_SMTP_USERNAME=somebody@prisma.cat');
    check(ProductionServicesReadiness::smtpRuntimeDetails()['status'] === 'SIF_SMTP_USERNAME_INVALID', 'SMTP sender/account domain mismatch distinguished');
    foreach (['HOST','FROM_EMAIL','USERNAME','PASSWORD','REPLY_TO','PORT','ENCRYPTION'] as $name) putenv('SIF_SMTP_'.$name);
    $key = 'autentificacioPagament';
    check(ProductionServicesReadiness::webProfileStatus([], $key) === 'PROFILE_NOT_FOUND'
        && ProductionServicesReadiness::webProfileStatus(['x','y'],$key) === 'MULTIPLE_ACTIVE_PROFILES'
        && ProductionServicesReadiness::webProfileStatus(['bad'],$key) === 'PROFILE_INVALID'
        && ProductionServicesReadiness::webProfileStatus(['synthetic@prisma.cat||Synthetic'],$key) === 'READY', 'dated WEB profile outcomes differentiated');
    $pdf = ProductionServicesReadiness::pdfDependencyDetails(['tfpdf_library'=>$release.'/page.php',
        'tfpdf_font_directory'=>$release]);
    check($pdf['tfpdf_library_readable'] && !$pdf['ttfonts_readable'] && !$pdf['dejavu_regular_readable']
        && !$pdf['dejavu_bold_readable'] && !str_contains(json_encode($pdf),$release), 'PDF dependency checks honor configured paths without exposing them');

    // Literal runtime location, effective values and failure cause; no secrets
    // or unknown input can reach the report, and no provider probe can run.
    $app = $tmp . '/htdocs';
    mkdir($app . '/private/config', 0700, true);
    putenv('SIF_RUNTIME_SECRETS_FILE');
    putenv('SIF_ENV');
    $evidence = ProductionServicesReadiness::bootstrapEvidence($app);
    check($evidence['ini_source'] === 'NONE' && $evidence['ini_state'] === 'NOT_FOUND'
        && $evidence['process_environment_before'] === 'UNSET', 'missing runtime is distinguishable');
    $missing = ProductionServicesReadiness::inspect($app, ['env' => 'local'], $evidence);
    check($missing['error_code'] === 'RUNTIME_ENVIRONMENT_MISSING'
        && $missing['smtp'] === [] && $missing['redsys'] === [] && $missing['pdf'] === [], 'missing environment refuses all I/O');
    $ini = $app . '/private/config/runtime-secrets.ini';
    file_put_contents($ini, "SIF_ENV=\"production\"\nSIF_SMTP_PASSWORD=\"TEST_SECRET_NEVER_REPORT_THIS\"\n");
    $evidence = ProductionServicesReadiness::bootstrapEvidence($app);
    check($evidence['ini_source'] === 'APPLICATION_DEFAULT' && $evidence['ini_environment'] === 'production'
        && $evidence['ini_state'] === 'READABLE_INI', 'default production INI identified without loading it');
    $notApplied = ProductionServicesReadiness::inspect($app, ['env' => 'local'], $evidence);
    check($notApplied['error_code'] === 'RUNTIME_INI_ENVIRONMENT_NOT_APPLIED'
        && $notApplied['environment']['process_environment_after'] === 'UNSET', 'declared production not applied distinguished');
    check(!str_contains(json_encode($notApplied, JSON_THROW_ON_ERROR), 'TEST_SECRET_NEVER_REPORT_THIS')
        && !str_contains(json_encode($notApplied, JSON_THROW_ON_ERROR), $ini), 'INI content and filename never disclosed');

    $valid = file_get_contents($ini);
    file_put_contents($ini, "SIF_ENV=\"production\"\nSIF_SMTP_PASSWORD=\"SECRET_SYNTAX_SENTINEL\"\n[broken-section\n");
    $previousHandler = static fn(): bool => true;
    set_error_handler($previousHandler);
    $invalid = ProductionServicesReadiness::bootstrapEvidence($app);
    $restored = set_error_handler(static fn(): bool => true);
    restore_error_handler();
    restore_error_handler();
    $failure = ProductionServicesReadiness::bootstrapFailure($invalid);
    check($invalid['ini_state'] === 'INVALID_INI' && $invalid['ini_parse_error_line'] === 3
        && $failure['error_code'] === 'RUNTIME_INI_INVALID', 'invalid INI identifies the parser line');
    check($restored === $previousHandler, 'temporary parser warning handler restored');
    $failureJson = json_encode($failure, JSON_THROW_ON_ERROR);
    check(!str_contains($failureJson, 'SECRET_SYNTAX_SENTINEL') && !str_contains($failureJson, 'broken-section')
        && !str_contains($failureJson, $ini) && $failure['redsys'] === [] && $failure['smtp'] === []
        && $failure['pdf'] === [], 'INI syntax failure redacted and no probes');
    file_put_contents($ini, $valid);
    check(ProductionServicesReadiness::bootstrapEvidence($app)['ini_parse_error_line'] === null,
        'valid INI clears parser error line');

    // The existing loader should import the canonical production value in a
    // synthetic private INI; no inspect() with matching PROD values is run.
    putenv('SIF_RUNTIME_SECRETS_FILE=' . $ini);
    $explicit = ProductionServicesReadiness::bootstrapEvidence($app);
    check($explicit['ini_source'] === 'EXPLICIT' && $explicit['ini_environment'] === 'production', 'explicit INI has precedence');
    (static function (string $path): void { require $path; })($root . '/config/load-runtime-secrets.php');
    check(getenv('SIF_ENV') === 'production' && getenv('SIF_RUNTIME_SECRETS_LOADED') === '1',
        'canonical loader imports exact production value from explicit INI');
    $config = ProductionServicesReadiness::inspect($app, ['env' => 'local'], $explicit);
    check($config['error_code'] === 'CONFIG_ENVIRONMENT_MISMATCH'
        && $config['environment']['runtime_loader_marker_set'] === true, 'config mismatch after loader remains blocked');
    // Execute the real production configuration with synthetic, deliberately
    // rejected values. This loads only PHP, never a PDO or provider probe.
    $loadRejectedConfig = static function () use ($root, $explicit): array {
        try {
            require $root . '/config/sif.php';
        } catch (Throwable $error) {
            return ProductionServicesReadiness::bootstrapFailure($explicit, $error, 'CONFIG', null, $root);
        }
        throw new RuntimeException('Expected synthetic configuration to fail');
    };
    putenv('SIF_AEAT_ENABLED=0'); putenv('SIF_FISCAL_QR_ENABLED=0');
    putenv('SIF_AEAT_MAX_ATTEMPTS=3'); putenv('SIF_AEAT_BASE_RETRY_SECONDS=60');
    putenv('SIF_AEAT_MAX_RETRY_SECONDS=3600');
    putenv('SIF_DB_DSN'); putenv('SIF_DB_USER'); putenv('SIF_DB_PASSWORD');
    $missingDb = $loadRejectedConfig();
    check($missingDb['error_code'] === 'SIF_DB_CREDENTIAL_CONFIGURATION_INCOMPLETE_DB'
        && $missingDb['bootstrap_step'] === 'CONFIG'
        && $missingDb['failure_code_location']['file'] === 'config/SifDatabaseCredentialBoundary.php'
        && $missingDb['environment_verified'] === false && $missingDb['redsys'] === []
        && $missingDb['smtp'] === [] && $missingDb['pdf'] === [], 'actual DB guard classified, no probes');
    putenv('SIF_DB_DSN=mysql:host=invalid;dbname=factures'); putenv('SIF_DB_USER=synthetic');
    putenv('SIF_DB_PASSWORD=SYNTHETIC_SECRET_DO_NOT_REPORT');
    putenv('SIF_LEGACY_DB_DSN=mysql:host=invalid;dbname=web_dev'); putenv('SIF_LEGACY_DB_USER=synthetic_web');
    putenv('SIF_LEGACY_DB_PASSWORD=SYNTHETIC_WEB_SECRET_DO_NOT_REPORT');
    $wrongDb = $loadRejectedConfig();
    check($wrongDb['error_code'] === 'SIF_DB_WRONG_ENVIRONMENT_LEGACY_DB'
        && !str_contains(json_encode($wrongDb, JSON_THROW_ON_ERROR), 'SYNTHETIC'), 'wrong database guard classified without credentials');
    putenv('SIF_FISCAL_QR_ENABLED=invalid'); putenv('SIF_AEAT_MAX_ATTEMPTS=0');
    putenv('SIF_AEAT_MAX_RETRY_SECONDS=1');
    $badFlags = $loadRejectedConfig();
    check($badFlags['error_code'] === 'INVALID_SIF_FISCAL_QR_ENABLED'
        && $badFlags['invalid_scalar_settings'] === ['SIF_FISCAL_QR_ENABLED', 'SIF_AEAT_MAX_ATTEMPTS', 'SIF_AEAT_RETRY_BACKOFF_ORDER'],
        'actual flag exception and other invalid scalar settings reported');
    putenv('SIF_FISCAL_QR_ENABLED=0');
    check($loadRejectedConfig()['error_code'] === 'INVALID_AEAT_RETRY_SETTING', 'actual retry exception classified');
    putenv('SIF_AEAT_MAX_ATTEMPTS=3');
    check($loadRejectedConfig()['error_code'] === 'INVALID_AEAT_RETRY_BACKOFF', 'actual backoff exception classified');
    $actualEvidence = ProductionServicesReadiness::bootstrapEvidence($root);
    $hidden = ProductionServicesReadiness::bootstrapFailure($actualEvidence,
        new RuntimeException('PRIVATE_MESSAGE_AND_PATH'), 'CONFIG', null, $root);
    check($hidden['error_code'] === 'BOOTSTRAP_NOT_READY' && $hidden['failure_code_location'] === null
        && !str_contains(json_encode($hidden, JSON_THROW_ON_ERROR), 'PRIVATE_MESSAGE_AND_PATH'), 'unknown errors never exposed');
    $missingDependency = $actualEvidence;
    $missingDependency['bootstrap_code_sha256']['src/Service/FiscalRuntimeFlags.php'] = null;
    check(ProductionServicesReadiness::bootstrapFailure($missingDependency, new Error('PRIVATE'), 'CONFIG')['error_code']
        === 'CONFIG_DEPENDENCY_MISSING_OR_UNREADABLE', 'missing config dependency identified');
    $laterFailure = ProductionServicesReadiness::bootstrapFailure($explicit, new Error('PRIVATE'), 'SERVICE_CHECKS', ['env' => 'production']);
    check($laterFailure['error_code'] === 'SERVICE_CHECK_EXCEPTION' && $laterFailure['environment_verified'] === true
        && $laterFailure['stage'] === 'SERVICE_CHECKS' && $laterFailure['ok'] === false, 'service failure distinguished from config failure');
    foreach (['SIF_AEAT_ENABLED', 'SIF_FISCAL_QR_ENABLED', 'SIF_AEAT_MAX_ATTEMPTS', 'SIF_AEAT_BASE_RETRY_SECONDS',
        'SIF_AEAT_MAX_RETRY_SECONDS', 'SIF_DB_DSN', 'SIF_DB_USER', 'SIF_DB_PASSWORD', 'SIF_LEGACY_DB_DSN',
        'SIF_LEGACY_DB_USER', 'SIF_LEGACY_DB_PASSWORD'] as $name) putenv($name);
    putenv('SIF_RUNTIME_SECRETS_FILE=' . $app . '/not-found.ini');
    $explicitMissing = ProductionServicesReadiness::bootstrapEvidence($app);
    check($explicitMissing['ini_source'] === 'EXPLICIT' && $explicitMissing['ini_state'] === 'NOT_FOUND'
        && $explicitMissing['default_application_ini_present'] === true, 'missing explicit override cannot fall back');
    putenv('SIF_RUNTIME_SECRETS_FILE');
    mkdir($tmp . '/private/config', 0700);
    $parentIni = $tmp . '/private/config/runtime-secrets.ini';
    file_put_contents($parentIni, "SIF_ENV=\"development\"\n");
    $ambiguous = ProductionServicesReadiness::bootstrapEvidence($app);
    $failed = ProductionServicesReadiness::bootstrapFailure($ambiguous);
    check($ambiguous['ini_state'] === 'AMBIGUOUS' && $failed['error_code'] === 'RUNTIME_INI_AMBIGUOUS'
        && $failed['stage'] === 'BOOTSTRAP' && $failed['production_authorized'] === false, 'ambiguous defaults diagnosed without selection');
    unlink($ini);
    check(ProductionServicesReadiness::bootstrapEvidence($app)['ini_source'] === 'PARENT_DEFAULT', 'nested runtime source identified');

    file_put_contents($parentIni, "SIF_ENV=\"Production \"\n");
    $mixed = ProductionServicesReadiness::bootstrapEvidence($app);
    putenv('SIF_ENV=Production ');
    $case = ProductionServicesReadiness::inspect($app, ['env' => 'Production '], $mixed);
    check($case['environment']['ini_environment'] === 'NON_CANONICAL_PRODUCTION'
        && $case['environment']['process_environment_after'] === 'NON_CANONICAL_PRODUCTION'
        && $case['error_code'] === 'RUNTIME_ENVIRONMENT_NOT_PRODUCTION', 'noncanonical capitalization/space is not accepted');
    file_put_contents($parentIni, "SIF_ENV=\"SECRET_WRONG_ENV_VALUE\"\n");
    putenv('SIF_ENV=SECRET_WRONG_ENV_VALUE');
    $unknown = ProductionServicesReadiness::inspect($app, ['env' => 'SECRET_WRONG_ENV_VALUE']);
    check($unknown['environment']['ini_environment'] === 'UNRECOGNIZED'
        && !str_contains(json_encode($unknown, JSON_THROW_ON_ERROR), 'SECRET_WRONG_ENV_VALUE'), 'arbitrary values redacted');
    putenv('SIF_ENV');
    putenv('SIF_SMTP_PASSWORD');
} finally {
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) {
        if ($item->isLink() || $item->isFile()) unlink($item->getPathname());
        else rmdir($item->getPathname());
    }
    rmdir($tmp);
}
$source = file_get_contents($root . '/scripts/comvive-production-services-readiness.php');
check(str_contains($source, 'CURLOPT_HTTPGET => true') && str_contains($source, 'CURLOPT_FOLLOWLOCATION => false')
    && str_contains($source, "http_status'] === 405") && !str_contains($source, 'CURLOPT_POST'), 'callback rejects safe GET only');
check(str_contains($source, "tls://sis.redsys.es:443") && str_contains($source, 'verify_peer_name')
    && !preg_match('/->(?:authenticate|mail|recipient|data|send)\s*\(/i', $source), 'bank TLS and SMTP STARTTLS have no delivery commands');
check(str_contains($source, 'START TRANSACTION READ ONLY') && str_contains($source, '->rollBack()')
    && !preg_match('/->(?:issueInvoice|registerPayment|renderHtml|processNext|claim)\s*\(/', $source), 'read-only WEB profile, no invoice/PDF/job generation');
$manifest = json_decode(file_get_contents($root . '/config/pay-domain-deployment.json'), true, 512, JSON_THROW_ON_ERROR);
check(count(array_filter($manifest['sifFiles'], static fn($f) => $f === 'scripts/comvive-production-services-readiness.php')) === 1,
    'diagnostic deployed exactly once');
