<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');


require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
require_once PrismaWebLayout::path('inc/FiscalProvinceProposal.php');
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
$billingWebAssetsBase = '';
try { $billingWebAssetsBase = PrismaPayUrls::webBase(); } catch (RuntimeException) {}
header("Content-Security-Policy: default-src 'none'; script-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'; "
    . "style-src 'unsafe-inline' " . $billingWebAssetsBase . "; img-src " . ($billingWebAssetsBase !== '' ? $billingWebAssetsBase : "'none'") . "; font-src " . ($billingWebAssetsBase !== '' ? $billingWebAssetsBase : "'none'"));
header('Content-Type: text/html; charset=utf-8');

function giftBillingEscape(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
$payHost = strtolower((string) parse_url(PrismaPayUrls::base(), PHP_URL_HOST));
$host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
$fetchSite = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));
$origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
$privacyNullOrigin = CourseBillingConfirmation::isPrivacyNullOriginSameOriginNavigation(
    $origin, $fetchSite, (string) ($_SERVER['HTTP_SEC_FETCH_MODE'] ?? ''), (string) ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '')
);
$allowedOrigins = [PrismaPayUrls::base()];
try { $allowedOrigins[] = PrismaPayUrls::webBase(); } catch (Throwable) {}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
    || !filter_var(getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)
    || !filter_var(getenv('SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED') ?: '0', FILTER_VALIDATE_BOOLEAN)
    || !hash_equals($payHost, $host)
    || ($fetchSite !== '' && !in_array($fetchSite, ['same-origin', 'same-site'], true))
    || ($origin !== '' && !in_array($origin, $allowedOrigins, true) && !$privacyNullOrigin)) {
    http_response_code(403);
    exit('Confirmació fiscal de regal no disponible.');
}

$billingError = null;
$forceBillingEditor = false;
$freshAuthorization = $_POST['fresh_authorization'] ?? null;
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
    // The automatic route never exposes an editable fiscal recipient to a fresh session.
    if (($GLOBALS['prisma_payment_verified_payer']['source'] ?? null) === 'PAY_ACCESS_FRESH_ENROLLMENT') {
        throw new RuntimeException('GIFT_FRESH_USE_DIRECT_PAYMENT');
    }
    $confirmed = ($_POST['confirmar_facturacio_regal'] ?? '') === '1';
    if (($_POST['billing_action'] ?? '') === 'edit') {
        $reviewNonce = $_POST['gift_billing_nonce'] ?? null;
        if (!is_string($reviewNonce)) {
            throw new RuntimeException('GIFT_BILLING_CONFIRMATION_REQUIRED');
        }
        $edited = GiftBillingConfirmation::reopenForEdit($trusted, $token, $reviewNonce);
        $billing = $edited['billing'];
        $csrf = $edited['csrf'];
        $forceBillingEditor = true;
        $confirmed = false;
    } elseif ($confirmed) {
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
        // Only a typed Spanish DNI/NIE permits a NIF proposal in PAY.
        if (GiftBillingScopeReader::supportsDirectBuyerDocument($trusted['buyer_document'] ?? null)) {
            $billing['id_type'] = 'NIF';
        } else {
            $forceBillingEditor = true;
        }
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
// Only the editable, unsigned draft is prefilled; never change a review or replay.
$billingProvinceSuggested = '';
if (!$confirmed) {
    $billingProvinceSuggested = FiscalProvinceProposal::missing($billing);
    $billing = FiscalProvinceProposal::editableDraft($billing);
}
?>
<!doctype html>
<html lang="ca">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="robots" content="noindex,nofollow,noarchive">
  <title>Confirmació de dades de facturació · PrisMa</title>
<?php if ($billingWebAssetsBase !== ''): ?>
  <link rel="stylesheet" href="<?= giftBillingEscape($billingWebAssetsBase) ?>/css1619773569/estructura.min.css?ver=6.3">
  <link rel="stylesheet" href="<?= giftBillingEscape($billingWebAssetsBase) ?>/css1619773569/header.min.css?ver=5.2">
  <link rel="stylesheet" media="screen and (min-width:769px)" href="<?= giftBillingEscape($billingWebAssetsBase) ?>/css1619773569/header_wind.min.css?ver=5.0">
  <link rel="stylesheet" media="screen and (max-width:768px)" href="<?= giftBillingEscape($billingWebAssetsBase) ?>/css1619773569/header_mbl.min.css?ver=5.2">
  <link rel="stylesheet" href="<?= giftBillingEscape($billingWebAssetsBase) ?>/css1619773569/footer.min.css?ver=6.1">
  <link rel="stylesheet" href="<?= giftBillingEscape($billingWebAssetsBase) ?>/css1619773569/font-awesome-prisma.min.css?ver=1.2">
<?php endif; ?>
  <style>
    .billing-skip-link{position:absolute;left:-9999px;top:0;background:#fff;padding:12px 18px;z-index:500}
    .billing-skip-link:focus{left:12px}
    .billing-fallback-header{background:var(--text-blue-link,#496baa);padding:13px 0}
    .billing-fallback-header .container{display:flex;justify-content:space-between;align-items:center;gap:20px}
    .billing-fallback-header img{width:139px;height:auto;max-width:100%}
    .billing-fallback-header a{color:#fff;text-decoration:none}
    .billing-fallback-header .billing-fallback-title{font-weight:600;font-size:.95rem;color:#fff}
    .billing-page{max-width:1010px;margin:0 auto;padding:35px 15px 64px;color:var(--text-dark-gray,#505050)}
    .billing-progress{display:flex;justify-content:center;gap:12px;margin:0 0 24px;padding:0;list-style:none;flex-wrap:wrap;font-size:.88rem}
    .billing-progress li{display:flex;align-items:center;gap:8px;color:#676767}
    .billing-progress li+li::before{content:"›";margin-right:4px;color:#a5b0c1;font-size:1.3rem}
    .billing-progress .is-current{color:var(--text-blue-link,#496baa);font-weight:700}
    .billing-progress .is-complete{color:#44634e}
    .billing-back-link{font:inherit;color:var(--text-blue-link,#496baa);background:none;border:0;text-decoration:underline;cursor:pointer;padding:4px 0}
    .billing-back-link:hover{color:var(--text-blue-active,#315489)}
    .billing-document-details{margin-top:20px;border-top:1px solid var(--border-input,#ced4da);padding-top:16px}
    .billing-document-details summary{cursor:pointer;color:var(--text-blue-link,#496baa);font-weight:600;line-height:1.5;margin-bottom:12px}
    .billing-document-details fieldset{margin-top:10px}
    .billing-card{background:#fff;border:1px solid #e1e6ed;border-radius:9px;box-shadow:0 7px 26px rgba(45,61,88,.07);overflow:hidden}
    .billing-card-heading{padding:32px 35px 31px;border-bottom:1px solid #ebeff5}
    .billing-card h1{color:var(--text-dark-gray,#2e2e2e);font-size:1.75rem;line-height:1.3;font-weight:700;margin:0 0 27px}
    .billing-card h2{font-size:1.22rem;line-height:1.4;color:var(--text-dark-gray,#2e2e2e);font-weight:700;margin:0 0 14px}
    .billing-card p{line-height:1.65}
    .billing-intro{margin:15px 0 0;color:var(--text-dark-gray,#505050);line-height:1.65}
    .billing-summary{background:#f2f5fa;padding:19px 35px;display:flex;justify-content:space-between;gap:18px;align-items:center;border-bottom:1px solid #e1e7f0}
    .billing-summary-label{display:block;font-size:.78rem;text-transform:uppercase;font-weight:700;letter-spacing:.06em;color:#69758b;margin-bottom:5px}
    .billing-course{font-weight:600;max-width:650px;margin:0;line-height:1.5}
    .billing-price{white-space:nowrap;font-size:1.6rem;font-weight:700;color:#3d5a92}
    .billing-content{padding:30px 35px 36px}
    .billing-notice{border-left:4px solid #496baa;background:#f3f6fb;padding:15px 18px;border-radius:4px;margin:0 0 24px}
    .billing-notice p:last-child{margin-bottom:0}
    .billing-warning{border-left-color:#c94551;background:#fff5f5}
    /* Informació fiscal prèvia al consentiment: no modifica les validacions SIF. */
    .billing-fiscal-advisory{display:flex;align-items:flex-start;gap:16px;margin:28px 0 0;padding:21px 23px;background:#f2f4f7;border:1px solid #dce2ea;border-radius:6px;color:#485366}
    .billing-fiscal-advisory-icon{display:flex;align-items:center;justify-content:center;flex:0 0 27px;width:27px;height:27px;border:2px solid #496baa;border-radius:50%;font:700 16px/1 Arial,sans-serif;color:#496baa}
    .billing-fiscal-advisory-copy{flex:1;min-width:0}
    .billing-fiscal-advisory h2{margin:0 0 12px;font-size:1.05rem;line-height:1.45;color:var(--text-dark-gray,#333);font-weight:700}
    .billing-fiscal-advisory p{font-size:.94rem;line-height:1.65;margin:0 0 12px}
    .billing-fiscal-advisory p:last-child{margin-bottom:0}
    .billing-review{margin-top:8px}
    .billing-review h2{font-size:1.3rem;color:var(--text-dark-gray,#333);margin:0 0 12px}
    .billing-review-section{margin:22px 0 0;padding:21px 23px;border:1px solid #e0e5ed;border-radius:6px;background:#fafbfd}
    .billing-review-section h3{margin:0 0 16px;color:var(--text-dark-gray,#333);font-size:1.06rem;font-weight:700}
    .billing-review-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:17px 22px;margin:0}
    .billing-review-grid > div{min-width:0}
    .billing-review-grid dt{font-size:.86rem;font-weight:600;color:#657386;margin:0 0 4px}
    .billing-review-grid dd{margin:0;overflow-wrap:anywhere;line-height:1.55}
    .billing-review-wide{grid-column:1/-1}
    .billing-secondary{display:inline-flex;align-items:center;justify-content:center;gap:9px;min-height:46px;padding:10px 16px;background:#fff;border:2px solid var(--text-blue-link,#496baa);border-radius:2px;color:var(--text-blue-link,#496baa);font:inherit;font-weight:700;letter-spacing:.01em;text-transform:uppercase;cursor:pointer;transition:background .2s,color .2s}
    .billing-secondary:hover,.billing-secondary:focus-visible{background:#eef3fa;color:#233e68}
    .billing-checkout [hidden]{display:none!important}
    .billing-initial-summary{margin:0;padding:0;border:0;background:transparent;border-radius:0}
    .billing-initial-summary-header{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px 16px;margin:0 0 16px}
    .billing-initial-summary-header h2{color:var(--text-dark-gray,#333);font-size:1.2rem;margin:0}
    /* Keep the shared PrisMa .boto-blau hover, with self-contained PAY-TEST styling. */
    .billing-initial-summary .billing-edit-primary{display:inline-flex;align-items:center;justify-content:center;gap:7px;flex:0 0 auto;min-height:40px;max-width:100%;width:auto;margin:0;padding:8px 12px;border:0;border-radius:2px;background:var(--text-blue-link,#496baa);color:#fff;font:inherit;font-size:.86rem;font-weight:600;line-height:1.35;text-transform:uppercase;cursor:pointer}
    .billing-initial-summary .billing-edit-primary:hover,.billing-initial-summary .billing-edit-primary:focus-visible{color:#fff}
    .billing-initial-summary .billing-edit-primary svg{width:16px;height:16px}
    .billing-initial-summary .billing-edit-primary:focus-visible{outline:3px solid #b0c5eb;outline-offset:3px}
    .billing-initial-summary dd{color:var(--text-dark-gray,#333)}
    .billing-fiscal-recipient-note{font-size:.92rem;line-height:1.6;color:#505d6c;margin:0 0 18px}
    .billing-edit-message{margin:14px 0 18px}
    .billing-fiscal-explanation{margin:0 0 15px}
    .billing-prefill-warning{margin:16px 0 0}
    .billing-prefill-warning ul{margin:10px 0 0;padding-left:20px}
    .billing-province-hint{font-size:.83rem;color:#657386;margin:6px 0 0;line-height:1.45}
    .billing-icon-button{display:inline-flex!important;align-items:center;justify-content:center;gap:9px}
    .billing-icon-button svg{width:18px;height:18px;flex-shrink:0;stroke:currentColor;fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
    .billing-actions.billing-actions--split{justify-content:space-between}
    .billing-readonly #billing-editable-fields{pointer-events:none}
    .billing-continue-button{min-width:280px}
    #billing-client-error{margin:15px 0 0}
    #prisma-checkout-header .navbar-brand{margin-left:0!important}
    .billing-form button[hidden]{display:none}
    .billing-form{margin-top:8px}
    .billing-form .billing-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:19px 22px}
    .billing-field{min-width:0}
    .billing-field--wide{grid-column:1 / -1}
    .billing-form label{display:block;position:static;margin:0 0 8px;padding:0;pointer-events:auto;transform:none;color:var(--color-label-input,#66758b);font-family:'Roboto',sans-serif;font-weight:500;font-size:.98rem;line-height:1.45}
    .billing-form input:not([type="hidden"]):not([type="checkbox"]),.billing-form select{box-sizing:border-box;width:100%;max-width:100%;min-height:47px;padding:10px 13px;color:var(--text-dark-gray,#505050);background:var(--bg-white,#fff);border:1px solid var(--border-input,#ced4da);border-radius:2px;font:inherit;line-height:1.5;box-shadow:none;transition:border-color .2s ease,box-shadow .2s ease}
    .billing-form input:not([type="hidden"]):not([type="checkbox"]):focus,.billing-form select:focus{outline:0;border-color:var(--color-label-input-hover,#80bdff);box-shadow:0 0 0 3px rgba(73,107,170,.18)}
    .billing-form [aria-invalid="true"]{border-color:var(--bg-danger,#c94551)!important;box-shadow:0 0 0 2px rgba(201,69,81,.12)}
    .billing-form fieldset{border:1px solid #dce4f0;border-radius:6px;margin:24px 0 0;padding:20px}
    .billing-form legend{color:#3d5a92;font-size:1rem;font-weight:700;width:auto;padding:0 9px;margin:0}
    .billing-form fieldset p{color:#616d7e;font-size:.9rem;margin-bottom:16px}
    .billing-form fieldset label:not(:first-of-type){margin-top:15px}
    .billing-consent{display:flex!important;align-items:flex-start;gap:10px;margin:16px 0 23px!important;cursor:pointer}
    .billing-consent input{margin:4px 0 0!important;width:19px;height:19px;flex-shrink:0;accent-color:#496baa}
    .billing-actions{margin:28px 0 0;padding-top:23px;border-top:1px solid #e7ecf3;display:flex;justify-content:flex-end;gap:14px;align-items:center}
    /* PrisMa supplies the original .boto-blau overlay/hover in estructura.min.css. */
    .billing-actions .boto-blau{background:var(--text-blue-link,#496baa);color:#fff;border:0;border-radius:2px;width:auto;min-width:250px;max-width:100%;white-space:nowrap;padding:12px 24px;margin:0;font:inherit;font-weight:600;text-transform:uppercase;cursor:pointer;min-height:46px}
    .billing-actions .boto-blau:focus-visible{outline:3px solid #b0c5eb;outline-offset:3px}
    .billing-actions #billing-final-submit{white-space:normal;min-width:260px}
    .billing-actions .billing-secondary{min-height:46px}
    .billing-help{font-size:.88rem;color:#606a77;margin:17px 0 0}
    .billing-confirmed{border-left:4px solid #64a482;background:#f3faf5;padding:18px 20px;border-radius:4px;margin-bottom:20px}
    .billing-confirmed p:last-child{margin-bottom:0}
    .billing-fallback-footer{padding:24px 15px;text-align:center;font-size:.88rem;color:#555}
    .billing-fallback-footer a{color:#496baa}
    .prisma-footer .form-footer{display:none!important}
    .prisma-footer [hidden]{display:none!important}
    .prisma-footer .accordion-footer{border:0}
    @media(max-width:768px){
      .billing-page{padding:23px 13px 48px}
      .billing-card-heading,.billing-content{padding:24px 21px}
      .billing-summary{padding:18px 21px}
      .billing-card h1{font-size:1.48rem}
      .billing-fallback-header .billing-fallback-title{font-size:.84rem}
    }
    @media(max-width:575px){
      .billing-summary{display:block}
      .billing-price{margin-top:10px}
      .billing-form .billing-fields{grid-template-columns:1fr;gap:16px}
      .billing-field--wide{grid-column:auto}
      .billing-actions{display:block}
      .billing-actions button{width:100%;margin:7px 0}
      .billing-actions .boto-blau{width:100%;min-width:0;white-space:normal}
      .billing-initial-summary-header{align-items:stretch}
      .billing-initial-summary-header h2{flex-basis:100%}
      .billing-initial-summary .billing-edit-primary{width:100%;min-height:44px;flex:1 1 100%;white-space:normal}
      .billing-review-grid{grid-template-columns:1fr}
      .billing-review-wide{grid-column:auto}
      .billing-review-section{padding:17px}
      .billing-progress{gap:5px;font-size:.76rem}
      .billing-progress li{gap:4px}
    }
  </style>
<style>
body.billing-checkout{margin:0;background:#f5f6f8;font:16px/1.5 Roboto,Arial,sans-serif}
.billing-fallback-header .container{max-width:1010px;margin:auto;padding:0 15px;box-sizing:border-box}
.billing-page,.billing-card,.billing-content,.billing-actions{box-sizing:border-box}
.billing-review-grid .billing-review-wide{overflow-wrap:anywhere}
</style>
  <script defer src="/js1619773569/prisma-fiscal-province.js?ver=20261230b"></script>
<script defer src="/js1619773569/pay-billing-confirmation-shell.js?ver=uc014-independent-shell-20261109-ux-20261109b-postal-20261109-province-20261230b"></script>
</head>
<body class="index billing-checkout" data-prisma-shell="fallback">
<a class="billing-skip-link" href="#contingut-principal">Salta al formulari de facturació</a>
<header id="prisma-checkout-header" aria-label="Capçalera de PrisMa">
  <div class="billing-fallback-header"><div class="container">
<?php if ($billingWebAssetsBase !== ''): ?>
    <a href="<?= giftBillingEscape($billingWebAssetsBase) ?>/" title="Anar al web de PrisMa"><img src="<?= giftBillingEscape($billingWebAssetsBase) ?>/img/logo-prisma-light.png" alt="PrisMa"></a>
<?php else: ?>
    <strong class="billing-fallback-title">PrisMa</strong>
<?php endif; ?>
    <span class="billing-fallback-title">Confirmació segura de facturació</span>
  </div></div>
</header>
<main id="contingut-principal" class="prisma-container container billing-page">
  <ol class="billing-progress" aria-label="Etapes del pagament; no són enllaços de navegació">
    <li class="is-complete">Dades del regal</li>
    <li class="is-current" aria-current="step">Dades fiscals</li>
    <li>Pagament</li>
  </ol>
  <section class="billing-card" aria-labelledby="billing-heading">
    <div class="billing-card-heading">
      <h1 id="billing-heading">Confirma les dades de facturació</h1>
      <p class="billing-intro">Comprova les dades de la persona o entitat que rebrà la factura del regal abans de continuar.</p>
    </div>
    <div class="billing-summary">
      <div><span class="billing-summary-label">Regal</span><p class="billing-course"><?= giftBillingEscape($trusted['title'] !== '' ? $trusted['title'] : 'Targeta regal PrisMa') ?></p></div>
      <div><span class="billing-summary-label">Import total del regal</span><div class="billing-price"><?= giftBillingEscape($trusted['amount']) ?> €</div></div>
    </div>
    <div class="billing-content">
<?php if ($billingError !== null): ?>
      <div class="billing-notice billing-warning" role="alert"><?= giftBillingEscape($billingError) ?></div>
<?php endif; ?>
<?php if ($confirmed): ?>
      <section class="billing-review" aria-labelledby="billing-review-title">
        <h2 id="billing-review-title">Revisió final de les dades</h2>
        <p class="billing-help">Comprova el destinatari fiscal i l'import del regal. Si cal corregir alguna dada, selecciona «Modificar dades fiscals».</p>
        <section class="billing-review-section" aria-labelledby="billing-fiscal-heading">
          <h3 id="billing-fiscal-heading">Destinatari de la factura</h3>
          <dl class="billing-review-grid">
            <div><dt>Nom o raó social</dt><dd><?= giftBillingEscape($billing['name']) ?></dd></div>
            <div><dt>NIF</dt><dd><?= giftBillingEscape($billing['nif']) ?></dd></div>
            <div class="billing-review-wide"><dt>Adreça fiscal</dt><dd><?= giftBillingEscape($billing['address']) ?>, <?= giftBillingEscape($billing['cp']) ?> <?= giftBillingEscape($billing['city']) ?><?= !empty($billing['province']) ? ', ' . giftBillingEscape($billing['province']) : '' ?> · <?= giftBillingEscape($billing['country']) ?></dd></div>
            <div><dt>Correu de la factura</dt><dd><?= giftBillingEscape($billing['email']) ?></dd></div>
            <div><dt>Tipus de document fiscal</dt><dd><?= giftBillingEscape($billing['id_type'] ?? 'NIF') ?><?= !empty($billing['id_country']) ? ' · ' . giftBillingEscape($billing['id_country']) : '' ?></dd></div>
          </dl>
        </section>
      </section>
      <form autocomplete="off" id="billing-final-review-form" class="billing-form" method="post" action="<?= giftBillingEscape(PrismaPayUrls::url('/regal/efectuarPagamentSif/')) ?>">
        <input type="hidden" name="giftToken" value="<?= giftBillingEscape($token) ?>">
<?php if (is_string($freshAuthorization) && preg_match('/^[a-f0-9]{64}$/D', $freshAuthorization) === 1): ?>
        <input type="hidden" name="fresh_authorization" value="<?= giftBillingEscape($freshAuthorization) ?>">
<?php endif; ?>
        <input type="hidden" name="gift_billing_nonce" value="<?= giftBillingEscape($nonce) ?>">
<?php if (getenv('SIF_ENV')==='development' && getenv('SIF_INVOICE_PAYMENT_LINK_DEV_ENABLED')==='1'
    && getenv('SIF_MANUAL_LINKED_DEV_RELEASE_ENABLED')==='1' && getenv('SIF_MANUAL_SPECIALIST_WORKSPACE_WRITE_ENABLED')==='1'
    && getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')==='1' && getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED')==='1'
    && getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED')==='1' && getenv('SIF_UC047_WEB_WRITE_ENABLED')==='1'
    && getenv('SIF_AEAT_ENABLED')==='0' && getenv('SIF_FISCAL_QR_ENABLED')==='0'
    && empty($freshAuthorization)): ?>
        <fieldset><legend>Import del cobrament</legend>
          <label for="gift-charge-amount">Import a pagar ara (€)</label>
          <input id="gift-charge-amount" name="gift_charge_amount" type="number" step="0.01" min="0.01" max="<?= giftBillingEscape($trusted['amount']) ?>" value="<?= giftBillingEscape($trusted['amount']) ?>" required>
          <p>Si pagues una part, el regal només estarà disponible quan s’hagi completat el pagament íntegre. Contacta amb Secretaria per liquidar el romanent.</p>
        </fieldset>
<?php endif; ?>
        <div class="billing-actions">
          <button class="billing-secondary billing-icon-button" type="submit" formaction="<?= giftBillingEscape(PrismaPayUrls::url('/confirmarFacturacioRegal/')) ?>" name="billing_action" value="edit" formnovalidate>
            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L9 17l-4 1 1-4Z"/></svg>Modificar dades fiscals
          </button>
          <button class="boto-blau billing-icon-button" id="billing-final-submit" type="submit" name="billing_final_action" value="confirm">
            <svg aria-hidden="true" viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>Confirmar dades fiscals i continuar al pagament
          </button>
        </div>
      </form>
<?php else: ?>
      <form autocomplete="off" id="billing-edit-form" data-province-suggested="<?= giftBillingEscape($billingProvinceSuggested) ?>" class="billing-form" data-billing-input-error="<?= ($billingError !== null || $forceBillingEditor) ? '1' : '0' ?>" method="post" action="<?= giftBillingEscape(PrismaPayUrls::url('/confirmarFacturacioRegal/')) ?>">
        <input type="hidden" name="giftToken" value="<?= giftBillingEscape($token) ?>">
<?php if (is_string($freshAuthorization) && preg_match('/^[a-f0-9]{64}$/D', $freshAuthorization) === 1): ?>
        <input type="hidden" name="fresh_authorization" value="<?= giftBillingEscape($freshAuthorization) ?>">
<?php endif; ?>
        <input type="hidden" name="billing_csrf" value="<?= giftBillingEscape($csrf) ?>">
        <input type="hidden" name="confirmar_facturacio_regal" value="1">
        <section id="billing-initial-summary" class="billing-initial-summary" aria-labelledby="billing-initial-summary-heading" hidden>
          <div class="billing-initial-summary-header">
            <h2 id="billing-initial-summary-heading">Dades de facturació</h2>
            <button id="billing-edit-toggle" class="boto-blau billing-icon-button billing-edit-primary" type="button" hidden aria-controls="billing-editable-fields" aria-expanded="false">
              <svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L9 17l-4 1 1-4Z"/></svg>
              Modificar dades fiscals
            </button>
          </div>
          <p class="billing-fiscal-recipient-note">La persona que paga i el destinatari de la factura poden ser diferents. Aquest pas no efectua cap cobrament.</p>
          <dl class="billing-review-grid">
            <div><dt>Nom o raó social</dt><dd><?= giftBillingEscape($billing['name'] ?? '') ?></dd></div>
            <div><dt>NIF o document fiscal</dt><dd><?= giftBillingEscape($billing['nif'] ?? '') ?></dd></div>
            <div class="billing-review-wide"><dt>Adreça fiscal</dt><dd><?= giftBillingEscape($billing['address'] ?? '') ?></dd></div>
            <div><dt>Codi postal</dt><dd><?= giftBillingEscape($billing['cp'] ?? '') ?></dd></div>
            <div><dt>Població</dt><dd><?= giftBillingEscape($billing['city'] ?? '') ?></dd></div>
            <div><dt>Província o regió</dt><dd id="billing-summary-province"><?= trim((string) ($billing['province'] ?? '')) !== '' ? giftBillingEscape($billing['province']) : 'Pendent de completar' ?></dd></div>
            <div><dt>País del domicili</dt><dd><?= giftBillingEscape($billing['country'] ?? '') ?></dd></div>
            <div><dt>Correu de facturació</dt><dd><?= giftBillingEscape($billing['email'] ?? '') ?></dd></div>
            <div><dt>Tipus de document fiscal</dt><dd><?= giftBillingEscape($billing['id_type'] ?? 'Pendent de confirmar') ?><?= !empty($billing['id_country']) ? ' · ' . giftBillingEscape($billing['id_country']) : '' ?></dd></div>
          </dl>
        </section>
        <div id="billing-client-error" class="billing-notice billing-warning" role="alert" hidden></div>
        <p id="billing-edit-message" class="billing-help billing-edit-message" role="status" hidden></p>
        <div id="billing-editable-fields">
        <p class="billing-fiscal-recipient-note">Pots corregir les dades del destinatari fiscal. La persona que paga i el destinatari de la factura poden ser diferents. Aquest pas no efectua cap cobrament.</p>
        <div class="billing-fields">
<?php foreach ([
    'name' => ['Nom i cognoms o raó social', 120, true],
    'nif' => ['NIF', 190, false],
    'email' => ['Correu de facturació', 190, false],
    'address' => ['Adreça fiscal', 190, true],
    'cp' => ['Codi postal', 190, false],
    'city' => ['Població', 190, false],
    'province' => ['Província (obligatòria si país ES)', 190, false],
    'country' => ['País (ISO, dues lletres)', 2, false],
] as $field => [$label, $limit, $wide]): ?>
          <div class="billing-field<?= $wide ? ' billing-field--wide' : '' ?>">
            <label for="bill-<?= giftBillingEscape($field) ?>"><?= giftBillingEscape($label) ?></label>
            <input class="form-control" id="bill-<?= giftBillingEscape($field) ?>" name="billing_<?= giftBillingEscape($field) ?>"
              <?= $field !== 'province' ? 'required' : '' ?> <?= $field === 'email' ? 'type="email"' : 'type="text"' ?>
              maxlength="<?= giftBillingEscape($limit) ?>" value="<?= giftBillingEscape($billing[$field] ?? '') ?>"<?= $field === 'province' ? ' aria-describedby="billing-province-hint"' : '' ?>>
<?php if ($field === 'province'): ?>
            <p class="billing-province-hint" id="billing-province-hint">Si el país és Espanya, proposem la província segons el codi postal. Pots corregir-la.</p>
<?php endif; ?>
          </div>
<?php endforeach; ?>
        </div>
        <details id="billing-document-details" class="billing-document-details" open>
          <summary>Document fiscal: informació addicional quan correspongui</summary>
          <?= FiscalRecipientIdentification::fieldsHtml($billing) ?>
        </details>
        </div>
        <div class="billing-actions">
          <button class="boto-blau billing-icon-button billing-continue-button" type="submit">Revisar les dades fiscals
            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>
          </button>
        </div>
      </form>
<?php endif; ?>
    </div>
  </section>
</main>
<footer id="prisma-checkout-footer" class="prisma-footer" aria-label="Peu de pàgina de PrisMa">
  <div class="billing-fallback-footer"><p>© <?= date('Y') ?> Associació PrisMa
<?php if ($billingWebAssetsBase !== ''): ?>
    · <a href="<?= giftBillingEscape($billingWebAssetsBase) ?>/avis-legal">Avís legal</a> · <a href="<?= giftBillingEscape($billingWebAssetsBase) ?>/politica-privacitat">Privacitat</a> · <a href="<?= giftBillingEscape($billingWebAssetsBase) ?>/cookies">Cookies</a>
<?php endif; ?>
  </p></div>
</footer>
</body>
</html>
