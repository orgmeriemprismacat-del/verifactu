<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');


require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
require_once PrismaWebLayout::path('inc/CourseRedsysGatewayGuard.php');
require_once PrismaWebLayout::path('GiftCheckoutToken.php');
require_once PrismaWebLayout::path('inc/CourseBillingConfirmation.php');
require_once PrismaWebLayout::path('inc/GiftBillingConfirmation.php');
require_once PrismaWebLayout::path('inc/GiftBillingScopeReader.php');
require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
require_once PrismaWebLayout::path('SifRedsysGiftIntentClient.php');
require_once PrismaWebLayout::path('inc/apiRedsys.php');
require_once PrismaWebLayout::path('inc/PayGiftReturnContext.php');

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
// One form-action origin only: sandbox in DEV/PRE, live only in PROD.
$redsysFormOrigin = preg_replace('~/sis/realizarPago$~', '', CourseRedsysGatewayGuard::fromEnvironment());
header("Content-Security-Policy: default-src 'none'; form-action " . $redsysFormOrigin
    . "; base-uri 'none'; frame-ancestors 'none'; style-src 'unsafe-inline'");
header('Content-Type: text/html; charset=utf-8');

function giftSifEscape(mixed $data): string
{
    return htmlspecialchars((string) $data, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$expectedHost = strtolower((string) parse_url(PrismaPayUrls::base(), PHP_URL_HOST));
$host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
$origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
$fetchSite = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));
$privacyNullOrigin = CourseBillingConfirmation::isPrivacyNullOriginSameOriginNavigation(
    $origin, $fetchSite, (string) ($_SERVER['HTTP_SEC_FETCH_MODE'] ?? ''), (string) ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '')
);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
    || !filter_var(getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)
    || !filter_var(getenv('SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED') ?: '0', FILTER_VALIDATE_BOOLEAN)
    || !hash_equals($expectedHost, $host)
    || ($origin !== '' && !hash_equals(PrismaPayUrls::base(), $origin) && !$privacyNullOrigin)
    || ($fetchSite !== '' && $fetchSite !== 'same-origin')) {
    http_response_code(403);
    exit('Aquest pagament de regal no està disponible.');
}

try {
    $token = (string) ($_POST['giftToken'] ?? '');
    $giftId = GiftCheckoutToken::verify($token);
    $db = new ConnexioBBDDSTMT('READ_ONLY');
    $db->connectarBD();
    try {
        $trusted = GiftBillingScopeReader::read($db->connexio, $giftId);
    } finally {
        $db->desconectarBD();
    }
    // The router has already checked session, token, source and purchase coverage.
    // A browser field is never sufficient to select this branch.
    $verified = $GLOBALS['prisma_payment_verified_payer'] ?? null;
    if (is_array($verified) && ($verified['source'] ?? null) === 'PAY_ACCESS_FRESH_ENROLLMENT') {
        try {
            $confirmation = GiftBillingConfirmation::forFreshBuyer($trusted, $token, $verified);
        } catch (RuntimeException $error) {
            // No intent has been requested yet. Do not silently switch recipients
            // or show an editable fiscal form to a fresh session.
            error_log('UC017 fresh buyer billing unavailable class=' . get_class($error));
            http_response_code(409);
            exit('No podem preparar el pagament amb les dades fiscals del comprador. No s’ha iniciat cap nou cobrament. Contacta amb Secretaria o recupera el pagament des de l’enllaç del correu amb el codi d’accés.');
        }
    } else {
        $confirmation = GiftBillingConfirmation::requireConfirmed(
            $trusted, $token, (string) ($_POST['gift_billing_nonce'] ?? '')
        );
    }

    $freshPartial = is_array($verified) && ($verified['source'] ?? null) === 'PAY_ACCESS_FRESH_ENROLLMENT'
        && class_exists(\Prisma\Sif\Service\GiftFirstCardInstallment::class)
        && \Prisma\Sif\Service\GiftFirstCardInstallment::enabled();
    if ($freshPartial && !array_key_exists('gift_charge_amount', $_POST)) {
        $authorization = $_POST['fresh_authorization'] ?? null;
        if (!is_string($authorization) || !preg_match('/^[a-f0-9]{64}$/D', $authorization)) {
            throw new RuntimeException('GIFT_FRESH_AUTHORIZATION_INVALID');
        }
        // No bank intent yet. The same router revalidates the fresh session
        // and original purchase on the next POST.
        header("Content-Security-Policy: default-src 'none'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'; style-src 'unsafe-inline'");
        ?>
        <!doctype html><html lang="ca"><head><meta charset="utf-8">
        <meta name="viewport" content="width=device-width,initial-scale=1">
        <title>Import del regal · PrisMa</title><style>
        body{font:16px/1.5 Arial,sans-serif;background:#f5f6f8;color:#20242b;padding:24px}
        main{max-width:640px;margin:auto;background:#fff;padding:28px;border-radius:10px}
        label,input{display:block}input{font:inherit;margin:8px 0 16px;padding:8px;max-width:100%}
        button{font:inherit;background:#496baa;color:white;border:0;padding:12px 20px;border-radius:5px}
        </style></head><body><main>
        <h1>Import del pagament</h1>
        <p>Regal: <?= giftSifEscape($trusted['title']) ?></p>
        <p>Import total: <strong><?= giftSifEscape($trusted['amount']) ?> €</strong></p>
        <p>El regal estarà disponible quan s’hagi completat el pagament íntegre.</p>
        <form method="post" action="<?= giftSifEscape(PrismaPayUrls::url('/regal/efectuarPagamentSif/')) ?>">
        <input type="hidden" name="giftToken" value="<?= giftSifEscape($token) ?>">
        <input type="hidden" name="fresh_authorization" value="<?= giftSifEscape($authorization) ?>">
        <label for="gift-charge-amount">Import a pagar ara (€)</label>
        <input id="gift-charge-amount" name="gift_charge_amount" type="number" step="0.01" min="0.01" max="<?= giftSifEscape($trusted['amount']) ?>" value="<?= giftSifEscape($trusted['amount']) ?>" required>
        <button type="submit">Continuar al pagament</button>
        </form></main></body></html>
        <?php
        exit;
    }

    // New SIF orders must use the active verifier's identity. The separate
    // legacy gift entrypoint keeps its original REDSYS_* runtime.
    $merchantCode = trim((string) getenv('SIF_REDSYS_MERCHANT_CODE'));
    $merchantKey = trim((string) getenv('SIF_REDSYS_MERCHANT_KEY'));
    $terminal = trim((string) getenv('SIF_REDSYS_TERMINAL'));
    $gateway = CourseRedsysGatewayGuard::fromEnvironment();
    $callback = trim((string) getenv('SIF_REDSYS_CALLBACK_URL'));
    PrismaPayUrls::assertSignedRedsysCallbackUrl($callback);
    $expectedPayHost = strtolower(trim((string) getenv('SIF_REDSYS_EXPECTED_PAY_HOST')));
    if (!preg_match('/^[0-9]{1,12}$/D', $merchantCode) || $merchantKey === ''
        || !preg_match('/^[0-9]{1,3}$/D', $terminal)
        || $gateway !== CourseRedsysGatewayGuard::expected((string) getenv('SIF_ENV'))
        || !hash_equals((string) parse_url(PrismaPayUrls::base(), PHP_URL_HOST), $expectedPayHost)
        || !function_exists('openssl_encrypt') || !function_exists('openssl_get_cipher_methods')
        || !in_array('aes-128-cbc', array_map('strtolower', openssl_get_cipher_methods()), true)) {
        throw new RuntimeException('GIFT_REDSYS_SIF_CONFIG_INVALID');
    }

    // The SIF service is the source of truth for order/amount and owns
    // deduplication. Never derive a new DS_ORDER or fiscal snapshot in PAY.
    $requestedAmount=$trusted['amount'];
    if (array_key_exists('gift_charge_amount', $_POST) && ($freshPartial || !(is_array($verified) && ($verified['source']??null)==='PAY_ACCESS_FRESH_ENROLLMENT'))) {
        $raw=$_POST['gift_charge_amount'];
        if(!is_string($raw)||!preg_match('/^(0|[1-9][0-9]{0,8})(?:[.,]([0-9]{1,2}))?$/D',$raw,$parts))
            throw new RuntimeException('GIFT_SIF_CHARGE_INVALID');
        $requestedAmount=$parts[1].'.'.str_pad($parts[2]??'',2,'0');
    }
    $intent = (new SifRedsysGiftIntentClient())->create(
        $giftId, $requestedAmount, $terminal, $confirmation
    );
    $order = (string) ($intent['ds_order'] ?? '');
    $amount = $intent['amount'] ?? null;
    // Fail closed if the SIF returns an ambiguous/sub-cent amount. This is
    // defense in depth after the signed client's own identity checks.
    if (!is_string($amount)
        || !preg_match('/^(?:0|[1-9][0-9]{0,9})\\.[0-9]{2}$/D', $amount)
        || !hash_equals($requestedAmount, $amount)
        || !preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order)) {
        throw new RuntimeException('GIFT_SIF_ORDER_INVALID');
    }
    [$euros, $cents] = explode('.', $amount, 2);
    $amountCents = (int) $euros * 100 + (int) $cents;
    if ($amountCents <= 0) {
        throw new RuntimeException('GIFT_SIF_ORDER_INVALID');
    }

    $giftReturnView = PayGiftReturnContext::remember($intent, $giftId);
    $api = new RedsysAPI();
    $api->setParameter('DS_MERCHANT_AMOUNT', $amountCents);
    $api->setParameter('DS_MERCHANT_ORDER', $order);
    $api->setParameter('DS_MERCHANT_MERCHANTCODE', $merchantCode);
    $api->setParameter('DS_MERCHANT_CURRENCY', '978');
    $api->setParameter('DS_MERCHANT_PRODUCTDESCRIPTION', 'Val regal PrisMa');
    $api->setParameter('DS_MERCHANT_TITULAR', (string) $confirmation['payer']['name']);
    $api->setParameter('DS_MERCHANT_TRANSACTIONTYPE', '0');
    $api->setParameter('DS_MERCHANT_TERMINAL', $terminal);
    $api->setParameter('DS_MERCHANT_MERCHANTURL', $callback);
    $api->setParameter('DS_MERCHANT_URLOK', PrismaPayUrls::url('/respostaOkPagamentRegal.php') . '?view=' . $giftReturnView);
    $api->setParameter('DS_MERCHANT_URLKO', PrismaPayUrls::url('/respostaKoPagamentRegal.php') . '?view=' . $giftReturnView);
    $version = 'HMAC_SHA512_V2';
    $params = $api->createMerchantParametersV2();
    $signature = $api->createMerchantSignatureV2($merchantKey);
} catch (Throwable $error) {
    error_log('UC017 gift SIF checkout denied: ' . get_class($error));
    http_response_code(409);
    if ($error instanceof RuntimeException && $error->getMessage() === 'GIFT_PAYER_STORAGE_CAPACITY') {
        exit('Ara mateix no podem processar aquest document del pagador amb targeta. No el modifiquis ni el retallis. Contacta amb secretaria per gestionar el pagament.');
    }
    exit('No es pot preparar aquest pagament de regal. Torna a la inscripció o contacta amb secretaria.');
}
?>
<!doctype html>
<html lang="ca"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Pagament del regal · PrisMa</title>
<style>
body{font:16px/1.5 Arial,sans-serif;color:#20242b;background:#f5f6f8;padding:24px}
main{max-width:640px;background:#fff;margin:auto;padding:28px;border-radius:10px}
button{font:inherit;background:#174b86;color:#fff;border:0;padding:12px 20px;border-radius:5px;cursor:pointer}
</style></head><body><main>
<h1>Pagament amb targeta</h1>
<p>Regal: <?= giftSifEscape($trusted['title']) ?></p>
<p>Import: <strong><?= giftSifEscape($amount) ?> €</strong></p>
<p>Persona que paga: <?= giftSifEscape($confirmation['payer']['name']) ?></p>
<p>Destinatari fiscal confirmat: <?= giftSifEscape($confirmation['billing']['name']) ?></p>
<p>El cobrament es confirmarà quan Redsys notifiqui el resultat al sistema. Aquesta pàgina no acredita que s'hagi pagat.</p>
<form method="post" action="<?= giftSifEscape($gateway) ?>">
<input type="hidden" name="Ds_SignatureVersion" value="<?= giftSifEscape($version) ?>">
<input type="hidden" name="Ds_MerchantParameters" value="<?= giftSifEscape($params) ?>">
<input type="hidden" name="Ds_Signature" value="<?= giftSifEscape($signature) ?>">
<button type="submit">Efectuar el pagament amb Redsys</button>
</form>
</main></body></html>

