<?php
declare(strict_types=1);
/**
 * Fail-closed origin policy for legacy fiscal mutations. Offline only.
 * This does not enable those mutations or configure Comvive.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/app/LegacyInvoiceMutationAuthorization.php';
$originalServer = $_SERVER;
$originalEnv = getenv('INTRANET_ALLOWED_ORIGINS');
$failures = [];
$checks = 0;
$check = static function (string $name, ?string $config, array $headers, bool $allowed) use (&$checks, &$failures): void {
    ++$checks;
    if ($config === null) putenv('INTRANET_ALLOWED_ORIGINS');
    else putenv('INTRANET_ALLOWED_ORIGINS=' . $config);
    $_SERVER = $headers;
    $ok = false;
    try { LegacyInvoiceMutationAuthorization::assertSameOrigin(); $ok = true; }
    catch (RuntimeException $error) { $ok = false; }
    if ($ok !== $allowed) $failures[] = $name;
};
$dev = 'https://intranet-dev.prisma.cat';
$prod = 'https://intranet.prisma.cat';
$good = [
    'HTTP_HOST' => 'intranet-dev.prisma.cat',
    'HTTP_ORIGIN' => $dev,
    'HTTP_REFERER' => $dev . '/alumnes/factura/',
    'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
];
try {
    $check('default_does_not_authorize_dev', null, $good, false);
    $check('dev_explicit_origin_works', $dev, $good, true);
    $check('dev_missing_setting_rejects_prod_origin', null,
        array_replace($good, ['HTTP_ORIGIN' => $prod, 'HTTP_REFERER' => $prod . '/']), false);
    $check('dev_mixed_origin_setting_rejected', $dev . ',' . $prod, $good, false);
    $check('bad_origin_rejected', $dev, array_replace($good, ['HTTP_ORIGIN' => $dev . '.evil.example']), false);
    $check('bad_referer_rejected', $dev, array_replace($good, ['HTTP_REFERER' => $prod . '/']), false);
    $check('no_origin_or_referer_rejected', $dev, ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'], false);
    $check('xhr_header_required', $dev, array_diff_key($good, ['HTTP_X_REQUESTED_WITH' => true]), false);
    $check('wildcard_not_a_valid_allowlist', '*', $good, false);
    $check('prod_default_original_contract', null,
        ['HTTP_ORIGIN' => $prod, 'HTTP_REFERER' => $prod . '/', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'], true);
} finally {
    $_SERVER = $originalServer;
    if ($originalEnv === false) putenv('INTRANET_ALLOWED_ORIGINS');
    else putenv('INTRANET_ALLOWED_ORIGINS=' . $originalEnv);
}
echo json_encode(['audit' => 'INTRA_LEGACY_ORIGIN_ALLOWLIST_V1',
    'checks' => $checks, 'failures' => $failures,
    'status' => $failures === [] ? 'PASS' : 'FAIL',
    'safe_to_deploy' => false,
    'limits' => 'Synthetic headers only; DEV origin must be configured explicitly before legacy writes are enabled.'],
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
exit($failures === [] ? 0 : 1);
