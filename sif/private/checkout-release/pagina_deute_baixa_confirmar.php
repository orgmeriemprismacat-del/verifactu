<?php

declare(strict_types=1);
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');


require_once PrismaWebLayout::path('WithdrawnDebtPaySession.php');
require_once PrismaWebLayout::path('SifWithdrawnDebtCheckoutClient.php');
require_once PrismaWebLayout::path('inc/apiRedsys.php');
require_once PrismaWebLayout::path('inc/CourseRedsysGatewayGuard.php');
require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');

header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Content-Type: text/html; charset=utf-8');

try {
    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
        throw new RuntimeException('Only explicit PAY confirmation may create a new Redsys order');
    }
    WithdrawnDebtPaySession::start();
    WithdrawnDebtPaySession::requireSameOrigin();
    $token = WithdrawnDebtPaySession::token();
    $csrf = $_POST['csrf_token'] ?? null;
    if (!is_string($csrf) || !hash_equals(WithdrawnDebtPaySession::csrf(), $csrf)
        || ($_POST['confirm_billing'] ?? null) !== '1'
    ) {
        throw new RuntimeException('Withdrawn-debt billing confirmation is missing or expired');
    }
    $payerName = $_POST['payer_name'] ?? null;
    $payerDocument = $_POST['payer_document'] ?? null;
    if (!is_string($payerName) || !is_string($payerDocument)
        || strlen($payerName) > 150 || strlen($payerDocument) > 20
    ) {
        throw new RuntimeException('Withdrawn-debt payer declaration is invalid');
    }
    // Qualify local configuration BEFORE asking SIF to reserve a DS_ORDER.
    // The existing withdrawn-debt client and SIF retain their own DEV/TEST
    // gates; never use the exceptional CURS live diagnostic selector here.
    if (!in_array(getenv('SIF_ENV'), ['development', 'test'], true)
        || getenv('SIF_WITHDRAWAL_DEBT_PUBLIC_ENABLED') !== '1'
    ) {
        throw new RuntimeException('Withdrawn-debt PAY is not enabled');
    }
    $configuredGateway = trim((string) getenv('REDSYS_GATEWAY_URL'));
    $gatewayHost = strtolower(trim((string) getenv('SIF_REDSYS_EXPECTED_GATEWAY_HOST')));
    if ($configuredGateway === '' || $gatewayHost === '') {
        throw new RuntimeException('Withdrawn-debt Redsys gateway is not explicitly configured');
    }
    $gatewayUrl = CourseRedsysGatewayGuard::fromEnvironment();
    $expectedPayHost = strtolower(trim((string) getenv('SIF_REDSYS_EXPECTED_PAY_HOST')));
    if (!hash_equals((string) parse_url(PrismaPayUrls::base(), PHP_URL_HOST), $expectedPayHost)) {
        throw new RuntimeException('Withdrawn-debt PAY origin does not match the runtime');
    }
    $callback = PrismaPayUrls::assertSignedRedsysCallbackUrl(
        trim((string) getenv('SIF_REDSYS_CALLBACK_URL'))
    );
    $returnOk = PrismaPayUrls::url('/respostaOkPagamentAutomatic.php');
    $returnKo = PrismaPayUrls::url('/respostaKoPagamentAutomatic.php');
    $merchant = trim((string) getenv('REDSYS_MERCHANT_CODE'));
    $key = trim((string) getenv('REDSYS_MERCHANT_KEY'));
    $configuredTerminal = trim((string) getenv('REDSYS_TERMINAL'));
    if ($merchant === '' || $key === '' || !preg_match('/^[0-9]{1,3}$/D', $configuredTerminal)) {
        throw new RuntimeException('Withdrawn-debt Redsys merchant configuration is incomplete');
    }
    $result = (new SifWithdrawnDebtCheckoutClient())->start(
        $token, WithdrawnDebtPaySession::billingHash(),
        $payerName, $payerDocument
    );
    $order = (string) ($result['ds_order'] ?? '');
    $amount = (string) ($result['amount'] ?? '');
    $terminal = (string) ($result['terminal'] ?? '');
    if (!preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order)
        || !preg_match('/^(?:0|[1-9]\d{0,9})\.\d{2}$/D', $amount)
        || !preg_match('/^[0-9]{1,3}$/D', $terminal)
        || ($result['ok'] ?? null) !== true
    ) {
        throw new RuntimeException('The original-course SIF bank authorization is incomplete');
    }

    if (!hash_equals($configuredTerminal, $terminal)) {
        throw new RuntimeException('Redsys merchant configuration does not match SIF intent');
    }
    [$euros, $decimals] = explode('.', $amount, 2);
    $minor = (int) $euros * 100 + (int) $decimals;
    if ($minor <= 0) {
        throw new RuntimeException('Invalid Redsys amount');
    }

    $api = new RedsysAPI();
    foreach ([
        'DS_MERCHANT_AMOUNT' => $minor,
        'DS_MERCHANT_ORDER' => $order,
        'DS_MERCHANT_MERCHANTCODE' => $merchant,
        'DS_MERCHANT_CURRENCY' => '978',
        'DS_MERCHANT_TRANSACTIONTYPE' => '0',
        'DS_MERCHANT_TERMINAL' => $terminal,
        'DS_MERCHANT_MERCHANTURL' => $callback,
        'DS_MERCHANT_URLOK' => $returnOk,
        'DS_MERCHANT_URLKO' => $returnKo,
        'DS_MERCHANT_PRODUCTDESCRIPTION' => 'Pagament pendent curs original',
        'DS_MERCHANT_MERCHANTDATA' => 'UC006WITHDRAWN',
    ] as $name => $value) {
        $api->setParameter($name, $value);
    }
    $params = $api->createMerchantParametersV2();
    $signature = $api->createMerchantSignatureV2($key);
} catch (Throwable $e) {
    error_log('Withdrawn-debt payment request rejected: ' . get_class($e));
    http_response_code(409);
    echo 'Aquest cobrament no està disponible. Contacta amb secretaria.';
    return;
}
$esc = static fn(mixed $value): string =>
    htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html>
<html lang="ca">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Pagament segur del curs original · PrisMa</title>
<style>
body{font-family:system-ui,sans-serif;max-width:640px;margin:2rem auto;padding:1.2rem;line-height:1.5}
button{background:#254e91;color:#fff;border:0;padding:1rem;border-radius:6px;font:inherit}
</style>
</head>
<body>
<main>
<h1>Efectuar pagament segur</h1>
<p><strong>Import confirmat:</strong> <?= $esc($amount) ?> €</p>
<p>Aquest cobrament correspon a la factura original del curs del qual es va registrar la baixa. No reactiva la matrícula ni emet una nova factura.</p>
<p>El cobrament només es considera confirmat després de la notificació signada de Redsys al SIF.</p>
<form action="<?= $esc($gatewayUrl) ?>" method="post">
<input type="hidden" name="Ds_SignatureVersion" value="HMAC_SHA512_V2">
<input type="hidden" name="Ds_MerchantParameters" value="<?= $esc($params) ?>">
<input type="hidden" name="Ds_Signature" value="<?= $esc($signature) ?>">
<button type="submit">Confirmar i accedir a Redsys</button>
</form>
</main>
</body>
</html>
