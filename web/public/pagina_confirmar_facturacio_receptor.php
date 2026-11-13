<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');


require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
require_once PrismaWebLayout::path('inc/RecipientScopedCheckout.php');
require_once PrismaWebLayout::path('inc/RecipientScopedBillingConfirmation.php');
require_once PrismaWebLayout::path('inc/RecipientScopedReturnContext.php');
require_once PrismaWebLayout::path('inc/SifRecipientPaymentIntentClient.php');
require_once PrismaWebLayout::path('inc/FiscalRecipientIdentification.php');

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer'); header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
$checkoutWebBase = '';
try { $checkoutWebBase = PrismaPayUrls::webBase(); } catch (Throwable) { /* PAY TEST has no WEB frontend. */ }
header("Content-Security-Policy: default-src 'none'; img-src 'self'" . ($checkoutWebBase !== '' ? ' ' . $checkoutWebBase : '') . "; form-action 'self'; base-uri 'none'; frame-ancestors 'none'; style-src 'unsafe-inline'");

$sourceType = $recipientCheckoutSource ?? null;
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$fetchSite = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
$sameOriginOpaque = $origin === 'null' && $fetchSite === 'same-origin';
$origins = [PrismaPayUrls::base()];
try { $origins[] = PrismaPayUrls::webBase(); } catch (Throwable) {}
if (!RecipientScopedCheckout::enabled() || !in_array($sourceType, ['PACK', 'GRUP'], true)
    || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
    || ($_SERVER['HTTP_HOST'] ?? '') !== parse_url(PrismaPayUrls::base(), PHP_URL_HOST)
    || !is_string($origin) || ($origin !== '' && !in_array($origin, $origins, true) && !$sameOriginOpaque)
    || !is_string($fetchSite) || ($fetchSite !== '' && !in_array($fetchSite, ['same-origin', 'same-site'], true))) {
    http_response_code(403); exit('Aquest pagament no està disponible.');
}
$tokenField = $sourceType === 'PACK' ? 'pack_checkout_token' : 'group_checkout_token';
$formPath = $sourceType === 'PACK' ? '/confirmarFacturacioPack/' : '/confirmarFacturacioGrup/';
$label = $sourceType === 'PACK' ? 'pack' : 'grup';
$errorMessage = null; $confirmed = false; $selectedIds = [];
$billing = array_fill_keys(['name','nif','address','cp','city','province','email'], '');
$billing['country'] = 'ES'; $billing['id_type'] = 'NIF';
$payer = ['name' => '', 'document' => ''];
try {
    $token = $_POST[$tokenField] ?? null; $rawIdpag = $_POST['idPag'] ?? null;
    $phase = $_POST['recipient_confirm'] ?? null;
    // A submitted challenge is a correction attempt even if its action marker
    // is missing or malformed. Never fall back to a fresh resume in that case.
    $confirmationAttempt = array_key_exists('recipient_confirm', $_POST)
        || array_key_exists('billing_csrf', $_POST);
    if (!is_string($token) || !is_string($rawIdpag)
        || !preg_match('/^[1-9][0-9]*$/D', $rawIdpag) || (string) (int) $rawIdpag !== $rawIdpag) {
        throw new RuntimeException('RECIPIENT_CHECKOUT_POST_INVALID', 409);
    }
    $idpag = (int) $rawIdpag;
    RecipientScopedCheckout::token($sourceType, $token, $idpag);
    $client = new SifRecipientPaymentIntentClient();
    $previousView = $_POST['recipient_previous_view'] ?? null;
    $settledRequestKey = null;
    if ($previousView !== null) {
        if (!is_string($previousView) || $confirmationAttempt) {
            throw new RuntimeException('RECIPIENT_CHECKOUT_POST_INVALID', 409);
        }
        $previousIdentity = RecipientScopedReturnContext::resolve($previousView);
        $handoff = RecipientScopedReturnContext::continuation($previousView);
        if (!is_array($handoff) || $previousIdentity['source_type'] !== $sourceType
            || $previousIdentity['idpag'] !== $idpag || $handoff['checkout_token'] !== $token
            || !is_string($handoff['request_key'] ?? null)
            || !in_array($client->status($previousIdentity)['status'] ?? null, ['CONFIRMED', 'REJECTED'], true)) {
            throw new RuntimeException('RECIPIENT_PREVIOUS_PAYMENT_NOT_CONFIRMED', 409);
        }
        $settledRequestKey = $handoff['request_key'];
    }
    $resume = null;
    if ($confirmationAttempt) {
        $csrf = $_POST['billing_csrf'] ?? null;
        if (!is_string($csrf) || !preg_match('/^[a-f0-9]{64}$/D', $csrf)) {
            throw new RuntimeException('RECIPIENT_BILLING_CONFIRMATION_STALE', 409);
        }
        // Collect malformed values without reflecting or rejecting them here:
        // the session boundary must authenticate and revoke prior consent first.
        $confirmationInputValid = $phase === '1';
        $input = [];
        foreach (['name','nif','address','cp','city','province','country','email','id_type','id_country'] as $field) {
            if (!array_key_exists('billing_' . $field, $_POST) && in_array($field, ['id_type','id_country'], true)) continue;
            $value = $_POST['billing_' . $field] ?? null;
            if (!is_string($value)) $confirmationInputValid = false;
            $input[$field] = $value;
        }
        $payer = ['name' => $_POST['payer_name'] ?? null, 'document' => $_POST['payer_document'] ?? null];
        if (!is_string($payer['name']) || !is_string($payer['document'])) $confirmationInputValid = false;
        $selection = $_POST['selected_inscription_ids'] ?? null;
        $amountInput = $_POST['recipient_amount'] ?? null;
        $resume = RecipientScopedBillingConfirmation::resumeForConfirmation(
            $sourceType, $idpag, $token, $csrf, $confirmationInputValid
        );
    } elseif ($previousView === null) {
        $resume = RecipientScopedBillingConfirmation::resume($sourceType, $idpag, $token);
    }
    if ($resume !== null) {
        // A lost first response must not discard the only stable SIF request
        // key. No scope preview is attempted while this receipt is unresolved.
        $scope = $resume['scope']; $request = $resume['request']; $nonce = $resume['nonce'];
        $billing = $request['billing_confirmation']['billing'];
        $payer = $request['billing_confirmation']['payer'];
        $selectedIds = $request['selected_inscription_ids'];
        $amount = $request['requested_amount']; $confirmed = true;
        $errorMessage = 'Aquestes dades corresponen al rebut que ja havies preparat. Continua per reprendre’l o consultar-ne l’estat; no es crearà un segon pagament.';
    } else {
    $scope = $client->scope($sourceType, $idpag);
    if (RedsysExactMoney::cents($scope['pending_before']) <= 0) {
        echo '<!doctype html><html lang="ca"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow,noarchive">
<meta name="referrer" content="no-referrer"><title>Saldo de la compra · PrisMa</title><main><h1>La compra no té saldo pendent</h1><p>Totes les inscripcions d’aquesta compra estan cobertes pels cobraments registrats. No cal efectuar un altre pagament.</p></main></html>';
        return;
    }
    if ($confirmationAttempt) {
        $result = RecipientScopedBillingConfirmation::confirm(
            $scope, $token, $csrf, $selection, $amountInput, $input, $payer, $confirmationInputValid
        );
        $request = $result['request']; $nonce = $result['nonce'];
        $billing = $request['billing_confirmation']['billing'];
        $payer = $request['billing_confirmation']['payer'];
        $selectedIds = $request['selected_inscription_ids'];
        $amount = $request['requested_amount']; $confirmed = true;
    } else {
        $csrf = RecipientScopedBillingConfirmation::begin($scope, $token, $settledRequestKey);
        $amount = $scope['pending_before'];
        $selectedIds = array_column(array_filter($scope['lines'],
            static fn(array $line): bool => RedsysExactMoney::cents($line['pending_amount']) > 0), 'id_insc');
        if (is_string($_POST['nom-titular'] ?? null)) $payer['name'] = $_POST['nom-titular'];
        if (is_string($_POST['dni'] ?? null)) $payer['document'] = $_POST['dni'];
    }
    }
} catch (Throwable $error) {
    $recoverable = CourseBillingConfirmation::validationMessage($error);
    if (($confirmationInputValid ?? false) && isset($scope, $csrf, $input, $payer) && ($recoverable !== null
        || in_array($error->getMessage(), ['RECIPIENT_CHECKOUT_SELECTION_INVALID',
            'PAYMENT_PAYER_DATA_INVALID', 'RECIPIENT_BILLING_SELECTION_DIFFERENT_RECEIVER'], true))) {
        http_response_code(422);
        $errorMessage = $recoverable ?? ($error->getMessage() === 'RECIPIENT_BILLING_SELECTION_DIFFERENT_RECEIVER'
            ? 'Alguna inscripció seleccionada ja té un destinatari fiscal confirmat diferent. Revisa les dades o selecciona les inscripcions d’un mateix destinatari.'
            : 'Revisa les inscripcions, l’import i les dades del pagador d’aquest rebut.');
        $billing = $input;
        $amount = is_string($amountInput ?? null) ? $amountInput : '';
        $selectedIds = [];
        foreach (is_array($selection ?? null) ? $selection : [] as $id) {
            if (is_string($id) && preg_match('/^[1-9][0-9]*$/D', $id)) $selectedIds[] = (int) $id;
        }
    } else {
        error_log('Recipient checkout denied: ' . get_class($error));
        http_response_code(in_array($error->getCode(), [403, 409, 410], true) ? $error->getCode() : 503);
        exit('No podem preparar aquest rebut. Torna a obrir la confirmació per consultar el saldo actual; no repeteixis un pagament pendent.');
    }
}
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html><html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Facturació d’aquest pagament · PrisMa</title>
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
<div class="prisma-billing-steps">Inscripció &rsaquo; <strong>Dades de facturació</strong> &rsaquo; Pagament</div><h1>Facturació d’aquest pagament de <?= $escape($label) ?></h1>
<p>Saldo pendent de la compra: <strong><?= $escape($scope['pending_before']) ?> €</strong>.</p>
<p>Selecciona les inscripcions que pagaràs ara i confirma un únic destinatari fiscal. Si necessites facturar altres inscripcions a una persona o entitat diferent, fes-ne un pagament separat.</p>
<?php if ($errorMessage !== null): ?><p role="alert" class="prisma-billing-alert"><?= $escape($errorMessage) ?></p><?php endif; ?>
<?php if ($confirmed): ?>
<h2>Revisa aquest rebut</h2><ul>
<?php foreach ($scope['lines'] as $line): if (!in_array($line['id_insc'], $selectedIds, true)) continue; ?>
<li><?= $escape($line['title']) ?></li><?php endforeach; ?></ul>
<p>Import d’aquest pagament: <strong><?= $escape($amount) ?> €</strong>.</p>
<h2>Destinatari fiscal</h2><p><?= $escape($billing['name']) ?> · <?= $escape($billing['nif']) ?><br>
<?= $escape($billing['address']) ?>, <?= $escape($billing['cp']) ?> <?= $escape($billing['city']) ?><br>
<?= $escape($billing['province']) ?> · <?= $escape($billing['country']) ?></p>
<p>Pagador declarat: <?= $escape($payer['name']) ?> · <?= $escape($payer['document']) ?>.</p>
<p>La confirmació de dades fiscals encara no acredita cap cobrament. La factura i el correu es gestionen segons la confirmació real del SIF.</p>
<form method="post" action="<?= $escape(PrismaPayUrls::url('/pagamentReceptor/')) ?>">
<input type="hidden" name="source_type" value="<?= $escape($sourceType) ?>">
<input type="hidden" name="idPag" value="<?= $escape($idpag) ?>">
<input type="hidden" name="checkout_token" value="<?= $escape($token) ?>">
<input type="hidden" name="recipient_billing_nonce" value="<?= $escape($nonce) ?>">
<button type="submit">Continuar al pagament amb targeta</button></form>
<?php else: ?>
<form method="post" action="<?= $escape(PrismaPayUrls::url($formPath)) ?>">
<input type="hidden" name="idPag" value="<?= $escape($idpag) ?>">
<input type="hidden" name="<?= $escape($tokenField) ?>" value="<?= $escape($token) ?>">
<input type="hidden" name="billing_csrf" value="<?= $escape($csrf) ?>">
<input type="hidden" name="recipient_confirm" value="1">
<fieldset><legend>Inscripcions d’aquest pagament</legend>
<?php foreach ($scope['lines'] as $line): if (RedsysExactMoney::cents($line['pending_amount']) <= 0) continue; ?>
<label><input type="checkbox" name="selected_inscription_ids[]" value="<?= $escape($line['id_insc']) ?>" <?= in_array($line['id_insc'], $selectedIds, true) ? 'checked' : '' ?>><?= $escape($line['title']) ?><small>Pendent: <?= $escape($line['pending_amount']) ?> €</small></label>
<?php endforeach; ?>
<label for="recipient-amount">Import que pagaràs ara (€)</label><input id="recipient-amount" name="recipient_amount" required inputmode="decimal" maxlength="13" value="<?= $escape($amount) ?>">
</fieldset><fieldset><legend>Pagador declarat</legend>
<p>La persona que paga pot ser diferent del destinatari de la factura.</p>
<label for="payer-name">Nom i cognoms o raó social</label><input id="payer-name" name="payer_name" required maxlength="150" value="<?= $escape($payer['name']) ?>">
<label for="payer-document">NIF/CIF o document</label><input id="payer-document" name="payer_document" required maxlength="30" value="<?= $escape($payer['document']) ?>">
</fieldset><fieldset><legend>Destinatari fiscal d’aquest rebut</legend>
<?php foreach (['name'=>'Nom i cognoms o raó social','nif'=>'NIF/CIF','address'=>'Adreça fiscal','cp'=>'Codi postal','city'=>'Població','province'=>'Província (obligatòria si el país és ES)','country'=>'País (dues lletres)','email'=>'Correu de facturació'] as $field=>$labelText): ?>
<label for="billing-<?= $escape($field) ?>"><?= $escape($labelText) ?></label>
<input id="billing-<?= $escape($field) ?>" name="billing_<?= $escape($field) ?>" <?= $field !== 'province' ? 'required' : '' ?> type="<?= $field === 'email' ? 'email' : 'text' ?>" maxlength="<?= $field === 'name' ? '120' : ($field === 'country' ? '2' : '180') ?>" value="<?= $escape($billing[$field] ?? '') ?>">
<?php endforeach; ?><?= FiscalRecipientIdentification::fieldsHtml($billing) ?>
</fieldset><section class="prisma-billing-legal" role="note">
<h2>Important: revisa les dades de facturació abans de continuar</h2>
<p>Quan s'emet una factura no es poden modificar directament el número, la data o el destinatari. Si has de facturar a una empresa, centre o entitat diferent, indica-ho abans de continuar. Les correccions posteriors, quan corresponguin, es tramiten mitjançant una factura rectificativa.</p>
</section><button type="submit">Confirmar les dades d’aquest pagament</button></form>
<?php endif; ?></main>
<footer class="prisma-billing-footer">PrisMa
<?php if ($checkoutWebBase !== ''): ?> · <a href="<?= htmlspecialchars(PrismaPayUrls::webUrl('/avis-legal'), ENT_QUOTES, 'UTF-8') ?>">Avís legal</a> ·
<a href="<?= htmlspecialchars(PrismaPayUrls::webUrl('/politica-privacitat'), ENT_QUOTES, 'UTF-8') ?>">Privacitat</a> ·
<a href="<?= htmlspecialchars(PrismaPayUrls::webUrl('/contacte'), ENT_QUOTES, 'UTF-8') ?>">Contacte</a><?php endif; ?>
</footer>
</body></html>
