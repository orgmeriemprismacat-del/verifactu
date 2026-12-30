<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');


require_once PrismaWebLayout::path('inc/RecipientScopedCheckout.php');
if (RecipientScopedCheckout::enabled()) {
    $recipientCheckoutSource = 'PACK';
    require PrismaWebLayout::path('pagina_confirmar_facturacio_receptor.php');
    return;
}

require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
require_once PrismaWebLayout::path('inc/FiscalProvinceProposal.php');
require_once PrismaWebLayout::path('PackCheckoutToken.php');
require_once PrismaWebLayout::path('inc/PackBillingScope.php');
require_once PrismaWebLayout::path('inc/PackPaymentGate.php');
require_once PrismaWebLayout::path('inc/FiscalRecipientIdentification.php');
require_once PrismaWebLayout::path('inc/CourseBillingConfirmation.php');
require_once PrismaWebLayout::path('inc/PackBillingConfirmation.php');
require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');

header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'; style-src 'unsafe-inline'");
header('Content-Type: text/html; charset=utf-8');

$expectedHost = strtolower((string) parse_url(PrismaPayUrls::base(), PHP_URL_HOST));
$host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
$origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
$fetchSite = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));
$allowedOrigins = [PrismaPayUrls::base()];
try { $allowedOrigins[] = PrismaPayUrls::webBase(); } catch (Throwable) {}
if (!filter_var(getenv('SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)
    || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
    || !hash_equals($expectedHost, $host)
    || ($origin !== '' && !in_array($origin, $allowedOrigins, true))
    || ($fetchSite !== '' && !in_array($fetchSite, ['same-origin', 'same-site'], true))) {
    http_response_code(403);
    exit('Confirmació de facturació de pack no disponible.');
}
function packBillingEscape(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
$billingError = null;
$freshAuthorization = $_POST['fresh_authorization'] ?? null;
try {
    // Reject PHP array-valued form keys before casts, HMAC, DB or session.
    $token = $_POST['pack_checkout_token'] ?? null;
    $idpag = $_POST['idPag'] ?? null;
    $phase = $_POST['confirmar_facturacio_pack'] ?? null;
    $confirmed = array_key_exists('billing_csrf', $_POST)
        || array_key_exists('confirmar_facturacio_pack', $_POST);
    $confirmationActionValid = $phase === '1';
    if (!is_string($token) || !is_string($idpag)) {
        throw new RuntimeException('PACK_BILLING_POST_MALFORMED');
    }
    $identity = PackCheckoutToken::verify($token);
    if ($idpag !== (string) $identity['idpag']) {
        throw new RuntimeException('PACK_BILLING_IDPAG_MISMATCH');
    }
    // Each step repeats the DB authorization. Browser amount and document
    // may be carried for compatibility, but are never trusted.
    $posted = $_POST;
    if (!isset($posted['dni']) && is_string($posted['nif'] ?? null)) {
        $posted['dni'] = $posted['nif'];
    }
    if ((!$confirmed && array_key_exists('nom-titular', $posted)
            && !is_string($posted['nom-titular']))
        || !is_string($posted['dni'] ?? null)) {
        throw new RuntimeException('PACK_DECLARED_PAYER_POST_MALFORMED');
    }
    $db = new ConnexioBBDDSTMT('READ_ONLY');
    $db->connectarBD();
    try {
        $approved = PackPaymentGate::assertCanPrepare($db->connexio, $posted);
        $verifiedScope = PackBillingScope::fromApproved($approved);
    } finally {
        $db->desconectarBD();
    }
    $amount = $verifiedScope['amount'];
    $sourceDni = (string) $posted['dni'];
    if ($confirmed) {
        // Typed opaque challenge: arrays never become "Array" on recovery.
        $billingCsrf = $_POST['billing_csrf'] ?? null;
        if (!is_string($billingCsrf)
            || preg_match('/^[a-f0-9]{64}$/D', $billingCsrf) !== 1) {
            throw new RuntimeException('BILLING_CONFIRMATION_STALE');
        }
        $input = [];
        $billingInputRecoverable = true;
        foreach (['name','nif','address','cp','city','province','country','email'] as $field) {
            $input[$field] = $_POST['billing_' . $field] ?? null;
            $billingInputRecoverable = $billingInputRecoverable && is_string($input[$field]);
        }
        $input['email_confirmation'] = $_POST['billing_email_confirmation'] ?? null;
        foreach (['id_type', 'id_country'] as $identityField) {
            if (array_key_exists('billing_' . $identityField, $_POST)) {
                $input[$identityField] = $_POST['billing_' . $identityField];
                $billingInputRecoverable = $billingInputRecoverable
                    && is_string($input[$identityField]);
            }
        }
        $declaredPayer = [
            'name' => $_POST['payer_name'] ?? null,
            'document' => $_POST['payer_document'] ?? null,
        ];
        $billingInputRecoverable = $billingInputRecoverable
            && is_string($declaredPayer['name']) && is_string($declaredPayer['document']);
        // Keep the existing #1006 session/nonce owner. It authenticates first,
        // revokes old consent, then validates the raw fiscal/payer/action data.
        $result = PackBillingConfirmation::confirm(
            $verifiedScope, $token, $billingCsrf, $input, $declaredPayer,
            $confirmationActionValid
        );
        $billing = $result['billing'];
        $payer = $result['payer'];
        $nonce = $result['nonce'];
    } else {
        $payer = [
            'name' => trim((string) ($_POST['nom-titular'] ?? '')) ?: (string) $verifiedScope['billing']['name'],
            'document' => $sourceDni,
        ];
        if (preg_match('/[^\p{Z}\p{C}]/u', (string) $payer['name']) !== 1) {
            throw new RuntimeException('PACK_DECLARED_PAYER_INVALID');
        }
        $csrf = PackBillingConfirmation::begin($verifiedScope, $token, $payer);
        $billing = $verifiedScope['billing'];
    }
} catch (Throwable $error) {
    $billingError = CourseBillingConfirmation::validationMessage($error);
    if (($confirmed ?? false) && $billingError !== null && isset($input)
        && ($confirmationActionValid ?? false) && ($billingInputRecoverable ?? false)) {
        // Validation did not create a nonce; retain edits and the submitted
        // challenge. A subsequent POST still passes normal CSRF/scope checks.
        $billing = $input;
        $csrf = $billingCsrf;
        $confirmed = false;
        $payer = [
            'name' => (string) ($_POST['payer_name'] ?? ''),
            'document' => (string) ($_POST['payer_document'] ?? ''),
        ];
        http_response_code(422);
    } else {
        error_log('PACK billing confirmation denied: ' . get_class($error));
        http_response_code(409);
        exit('No podem confirmar aquest pagament de pack. Torna a la pàgina anterior o escriu a suport.informatic@prisma.cat.');
    }
}
// Only the editable, unsigned draft is prefilled; never change a review or replay.
$billingProvinceSuggested = '';
if (!$confirmed) {
    $billingProvinceSuggested = FiscalProvinceProposal::missing($billing);
    $billing = FiscalProvinceProposal::editableDraft($billing);
}
?>
<!doctype html>
<html lang="ca"><head>
    <script defer src="/js1619773569/prisma-autocomplete-off.js?ver=20261121"></script>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Confirmació de facturació del pack · PrisMa</title>
<style>
body{margin:0;padding:24px;background:#f5f6f8;font:16px/1.5 Arial,sans-serif;color:#20242b}
main{max-width:720px;margin:auto;padding:30px;border-radius:10px;background:white}
input{box-sizing:border-box;width:100%;padding:11px;border:1px solid #959dad;border-radius:5px;font:inherit}
label{display:block;margin:12px 0 4px;font-weight:bold}
button{border:0;border-radius:5px;padding:12px 20px;background:#174b86;color:white;font:inherit;cursor:pointer}
.row{display:grid;grid-template-columns:1fr 1fr;gap:14px}
@media(max-width:600px){.row{display:block}main{padding:18px}}
</style><script defer src="/js1619773569/prisma-fiscal-province.js?ver=20261230b"></script><script defer src="/js1619773569/prisma-email-reentry.js?ver=20261120"></script>
</head><body><main>
<h1>Confirma la facturació del pack</h1>
<p><?= count($verifiedScope['pack_scope']['inscription_ids']) ?> inscripcions · Import a pagar ara: <strong><?= packBillingEscape($amount) ?> €</strong>.</p>
<p>Revisa les dades de la factura del PACK. Si les inscripcions exigeixen receptors fiscals diferents, cal fer pagaments separats per receptor. Aquest cobrament conjunt queda bloquejat fins que es puguin preparar les fraccions corresponents. El destinatari fiscal no és necessàriament la persona que paga. Aquesta confirmació no genera factura ni efectua un cobrament.</p>
<?php if ($billingError !== null): ?>
<p role="alert"><?= packBillingEscape($billingError) ?></p>
<?php endif; ?>
<?php if ($confirmed): ?>
<h2>Pagador declarat d'aquest rebut</h2>
<p><strong><?= packBillingEscape($payer['name']) ?></strong> — <?= packBillingEscape($payer['document']) ?></p>
<p>És una declaració al checkout, no una comprovació del titular de la targeta.</p>
<h2>Dades fiscals confirmades</h2>
<p><strong><?= packBillingEscape($billing['name']) ?></strong> — <?= packBillingEscape($billing['nif']) ?></p>
<?= FiscalRecipientIdentification::summaryHtml($billing) ?>
<p><?= packBillingEscape($billing['address']) ?>, <?= packBillingEscape($billing['cp']) ?> <?= packBillingEscape($billing['city']) ?> (<?= packBillingEscape($billing['country']) ?>)</p>
<?php if (trim((string) ($billing['province'] ?? '')) !== ''): ?>
  <p>Província / regió: <?= packBillingEscape($billing['province']) ?></p>
<?php endif; ?>
<p><?= packBillingEscape($billing['email']) ?></p>
<form autocomplete="off" method="post" action="<?= packBillingEscape(PrismaPayUrls::url('/efectPagGrupsAuto/')) ?>">
<input type="hidden" name="idPag" value="<?= packBillingEscape($idpag) ?>">
<input type="hidden" name="dni" value="<?= packBillingEscape($sourceDni) ?>">
<input type="hidden" name="pack_checkout_token" value="<?= packBillingEscape($token) ?>">
<?php if (is_string($freshAuthorization) && preg_match('/^[a-f0-9]{64}$/D', $freshAuthorization) === 1): ?>
<input type="hidden" name="fresh_authorization" value="<?= packBillingEscape($freshAuthorization) ?>">
<?php endif; ?>
<input type="hidden" name="importPagare" value="<?= packBillingEscape($amount) ?>">
<input type="hidden" name="pack_billing_nonce" value="<?= packBillingEscape($nonce) ?>">
<button type="submit">Continuar a efectuar el pagament</button>
</form>
<?php else: ?>
<form autocomplete="off" data-fiscal-province-auto data-province-suggested="<?= packBillingEscape($billingProvinceSuggested) ?>" method="post" action="<?= packBillingEscape(PrismaPayUrls::url('/confirmarFacturacioPack/')) ?>">
<input type="hidden" name="idPag" value="<?= packBillingEscape($idpag) ?>">
<input type="hidden" name="dni" value="<?= packBillingEscape($sourceDni) ?>">
<input type="hidden" name="pack_checkout_token" value="<?= packBillingEscape($token) ?>">
<?php if (is_string($freshAuthorization) && preg_match('/^[a-f0-9]{64}$/D', $freshAuthorization) === 1): ?>
<input type="hidden" name="fresh_authorization" value="<?= packBillingEscape($freshAuthorization) ?>">
<?php endif; ?>
<input type="hidden" name="importPagare" value="<?= packBillingEscape($amount) ?>">
<input type="hidden" name="billing_csrf" value="<?= packBillingEscape($csrf) ?>">
<input type="hidden" name="confirmar_facturacio_pack" value="1">
<h2>Persona o entitat que declara efectuar el pagament</h2>
<p>Pot ser diferent del destinatari fiscal. Aquestes dades queden vinculades només a aquest rebut.</p>
<label for="payer-name">Nom i cognoms o raó social del pagador declarat</label>
<input id="payer-name" type="text" name="payer_name" required maxlength="150" value="<?= packBillingEscape($payer['name']) ?>">
<label for="payer-document">NIF del pagador declarat</label>
<input id="payer-document" type="text" name="payer_document" required maxlength="30" value="<?= packBillingEscape($payer['document']) ?>">
<h2>Destinatari fiscal de la factura</h2>
<?php
$labels = [
    'name' => 'Nom i cognoms o raó social', 'nif' => 'NIF',
    'address' => 'Adreça fiscal', 'cp' => 'Codi postal',
    'city' => 'Població', 'province' => 'Província (obligatòria si país ES)',
    'country' => 'País (ISO, dues lletres)', 'email' => 'Correu de facturació',
];
foreach ($labels as $field => $label):
?>
<label for="billing-<?= packBillingEscape($field) ?>"><?= packBillingEscape($label) ?></label>
<input id="billing-<?= packBillingEscape($field) ?>" name="billing_<?= packBillingEscape($field) ?>"
<?= $field !== 'province' ? 'required' : '' ?>
<?= $field === 'email' ? 'type="email"' : 'type="text"' ?>
maxlength="<?= $field === 'country' ? '2' : ($field === 'name' ? '120' : '180') ?>"
value="<?= packBillingEscape($billing[$field] ?? '') ?>">
<?php endforeach; ?>
<label for="billing-email-confirmation">Confirmació del correu de facturació (escriu-lo de nou)</label>
<input id="billing-email-confirmation" name="billing_email_confirmation" type="email" required maxlength="190" autocomplete="off" value="">
<?= FiscalRecipientIdentification::fieldsHtml($billing) ?>
<p><button type="submit">Confirmar dades de facturació</button></p>
</form>
<?php endif; ?>
</main>
</body></html>
