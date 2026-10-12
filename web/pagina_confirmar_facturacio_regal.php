<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/PrismaPayUrls.php';
require_once __DIR__ . '/GiftCheckoutToken.php';
require_once __DIR__ . '/inc/GiftBillingScopeReader.php';
require_once __DIR__ . '/inc/CourseBillingConfirmation.php';
require_once __DIR__ . '/inc/GiftBillingConfirmation.php';
require_once __DIR__ . '/ConnexioBBDD_PreparedStatment.php';

header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'; style-src 'unsafe-inline'");
header('Content-Type: text/html; charset=utf-8');

$payHost = strtolower((string) parse_url(PrismaPayUrls::base(), PHP_URL_HOST));
$webOrigin = PrismaPayUrls::webBase();
$host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
$origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
$site = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));
$finalConfirmation = ($_POST['confirmar_facturacio_regal'] ?? '') === '1';
$validOrigin = $origin === '' || hash_equals('https://' . $payHost, $origin)
    || (!$finalConfirmation && hash_equals($webOrigin, $origin));
$validSite = $site === '' || $site === 'same-origin' || (!$finalConfirmation && $site === 'same-site');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
    || !hash_equals($payHost, $host)
    || !$validOrigin || !$validSite
    || !filter_var(getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)
    || !filter_var(getenv('SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED') ?: '0', FILTER_VALIDATE_BOOLEAN)) {
    http_response_code(403);
    exit('Aquest pas de regal només està disponible al checkout autoritzat.');
}

function giftEscape(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
try {
    $token = (string) ($_POST['giftToken'] ?? '');
    $giftId = GiftCheckoutToken::verify($token);
    $connection = new ConnexioBBDDSTMT();
    $connection->connectarBD();
    try {
        $trusted = GiftBillingScopeReader::read($connection->connexio, $giftId);
    } finally {
        $connection->desconectarBD();
    }
    if ($finalConfirmation) {
        $fields = [];
        foreach (['name','nif','address','cp','city','province','country','email'] as $field) {
            if (!is_string($_POST['billing_' . $field] ?? null)) {
                throw new RuntimeException('GIFT_BILLING_FIELD_REQUIRED');
            }
            $fields[$field] = $_POST['billing_' . $field];
        }
        $result = GiftBillingConfirmation::confirm(
            $trusted, $token, (string) ($_POST['billing_csrf'] ?? ''), $fields
        );
        $billing = $result['billing'];
        $nonce = $result['nonce'];
    } else {
        $csrf = GiftBillingConfirmation::begin($trusted, $token, [
            'name' => (string) ($_POST['nom-titular'] ?? ''),
            'document' => (string) ($_POST['dni'] ?? ''),
        ]);
        $billing = $trusted['billing'];
    }
} catch (Throwable $error) {
    error_log('Gift billing confirmation denied: ' . get_class($error));
    http_response_code(409);
    exit('No podem confirmar les dades del regal. Torna a la pàgina anterior o contacta amb secretaria.');
}
?>
<!doctype html><html lang="ca">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Confirma les dades de la factura del regal · PrisMa</title>
<style>
body{font:16px/1.5 Arial,sans-serif;margin:0;padding:22px;background:#f4f5f8;color:#252934}
main{max-width:690px;margin:auto;padding:28px;border-radius:10px;background:white}
label{display:block;margin:15px 0 4px;font-weight:600}
input{box-sizing:border-box;width:100%;padding:11px;border:1px solid #999;border-radius:5px;font:inherit}
button{margin-top:22px;border:0;border-radius:6px;padding:13px 20px;background:#19477c;color:white;cursor:pointer;font:inherit}
</style>
</head><body><main>
<h1>Confirma les dades de facturació del regal</h1>
<p>Import a pagar: <strong><?= giftEscape($trusted['gift_scope']['amount']) ?> €</strong>. Revisa les dades que apareixeran a la factura. El pagador pot ser diferent del destinatari fiscal.</p>
<p>Confirmar-les no efectua cap cobrament.</p>
<?php if ($finalConfirmation): ?>
<h2>Dades confirmades</h2>
<p><strong><?= giftEscape($billing['name']) ?></strong> · <?= giftEscape($billing['nif']) ?></p>
<p><?= giftEscape($billing['address']) ?>, <?= giftEscape($billing['cp']) ?> <?= giftEscape($billing['city']) ?> (<?= giftEscape($billing['country']) ?>)</p>
<p><?= giftEscape($billing['email']) ?></p>
<form method="post" action="<?= giftEscape(PrismaPayUrls::url('/regal/efectuarPagamentSif/')) ?>">
<input type="hidden" name="giftToken" value="<?= giftEscape($token) ?>">
<input type="hidden" name="gift_billing_nonce" value="<?= giftEscape($nonce) ?>">
<button type="submit">Continuar a efectuar el pagament</button>
</form>
<?php else: ?>
<form method="post" action="<?= giftEscape(PrismaPayUrls::url('/regal/confirmarFacturacio/')) ?>">
<input type="hidden" name="giftToken" value="<?= giftEscape($token) ?>">
<input type="hidden" name="confirmar_facturacio_regal" value="1">
<input type="hidden" name="billing_csrf" value="<?= giftEscape($csrf) ?>">
<?php foreach ([
'name' => 'Nom o raó social', 'nif' => 'NIF/CIF o identificació fiscal',
'address' => 'Adreça fiscal', 'cp' => 'Codi postal', 'city' => 'Població',
'province' => 'Província (opcional)', 'country' => 'País (ISO, dues lletres)',
'email' => 'Correu de la factura',
] as $field => $label): ?>
<label for="g-<?= giftEscape($field) ?>"><?= giftEscape($label) ?></label>
<input id="g-<?= giftEscape($field) ?>" name="billing_<?= giftEscape($field) ?>"
<?= $field === 'province' ? '' : 'required' ?>
<?= $field === 'email' ? 'type="email"' : 'type="text"' ?>
maxlength="<?= $field === 'country' ? 2 : 190 ?>"
value="<?= giftEscape($billing[$field] ?? '') ?>">
<?php endforeach; ?>
<button type="submit">Confirmar dades de facturació</button>
</form>
<?php endif; ?>
</main></body></html>
