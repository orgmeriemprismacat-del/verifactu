<?php

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$cutover = filter_var(
    getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED') ?: '0',
    FILTER_VALIDATE_BOOLEAN
);
$drain = filter_var(
    getenv('SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED') ?: '0',
    FILTER_VALIDATE_BOOLEAN
);
$checkoutUrl = trim((string) getenv('SIF_GIFT_CHECKOUT_URL'));
$checkoutHost = strtolower((string) (parse_url($checkoutUrl, PHP_URL_HOST) ?: ''));
$checkoutPath = (string) (parse_url($checkoutUrl, PHP_URL_PATH) ?: '');
$secret = (string) getenv('UC017_GIFT_CHECKOUT_HMAC_SECRET');

$root = __DIR__;
$legacyCheckout = @file_get_contents($root . '/pagina_efectuar_pagament_regal_automatic.php');
$legacyCallback = @file_get_contents($root . '/realitzaPagamentRegalAutomatic.php');
$paymentJs = @file_get_contents($root . '/js1619773569/mostrarPagamentRegal.min.js');

$checks = [
    'cutover_enabled' => $cutover,
    'legacy_drain_confirmed' => $drain,
    'cutover_and_drain_consistent' => !$drain || $cutover,
    'checkout_url_https' => str_starts_with($checkoutUrl, 'https://'),
    'checkout_host_is_pay_domain' =>
        preg_match('/^pay(?:-(?:dev|test|pre))?\.prisma\.cat$/D', $checkoutHost) === 1,
    'checkout_path_is_candidate' => in_array(
        rtrim($checkoutPath, '/'),
        ['/pagina_efectuar_pagament_regal_automatic.php', '/regal/efectuarPagament'],
        true
    ),
    'checkout_hmac_secret_strong' => strlen($secret) >= 32,
    'checkout_token_helper_present' => is_file($root . '/GiftCheckoutToken.php'),
    'gift_link_v2_helper_present' => is_file($root . '/GiftLegacyLinkToken.php'),
    'legacy_checkout_fails_closed_on_cutover' =>
        is_string($legacyCheckout)
        && str_contains($legacyCheckout, 'SIF_REDSYS_GIFT_CUTOVER_ENABLED')
        && str_contains($legacyCheckout, 'http_response_code(410)'),
    'legacy_callback_fails_closed_after_drain' =>
        is_string($legacyCallback)
        && str_contains($legacyCallback, 'SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED')
        && str_contains($legacyCallback, 'http_response_code(410)'),
    'browser_encodes_gift_link_token' =>
        is_string($paymentJs)
        && str_contains($paymentJs, 'encodeURIComponent(keyEncr)'),
];

$failed = array_keys(array_filter($checks, static fn (bool $ok): bool => !$ok));
$result = [
    'ok' => $failed === [],
    'scope' => 'uc017-www-gift-cutover',
    'checkout_host' => $checkoutHost,
    'checkout_path' => $checkoutPath,
    'checks' => $checks,
];

if ($failed !== []) {
    $result['failed'] = $failed;
}

echo json_encode(
    $result,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
), PHP_EOL;

exit($failed === [] ? 0 : 1);
