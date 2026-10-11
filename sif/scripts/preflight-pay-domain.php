<?php

// Read-only: checks the candidate runtime and URL configuration. No DB or HTTP.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/config/load-runtime-secrets.php';
$checks = [];
$configured = trim((string) getenv('SIF_PAY_WEB_ROOT'));
$runtime = $configured === '' ? false : realpath($configured);
$public = realpath(dirname(__DIR__) . '/public');
$checks['private_runtime'] = $runtime !== false && $runtime !== $public
    && !str_starts_with(str_replace('\\', '/', $runtime) . '/', str_replace('\\', '/', $public) . '/');
$routes = require dirname(__DIR__) . '/config/pay-web-routes.php';
$missing = [];
if ($checks['private_runtime']) {
    foreach (['pages', 'post', 'callbacks', 'returns', 'ajax', 'scripts'] as $group) {
        foreach ($routes[$group] as $file) {
            $prefix = ['ajax' => 'ajax/', 'scripts' => 'js1619773569/'][$group] ?? '';
            if (!is_file($runtime . '/' . $prefix . $file)) $missing[] = $prefix . $file;
        }
    }
    $helper = $runtime . '/inc/PrismaPayUrls.php';
    $checks['url_helper'] = is_file($helper);
    if ($checks['url_helper']) {
        require_once $helper;
        try {
            $origin = PrismaPayUrls::base();
            $checks['environment_origin'] = true;
            // The SIF callback is required even when some legacy flows still drain.
            $callback = trim((string) getenv('SIF_REDSYS_CALLBACK_URL'));
            PrismaPayUrls::assertPayUrl($callback);
            $checks['direct_sif_callback'] = parse_url($callback, PHP_URL_PATH) === '/api/redsys/callback.php'
                && parse_url($callback, PHP_URL_QUERY) === null;
        } catch (Throwable) {
            $checks['direct_sif_callback'] = false;
        }
    }
}

// El staging de fonts NO inclou les credencials de la BD WEB.
// El fitxer es crea i custodia únicament al runtime privat de l'entorn.
// No s'accepten symlinks a configuracions sensibles.
$missingDependencies = [];
$checks['legacy_db_config_private'] = false;
$checks['required_checkout_dependencies'] = false;
$checks['stage_manifest_sha256'] = false;
$checks['runtime_file_inventory'] = false;
$unexpectedRuntimeFiles = [];
$checks['php_checkout_extensions'] = extension_loaded('mysqli') && extension_loaded('openssl');
if ($checks['private_runtime']) {
    $required = [
        'ConnexioBBDD_PreparedStatment.php', 'Template.php', 'Text.php',
        'Numero.php', 'Curs.php', 'Edicio.php', 'PayPackEditionSummary.php',
        'Mail.php', 'MailSMTP.php', 'MailSMTPComvive.php',
        'PaginaConfirmacioTastet.php', 'Uc108ConfirmationToken.php',
        'GiftLegacyLinkToken.php', 'GiftCheckoutToken.php',
        'inc/buscarPaginaStmt.php', 'inc/missatgesError.php', 'inc/apiRedsys.php',
        'inc/LegacyPaymentToken.php', 'inc/PackConfirmationToken.php',
        'inc/PackPaymentGate.php', 'inc/JasomNovicePaymentGate.php',
        'inc/SifPaymentIntentClient.php', 'inc/SifRedsysGroupIntentClient.php',
        'inc/PrismaPayUrls.php', 'inc/PublicWebMutationAuthorization.php',
        'inc/payMeta.php',
        'templates/vistes/paginaPagaments/curs.php',
        'templates/vistes/paginaPagaments/grup.php',
        'templates/vistes/paginaPagaments/pack.php',
        'templates/vistes/paginaPagaments/regal.php',
    ];
    foreach ($required as $relative) {
        if (!is_file($runtime . '/' . $relative)) {
            $missingDependencies[] = $relative;
        }
    }
    $checks['required_checkout_dependencies'] = $missingDependencies === [];
    $secretConfig = $runtime . '/parametres_connexio.php';
    $secretMode = is_file($secretConfig) && !is_link($secretConfig)
        ? (fileperms($secretConfig) & 0007)
        : null;
    $checks['legacy_db_config_private'] = $secretMode === 0 && is_readable($secretConfig);

    $manifestFile = $runtime . '/.pay-stage-manifest.json';
    if (is_file($manifestFile) && !is_link($manifestFile)) {
        $manifest = json_decode((string) file_get_contents($manifestFile), true);
        $valid = is_array($manifest)
            && ($manifest['schema'] ?? '') === 'prisma-pay-checkout-stage-v1'
            && ($manifest['deploy_ready'] ?? null) === false
            && is_array($manifest['files'] ?? null)
            && count($manifest['files']) >= 134;
        if ($valid) {
            foreach ($manifest['files'] as $relative => $metadata) {
                if (!is_string($relative)
                    || preg_match('#^(?:[A-Za-z0-9._-]+/)*[A-Za-z0-9._-]+$#D', $relative) !== 1
                    || !is_array($metadata)
                    || !preg_match('/^[a-f0-9]{64}$/D', (string) ($metadata['sha256'] ?? ''))
                    || !is_file($runtime . '/' . $relative)
                    || is_link($runtime . '/' . $relative)
                    || !hash_equals((string) $metadata['sha256'], (string) hash_file('sha256', $runtime . '/' . $relative))) {
                    $valid = false;
                    break;
                }
            }
        }
        $checks['stage_manifest_sha256'] = $valid;
        // Un SHA vàlid d'un manifest NO garanteix que el runtime no
        // contingui altres fitxers PHP executables o configs exposables.
        // El paquet ha de ser net: fonts registrades, manifest, i l'únic
        // secret local autoritzat al directori arrel.
        if ($valid) {
            $allowedRuntimeFiles = array_fill_keys(array_keys($manifest['files']), true);
            $allowedRuntimeFiles['.pay-stage-manifest.json'] = true;
            $allowedRuntimeFiles['parametres_connexio.php'] = true;
            $inventory = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($runtime, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );
            foreach ($inventory as $entry) {
                $relativePath = substr($entry->getPathname(), strlen($runtime) + 1);
                $relativePath = str_replace(DIRECTORY_SEPARATOR, '/', $relativePath);
                if ($entry->isLink() || ($entry->isFile()
                    && !isset($allowedRuntimeFiles[$relativePath]))) {
                    $unexpectedRuntimeFiles[] = $relativePath;
                }
            }
            sort($unexpectedRuntimeFiles);
            $checks['runtime_file_inventory'] = $unexpectedRuntimeFiles === [];
        }
    }
}

// Diagnòstic d'imports PHP literals, sense executar codi legacy.
require_once dirname(__DIR__) . '/src/Service/PayCheckoutIncludeAudit.php';
$includeReport = ['ok' => false, 'missing_count' => 0, 'missing' => [], 'dynamic_includes_pending' => 0];
if ($checks['private_runtime']) {
    try {
        $includeReport = \Prisma\Sif\Service\PayCheckoutIncludeAudit::inspect($runtime);
    } catch (Throwable) {
        $includeReport['ok'] = false;
    }
}
$checks['static_php_includes'] = $includeReport['ok'];
// Imports calculats en temps d'execució: necessiten revisió explicita,
// no poden qualificar automàticament una distribució com a llesta.
$checks['no_unresolved_php_includes'] = $includeReport['ok']
    && $includeReport['dynamic_includes_pending'] === 0;

// Les dependències JS externes que usa el codi continuen essent necessàries:
// jQuery 3.5.1, Bootstrap 4.5.0 i el Kit Font Awesome de PrisMa.
// Només aquestes URLs EXACTES estan autoritzades al checkout.
require_once dirname(__DIR__) . '/src/Service/PayCheckoutRemoteScriptAudit.php';
$assetReport = [
    'ok' => false, 'checked_pages' => 0, 'approved_dependency_count' => 0,
    'blocked_dependency_count' => 0, 'blocked_dependencies' => [],
    'kit_issues' => [], 'production_authorized' => false,
];
if ($checks['private_runtime'] && $missing === []) {
    try {
        $assetReport = \Prisma\Sif\Service\PayCheckoutRemoteScriptAudit::inspect($runtime, $routes);
    } catch (Throwable) {
        $assetReport['ok'] = false;
    }
}
$checks['approved_frontend_scripts'] = $assetReport['ok'];
// La versió servida pel Kit es gestiona a fontawesome.com, NO al Git.
// Registrar el PASS només després de seleccionar Font Awesome 7.3.1
// i verificar les icones i les crides AJAX en DEV/PRE.
$checks['fontawesome_v7_kit_confirmed'] = filter_var(
    getenv('SIF_PAY_FONTAWESOME_V7_KIT_VERIFIED') ?: '0',
    FILTER_VALIDATE_BOOLEAN
);

$checks['entrypoints_present'] = $checks['private_runtime'] && $missing === [];
$ok = !in_array(false, $checks, true);
echo json_encode([
    'ok' => $ok,
    'scope' => 'local_files_and_configuration_only',
    'production_authorized' => false,
    'checks' => $checks,
    'missing_entrypoints' => $missing,
    'missing_checkout_dependencies' => $missingDependencies,
    'unexpected_runtime_files' => $unexpectedRuntimeFiles,
    'literal_php_include_audit' => $includeReport,
    'external_js_audit' => $assetReport,
    'pending' => ['DNS/TLS/Apache', 'browser E2E', 'Redsys sandbox delivery', 'third-party JS token exposure review', 'legacy order drain and reconciliation'],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($ok ? 0 : 1);
