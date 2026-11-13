<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');


require_once PrismaWebLayout::path('inc/RecipientScopedCheckout.php');
if (RecipientScopedCheckout::enabled()) {
    $recipientCheckoutSource = 'GRUP';
    require PrismaWebLayout::path('pagina_confirmar_facturacio_receptor.php');
    return;
}

require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
require_once PrismaWebLayout::path('GroupCheckoutToken.php');
require_once PrismaWebLayout::path('inc/GroupBillingScopeReader.php');
require_once PrismaWebLayout::path('inc/GroupBillingHandoffPolicy.php');
require_once PrismaWebLayout::path('inc/CourseBillingConfirmation.php');
require_once PrismaWebLayout::path('inc/GroupBillingConfirmation.php');
require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');

header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
$checkoutWebBase = '';
try { $checkoutWebBase = PrismaPayUrls::webBase(); } catch (Throwable) { /* PAY TEST has no WEB frontend. */ }
header("Content-Security-Policy: default-src 'none'; img-src 'self'" . ($checkoutWebBase !== '' ? ' ' . $checkoutWebBase : '') . "; form-action 'self'; base-uri 'none'; frame-ancestors 'none'; style-src 'unsafe-inline'");
header('Content-Type: text/html; charset=utf-8');

if (!filter_var(getenv('SIF_REDSYS_GROUP_CUTOVER_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)) {
    http_response_code(403);
    exit('Confirmació de facturació de grup no disponible.');
}
// The first handoff originates on WEB of this environment; the following
// CSRF-protected confirmation originates only on PAY. Neither admits a
// foreign or cross-environment browser origin.
$confirmationAttempt = array_key_exists('billing_csrf', $_POST)
    || array_key_exists('confirmar_facturacio_grup', $_POST);
$confirmationActionValid = ($_POST['confirmar_facturacio_grup'] ?? null) === '1';
try {
    // A challenge or action key denotes PAY stage 2 even when malformed.
    // Authenticate that stricter origin here; validate the raw action only
    // after session/CSRF/scope authentication in the confirmation owner.
    $confirmed = GroupBillingHandoffPolicy::assertPost(
        $_SERVER, $confirmationAttempt ? '1' : null
    );
} catch (RuntimeException $error) {
    http_response_code(403);
    exit('Confirmació de facturació de grup no disponible.');
}
function groupBillingEscape(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
$billingError = null;
try {
    $token = GroupBillingHandoffPolicy::formString($_POST, 'group_checkout_token', 256);
    $identity = GroupCheckoutToken::verify($token);
    $idpag = GroupBillingHandoffPolicy::formString($_POST, 'idPag', 20);
    if ($idpag !== (string) $identity['idpag']) {
        throw new RuntimeException('GROUP_BILLING_IDPAG_MISMATCH');
    }
    $raw = trim(str_replace(',', '.',
        GroupBillingHandoffPolicy::formString($_POST, 'importPagare', 32)));
    if (!preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $raw)) {
        throw new RuntimeException('GROUP_BILLING_AMOUNT_INVALID');
    }
    [$whole, $decimal] = array_pad(explode('.', $raw, 2), 2, '');
    $amount = $whole . '.' . str_pad($decimal, 2, '0');
    $db = new ConnexioBBDDSTMT();
    $db->connectarBD();
    try {
        $approved = GroupBillingScopeReader::read($db->connexio, $identity['idpag'], $amount);
    } finally {
        $db->desconectarBD();
    }
    // GroupBillingHandoffPolicy validated the origin/stage before WEB SQL;
    // session CSRF and fiscal scope are authenticated by the owner below.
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
        // Pass untrusted field types to the owner. A valid CSRF correction
        // revokes the prior nonce before fiscal/payer/action validation;
        // only all-string input can be reflected in an editable 422 response.
        $result = GroupBillingConfirmation::confirm(
            $approved, $token, $billingCsrf, $input, $declaredPayer,
            $confirmationActionValid
        );
        $billing = $result['billing'];
        $payer = $result['payer'];
        $nonce = $result['nonce'];
    } else {
        // WEB sends the editable payer document as nif, not participant DNI.
        $payer = GroupBillingHandoffPolicy::declaredPayer($_POST, $approved['billing']);
        $csrf = GroupBillingConfirmation::begin($approved, $token, $payer);
        $billing = $approved['billing'];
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
        error_log('Group billing confirmation denied: ' . get_class($error));
        http_response_code(409);
        exit('No podem confirmar aquest pagament de grup. Torna a la pàgina anterior o contacta amb secretaria.');
    }
}
?>
<!doctype html>
<html lang="ca"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow,noarchive">
<meta name="referrer" content="no-referrer">
<title>Confirmació de facturació del grup · PrisMa</title>
<style>
:root{color-scheme:light}
*{box-sizing:border-box}
body{margin:0;background:#f5f7fa;color:#273442;font:16px/1.6 Arial,system-ui,sans-serif}
.prisma-billing-header{background:#496baa;color:#fff}
.prisma-billing-header .inner{max-width:1140px;margin:auto;padding:17px 18px;display:flex;align-items:center;justify-content:space-between;gap:18px;min-height:80px}
.prisma-billing-header a{color:#fff;text-decoration:none;font-weight:700}
.prisma-billing-header img{display:block;width:139px;max-width:100%;height:auto}
.prisma-billing-header span{font-size:.96rem;font-weight:600;text-align:right}
.prisma-billing-main{max-width:790px;margin:32px auto 56px;padding:30px 34px;border-radius:9px;background:#fff;box-shadow:0 5px 24px rgba(17,44,81,.07)}
.prisma-billing-steps{font-size:.86rem;color:#52647b;margin-bottom:17px}
.prisma-billing-steps strong{color:#345892}
h1{font-size:1.75rem;line-height:1.24;color:#27436f;margin:0 0 17px}
h2{font-size:1.14rem;color:#27436f;margin:25px 0 11px}
p{margin:0 0 15px}
label{display:block;margin:13px 0 4px;font-weight:600}
input:not([type=checkbox]):not([type=hidden]){display:block;box-sizing:border-box;width:100%;padding:11px;border:1px solid #a4aeba;border-radius:5px;font:inherit;color:#273442;background:#fff}
input:focus-visible,button:focus-visible,a:focus-visible{outline:3px solid #4973b5;outline-offset:3px}
button{display:inline-block;max-width:100%;padding:12px 20px;border:0;border-radius:4px;background:#496baa;color:#fff;font:inherit;font-weight:600;cursor:pointer}
button:hover{background:#365790}
.prisma-billing-legal{margin:24px 0 20px;padding:17px 18px;border-left:4px solid #496baa;border-radius:4px;background:#f2f5fa}
.prisma-billing-legal h2{margin:0 0 7px;font-size:1.05rem}
.prisma-billing-legal p{margin:0}
.prisma-billing-alert{margin:15px 0;padding:13px 16px;border:1px solid #b84838;border-radius:5px;background:#fff2ef}
.prisma-billing-footer{background:#f7f8fa;color:#505c6c;padding:23px 15px;text-align:center;font-size:.89rem}
.prisma-billing-footer a{color:#496baa;text-decoration:underline}
.prisma-billing-main fieldset{margin:19px 0;padding:15px 18px;border:1px solid #d6dfe9;border-radius:6px}
.prisma-billing-main legend{color:#27436f;font-weight:700}
.prisma-billing-main small{font-weight:400}
.prisma-billing-main input[type=checkbox]{margin-right:9px}
.prisma-billing-main ul{padding-left:22px}
@media(max-width:760px){.prisma-billing-main{margin:18px 12px 30px;padding:22px 16px}.prisma-billing-header .inner{padding:14px 16px;gap:12px}h1{font-size:1.45rem}}
</style></head>
<body>
<header class="prisma-billing-header" aria-label="Capçalera de PrisMa"><div class="inner">
<?php if ($checkoutWebBase !== ''): ?>
<a href="<?= htmlspecialchars($checkoutWebBase, ENT_QUOTES, 'UTF-8') ?>/" aria-label="Anar al web de PrisMa"><img src="<?= htmlspecialchars($checkoutWebBase, ENT_QUOTES, 'UTF-8') ?>/img/logo-prisma-light.png" alt="PrisMa"></a>
<?php else: ?><strong>PrisMa</strong><?php endif; ?>
<span>Facturació i pagament</span>
</div></header>
<main class="prisma-billing-main" role="main">
<div class="prisma-billing-steps">Inscripció &rsaquo; <strong>Dades de facturació</strong> &rsaquo; Pagament</div>
<h1>Confirma la facturació del grup</h1>
<p><?= count($approved['group_scope']['inscription_ids']) ?> inscripcions · Import a pagar ara: <strong><?= groupBillingEscape($amount) ?> €</strong>.</p>
<p>Revisa les dades de la factura. El destinatari fiscal no és necessàriament la persona que paga. Aquesta confirmació no genera factura ni efectua un cobrament.</p>
<?php if ($billingError !== null): ?>
<p role="alert" class="prisma-billing-alert"><?= groupBillingEscape($billingError) ?></p>
<?php endif; ?>
<?php if ($confirmed): ?>
<h2>Pagador declarat d'aquest rebut</h2>
<p><strong><?= groupBillingEscape($payer['name']) ?></strong> — <?= groupBillingEscape($payer['document']) ?></p>
<p>És una declaració al checkout, no una comprovació del titular de la targeta.</p>
<h2>Dades fiscals confirmades</h2>
<p><strong><?= groupBillingEscape($billing['name']) ?></strong> — <?= groupBillingEscape($billing['nif']) ?></p>
<?= FiscalRecipientIdentification::summaryHtml($billing) ?>
<p><?= groupBillingEscape($billing['address']) ?>, <?= groupBillingEscape($billing['cp']) ?> <?= groupBillingEscape($billing['city']) ?> (<?= groupBillingEscape($billing['country']) ?>)</p>
<?php if (trim((string) ($billing['province'] ?? '')) !== ''): ?>
  <p>Província / regió: <?= groupBillingEscape($billing['province']) ?></p>
<?php endif; ?>
<p><?= groupBillingEscape($billing['email']) ?></p>
<form method="post" action="<?= groupBillingEscape(PrismaPayUrls::url('/efectPagGrupsAuto/')) ?>">
<input type="hidden" name="idPag" value="<?= groupBillingEscape($idpag) ?>">
<input type="hidden" name="group_checkout_token" value="<?= groupBillingEscape($token) ?>">
<input type="hidden" name="importPagare" value="<?= groupBillingEscape($amount) ?>">
<input type="hidden" name="group_billing_nonce" value="<?= groupBillingEscape($nonce) ?>">
<button type="submit">Confirmar i continuar al pagament segur</button>
</form>
<?php else: ?>
<form method="post" action="<?= groupBillingEscape(PrismaPayUrls::url('/confirmarFacturacioGrup/')) ?>">
<input type="hidden" name="idPag" value="<?= groupBillingEscape($idpag) ?>">
<input type="hidden" name="group_checkout_token" value="<?= groupBillingEscape($token) ?>">
<input type="hidden" name="importPagare" value="<?= groupBillingEscape($amount) ?>">
<input type="hidden" name="billing_csrf" value="<?= groupBillingEscape($csrf) ?>">
<input type="hidden" name="confirmar_facturacio_grup" value="1">
<h2>Persona o entitat que declara efectuar el pagament</h2>
<p>Pot ser diferent del destinatari fiscal. Aquestes dades queden vinculades només a aquest rebut.</p>
<label for="payer-name">Nom i cognoms o raó social del pagador declarat</label>
<input id="payer-name" type="text" name="payer_name" required maxlength="150" value="<?= groupBillingEscape($payer['name']) ?>">
<label for="payer-document">NIF/CIF o document del pagador declarat</label>
<input id="payer-document" type="text" name="payer_document" required maxlength="30" value="<?= groupBillingEscape($payer['document']) ?>">
<h2>Destinatari fiscal de la factura</h2>
<?php
$labels = [
    'name' => 'Nom i cognoms o raó social', 'nif' => 'NIF/CIF',
    'address' => 'Adreça fiscal', 'cp' => 'Codi postal',
    'city' => 'Població', 'province' => 'Província (obligatòria si país ES)',
    'country' => 'País (ISO, dues lletres)', 'email' => 'Correu de facturació',
];
foreach ($labels as $field => $label):
?>
<label for="billing-<?= groupBillingEscape($field) ?>"><?= groupBillingEscape($label) ?></label>
<input id="billing-<?= groupBillingEscape($field) ?>" name="billing_<?= groupBillingEscape($field) ?>"
<?= $field !== 'province' ? 'required' : '' ?>
<?= $field === 'email' ? 'type="email"' : 'type="text"' ?>
maxlength="<?= $field === 'country' ? '2' : ($field === 'name' ? '120' : '180') ?>"
value="<?= groupBillingEscape($billing[$field] ?? '') ?>">
<?php endforeach; ?>
<?= FiscalRecipientIdentification::fieldsHtml($billing) ?>
<section class="prisma-billing-legal" role="note">
<h2>Important: revisa les dades de facturació abans de continuar</h2>
<p>Quan s'emet una factura no es poden modificar directament el número, la data o el destinatari. Si has de facturar a una empresa, centre o entitat diferent, indica-ho abans de continuar. Les correccions posteriors, quan corresponguin, es tramiten mitjançant una factura rectificativa.</p>
</section><p><button type="submit">Confirmar dades de facturació</button></p>
</form>
<?php endif; ?>
</main>
<footer class="prisma-billing-footer">PrisMa
<?php if ($checkoutWebBase !== ''): ?> · <a href="<?= htmlspecialchars(PrismaPayUrls::webUrl('/avis-legal'), ENT_QUOTES, 'UTF-8') ?>">Avís legal</a> ·
<a href="<?= htmlspecialchars(PrismaPayUrls::webUrl('/politica-privacitat'), ENT_QUOTES, 'UTF-8') ?>">Privacitat</a> ·
<a href="<?= htmlspecialchars(PrismaPayUrls::webUrl('/contacte'), ENT_QUOTES, 'UTF-8') ?>">Contacte</a><?php endif; ?>
</footer>
</body></html>
