<?php
declare(strict_types=1);

/**
 * UC014/UC088: offline source/manifest contract for the PAY private checkout.
 * No FTP, database, SMTP, card, invoice or web request.
 */
$root = dirname(__DIR__, 2);
$routes = require $root . '/sif/config/pay-web-routes.php';
require_once $root . '/sif/src/Http/PayWebRouter.php';
$assetRouter = new \Prisma\Sif\Http\PayWebRouter($routes);
$manifestBytes = file_get_contents(
    $root . '/sif/private/checkout-release/release-manifest.json'
);
if (!is_string($manifestBytes)) {
    throw new RuntimeException('PAY private manifest missing');
}
$manifest = json_decode($manifestBytes, true, 512, JSON_THROW_ON_ERROR);
if (($manifest['environment'] ?? null) !== 'development'
    || !is_array($manifest['files'] ?? null)) {
    throw new RuntimeException('PAY private manifest invalid');
}
$hashes = [];
foreach ($manifest['files'] as $entry) {
    if (!is_array($entry) || !is_string($entry['path'] ?? null)
        || !is_string($entry['sha256'] ?? null)) {
        throw new RuntimeException('PAY private manifest entry malformed');
    }
    $hashes[$entry['path']] = $entry['sha256'];
}
$scripts = [
    'mostrarPagamentAutomatic.min.js' => 'CURS',
    'mostrarConfirmacioInscripcioAutomatic.min.js' => 'CURS',
    'mostrarEfectuarPagamentAutomatic.js' => 'CURS',
    'pay-billing-confirmation-shell.js' => 'CURS',
    'prisma-fiscal-province.js' => 'ALL_FISCAL_DRAFTS',
    'prisma-autocomplete-off.js' => 'ALL_FISCAL_DRAFTS',
    'prisma-email-reentry.js' => 'ALL_FISCAL_DRAFTS',
    'pay-recipient-fiscal-choice.js' => 'PACK_GRUP',
    'fresh-paid-access-code.js' => 'PACK_GRUP',
    'pay-course-return.js' => 'CURS',
    'mostrarPagamentGrupAutomatic.min.js' => 'PACK_GRUP',
    'mostrarConfirmacioPagamentGrupAutomatic.min.js' => 'PACK_GRUP',
    'pay-recipient-return.js' => 'PACK_GRUP',
];
// All literal same-origin scripts in the five fiscal templates must use the
// exact public GET/HEAD allowlist. Catch new template dependencies in CI.
foreach (['automatic', 'regal', 'pack', 'grup', 'receptor'] as $kind) {
    $template = 'pagina_confirmar_facturacio_' . $kind . '.php';
    $webTemplate = file_get_contents($root . '/web/public/' . $template);
    $payTemplate = $root . '/sif/private/checkout-release/' . $template;
    if (!is_string($webTemplate) || $webTemplate !== file_get_contents($payTemplate)
        || !isset($hashes[$template]) || !hash_equals($hashes[$template], hash_file('sha256', $payTemplate))) {
        throw new RuntimeException('Fiscal template release drift: ' . $kind);
    }
    preg_match_all('~<script\\b[^>]*src="/js1619773569/([A-Za-z0-9._-]+\\.js)(?:\\?[^"]*)?"~i', $webTemplate, $refs);
    foreach ($refs[1] as $script) {
        $scripts[$script] ??= strtoupper($kind);
    }
}
$groupTemplate = 'pagina_pagament_grup_automatic.php';
$groupPay = $root . '/sif/private/checkout-release/' . $groupTemplate;
if (!isset($hashes[$groupTemplate])
    || !hash_equals($hashes[$groupTemplate], hash_file('sha256', $groupPay))
    || !hash_equals(hash_file('sha256', $root . '/web/public/' . $groupTemplate), hash_file('sha256', $groupPay))) {
    throw new RuntimeException('Group payment template release drift');
}
$deployment = json_decode(file_get_contents($root . '/sif/config/pay-domain-deployment.json'), true, 512, JSON_THROW_ON_ERROR);
foreach (['prisma-fiscal-province.js', 'prisma-autocomplete-off.js', 'prisma-email-reentry.js',
    'fresh-paid-access-code.js', 'mostrarPagamentGrupAutomatic.min.js'] as $required) {
    if (!in_array('js1619773569/' . $required, $deployment['webFiles'] ?? [], true)) {
        throw new RuntimeException('Missing PAY deployment script: ' . $required);
    }
}
$count = 0;
foreach ($scripts as $script => $flow) {
    $relative = 'js1619773569/' . $script;
    $web = $root . '/web/public/' . $relative;
    $pay = $root . '/sif/private/checkout-release/' . $relative;
    $resolved = $assetRouter->resolve('/' . $relative . '?ver=probe', 'GET');
    $head = $assetRouter->resolve('/' . $relative, 'HEAD');
    $post = $assetRouter->resolve('/' . $relative, 'POST');
    if (($resolved['status'] ?? null) !== 200 || ($resolved['file'] ?? null) !== $relative
        || ($resolved['type'] ?? null) !== 'application/javascript; charset=utf-8'
        || ($head['status'] ?? null) !== 200 || ($post['status'] ?? null) !== 405
        || !in_array($script, $routes['scripts'] ?? [], true)
        || !is_file($web) || !is_file($pay)
        || !hash_equals(hash_file('sha256', $web), hash_file('sha256', $pay))
        || !isset($hashes[$relative])
        || !hash_equals($hashes[$relative], hash_file('sha256', $pay))) {
        throw new RuntimeException('Broken ' . $flow . ' release asset: ' . $relative);
    }
    ++$count;
}
if ($assetRouter->resolve('/inc/FiscalProvinceProposal.php', 'GET')['status'] !== 404
    || $assetRouter->resolve('/js1619773569/../inc/FiscalProvinceProposal.php', 'GET')['status'] !== 404) {
    throw new RuntimeException('Private province helper exposed');
}
$helper = 'inc/FiscalProvinceProposal.php';
$helperPay = $root . '/sif/private/checkout-release/' . $helper;
if (!isset($hashes[$helper])
    || !hash_equals($hashes[$helper], hash_file('sha256', $helperPay))
    || !hash_equals(hash_file('sha256', $root . '/web/app/' . $helper), hash_file('sha256', $helperPay))) {
    throw new RuntimeException('Broken province helper mirror');
}
$preflight = file_get_contents($root . '/sif/scripts/preflight-uc014-dev.php');
if (!is_string($preflight)) {
    throw new RuntimeException('PAY preflight missing');
}
token_get_all($preflight, TOKEN_PARSE);
foreach ([
    'pay_checkout_private_release',
    'pay_course_private_files_ready',
    'pay_pack_group_private_files_ready',
    'GO_PAY_COURSE_BROWSER_READY_DEV',
    'GO_PAY_PACK_GROUP_BROWSER_FILES_DEV',
    'course_intent_runtime_classes_loadable',
    'course_intent_legacy_factory_available',
    'course_intent_named_constructor_compatible',
    "hash_file('sha256',",
    "'FILE_NOT_READY'",
    "'VERSION_MISMATCH'",
    "'ROUTE_NOT_READY'",
    'pay_gift_fiscal_private_files_ready',
] as $marker) {
    if (!str_contains($preflight, $marker)) {
        throw new RuntimeException('Missing PAY-DEV readiness contract: ' . $marker);
    }
}
$router = file_get_contents($root . '/sif/public/pay-web.php');
if (!is_string($router)
    || !str_contains($router, 'PAY_WEB_PRIVATE_CHECKOUT_FILE_NOT_READY')
    || !str_contains($router, "SIF_PAY_WEB_ROOT")) {
    throw new RuntimeException('PAY router no longer checks the private release');
}
echo 'UC014/UC088 private release: ' . $count
    . ' script mirrors and manifest SHA256 PASS (offline, no FTP)' . PHP_EOL;
