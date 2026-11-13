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
header('Cache-Control: private, no-store, max-age=0'); header('Referrer-Policy: no-referrer');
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
    $merchant = trim((string) getenv('REDSYS_MERCHANT_CODE'));
    $terminal = trim((string) (getenv('REDSYS_TERMINAL') ?: '1'));
    $key = trim((string) getenv('SIF_REDSYS_MERCHANT_KEY'));
    $callback = trim((string) (getenv('SIF_REDSYS_CALLBACK_URL') ?: PrismaPayUrls::url('/api/redsys/callback.php')));
    if (!preg_match('/^[0-9]{1,12}$/D', $merchant) || !preg_match('/^[0-9]{1,3}$/D', $terminal) || $key === '') {
        throw new RuntimeException('RECIPIENT_GATEWAY_UNAVAILABLE', 503);
    }
    PrismaPayUrls::assertPayUrl($callback);
    RecipientScopedGateway::assertCryptoReady($key);
    $request = RecipientScopedBillingConfirmation::forLaunch($sourceType, (int) $rawIdpag, $token, $nonce);
    $request['terminal'] = $terminal;
    $intent = (new SifRecipientPaymentIntentClient())->create($request);
    $view = RecipientScopedReturnContext::remember($intent, $token);
    $return = PrismaPayUrls::url('/respostaPagamentReceptor.php?view=' . $view);
    // A settled/review attempt is consultable, never resubmitted as a new charge.
    if ($intent['status'] !== 'PENDING') {
        header('Location: ' . $return, true, 303); return;
    }
    // Only this verified signed transport needs an inline auto-submit, like CURS.
    // No script source is accepted from WEB or arbitrary external hosts.
    $recipientPayWeb = '';
    try { $recipientPayWeb = PrismaPayUrls::webBase(); } catch (Throwable) {}
    header("Content-Security-Policy: default-src 'none'; script-src 'unsafe-inline'; img-src 'self'" .
        ($recipientPayWeb !== '' ? ' ' . $recipientPayWeb : '') .
        "; form-action " . $gateway . "; base-uri 'none'; frame-ancestors 'none'; style-src 'unsafe-inline'");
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
<style>
*{box-sizing:border-box}
body{margin:0;background:#f5f7fa;color:#273442;font:16px/1.6 Arial,system-ui,sans-serif}
.prisma-receptor-header{background:#496baa;color:#fff}
.prisma-receptor-header .inner{max-width:1140px;margin:auto;padding:18px;display:flex;justify-content:space-between;align-items:center;gap:20px;min-height:80px}
.prisma-receptor-header a{color:#fff;font-weight:700;text-decoration:none}
.prisma-receptor-header img{width:139px;max-width:100%;height:auto}
main{max-width:745px;margin:38px auto 50px;padding:30px 24px;text-align:center;background:#fff;border-radius:8px}
h1{font-size:1.6rem;color:#27436f}
button{font:inherit;font-weight:600;padding:12px 20px;background:#496baa;color:#fff;border:0;border-radius:4px;cursor:pointer}
button:focus-visible,a:focus-visible{outline:3px solid #365c93;outline-offset:3px}
.prisma-receptor-footer{padding:22px;text-align:center;background:#f7f8fa;font-size:.9rem}
.prisma-receptor-footer a{color:#496baa}
@media(max-width:720px){main{margin:16px 12px 26px;padding:22px 16px}.prisma-receptor-header .inner{padding:16px}h1{font-size:1.37rem}}
</style>
</head>
<body>
<header class="prisma-receptor-header" aria-label="Capçalera de PrisMa"><div class="inner">
<?php if ($recipientPayWeb !== ''): ?>
<a href="<?= $escape($recipientPayWeb) ?>/" aria-label="Anar al web de PrisMa"><img src="<?= $escape($recipientPayWeb) ?>/img/logo-prisma-light.png" alt="PrisMa"></a>
<?php else: ?><strong>PrisMa</strong><?php endif; ?>
<span>Pagament segur</span>
</div></header>
<main role="main" aria-live="polite">
<h1>Connectant amb el TPV segur…</h1>
<p>Estem obrint Redsys per completar aquest pagament. Si no s'obre automàticament, utilitza el botó següent.</p>
<form id="recipient-redsys-form" method="post" action="<?= $escape($gateway) ?>">
<input type="hidden" name="Ds_SignatureVersion" value="HMAC_SHA256_V1">
<input type="hidden" name="Ds_MerchantParameters" value="<?= $escape($parameters) ?>">
<input type="hidden" name="Ds_Signature" value="<?= $escape($signature) ?>">
<button type="submit">Continuar al pagament segur</button>
</form>
<p><a href="<?= $escape($return) ?>">Consultar el rebut més endavant</a></p>
</main>
<footer class="prisma-receptor-footer">PrisMa<?php if ($recipientPayWeb !== ''): ?> ·
<a href="<?= $escape(PrismaPayUrls::webUrl('/avis-legal')) ?>">Avís legal</a> ·
<a href="<?= $escape(PrismaPayUrls::webUrl('/politica-privacitat')) ?>">Privacitat</a> ·
<a href="<?= $escape(PrismaPayUrls::webUrl('/contacte')) ?>">Contacte</a><?php endif; ?>
</footer>
<script>
// The fiscal recipient/amount/nonce have already been validated in PAY and
// frozen at SIF. This submits only the signed, same-order Redsys form.
(function(){var form=document.getElementById('recipient-redsys-form');if(form)form.submit();})();
</script>
</body>
</html>
