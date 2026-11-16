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
// Reuse the independent PrisMa shell from the course billing step. All
// header/footer requests stay on PAY and carry no fiscal data or credentials.
$billingWebAssetsBase = '';
if ((string) getenv('SIF_ENV') !== 'test') {
    try {
        $billingWebAssetsBase = PrismaPayUrls::webBase();
    } catch (Throwable) {
        // Presentation-only assets must never block the authorised payment.
        $billingWebAssetsBase = '';
    }
}
$billingMarketingBase = $billingWebAssetsBase !== '' ? $billingWebAssetsBase : 'https://www.prisma.cat';
header("Content-Security-Policy: default-src 'none'; script-src 'self'; connect-src 'self'; "
    . "style-src 'self' " . $billingWebAssetsBase . " 'unsafe-inline'; "
    . "img-src 'self' " . $billingWebAssetsBase . " data:; "
    . "font-src 'self' " . $billingWebAssetsBase
    . " https://cdnjs.cloudflare.com https://use.fontawesome.com data:; "
    . "form-action 'self'; base-uri 'none'; frame-ancestors 'none'; "
    . "frame-src 'none'; object-src 'none'");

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
$noBalance = false; $terminalError = false;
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
        // Display the same branded shell without ever preparing a new receipt.
        $noBalance = true;
        $amount = '0.00';
    } elseif ($confirmationAttempt) {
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
        // Keep the original fail-closed HTTP code, but render a branded,
        // privacy-safe error rather than a detached plain-text page.
        $terminalError = true;
        $errorMessage = 'No podem preparar aquest rebut. Torna a obrir la confirmació per consultar el saldo actual; no repeteixis un pagament pendent.';
    }
}
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

<!doctype html>
<html lang="ca">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="robots" content="noindex,nofollow,noarchive">
  <title>Confirmació de dades de facturació · PrisMa</title>
<?php if ($billingWebAssetsBase !== ''): ?>
  <link rel="stylesheet" href="<?= $escape($billingWebAssetsBase) ?>/css1619773569/estructura.min.css?ver=6.3">
  <link rel="stylesheet" href="<?= $escape($billingWebAssetsBase) ?>/css1619773569/header.min.css?ver=5.2">
  <link rel="stylesheet" media="screen and (min-width:769px)" href="<?= $escape($billingWebAssetsBase) ?>/css1619773569/header_wind.min.css?ver=5.0">
  <link rel="stylesheet" media="screen and (max-width:768px)" href="<?= $escape($billingWebAssetsBase) ?>/css1619773569/header_mbl.min.css?ver=5.2">
  <link rel="stylesheet" href="<?= $escape($billingWebAssetsBase) ?>/css1619773569/footer.min.css?ver=6.1">
  <link rel="stylesheet" href="<?= $escape($billingWebAssetsBase) ?>/css1619773569/font-awesome-prisma.min.css?ver=1.2">
<?php endif; ?>
  <style>
<?php require PrismaWebLayout::path('inc/PrismaBillingSharedStyles.php'); ?>
    /* Recipient-scoped additions only; the course classes above provide visual parity. */
    body.billing-checkout{min-height:100vh;display:flex;flex-direction:column;margin:0}
    .billing-page{width:100%;flex:1 0 auto;box-sizing:border-box}
    .billing-line-list{list-style:none;margin:0;padding:0}
    .billing-line-list li{margin:0;padding:10px 0;border-top:1px solid #e1e7f0;line-height:1.5;overflow-wrap:anywhere}
    .billing-line-list li:first-child{border-top:0;padding-top:0}
    .billing-line-list li:last-child{padding-bottom:0}
    .billing-choices{display:grid;gap:12px}
    .billing-form .billing-choice{display:flex;align-items:flex-start;gap:13px;border:1px solid #e0e5ed;background:#fafbfd;border-radius:6px;padding:15px;margin:0;cursor:pointer}
    .billing-form .billing-choice input[type="checkbox"]{flex:0 0 19px;width:19px;height:19px;margin:3px 0 0;accent-color:#496baa}
    .billing-choice-text{display:block;flex:1;min-width:0;color:#333;font-weight:600;overflow-wrap:anywhere}
    .billing-choice-text small{display:block;color:#657386;font-weight:400;font-size:.87rem;margin-top:5px}
    .billing-receipt-hint{font-size:.9rem;color:#606a77;margin-top:14px}
    .billing-section-intro{font-size:.93rem;color:#606a77;margin:0 0 18px}
    .billing-form .billing-review-section{margin-top:22px}
    .billing-compact-price{font-size:1.3rem}
    @media(max-width:575px){
      .billing-form .billing-choice{padding:12px}
      .billing-compact-price{font-size:1.45rem}
    }
  </style>
  <script defer src="/js1619773569/pay-billing-confirmation-shell.js?ver=uc088-recipient-shell-20261116"></script>
</head>
<body class="index billing-checkout" data-prisma-shell="<?= $billingWebAssetsBase !== '' ? 'enabled' : 'fallback' ?>">
<a class="billing-skip-link" href="#contingut-principal">Salta a la confirmació de facturació</a>
<header id="prisma-checkout-header" aria-label="Capçalera de PrisMa">
  <div class="billing-fallback-header">
    <div class="container">
      <a href="<?= $escape($billingMarketingBase) ?>/" title="Anar al web de PrisMa">
<?php if ($billingWebAssetsBase !== ''): ?>
        <img src="<?= $escape($billingWebAssetsBase) ?>/img/logo-prisma-light.png" alt="PrisMa">
<?php else: ?>
        <strong>PrisMa</strong>
<?php endif; ?>
      </a>
      <span class="billing-fallback-title">Confirmació segura de facturació</span>
    </div>
  </div>
</header>
<main id="contingut-principal" class="prisma-container container billing-page">
  <ol class="billing-progress" aria-label="Etapes del pagament; no són enllaços de navegació">
    <li class="is-complete">Accés a la compra</li>
    <li class="is-current" aria-current="step">Dades fiscals</li>
    <li>Pagament</li>
  </ol>
  <section class="billing-card" aria-labelledby="billing-heading">
    <div class="billing-card-heading">
      <h1 id="billing-heading">Confirma les dades de facturació</h1>
      <p class="billing-intro">Comprova les dades de la persona o entitat que rebrà la factura abans de continuar amb el pagament del <?= $escape($label) ?>.</p>
    </div>
<?php if (!$terminalError): ?>
    <div class="billing-summary">
      <div>
        <span class="billing-summary-label">Inscripcions <?= $confirmed ? "d'aquest rebut" : 'de la compra' ?> (<?= $escape($label) ?>)</span>
        <p class="billing-course"><?= $confirmed ? count($selectedIds) : count($scope['lines']) ?> inscripcions</p>
      </div>
      <div>
        <span class="billing-summary-label"><?= $confirmed ? 'Import a pagar ara' : 'Saldo pendent de la compra' ?></span>
        <div class="billing-price"><?= $escape($confirmed ? $amount : $scope['pending_before']) ?> €</div>
      </div>
    </div>
<?php endif; ?>
    <div class="billing-content">
<?php if ($errorMessage !== null): ?>
      <div class="billing-notice<?= $terminalError || !$confirmed ? ' billing-warning' : '' ?>" role="alert"><?= $escape($errorMessage) ?></div>
<?php endif; ?>
<?php if ($terminalError): ?>
      <p>Si el problema persisteix, escriu a <a href="mailto:suport.informatic@prisma.cat">suport.informatic@prisma.cat</a>. No facis un segon pagament sense comprovar abans si hi ha un cobrament pendent.</p>
<?php elseif ($noBalance): ?>
      <section class="billing-review" aria-labelledby="billing-no-balance-title">
        <h2 id="billing-no-balance-title">La compra no té saldo pendent</h2>
        <p>Totes les inscripcions d’aquesta compra estan cobertes pels cobraments registrats. No cal efectuar un altre pagament.</p>
      </section>
<?php elseif ($confirmed): ?>
      <section class="billing-review" aria-labelledby="billing-review-title">
        <h2 id="billing-review-title">Revisió final de les dades</h2>
        <p class="billing-help">Comprova les inscripcions incloses al rebut, el destinatari de la factura i l'import abans de continuar.</p>
        <section class="billing-review-section" aria-labelledby="billing-inscriptions-heading">
          <h3 id="billing-inscriptions-heading">Dades de les inscripcions</h3>
          <ul class="billing-line-list">
<?php foreach ($scope['lines'] as $line): if (!in_array($line['id_insc'], $selectedIds, true)) continue; ?>
            <li><?= $escape($line['title']) ?></li>
<?php endforeach; ?>
          </ul>
        </section>
        <section class="billing-review-section" aria-labelledby="billing-fiscal-heading">
          <h3 id="billing-fiscal-heading">Destinatari de la factura</h3>
          <dl class="billing-review-grid">
            <div><dt>Nom o raó social</dt><dd><?= $escape($billing['name']) ?></dd></div>
            <div><dt>Document fiscal</dt><dd><?= $escape($billing['nif']) ?></dd></div>
            <div class="billing-review-wide"><dt>Adreça fiscal</dt><dd><?= $escape($billing['address']) ?>, <?= $escape($billing['cp']) ?> <?= $escape($billing['city']) ?><?= trim((string)($billing['province'] ?? '')) !== '' ? ', ' . $escape($billing['province']) : '' ?> · <?= $escape($billing['country']) ?></dd></div>
            <div><dt>Correu de la factura</dt><dd><?= $escape($billing['email'] ?? '') ?></dd></div>
            <div><dt>Tipus de document fiscal</dt><dd><?= $escape($billing['id_type'] ?? 'NIF') ?><?= !empty($billing['id_country']) ? ' · ' . $escape($billing['id_country']) : '' ?></dd></div>
          </dl>
        </section>
        <section class="billing-review-section" aria-labelledby="billing-payment-heading">
          <h3 id="billing-payment-heading">Dades del pagament</h3>
          <dl class="billing-review-grid">
            <div><dt>Import total de la compra</dt><dd><?= $escape($scope['total_amount']) ?> €</dd></div>
            <div><dt>Import abonat anteriorment</dt><dd><?= $escape($scope['paid_before']) ?> €</dd></div>
            <div><dt>Import a pagar ara</dt><dd><strong><?= $escape($amount) ?> €</strong></dd></div>
            <div><dt>Pendent després d'aquest pagament, si es confirma</dt>
              <dd><?php
                $pendingAfterCents = max(0, RedsysExactMoney::cents($scope['pending_before']) - RedsysExactMoney::cents($amount));
                echo $escape(intdiv($pendingAfterCents, 100) . '.' . str_pad((string)($pendingAfterCents % 100), 2, '0', STR_PAD_LEFT));
              ?> €</dd>
            </div>
            <div class="billing-review-wide"><dt>Pagador declarat d'aquest rebut</dt><dd><?= $escape($payer['name']) ?> · <?= $escape($payer['document']) ?></dd></div>
          </dl>
        </section>
        <div class="billing-notice billing-confirmed">
          <p>La confirmació de les dades fiscals encara no ha efectuat cap cobrament. El pagador declarat no és necessàriament el titular de la targeta.</p>
        </div>
      </section>
      <form id="recipient-billing-final-form" class="billing-form" method="post" action="<?= $escape(PrismaPayUrls::url('/pagamentReceptor/')) ?>">
        <input type="hidden" name="source_type" value="<?= $escape($sourceType) ?>">
        <input type="hidden" name="idPag" value="<?= $escape($idpag) ?>">
        <input type="hidden" name="checkout_token" value="<?= $escape($token) ?>">
        <input type="hidden" name="recipient_billing_nonce" value="<?= $escape($nonce) ?>">
        <div class="billing-actions">
          <button class="boto-blau billing-icon-button" type="submit">
            <svg aria-hidden="true" viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>
            Continuar al pagament amb targeta
          </button>
        </div>
      </form>
<?php else: ?>
      <p class="billing-section-intro">Selecciona les inscripcions que pagaràs ara i confirma un únic destinatari fiscal. Si necessites facturar a una altra persona o entitat, prepara un pagament separat per a les inscripcions corresponents.</p>
      <form id="recipient-billing-entry-form" class="billing-form" method="post" action="<?= $escape(PrismaPayUrls::url($formPath)) ?>">
        <input type="hidden" name="idPag" value="<?= $escape($idpag) ?>">
        <input type="hidden" name="<?= $escape($tokenField) ?>" value="<?= $escape($token) ?>">
        <input type="hidden" name="billing_csrf" value="<?= $escape($csrf) ?>">
        <input type="hidden" name="recipient_confirm" value="1">
        <section class="billing-review-section" aria-labelledby="billing-select-heading">
          <h2 id="billing-select-heading">Inscripcions d'aquest pagament</h2>
          <div class="billing-choices">
<?php foreach ($scope['lines'] as $line): if (RedsysExactMoney::cents($line['pending_amount']) <= 0) continue; ?>
            <label class="billing-choice">
              <input type="checkbox" name="selected_inscription_ids[]" value="<?= $escape($line['id_insc']) ?>" <?= in_array($line['id_insc'], $selectedIds, true) ? 'checked' : '' ?>>
              <span class="billing-choice-text"><?= $escape($line['title']) ?><small>Pendent: <?= $escape($line['pending_amount']) ?> €</small></span>
            </label>
<?php endforeach; ?>
          </div>
          <div class="billing-fields" style="margin-top:22px">
            <div class="billing-field">
              <label for="recipient-amount">Import que pagaràs ara (€)</label>
              <input class="form-control" id="recipient-amount" name="recipient_amount" required inputmode="decimal" maxlength="13" value="<?= $escape($amount) ?>">
            </div>
          </div>
        </section>
        <section class="billing-review-section" aria-labelledby="billing-payer-heading">
          <h2 id="billing-payer-heading">Pagador declarat</h2>
          <p class="billing-section-intro">La persona que paga pot ser diferent del destinatari de la factura.</p>
          <div class="billing-fields">
            <div class="billing-field billing-field--wide">
              <label for="payer-name">Nom i cognoms o raó social</label>
              <input class="form-control" id="payer-name" name="payer_name" required maxlength="150" value="<?= $escape($payer['name']) ?>">
            </div>
            <div class="billing-field">
              <label for="payer-document">NIF/CIF o document del pagador declarat</label>
              <input class="form-control" id="payer-document" name="payer_document" required maxlength="30" value="<?= $escape($payer['document']) ?>">
            </div>
          </div>
        </section>
        <section class="billing-review-section" aria-labelledby="billing-recipient-heading">
          <h2 id="billing-recipient-heading">Destinatari de la factura</h2>
          <p class="billing-section-intro">La factura correspondrà a un únic destinatari fiscal per aquest pagament.</p>
          <div class="billing-fields">
<?php foreach ([
    'name'=>'Nom i cognoms o raó social',
    'nif'=>'NIF/CIF o document fiscal',
    'email'=>'Correu per a la factura',
    'address'=>'Adreça fiscal',
    'cp'=>'Codi postal',
    'city'=>'Població',
    'province'=>'Província (obligatòria si el país és ES)',
    'country'=>'País (ISO, 2 lletres)',
] as $field=>$labelText): ?>
            <div class="billing-field<?= in_array($field, ['name','address'], true) ? ' billing-field--wide' : '' ?>">
              <label for="billing-<?= $escape($field) ?>"><?= $escape($labelText) ?></label>
              <input class="form-control" id="billing-<?= $escape($field) ?>" name="billing_<?= $escape($field) ?>"
                <?= $field !== 'province' ? 'required' : '' ?> type="<?= $field === 'email' ? 'email' : 'text' ?>"
                maxlength="<?= $field === 'name' ? '120' : ($field === 'country' ? '2' : '180') ?>"
                value="<?= $escape($billing[$field] ?? '') ?>">
            </div>
<?php endforeach; ?>
          </div>
          <details class="billing-document-details"<?= (($billing['country'] ?? 'ES') !== 'ES' || in_array($billing['id_type'] ?? '', ['02','03','04','05','06'], true)) ? ' open' : '' ?>>
            <summary>Document fiscal: informació addicional quan correspongui</summary>
            <?= FiscalRecipientIdentification::fieldsHtml($billing) ?>
          </details>
        </section>
        <div class="billing-notice">
          <p>Abans de continuar, comprova especialment les dades fiscals. Si cal rectificar una factura després de l'emissió, hauràs de contactar amb Secretaria; una rectificació no modifica retroactivament la data original.</p>
        </div>
        <div class="billing-actions">
          <button class="boto-blau billing-icon-button billing-continue-button" type="submit">
            Confirmar dades i revisar el rebut
            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>
          </button>
        </div>
      </form>
<?php endif; ?>
    </div>
  </section>
</main>
<footer id="prisma-checkout-footer" class="prisma-footer" aria-label="Peu de pàgina de PrisMa">
  <div class="billing-fallback-footer">
    <p>© <?= date('Y') ?> Associació PrisMa ·
      <a href="<?= $escape($billingMarketingBase) ?>/avis-legal">Avís legal</a> ·
      <a href="<?= $escape($billingMarketingBase) ?>/politica-privacitat">Privacitat</a> ·
      <a href="<?= $escape($billingMarketingBase) ?>/cookies">Cookies</a>
    </p>
  </div>
</footer>
</body>
</html>
