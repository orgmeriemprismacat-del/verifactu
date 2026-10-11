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
$missingDependencies = [];
if ($checks['private_runtime']) {
    foreach (['pages', 'post', 'callbacks', 'returns', 'ajax', 'scripts'] as $group) {
        foreach ($routes[$group] as $file) {
            $prefix = ['ajax' => 'ajax/', 'scripts' => 'js1619773569/'][$group] ?? '';
            if (!is_file($runtime . '/' . $prefix . $file)) $missing[] = $prefix . $file;
        }
    }
    foreach (require dirname(__DIR__) . '/config/pay-web-dependencies.php' as $dependency) {
        $resolved = realpath($runtime . '/' . $dependency);
        if ($resolved === false || !is_file($resolved)
            || !str_starts_with($resolved, $runtime . DIRECTORY_SEPARATOR)) {
            $missingDependencies[] = $dependency;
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
$checks['entrypoints_present'] = $checks['private_runtime'] && $missing === [];
$checks['minimum_runtime_dependencies_present'] = $checks['private_runtime'] && $missingDependencies === [];
$ok = !in_array(false, $checks, true);
echo json_encode([
    'ok' => $ok,
    'scope' => 'local_files_and_configuration_only',
    'production_authorized' => false,
    'checks' => $checks,
    'missing_entrypoints' => $missing,
    'missing_runtime_dependencies' => $missingDependencies,
    'pending' => ['DNS/TLS/Apache', 'browser E2E', 'Redsys sandbox delivery', 'legacy order drain and reconciliation'],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($ok ? 0 : 1);
