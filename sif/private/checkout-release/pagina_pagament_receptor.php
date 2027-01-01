<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');


require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
require_once PrismaWebLayout::path('inc/RecipientScopedBillingConfirmation.php');
require_once PrismaWebLayout::path('inc/RecipientScopedReturnContext.php');
require_once PrismaWebLayout::path('inc/SifRecipientPaymentIntentClient.php');
require_once PrismaWebLayout::path('inc/CourseRedsysGatewayGuard.php');
require_once PrismaWebLayout::path('inc/RecipientScopedGateway.php');
require_once PrismaWebLayout::path('inc/apiRedsys.php');

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0'); header('Referrer-Policy: strict-origin');
header('X-Content-Type-Options: nosniff'); header('X-Robots-Tag: noindex, nofollow, noarchive');

try {
    RecipientScopedReturnContext::assertSameOriginPost();
    $sourceType = $_POST['source_type'] ?? null; $rawIdpag = $_POST['idPag'] ?? null;
    $token = $_POST['checkout_token'] ?? null; $nonce = $_POST['recipient_billing_nonce'] ?? null;
    if (!is_string($sourceType) || !is_string($rawIdpag) || !preg_match('/^[1-9][0-9]*$/D', $rawIdpag)
        || (string) (int) $rawIdpag !== $rawIdpag || !is_string($token) || !is_string($nonce)) {
        throw new RuntimeException('RECIPIENT_CHECKOUT_POST_INVALID', 409);
    }
    $request = RecipientScopedBillingConfirmation::requireConfirmed($sourceType, (int) $rawIdpag, $token, $nonce);
    // Preflight all gateway settings before the SIF can reserve a bank order.
    $gateway = CourseRedsysGatewayGuard::fromEnvironment();
    $merchant = trim((string) getenv('SIF_REDSYS_MERCHANT_CODE'));
    $terminal = trim((string) getenv('SIF_REDSYS_TERMINAL'));
    $key = trim((string) getenv('SIF_REDSYS_MERCHANT_KEY'));
    $callback = trim((string) getenv('SIF_REDSYS_CALLBACK_URL'));
    if (!preg_match('/^[0-9]{1,12}$/D', $merchant) || !preg_match('/^[0-9]{1,3}$/D', $terminal) || $key === '') {
        throw new RuntimeException('RECIPIENT_GATEWAY_UNAVAILABLE', 503);
    }
    $expectedPayHost = strtolower(trim((string) getenv('SIF_REDSYS_EXPECTED_PAY_HOST')));
    if (!hash_equals((string) parse_url(PrismaPayUrls::base(), PHP_URL_HOST), $expectedPayHost)) {
        throw new RuntimeException('RECIPIENT_GATEWAY_UNAVAILABLE', 503);
    }
    PrismaPayUrls::assertSignedRedsysCallbackUrl($callback);
    RecipientScopedGateway::assertCryptoReady($key);
    $scope = null;
    $request = RecipientScopedBillingConfirmation::forLaunch($sourceType, (int) $rawIdpag, $token, $nonce, $scope);
    $request['terminal'] = $terminal;
    $intent = (new SifRecipientPaymentIntentClient())->create($request);
    $view = RecipientScopedReturnContext::remember($intent, $token, $scope);
    $return = PrismaPayUrls::url('/respostaPagamentReceptor.php?view=' . $view);
    // A settled/review attempt is consultable, never resubmitted as a new charge.
    if ($intent['status'] !== 'PENDING') {
        header('Location: ' . $return, true, 303); return;
    }
    // Same approved PrisMa shell as CURS: restrict scripts to PAY and only POST to the trusted bank.
    // External WEB assets are presentation-only; never send fiscal data there.
    $checkoutWebBase = '';
    if ((string) getenv('SIF_ENV') !== 'test') {
        try { $checkoutWebBase = PrismaPayUrls::webBase(); } catch (Throwable) { $checkoutWebBase = ''; }
    }
    header("Content-Security-Policy: default-src 'none'; script-src 'self'; connect-src 'self'; "
        . "form-action " . $gateway . " " . $checkoutWebBase . "; style-src 'self' 'unsafe-inline' " . $checkoutWebBase . "; "
        . "img-src 'self' " . $checkoutWebBase . " data:; font-src 'self' " . $checkoutWebBase
        . " https://cdnjs.cloudflare.com https://use.fontawesome.com data:; "
        . "frame-src 'none'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'");
    $redsys = new RedsysAPI();
    foreach ([
        'DS_MERCHANT_AMOUNT' => (string) RedsysExactMoney::cents($intent['expected_amount']),
        'DS_MERCHANT_ORDER' => $intent['ds_order'], 'DS_MERCHANT_MERCHANTCODE' => $merchant,
        'DS_MERCHANT_CURRENCY' => '978', 'DS_MERCHANT_TRANSACTIONTYPE' => '0',
        'DS_MERCHANT_TERMINAL' => $terminal, 'DS_MERCHANT_MERCHANTURL' => $callback,
        'DS_MERCHANT_URLOK' => $return, 'DS_MERCHANT_URLKO' => $return,
        'DS_MERCHANT_PRODUCTDESCRIPTION' => $sourceType === 'PACK' ? 'Pagament de pack' : 'Pagament de grup',
        'DS_MERCHANT_TITULAR' => $request['billing_confirmation']['payer']['name'],
    ] as $field => $value) $redsys->setParameter($field, $value);
    $parameters = $redsys->createMerchantParameters();
    $signature = $redsys->createMerchantSignature($key);
} catch (Throwable $error) {
    error_log('Recipient payment launch denied: ' . get_class($error));
    http_response_code(in_array($error->getCode(), [403, 409, 410, 422], true) ? $error->getCode() : 503);
    exit('No podem preparar aquest pagament. Consulta l’estat si ja l’havies iniciat abans de tornar a pagar.');
}
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html>
<html lang="ca">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow,noarchive">
<meta name="referrer" content="no-referrer">
<title>Pagament segur · PrisMa</title>
<?php if ($checkoutWebBase !== ''): ?>
<link rel="stylesheet" href="<?= $escape($checkoutWebBase) ?>/css1619773569/estructura.min.css?ver=6.3">
<link rel="stylesheet" href="<?= $escape($checkoutWebBase) ?>/css1619773569/header.min.css?ver=5.2">
<link rel="stylesheet" media="screen and (min-width:769px)" href="<?= $escape($checkoutWebBase) ?>/css1619773569/header_wind.min.css?ver=5.0">
<link rel="stylesheet" media="screen and (max-width:768px)" href="<?= $escape($checkoutWebBase) ?>/css1619773569/header_mbl.min.css?ver=5.2">
<link rel="stylesheet" href="<?= $escape($checkoutWebBase) ?>/css1619773569/footer.min.css?ver=6.1">
<link rel="stylesheet" href="<?= $escape($checkoutWebBase) ?>/css1619773569/font-awesome-prisma.min.css?ver=1.2">
<link rel="icon" href="<?= $escape($checkoutWebBase) ?>/favicon.ico">
<?php endif; ?>
<style>
.billing-checkout{display:flex;flex-direction:column;min-height:100vh;min-height:100dvh}
.billing-checkout>header,.billing-checkout>footer{flex-shrink:0}
.billing-checkout>main{flex:1 0 auto;width:100%}
.billing-fallback-header{background:#496baa;color:#fff;padding:14px 0}
.billing-fallback-header .container{max-width:1140px;margin:auto;padding:0 16px;display:flex;justify-content:space-between;align-items:center;gap:18px}
.billing-fallback-header a{color:#fff;text-decoration:none;font-weight:700}
.billing-fallback-header img{width:139px;max-width:100%;height:auto}
.billing-fallback-title{font-size:.95rem;font-weight:600;color:#fff}
.prisma-handoff{max-width:780px;margin:35px auto 55px;padding:24px 18px 52px;text-align:center;color:#444}
.prisma-handoff h1{font-size:1.6rem;margin:0 0 16px;font-weight:700}
.prisma-handoff p{max-width:630px;margin:0 auto 24px;line-height:1.65}
.prisma-handoff .boto-blau{display:inline-block;width:auto;min-height:46px;max-width:100%;padding:12px 22px;border:0;border-radius:2px;background:#496baa;color:#fff;font:inherit;font-weight:600;text-transform:uppercase;cursor:pointer}
.prisma-handoff .boto-blau:focus-visible{outline:3px solid #234273;outline-offset:3px}
.billing-fallback-footer{padding:23px 15px;text-align:center;background:#f7f8fa;color:#505c6c;font-size:.89rem}
.billing-fallback-footer a{color:#496baa;text-decoration:underline}
.prisma-footer .form-footer{display:none!important}
.prisma-footer [hidden]{display:none!important}
.prisma-footer .accordion-footer{border:0}
@media(max-width:575px){.prisma-handoff{margin:22px auto 35px}.prisma-handoff h1{font-size:1.38rem}.billing-fallback-title{font-size:.83rem}}
</style>
<script defer src="/js1619773569/pay-billing-confirmation-shell.js?ver=uc088-receptor-handoff-20261117"></script>
<script defer src="/js1619773569/pay-recipient-handoff.js?ver=uc088-receptor-handoff-20261117"></script>
</head>
<body class="index billing-checkout" data-prisma-shell="<?= $checkoutWebBase !== '' ? 'enabled' : 'fallback' ?>" data-prisma-handoff="recipient">
<header id="prisma-checkout-header" aria-label="Capçalera de PrisMa">
<div class="billing-fallback-header"><div class="container">
<?php if ($checkoutWebBase !== ''): ?>
<a href="<?= $escape($checkoutWebBase) ?>/" aria-label="Anar al web de PrisMa"><img src="<?= $escape($checkoutWebBase) ?>/img/logo-prisma-light.png" alt="PrisMa"></a>
<?php else: ?><strong>PrisMa</strong><?php endif; ?>
<span class="billing-fallback-title">Pagament segur</span>
</div></div>
</header>
<main class="prisma-handoff prisma-container container separacio-peu" role="main" aria-live="polite">
<h1>Connectant amb el TPV segur…</h1>
<p>Estem obrint Redsys per completar el pagament. Si no s'obre automàticament, utilitza el botó següent.</p>
<form id="recipient-payment-gateway-form" method="post" action="<?= $escape($gateway) ?>" accept-charset="UTF-8">
<input type="hidden" name="Ds_SignatureVersion" value="HMAC_SHA256_V1">
<input type="hidden" name="Ds_MerchantParameters" value="<?= $escape($parameters) ?>">
<input type="hidden" name="Ds_Signature" value="<?= $escape($signature) ?>">
<button type="submit" class="boto-blau">Continuar al pagament segur</button>
</form>
</main>
<footer id="prisma-checkout-footer" class="prisma-footer" aria-label="Peu de pàgina de PrisMa">
<div class="billing-fallback-footer">PrisMa
<?php if ($checkoutWebBase !== ''): ?> ·
<a href="<?= $escape(PrismaPayUrls::webUrl('/avis-legal')) ?>">Avís legal</a> ·
<a href="<?= $escape(PrismaPayUrls::webUrl('/politica-privacitat')) ?>">Privacitat</a> ·
<a href="<?= $escape(PrismaPayUrls::webUrl('/contacte')) ?>">Contacte</a>
<?php endif; ?>
</div></footer>
</body>
</html>
