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
require_once PrismaWebLayout::path('inc/FiscalProvinceProposal.php');
require_once PrismaWebLayout::path('GroupCheckoutToken.php');
require_once PrismaWebLayout::path('inc/GroupBillingScopeReader.php');
require_once PrismaWebLayout::path('inc/GroupBillingHandoffPolicy.php');
require_once PrismaWebLayout::path('inc/CourseBillingConfirmation.php');
require_once PrismaWebLayout::path('inc/GroupBillingConfirmation.php');
require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');

header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: strict-origin');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'; style-src 'unsafe-inline'");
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
$freshAuthorization = $_POST['fresh_authorization'] ?? null;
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
    $db = new ConnexioBBDDSTMT('READ_ONLY');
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
        exit('No podem confirmar aquest pagament de grup. Torna a la pàgina anterior o escriu a suport.informatic@prisma.cat.');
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
<title>Confirmació de facturació del grup · PrisMa</title>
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
<h1>Confirma la facturació del grup</h1>
<p><?= count($approved['group_scope']['inscription_ids']) ?> inscripcions · Import a pagar ara: <strong><?= groupBillingEscape($amount) ?> €</strong>.</p>
<p>Revisa les dades de la factura. El destinatari fiscal no és necessàriament la persona que paga. Aquesta confirmació no genera factura ni efectua un cobrament.</p>
<?php if ($billingError !== null): ?>
<p role="alert"><?= groupBillingEscape($billingError) ?></p>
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
<form autocomplete="off" method="post" action="<?= groupBillingEscape(PrismaPayUrls::url('/efectPagGrupsAuto/')) ?>">
<input type="hidden" name="idPag" value="<?= groupBillingEscape($idpag) ?>">
<input type="hidden" name="group_checkout_token" value="<?= groupBillingEscape($token) ?>">
<?php if (is_string($freshAuthorization) && preg_match('/^[a-f0-9]{64}$/D', $freshAuthorization) === 1): ?>
<input type="hidden" name="fresh_authorization" value="<?= groupBillingEscape($freshAuthorization) ?>">
<?php endif; ?>
<input type="hidden" name="importPagare" value="<?= groupBillingEscape($amount) ?>">
<input type="hidden" name="group_billing_nonce" value="<?= groupBillingEscape($nonce) ?>">
<button type="submit">Continuar a efectuar el pagament</button>
</form>
<?php else: ?>
<form autocomplete="off" data-fiscal-province-auto data-province-suggested="<?= groupBillingEscape($billingProvinceSuggested) ?>" method="post" action="<?= groupBillingEscape(PrismaPayUrls::url('/confirmarFacturacioGrup/')) ?>">
<input type="hidden" name="idPag" value="<?= groupBillingEscape($idpag) ?>">
<input type="hidden" name="group_checkout_token" value="<?= groupBillingEscape($token) ?>">
<?php if (is_string($freshAuthorization) && preg_match('/^[a-f0-9]{64}$/D', $freshAuthorization) === 1): ?>
<input type="hidden" name="fresh_authorization" value="<?= groupBillingEscape($freshAuthorization) ?>">
<?php endif; ?>
<input type="hidden" name="importPagare" value="<?= groupBillingEscape($amount) ?>">
<input type="hidden" name="billing_csrf" value="<?= groupBillingEscape($csrf) ?>">
<input type="hidden" name="confirmar_facturacio_grup" value="1">
<h2>Persona o entitat que declara efectuar el pagament</h2>
<p>Pot ser diferent del destinatari fiscal. Aquestes dades queden vinculades només a aquest rebut.</p>
<label for="payer-name">Nom i cognoms o raó social del pagador declarat</label>
<input id="payer-name" type="text" name="payer_name" required maxlength="150" value="<?= groupBillingEscape($payer['name']) ?>">
<label for="payer-document">NIF del pagador declarat</label>
<input id="payer-document" type="text" name="payer_document" required maxlength="30" value="<?= groupBillingEscape($payer['document']) ?>">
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
<label for="billing-<?= groupBillingEscape($field) ?>"><?= groupBillingEscape($label) ?></label>
<input id="billing-<?= groupBillingEscape($field) ?>" name="billing_<?= groupBillingEscape($field) ?>"
<?= $field !== 'province' ? 'required' : '' ?>
<?= $field === 'email' ? 'type="email"' : 'type="text"' ?>
maxlength="<?= $field === 'country' ? '2' : ($field === 'name' ? '120' : '180') ?>"
value="<?= groupBillingEscape($billing[$field] ?? '') ?>">
<?php endforeach; ?>
<label for="billing-email-confirmation">Confirmació del correu de facturació (escriu-lo de nou)</label>
<input id="billing-email-confirmation" name="billing_email_confirmation" type="email" required maxlength="190" autocomplete="off" value="">
<?= FiscalRecipientIdentification::fieldsHtml($billing) ?>
<p><button type="submit">Confirmar dades de facturació</button></p>
</form>
<?php endif; ?>
</main>
</body></html>
