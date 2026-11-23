<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');


require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
require_once PrismaWebLayout::path('GiftCheckoutToken.php');
require_once PrismaWebLayout::path('inc/CourseBillingConfirmation.php');
require_once PrismaWebLayout::path('inc/GiftBillingConfirmation.php');
require_once PrismaWebLayout::path('inc/GiftBillingScopeReader.php');
require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'none'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'; style-src 'unsafe-inline'");
header('Content-Type: text/html; charset=utf-8');

function giftBillingEscape(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
$payHost = strtolower((string) parse_url(PrismaPayUrls::base(), PHP_URL_HOST));
$host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
$fetchSite = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));
$origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
$allowedOrigins = [PrismaPayUrls::base()];
try { $allowedOrigins[] = PrismaPayUrls::webBase(); } catch (Throwable) {}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
    || !filter_var(getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)
    || !filter_var(getenv('SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED') ?: '0', FILTER_VALIDATE_BOOLEAN)
    || !hash_equals($payHost, $host)
    || ($fetchSite !== '' && !in_array($fetchSite, ['same-origin', 'same-site'], true))
    || ($origin !== '' && !in_array($origin, $allowedOrigins, true))) {
    http_response_code(403);
    exit('Confirmació fiscal de regal no disponible.');
}

$billingError = null;
$freshAuthorization = $_POST['fresh_authorization'] ?? null;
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
    $confirmed = ($_POST['confirmar_facturacio_regal'] ?? '') === '1';
    if ($confirmed) {
        // Typed opaque challenge: arrays never become "Array" on recovery.
        $billingCsrf = $_POST['billing_csrf'] ?? null;
        if (!is_string($billingCsrf)
            || preg_match('/^[a-f0-9]{64}$/D', $billingCsrf) !== 1) {
            throw new RuntimeException('BILLING_CONFIRMATION_STALE');
        }
        $fields = [];
        foreach (['name','nif','address','cp','city','province','country','email'] as $key) {
            if (!is_string($_POST['billing_' . $key] ?? null)) {
                throw new RuntimeException('GIFT_BILLING_FIELD_MISSING');
            }
            $fields[$key] = $_POST['billing_' . $key];
        }
        foreach (['id_type', 'id_country'] as $identityField) {
            if (array_key_exists('billing_' . $identityField, $_POST)) {
                // Malformed POST arrays are not recoverable fiscal text. Never
                // reflect them into the editable 422 confirmation form.
                if (!is_string($_POST['billing_' . $identityField])) {
                    throw new RuntimeException('BILLING_IDENTIFICATION_POST_MALFORMED');
                }
                $fields[$identityField] = $_POST['billing_' . $identityField];
            }
        }
        $result = GiftBillingConfirmation::confirm(
            $trusted, $token, $billingCsrf, $fields
        );
        $billing = $result['billing'];
        $nonce = $result['nonce'];
    } else {
        $payerName = $_POST['nom-titular'] ?? null;
        $payerDocument = $_POST['dni'] ?? $_POST['nif'] ?? null;
        if (!is_string($payerName) || !is_string($payerDocument)) {
            throw new RuntimeException('GIFT_DECLARED_PAYER_POST_MALFORMED');
        }
        $csrf = GiftBillingConfirmation::begin($trusted, $token, [
            'name' => $payerName,
            'document' => $payerDocument,
        ]);
        $billing = $trusted['billing'];
    }
} catch (Throwable $error) {
    $billingError = CourseBillingConfirmation::validationMessage($error);
    if (($confirmed ?? false) && $billingError !== null && isset($fields)) {
        // Validation did not create a nonce; retain edits and the submitted
        // challenge. A subsequent POST still passes normal CSRF/scope checks.
        $billing = $fields;
        $csrf = $billingCsrf;
        $confirmed = false;
        http_response_code(422);
    } else {
        error_log('UC017 gift billing confirmation denied: ' . get_class($error));
        http_response_code(409);
        exit('No hem pogut confirmar la facturació del regal. Torna a la pàgina de pagament.');
    }
}
?>
<!doctype html>
<html lang="ca"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Confirmació fiscal del regal · PrisMa</title>
<style>
body{font:16px/1.5 Arial,sans-serif;background:#f5f6f8;color:#20242b;margin:0;padding:24px}
main{max-width:720px;margin:auto;background:#fff;padding:28px;border-radius:10px}
label{display:block;margin:14px 0 5px;font-weight:bold}
input{box-sizing:border-box;width:100%;padding:11px;border:1px solid #9ca3af;border-radius:5px;font:inherit}
button{font:inherit;background:#174b86;color:white;border:0;border-radius:5px;padding:12px 20px;cursor:pointer}
p.info{padding:14px;background:#f2f4f7}
</style></head><body><main>
<h1>Confirma les dades de facturació del regal</h1>
<p class="info"><?= giftBillingEscape($trusted['title']) ?> · Import: <strong><?= giftBillingEscape($trusted['amount']) ?> €</strong></p>
<p>Pots corregir les dades del destinatari fiscal. La persona que paga i el destinatari de la factura poden ser diferents. Aquest pas no efectua cap cobrament.</p>
<?php if ($billingError !== null): ?>
<p role="alert"><?= giftBillingEscape($billingError) ?></p>
<?php endif; ?>
<?php if ($confirmed): ?>
<h2>Dades confirmades</h2>
<p><strong><?= giftBillingEscape($billing['name']) ?></strong> · <?= giftBillingEscape($billing['nif']) ?></p>
<?= FiscalRecipientIdentification::summaryHtml($billing) ?>
<p><?= giftBillingEscape($billing['address']) ?>, <?= giftBillingEscape($billing['cp']) ?> <?= giftBillingEscape($billing['city']) ?> (<?= giftBillingEscape($billing['country']) ?>)</p>
<?php if (trim((string) ($billing['province'] ?? '')) !== ''): ?>
  <p>Província / regió: <?= giftBillingEscape($billing['province']) ?></p>
<?php endif; ?>
<p><?= giftBillingEscape($billing['email']) ?></p>
<form method="post" action="<?= giftBillingEscape(PrismaPayUrls::url('/regal/efectuarPagamentSif/')) ?>">
<input type="hidden" name="giftToken" value="<?= giftBillingEscape($token) ?>">
<?php if (is_string($freshAuthorization) && preg_match('/^[a-f0-9]{64}$/D', $freshAuthorization) === 1): ?>
<input type="hidden" name="fresh_authorization" value="<?= giftBillingEscape($freshAuthorization) ?>">
<?php endif; ?>
<input type="hidden" name="gift_billing_nonce" value="<?= giftBillingEscape($nonce) ?>">
<button type="submit">Continuar a efectuar el pagament</button>
</form>
<?php else: ?>
<form method="post" action="<?= giftBillingEscape(PrismaPayUrls::url('/confirmarFacturacioRegal/')) ?>">
<input type="hidden" name="giftToken" value="<?= giftBillingEscape($token) ?>">
<?php if (is_string($freshAuthorization) && preg_match('/^[a-f0-9]{64}$/D', $freshAuthorization) === 1): ?>
<input type="hidden" name="fresh_authorization" value="<?= giftBillingEscape($freshAuthorization) ?>">
<?php endif; ?>
<input type="hidden" name="billing_csrf" value="<?= giftBillingEscape($csrf) ?>">
<input type="hidden" name="confirmar_facturacio_regal" value="1">
<?php foreach ([
    'name' => 'Nom i cognoms o raó social', 'nif' => 'NIF',
    'address' => 'Adreça fiscal', 'cp' => 'Codi postal',
    'city' => 'Població', 'province' => 'Província (obligatòria si país ES)',
    'country' => 'País (ISO, dues lletres)', 'email' => 'Correu de facturació',
] as $field => $label): ?>
<label for="bill-<?= giftBillingEscape($field) ?>"><?= giftBillingEscape($label) ?></label>
<input id="bill-<?= giftBillingEscape($field) ?>" name="billing_<?= giftBillingEscape($field) ?>"
<?= $field !== 'province' ? 'required' : '' ?> <?= $field === 'email' ? 'type="email"' : 'type="text"' ?>
maxlength="<?= $field === 'country' ? '2' : ($field === 'name' ? '120' : '190') ?>" value="<?= giftBillingEscape($billing[$field] ?? '') ?>">
<?php endforeach; ?>
<?= FiscalRecipientIdentification::fieldsHtml($billing) ?>
<p><button type="submit">Confirmar dades fiscals</button></p>
</form>
<?php endif; ?>
</main>
</body></html>
