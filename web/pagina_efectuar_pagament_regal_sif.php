<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/PrismaPayUrls.php';
require_once __DIR__ . '/GiftCheckoutToken.php';
require_once __DIR__ . '/inc/CourseBillingConfirmation.php';
require_once __DIR__ . '/inc/GiftBillingScopeReader.php';
require_once __DIR__ . '/inc/GiftBillingConfirmation.php';
require_once __DIR__ . '/inc/SifRedsysGiftIntentClient.php';
require_once __DIR__ . '/ConnexioBBDD_PreparedStatment.php';
require_once __DIR__ . '/inc/apiRedsys.php';

header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; form-action https://sis.redsys.es https://sis-t.redsys.es:25443; base-uri 'none'; frame-ancestors 'none'; style-src 'unsafe-inline'");
header('Content-Type: text/html; charset=utf-8');

$payHost = strtolower((string) parse_url(PrismaPayUrls::base(), PHP_URL_HOST));
$origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
$site = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
    || strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) !== $payHost
    || ($origin !== '' && $origin !== 'https://' . $payHost)
    || ($site !== '' && $site !== 'same-origin')
    || !filter_var(getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)
    || !filter_var(getenv('SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED') ?: '0', FILTER_VALIDATE_BOOLEAN)) {
    http_response_code(403);
    exit('Pagament de regal no disponible en aquest circuit.');
}
function giftPaymentEscape(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

try {
    $token = (string) ($_POST['giftToken'] ?? '');
    $giftId = GiftCheckoutToken::verify($token);
    $db = new ConnexioBBDDSTMT();
    $db->connectarBD();
    try {
        $trusted = GiftBillingScopeReader::read($db->connexio, $giftId);
    } finally {
        $db->desconectarBD();
    }
    // Fail closed BEFORE creating DS_ORDER or preparing Redsys parameters.
    $confirmed = GiftBillingConfirmation::requireConfirmed(
        $trusted, $token, (string) ($_POST['gift_billing_nonce'] ?? '')
    );
    $merchantCode = trim((string) getenv('REDSYS_MERCHANT_CODE'));
    $terminal = trim((string) getenv('REDSYS_TERMINAL'));
    $merchantKey = trim((string) getenv('REDSYS_MERCHANT_KEY'));
    $paymentUrl = trim((string) getenv('REDSYS_GATEWAY_URL'));
    $callback = trim((string) getenv('SIF_REDSYS_CALLBACK_URL'));
    if ($merchantCode === '' || $merchantKey === ''
        || !preg_match('/^[0-9]{1,3}$/D', $terminal)
        || !in_array($paymentUrl, [
            'https://sis.redsys.es/sis/realizarPago',
            'https://sis-t.redsys.es:25443/sis/realizarPago',
        ], true)
        || $callback !== PrismaPayUrls::url('/api/redsys/callback.php')) {
        throw new RuntimeException('GIFT_REDSYS_CONFIG_INVALID');
    }
    $intent = (new SifRedsysGiftIntentClient())->create($giftId, $terminal, $confirmed);
    $order = (string) ($intent['ds_order'] ?? '');
    $amount = (string) ($intent['amount'] ?? '');
    if (!preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order)
        || $amount !== $trusted['gift_scope']['amount']
        || (int) ($intent['gift_id'] ?? 0) !== $giftId
        || (string) ($intent['currency'] ?? '') !== 'EUR'
        || (string) ($intent['terminal'] ?? '') !== $terminal) {
        throw new RuntimeException('GIFT_INTENT_CONTRACT_MISMATCH');
    }
    $amountCents = (int) str_replace('.', '', $amount);
    $api = new RedsysAPI();
    $api->setParameter('DS_MERCHANT_AMOUNT', $amountCents);
    $api->setParameter('DS_MERCHANT_ORDER', $order);
    $api->setParameter('DS_MERCHANT_MERCHANTCODE', $merchantCode);
    $api->setParameter('DS_MERCHANT_CURRENCY', '978');
    $api->setParameter('DS_MERCHANT_PRODUCTDESCRIPTION', 'Val regal PrisMa');
    $api->setParameter('DS_MERCHANT_TITULAR', $confirmed['payer']['name']);
    $api->setParameter('DS_MERCHANT_TRANSACTIONTYPE', '0');
    $api->setParameter('DS_MERCHANT_TERMINAL', $terminal);
    $api->setParameter('DS_MERCHANT_MERCHANTURL', $callback);
    $return = http_build_query(['order' => $order], '', '&', PHP_QUERY_RFC3986);
    $api->setParameter('DS_MERCHANT_URLOK', PrismaPayUrls::url('/respostaOkPagamentRegal.php?' . $return));
    $api->setParameter('DS_MERCHANT_URLKO', PrismaPayUrls::url('/respostaKoPagamentRegal.php?' . $return));
    $signatureVersion = 'HMAC_SHA512_V2';
    $parameters = $api->createMerchantParametersV2();
    $signature = $api->createMerchantSignatureV2($merchantKey);
} catch (Throwable $error) {
    error_log('Gift SIF checkout denied: ' . get_class($error));
    http_response_code(409);
    exit('No podem preparar aquest pagament de regal. Torna al formulari o contacta amb secretaria.');
}
?>
<!doctype html>
<html lang="ca"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Pagament de regal · PrisMa</title>
<style>body{font:16px/1.5 Arial,sans-serif;background:#f5f6f8;margin:0;padding:22px}
main{max-width:650px;margin:auto;border-radius:10px;background:white;padding:30px}
button{padding:14px 24px;border:0;background:#174b86;color:white;font:inherit;border-radius:5px;cursor:pointer}</style>
</head><body><main>
<h1>Pagament amb targeta — regal</h1>
<p>Pagador declarat: <strong><?= giftPaymentEscape($confirmed['payer']['name']) ?></strong></p>
<p>Destinatari de factura: <strong><?= giftPaymentEscape($confirmed['billing']['name']) ?></strong></p>
<p>Import: <strong><?= giftPaymentEscape($amount) ?> €</strong></p>
<form method="post" action="<?= giftPaymentEscape($paymentUrl) ?>">
<input type="hidden" name="Ds_SignatureVersion" value="<?= giftPaymentEscape($signatureVersion) ?>">
<input type="hidden" name="Ds_MerchantParameters" value="<?= giftPaymentEscape($parameters) ?>">
<input type="hidden" name="Ds_Signature" value="<?= giftPaymentEscape($signature) ?>">
<button type="submit">Continuar al pagament segur</button>
</form>
<p>El pagament només es considerarà confirmat després de la validació del callback Redsys.</p>
</main></body></html>
