<?php

declare(strict_types=1);

/**
 * Local UC-007 Intranet diagnostic; does not authenticate or contact SIF/SQL.
 * Adapted from PR #219, commit 76b56becc96be1188cefa5aae77256a5b5f7f654,
 * codi-drive/intranet-actual/preflight-uc007-invoice-query.php,
 * source blob cab95eb2e969b246bd4e360a7ee87030c16c0000.
 * The current canonical gates replace the source's obsolete asset versions,
 * environment aliases and independent endpoint/credential policy.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    return;
}

// Help and usage errors precede environment inspection and dependency loading.
$uc007Arguments = array_slice($argv, 1);
if ($uc007Arguments === ['--help']) {
    echo "Usage: php intranet/preflight-uc007-invoice-query.php [--help]\n",
        "Checks the current local page/read-channel/target gates and UC-007 entry files.\n",
        "Uses inherited process environment only; never loads a private INI/PHP file.\n",
        "Origin observations are diagnostic only. No session, database or network is used.\n",
        "Exit 0: local checks pass; 1: local gaps; 2: invalid arguments.\n",
        "Every result has safe_to_deploy=false. This does not approve release pins or flags.\n";
    exit(0);
}
if ($uc007Arguments !== []) {
    echo json_encode([
        'ok' => false, 'code' => 'INVALID_ARGUMENTS', 'safe_to_deploy' => false,
    ], JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(2);
}

$uc007Report = [
    'ok' => false,
    'code' => 'LOCAL_GAPS',
    'scope' => 'UC007_INTRANET_QUERY_LOCAL',
    'read_only' => true,
    'safe_to_deploy' => false,
    'configuration' => [
        'source' => 'PROCESS_ENVIRONMENT_ONLY',
        'private_files_loaded' => false,
        'http_runtime_equivalence_checked' => false,
    ],
    'checks' => [
        'PAGE_GATE_INSPECTED' => false,
        'PAGE_DEPENDENCIES_PRESENT' => false,
        'PAGE_ASSET_PINS_MATCH' => false,
        'PAGE_SECURITY_APPROVALS_DECLARED' => false,
        'PAGE_JAVASCRIPT_APPROVAL_MATCHES' => false,
        'PAGE_LOCAL_PREREQUISITES_PASS' => false,
        'QUERY_READ_CHANNEL_GATE_PASSES' => false,
        'QUERY_TARGET_GATE_PASSES' => false,
        'STUDENT_INVOICE_ENTRY_FILES_PRESENT' => false,
        'INVOICE_PAGE_COMPOSITION_IMPORTS_PRESENT' => false,
    ],
    'counts' => [
        'missing_page_dependencies' => null,
        'mismatched_page_pins' => null,
        'unapproved_security_dependencies' => null,
        'missing_student_entry_files' => null,
        'missing_invoice_page_composition_imports' => null,
    ],
    'observations' => [],
    'not_checked' => [
        'SESSION_REFRESH_AND_MENU_PERMISSIONS',
        'SIF_ROLE_CONFIGURATION_AND_OBJECT_SCOPE',
        'HTTP_ORIGIN_AND_CSRF_ENFORCEMENT',
        'CROSS_HOST_HMAC_CLOCK_AND_REPLAY',
        'DATABASE_SCHEMA_DATA_AND_PRIVILEGES',
        'BROWSER_SEARCH_SELECTION_AND_RECOVERY',
        'UC080_DOCUMENT_AUTHORIZATION_AND_BYTES',
        'PRIVATE_CONFIGURATION_AND_HTTP_PROCESS_PARITY',
        'DEFERRED_SUITES_AND_ENVIRONMENT_ACCEPTANCE',
        'RELEASE_APPROVAL_AND_DEPLOYMENT',
    ],
];

// Convert warnings to caught failures so paths, credentials and raw errors
// cannot escape through display_errors. The gates only read local files/env.
$uc007BufferLevel = ob_get_level();
ob_start();
set_error_handler(static function (int $severity): never {
    throw new RuntimeException('LOCAL_DIAGNOSTIC_WARNING', $severity);
});
try {
    $uc007PageGate = dirname(__DIR__) . '/Uc001InvoicePageCutoverGate.php';
    if (is_file($uc007PageGate) && is_readable($uc007PageGate)) {
        try {
            require_once $uc007PageGate;
            $uc007Page = Uc001InvoicePageCutoverGate::inspect(
                dirname(__DIR__), Uc001InvoicePageCutoverGate::environment()
            );
            $uc007Report['checks']['PAGE_GATE_INSPECTED'] = true;
            $uc007Report['checks']['PAGE_DEPENDENCIES_PRESENT'] = $uc007Page['missing_files'] === [];
            $uc007Report['checks']['PAGE_ASSET_PINS_MATCH'] = $uc007Page['mismatched_blobs'] === [];
            $uc007Report['checks']['PAGE_SECURITY_APPROVALS_DECLARED'] = $uc007Page['unapproved_security_files'] === [];
            $uc007Report['checks']['PAGE_JAVASCRIPT_APPROVAL_MATCHES'] = $uc007Page['approved_js_blob'] === true;
            $uc007Report['checks']['PAGE_LOCAL_PREREQUISITES_PASS'] = $uc007Page['ready_for_authenticated_runtime'] === true;
            $uc007Report['counts']['missing_page_dependencies'] = count($uc007Page['missing_files']);
            $uc007Report['counts']['mismatched_page_pins'] = count($uc007Page['mismatched_blobs']);
            $uc007Report['counts']['unapproved_security_dependencies'] = count($uc007Page['unapproved_security_files']);
        } catch (Throwable $uc007Ignored) {
            // Report fixed codes only, never exception messages or gate paths.
        }
    }

    $uc007ReadGate = dirname(__DIR__) . '/Uc001ReadChannelGate.php';
    if (is_file($uc007ReadGate) && is_readable($uc007ReadGate)) {
        try {
            require_once $uc007ReadGate;
            Uc001ReadChannelGate::assertReady('SIF_UC007_QUERY_ENABLED');
            $uc007Report['checks']['QUERY_READ_CHANNEL_GATE_PASSES'] = true;
        } catch (Throwable $uc007Ignored) {
        }
        try {
            // Match the proxy's defaults exactly; do not normalize a value
            // that the real channel/target gates would reject.
            Uc001ReadChannelGate::assertSifTarget(
                getenv('SIF_INTERNAL_API_URL') ?: '',
                getenv('SIF_INTERNAL_API_SIGNED_PATH') ?: '/api/factures/query.php'
            );
            $uc007Report['checks']['QUERY_TARGET_GATE_PASSES'] = true;
        } catch (Throwable $uc007Ignored) {
        }
    }

    $uc007MissingEntry = 0;
    foreach (['alumnes-mostrar-alumne.php', 'Uc007InvoiceEntryPageTag.php',
        'js/uc007-invoice-entry.js'] as $uc007Relative) {
        $uc007File = dirname(__DIR__) . '/' . (str_starts_with($uc007Relative, 'js/') ? 'public/' . $uc007Relative : $uc007Relative);
        if (!is_file($uc007File) || !is_readable($uc007File) || filesize($uc007File) < 1) {
            ++$uc007MissingEntry;
        }
    }
    $uc007Report['counts']['missing_student_entry_files'] = $uc007MissingEntry;
    $uc007Report['checks']['STUDENT_INVOICE_ENTRY_FILES_PRESENT'] = $uc007MissingEntry === 0;

    // The current invoice page imports these while composing UC049 even with
    // UC005 OFF. Keep this presence check separate from the shared page gate's
    // 46 required files and optional rectification contract; never execute them.
    $uc007MissingComposition = 0;
    foreach (['SifRectificationAccess.php', 'Uc049InvoiceMailPageConfig.php'] as $uc007Relative) {
        $uc007File = dirname(__DIR__) . '/' . (str_starts_with($uc007Relative, 'js/') ? 'public/' . $uc007Relative : $uc007Relative);
        if (!is_file($uc007File) || !is_readable($uc007File) || filesize($uc007File) < 1) {
            ++$uc007MissingComposition;
        }
    }
    $uc007Report['counts']['missing_invoice_page_composition_imports'] = $uc007MissingComposition;
    $uc007Report['checks']['INVOICE_PAGE_COMPOSITION_IMPORTS_PRESENT'] = $uc007MissingComposition === 0;
    $uc007Report['observations'] = uc007PreflightOriginObservations();
} catch (Throwable $uc007Ignored) {
    $uc007Report['checks']['DIAGNOSTIC_COMPLETED'] = false;
} finally {
    restore_error_handler();
    while (ob_get_level() > $uc007BufferLevel) {
        ob_end_clean();
    }
}

$uc007Report['gaps'] = array_keys(array_filter(
    $uc007Report['checks'], static fn (bool $passed): bool => !$passed
));
$uc007Report['ok'] = $uc007Report['gaps'] === [];
$uc007Report['code'] = $uc007Report['ok']
    ? 'LOCAL_CHECKS_PASSED_ENVIRONMENT_REQUIRED' : 'LOCAL_GAPS';
echo json_encode($uc007Report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($uc007Report['ok'] ? 0 : 1);

/** These observations never grant access or impose an additional runtime gate. */
function uc007PreflightOriginObservations(): array
{
    $uc007Environment = getenv('SIF_ENV');
    $uc007RawOrigins = getenv('INTRANET_ALLOWED_ORIGINS');
    $uc007Explicit = is_string($uc007RawOrigins) && trim($uc007RawOrigins) !== '';
    $uc007Observation = [
        'diagnostic_only' => true,
        'environment_recognized_by_current_gate' => in_array(
            $uc007Environment, ['development', 'test', 'preproduction', 'production'], true
        ),
        'query_url_explicit' => (getenv('SIF_INTERNAL_API_URL') ?: '') !== '',
        'query_signed_path_explicit' => (getenv('SIF_INTERNAL_API_SIGNED_PATH') ?: '') !== '',
        'origins_explicit' => $uc007Explicit,
        'origins_syntax_valid' => null,
        'origins_match_declared_environment' => null,
        'private_file_hint_present_but_not_loaded' => (getenv('SIF_RUNTIME_SECRETS_FILE') ?: '') !== '',
    ];
    if (!$uc007Explicit) {
        return $uc007Observation;
    }
    $uc007Origins = array_values(array_filter(array_map(
        static fn (string $value): string => rtrim(trim($value), '/'),
        preg_split('/[;,]/', $uc007RawOrigins) ?: []
    )));
    $uc007Hosts = match ($uc007Environment) {
        'development' => ['intranet-dev.prisma.cat'],
        'test' => ['intranet-test.prisma.cat', 'localhost', '127.0.0.1', '[::1]'],
        'preproduction' => ['intranet-pre.prisma.cat'],
        'production' => ['intranet.prisma.cat'],
        default => null,
    };
    $uc007Valid = $uc007Origins !== [];
    $uc007Matches = $uc007Origins !== [];
    foreach ($uc007Origins as $uc007Origin) {
        try {
            $uc007Parts = parse_url($uc007Origin);
        } catch (Throwable $uc007Ignored) {
            $uc007Parts = false;
        }
        $uc007Shape = is_array($uc007Parts)
            && in_array($uc007Parts['scheme'] ?? '', ['https', 'http'], true)
            && is_string($uc007Parts['host'] ?? null)
            && $uc007Parts['host'] !== ''
            && !isset($uc007Parts['user']) && !isset($uc007Parts['pass'])
            && !isset($uc007Parts['query']) && !isset($uc007Parts['fragment'])
            && ($uc007Parts['path'] ?? '') === ''
            && preg_match('/[\x00-\x20\x7f]/', $uc007Origin) !== 1;
        $uc007Valid = $uc007Valid && $uc007Shape;
        $uc007Matches = $uc007Matches && $uc007Shape && $uc007Hosts !== null
            && in_array(strtolower($uc007Parts['host']), $uc007Hosts, true)
            && (($uc007Parts['scheme'] ?? '') === 'https'
                || ($uc007Environment === 'test' && getenv('SIF_INTERNAL_API_ALLOW_HTTP') === '1'));
    }
    $uc007Observation['origins_syntax_valid'] = $uc007Valid;
    $uc007Observation['origins_match_declared_environment'] = $uc007Hosts === null ? null : $uc007Matches;
    return $uc007Observation;
}
