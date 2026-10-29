<?php

declare(strict_types=1);

// Read-only UC-016 code-release contract, not a PAY host or HTTP smoke.
if (PHP_SAPI !== 'cli') exit(2);
$root = dirname(__DIR__);
$manifest = json_decode(
    (string) file_get_contents($root . '/config/pay-domain-deployment.json'),
    true, 512, JSON_THROW_ON_ERROR
);
$dependencies = require $root . '/config/pay-web-dependencies.php';
$builder = (string) file_get_contents($root . '/scripts/build-pay-dev-overlay.cjs');
$routes = require $root . '/config/pay-web-routes.php';
$requiredSif = [
    'public/api/redsys/group-status.php',
    'src/Service/RedsysGroupPaymentStatusPolicy.php',
    'src/Service/RedsysGroupPaymentStatusService.php',
    'src/Service/RedsysWorkerResultClassifier.php',
    'scripts/process-redsys-callback-queue.php',
];
$privateReturn = [
    'inc/PayGroupReturnContext.php',
    'inc/PayGroupStatusClient.php',
    'ajax/consultar_estat_pagament_grup.php',
    'js1619773569/pay-group-return.js',
];
$guard = 'inc/RedsysGroupIntentSourceIdGuard.php';
$miss = [];
foreach ($requiredSif as $relative) {
    if (count(array_filter($manifest['sifFiles'] ?? [], static fn($f): bool => $f === $relative)) !== 1
        || !is_file($root . '/' . $relative)) {
        $miss[] = 'sif/' . $relative;
    }
}
foreach ([$guard, ...$privateReturn] as $relative) {
    if (count(array_filter($dependencies, static fn($f): bool => $f === $relative)) !== 1
        || !is_file(dirname($root) . '/web/' . $relative)) {
        $miss[] = 'web/' . $relative;
    }
}
$checks = [
    'unique_sif_paths' => count($manifest['sifFiles']) === count(array_unique($manifest['sifFiles'])),
    'unique_web_paths' => count($manifest['webFiles']) === count(array_unique($manifest['webFiles'])),
    'unique_web_runtime' => count($manifest['webRuntimeFiles']) === count(array_unique($manifest['webRuntimeFiles'])),
    'group_guard_in_pay_runtime' => in_array($guard, $manifest['webRuntimeFiles'], true),
    'group_ajax_is_approved' => in_array('consultar_estat_pagament_grup.php', $routes['ajax'], true),
    'group_js_is_approved' => in_array('pay-group-return.js', $routes['scripts'], true),
    'builder_uses_private_pay_path' => str_contains($builder, "const payPrefix = 'pay-dev/htdocs/private/checkout-release/';"),
    'builder_enforces_group_dependency' => str_contains($builder, 'Missing declared group return dependency'),
    'builder_refuses_public_group_return_copy' => str_contains($builder, "copy('web/' + file, payPrefix + file)"),
    'no_group_session_to_public_web' => count(array_filter(
        $privateReturn,
        static fn($f): bool => in_array($f, $manifest['webFiles'], true)
            || in_array($f, $manifest['webRuntimeFiles'], true)
    )) === 0,
];
$ok = $miss === [] && !in_array(false, $checks, true);
echo json_encode([
    'ok' => $ok,
    'scope' => 'UC016_GROUP_RETURN_RELEASE_SOURCE_CONTRACT_ONLY',
    'missing' => $miss,
    'checks' => $checks,
    'php_executed' => true,
    'redsys_executed' => false,
    'package_built' => false,
    'host_verified' => false,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
exit($ok ? 0 : 1);
