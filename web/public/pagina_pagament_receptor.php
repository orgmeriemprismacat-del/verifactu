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
    header("Content-Security-Policy: default-src 'none'; form-action " . $gateway . "; base-uri 'none'; frame-ancestors 'none'; style-src 'unsafe-inline'");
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
<!doctype html><html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Pagament amb targeta · PrisMa</title><style>body{padding:24px;background:#f5f6f8;font:16px/1.5 system-ui,sans-serif;color:#20242b}main{max-width:640px;margin:auto;padding:28px;background:white;border-radius:10px}button{font:inherit;padding:12px 20px;background:#174b86;color:white;border:0;border-radius:5px}</style></head><body><main>
<h1>Pagament amb targeta</h1><p>Import d’aquest rebut: <strong><?= $escape($intent['expected_amount']) ?> €</strong>.</p>
<p>Destinatari fiscal: <?= $escape($request['billing_confirmation']['billing']['name']) ?>.</p>
<p>Pagador declarat: <?= $escape($request['billing_confirmation']['payer']['name']) ?>.</p>
<form method="post" action="<?= $escape($gateway) ?>">
<input type="hidden" name="Ds_SignatureVersion" value="HMAC_SHA256_V1">
<input type="hidden" name="Ds_MerchantParameters" value="<?= $escape($parameters) ?>">
<input type="hidden" name="Ds_Signature" value="<?= $escape($signature) ?>">
<button type="submit">Confirmo el pagament amb targeta</button></form>
<p><a href="<?= $escape($return) ?>">Consultar aquest rebut més endavant</a></p></main></body></html>
