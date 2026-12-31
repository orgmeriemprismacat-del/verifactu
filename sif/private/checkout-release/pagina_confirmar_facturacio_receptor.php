<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');


require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
require_once PrismaWebLayout::path('inc/FiscalProvinceProposal.php');
require_once PrismaWebLayout::path('inc/RecipientScopedCheckout.php');
require_once PrismaWebLayout::path('inc/RecipientScopedBillingConfirmation.php');
require_once PrismaWebLayout::path('inc/RecipientScopedReturnContext.php');
require_once PrismaWebLayout::path('inc/SifRecipientPaymentIntentClient.php');
require_once PrismaWebLayout::path('inc/FiscalRecipientIdentification.php');

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: strict-origin'); header('X-Content-Type-Options: nosniff');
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
    . "form-action 'self' " . $billingWebAssetsBase . "; base-uri 'none'; frame-ancestors 'none'; "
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
// The PAY gateway has revalidated this proof against the live session and
// signed PACK/GRUP token. Carry it across each billing POST, never in the URL.
// Do not mint a proof, trust the posted value alone, or carry ordinary OTP.
$freshAuthorization = $_POST['fresh_authorization'] ?? null;
$verifiedPaymentAccess = $GLOBALS['prisma_payment_verified_payer'] ?? null;
if (!in_array($sourceType, ['PACK', 'GRUP'], true)
    || !is_string($freshAuthorization)
    || preg_match('/^[a-f0-9]{64}$/D', $freshAuthorization) !== 1
    || ($GLOBALS['prisma_grouped_payment_otp_verified'] ?? false) !== true
    || !is_array($verifiedPaymentAccess)
    || ($verifiedPaymentAccess['source'] ?? null) !== 'PAY_ACCESS_FRESH_ENROLLMENT'
    || ($verifiedPaymentAccess['source_type'] ?? null) !== $sourceType
    || !is_int($verifiedPaymentAccess['idpag'] ?? null)
    || (string) $verifiedPaymentAccess['idpag'] !== ($_POST['idPag'] ?? null)) {
    $freshAuthorization = null;
}
$errorMessage = null; $confirmed = false; $selectedIds = [];
$noBalance = false; $terminalError = false; $fiscalChoice = null; $resumingBankAttempt = false;
$billing = array_fill_keys(['name','nif','address','cp','city','province','email'], '');
$billing['country'] = 'ES'; $billing['id_type'] = 'NIF';
$payer = ['name' => '', 'document' => ''];
try {
    $token = $_POST[$tokenField] ?? null; $rawIdpag = $_POST['idPag'] ?? null;
    $phase = $_POST['recipient_confirm'] ?? null;
    // A submitted challenge is a correction attempt even if its action marker
    // is missing or malformed. Never fall back to a fresh resume in that case.
    $editAttempt = ($_POST['recipient_edit'] ?? null) === '1';
    $confirmationAttempt = !$editAttempt && (array_key_exists('recipient_confirm', $_POST)
        || array_key_exists('billing_csrf', $_POST));
    if (array_key_exists('recipient_edit', $_POST)
        && (!$editAttempt || array_key_exists('recipient_confirm', $_POST))) {
        throw new RuntimeException('RECIPIENT_CHECKOUT_POST_INVALID', 409);
    }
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
        if (!is_string($previousView) || $confirmationAttempt || $editAttempt) {
            throw new RuntimeException('RECIPIENT_CHECKOUT_POST_INVALID', 409);
        }
        $previousIdentity = RecipientScopedReturnContext::resolve($previousView);
        $handoff = RecipientScopedReturnContext::continuation($previousView);
        if (!is_array($handoff) || $previousIdentity['source_type'] !== $sourceType
            || $previousIdentity['idpag'] !== $idpag || $handoff['checkout_token'] !== $token
            || !is_string($handoff['request_key'] ?? null)) {
            throw new RuntimeException('RECIPIENT_PREVIOUS_PAYMENT_NOT_CONFIRMED', 409);
        }
        $previousPayment = $client->status($previousIdentity);
        if (!in_array($previousPayment['status'] ?? null, ['CONFIRMED', 'REJECTED'], true)
            && !(($previousPayment['status'] ?? null) === 'CANCELLED' && ($previousPayment['retry_verified'] ?? false) === true)) {
            throw new RuntimeException('RECIPIENT_PREVIOUS_PAYMENT_NOT_CONFIRMED', 409);
        }
        $settledRequestKey = $handoff['request_key'];
    }
    $resume = null;
    if ($editAttempt) {
        $editCsrf = $_POST['billing_csrf'] ?? null;
        $editNonce = $_POST['recipient_billing_nonce'] ?? null;
        if (!is_string($editCsrf) || !preg_match('/^[a-f0-9]{64}$/D', $editCsrf)
            || !is_string($editNonce) || !preg_match('/^[a-f0-9]{64}$/D', $editNonce)) {
            throw new RuntimeException('RECIPIENT_BILLING_CONFIRMATION_STALE', 409);
        }
        $edit = RecipientScopedBillingConfirmation::editConfirmed(
            $sourceType, $idpag, $token, $editCsrf, $editNonce
        );
    } elseif ($confirmationAttempt) {
        $csrf = $_POST['billing_csrf'] ?? null;
        if (!is_string($csrf) || !preg_match('/^[a-f0-9]{64}$/D', $csrf)) {
            throw new RuntimeException('RECIPIENT_BILLING_CONFIRMATION_STALE', 409);
        }
        // Collect malformed values without reflecting or rejecting them here:
        // the session boundary must authenticate and revoke prior consent first.
        $confirmationInputValid = $phase === '1';
        $rawFiscalChoice = $_POST['billing_source_choice'] ?? null;
        $fiscalChoice = is_string($rawFiscalChoice) && strlen($rawFiscalChoice) <= 100
            ? $rawFiscalChoice : null;
        // An absent fiscal selection is a recoverable 422 after authenticating
        // the CSRF. Never silently turn it into prefilled fiscal consent.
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
    if ($editAttempt) {
        // The old review nonce is revoked before returning to editable data.
        // The SIF scope is checked again by confirm() before any new review.
        $scope = $edit['scope'];
        $csrf = $edit['csrf'];
        $billing = $edit['billing'];
        $payer = $edit['payer'];
        $selectedIds = $edit['selected_inscription_ids'];
        $amount = $edit['requested_amount'];
        $fiscalChoice = $edit['fiscal_choice'];
    } elseif ($resume !== null) {
        // A lost first response must not discard the only stable SIF request
        // key. No scope preview is attempted while this receipt is unresolved.
        $scope = $resume['scope']; $request = $resume['request']; $nonce = $resume['nonce'];
        $billing = $request['billing_confirmation']['billing'];
        $payer = $request['billing_confirmation']['payer'];
        $selectedIds = $request['selected_inscription_ids'];
        $amount = $request['requested_amount']; $confirmed = true;
        $resumingBankAttempt = !empty($resume['attempted']);
        $errorMessage = 'Ja hi ha un intent de pagament iniciat amb aquestes dades fiscals. No es poden canviar mentre aquest intent està pendent de conciliació. Reprèn-lo o consulta’n l’estat; no es crearà un segon cobrament.';
    } else {
    $scope = $client->scope($sourceType, $idpag);
    if (RedsysExactMoney::cents($scope['pending_before']) <= 0) {
        // Display the same branded shell without ever preparing a new receipt.
        $noBalance = true;
        $amount = '0.00';
    } elseif ($confirmationAttempt) {
        $result = RecipientScopedBillingConfirmation::confirm(
            $scope, $token, $csrf, $selection, $amountInput, $input, $payer,
            $confirmationInputValid, $fiscalChoice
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
        // Preserve the legacy declared-payer handoff: GRUP posts its editable
        // payer document as "nif", while PACK commonly posts it as "dni".
        // The card holder is NOT inferred from the fiscal recipient.
        $payerNameInput = $_POST['nom-titular'] ?? '';
        $payerDocumentInput = $sourceType === 'GRUP'
            ? ($_POST['nif'] ?? $_POST['dni'] ?? '')
            : ($_POST['dni'] ?? $_POST['nif'] ?? '');
        if (!is_string($payerNameInput) || strlen($payerNameInput) > 600
            || !is_string($payerDocumentInput) || strlen($payerDocumentInput) > 30) {
            throw new RuntimeException('PAYMENT_PAYER_DATA_INVALID', 422);
        }
        $payer['name'] = trim($payerNameInput);
        $payer['document'] = trim($payerDocumentInput);
        // The original PACK/GRUP flow uses the authenticated inscription or
        // responsible record as a suggested payer when WEB leaves the name blank.
        // Never choose among several different SIF fiscal proposals.
        $trustedPayerProposals = is_array($scope['billing_proposals'] ?? null)
            ? $scope['billing_proposals'] : [];
        if (count($trustedPayerProposals) === 1) {
            $trustedPayerBilling = $trustedPayerProposals[0]['billing'] ?? [];
            if ($payer['name'] === '' && is_string($trustedPayerBilling['name'] ?? null)) {
                $payer['name'] = trim($trustedPayerBilling['name']);
            }
            if ($payer['document'] === '' && is_string($trustedPayerBilling['nif'] ?? null)) {
                $payer['document'] = trim($trustedPayerBilling['nif']);
            }
        }
    }
    }
} catch (Throwable $error) {
    $recoverable = CourseBillingConfirmation::validationMessage($error);
    if (($confirmationInputValid ?? false) && isset($scope, $csrf, $input, $payer) && ($recoverable !== null
        || in_array($error->getMessage(), ['RECIPIENT_CHECKOUT_SELECTION_INVALID',
            'PAYMENT_PAYER_DATA_INVALID', 'RECIPIENT_BILLING_SELECTION_DIFFERENT_RECEIVER',
            'RECIPIENT_FISCAL_CHOICE_REQUIRED'], true))) {
        http_response_code(422);
        $errorMessage = $recoverable ?? ($error->getMessage() === 'RECIPIENT_FISCAL_CHOICE_REQUIRED'
            ? 'Abans de revisar el rebut, selecciona si vols confirmar les dades fiscals de la inscripció o introduir-ne unes altres.'
            : ($error->getMessage() === 'RECIPIENT_BILLING_SELECTION_DIFFERENT_RECEIVER'
                ? 'Alguna inscripció seleccionada ja té un destinatari fiscal confirmat diferent. Revisa les dades o selecciona les inscripcions d’un mateix destinatari.'
                : 'Revisa les inscripcions, l’import i les dades del pagador d’aquest rebut.'));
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
// The fiscal-source decision is a mandatory screen on each NEW payment.
// Previous unlaunched reviews cannot silently bypass it. Attempts already
// handed to SIF/Redsys are frozen and may only be recovered, never edited.
$billingProposals = is_array($scope['billing_proposals'] ?? null) ? $scope['billing_proposals'] : [];
if (!$terminalError && !$confirmed && !$noBalance && !($confirmationAttempt ?? false) && !($editAttempt ?? false)) {
    // A single SIF-backed proposal may prefill the form. Several distinct
    // proposals must never imply a silently chosen fiscal recipient.
    $fiscalChoice = count($billingProposals) === 1 ? $billingProposals[0]['choice'] : 'other';
    if (count($billingProposals) === 1) {
        $billing = $billingProposals[0]['billing'];
    }
}
// PACK: one deduplicated SIF proposal means matching inscription fiscal data.
// GRUP: the sole authorized proposal is the responsible from respGrups;
// participant documents must never prefill the fiscal recipient.
// In both cases the buyer must still explicitly review and confirm the data.
$recipientFiscalSummaryAvailable = count($billingProposals) === 1
    && ($sourceType === 'PACK'
        || ($sourceType === 'GRUP' && ($billingProposals[0]['choice'] ?? null) === 'responsible'));
$recipientCollapsedByDefault = $recipientFiscalSummaryAvailable && !$terminalError
    && !$confirmed && !$noBalance && $errorMessage === null
    && !($confirmationAttempt ?? false) && !($editAttempt ?? false);
// Only the editable, unsigned draft is prefilled; never change a review or replay.
$billingProvinceSuggested = '';
if (!$confirmed && !$terminalError && !$noBalance) {
    $billingProvinceSuggested = FiscalProvinceProposal::missing($billing);
    $billing = FiscalProvinceProposal::editableDraft($billing);
}
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

<!doctype html>
<html lang="ca">
<head>
    <script defer src="/js1619773569/prisma-autocomplete-off.js?ver=20261121"></script>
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
    /* Recipient-scoped additions only; the course classes above provide visual parity. */
    body.billing-checkout{min-height:100vh;display:flex;flex-direction:column;margin:0}
    .billing-page{width:100%;flex:1 0 auto;box-sizing:border-box}
    .billing-line-list{list-style:none;margin:0;padding:0}
    .billing-line-list li{margin:0;padding:10px 0;border-top:1px solid #e1e7f0;line-height:1.5;overflow-wrap:anywhere}
    .billing-line-list li:first-child{border-top:0;padding-top:0}
    .billing-line-list li:last-child{padding-bottom:0}
    .billing-pack-courses{list-style:none;margin:7px 0 0;padding:0;font-size:.93rem;line-height:1.5}
    .billing-pack-courses li{margin:3px 0;color:#4d5c72;font-weight:400;overflow-wrap:anywhere}
    .billing-pack-courses li::before{content:"•";color:#496baa;margin-right:8px}
    .billing-pack-title{font-weight:700;line-height:1.45}
    .billing-summary .billing-pack-title{max-width:660px}
    .billing-choices{display:grid;gap:12px}
    .billing-form .billing-choice{display:flex;align-items:flex-start;gap:13px;border:1px solid #e0e5ed;background:#fafbfd;border-radius:6px;padding:15px;margin:0;cursor:pointer}
    .billing-form .billing-choice input[type="checkbox"]{flex:0 0 19px;width:19px;height:19px;margin:3px 0 0;accent-color:#496baa}
    /* The shared course form sizes text inputs broadly. The mandatory
       fiscal-source options must remain native, accessible radio controls. */
    .billing-form .billing-choice input[type="radio"]{
      flex:0 0 19px;width:19px;max-width:19px;height:19px;min-height:19px;
      padding:0;margin:3px 0 0;border:0;accent-color:#496baa;box-shadow:none;
      cursor:pointer;
    }
    .billing-fiscal-source{margin:0 0 22px}
    .billing-fiscal-source .billing-choices{margin:12px 0 0}
    .billing-fiscal-source input[type="radio"]:focus-visible{outline:3px solid #b0c5eb;outline-offset:2px}
    .billing-choice-text{display:block;flex:1;min-width:0;color:#333;font-weight:600;overflow-wrap:anywhere}
    .billing-choice-text small{display:block;color:#657386;font-weight:400;font-size:.87rem;margin-top:5px}
    .billing-receipt-hint{font-size:.9rem;color:#606a77;margin-top:14px}
    .billing-section-intro{font-size:.93rem;color:#606a77;margin:0 0 18px}
    .billing-form .billing-review-section{margin-top:22px}
    .billing-payment-options{margin:20px 0 0;padding:12px 15px;border:1px solid #e0e5ed;border-radius:4px;background:#fafbfd}
    .billing-payment-options summary{cursor:pointer;color:var(--text-blue-link,#496baa);font-weight:600}
    .billing-payment-options[open] summary{margin-bottom:10px}
    .billing-payment-options p{font-size:.9rem;color:#5d6979;margin:0 0 14px}
    .billing-compact-price{font-size:1.3rem}
    @media(max-width:575px){
      .billing-form .billing-choice{padding:12px}
      .billing-compact-price{font-size:1.45rem}
    }
  </style>
<script defer src="/js1619773569/prisma-fiscal-province.js?ver=20261230b"></script>
<script defer src="/js1619773569/pay-billing-confirmation-shell.js?ver=uc088-recipient-shell-20261116-province-20261230b"></script>
  <script defer src="/js1619773569/pay-recipient-fiscal-choice.js?ver=uc088-fiscal-editor-course-20261117-province-20261230b"></script>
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
      <p class="billing-intro">Comprova les dades de la persona o entitat que rebrà la factura abans de continuar.</p>
    </div>
<?php if (!$terminalError): ?>
    <div class="billing-summary">
      <div>
<?php if ($sourceType === 'PACK'): ?>
        <span class="billing-summary-label">Inscripció</span>
        <p class="billing-course billing-pack-title"><?= $escape(trim((string) ($scope['purchase_title'] ?? '')) !== '' ? $scope['purchase_title'] : 'Pack de cursos') ?></p>
        <ul class="billing-pack-courses" aria-label="Cursos inclosos al pack">
<?php foreach ($scope['lines'] as $line): if ($confirmed && !in_array($line['id_insc'], $selectedIds, true)) continue; ?>
          <li><?= $escape($line['title']) ?></li>
<?php endforeach; ?>
        </ul>
<?php else: ?>
        <span class="billing-summary-label">Inscripcions <?= $confirmed ? "d'aquest rebut" : 'de la compra' ?> (<?= $escape($label) ?>)</span>
        <p class="billing-course"><?= $confirmed ? count($selectedIds) : count($scope['lines']) ?> inscripcions</p>
<?php endif; ?>
      </div>
      <div>
        <span class="billing-summary-label">Import a pagar ara</span>
        <div class="billing-price"><span id="recipient-header-amount"><?= $escape($confirmed || $sourceType === 'PACK' ? $amount : $scope['pending_before']) ?></span> €</div>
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
      </section>
      <form autocomplete="off" id="recipient-billing-final-form" class="billing-form" method="post" action="<?= $escape(PrismaPayUrls::url('/pagamentReceptor/')) ?>">
        <input type="hidden" name="source_type" value="<?= $escape($sourceType) ?>">
        <input type="hidden" name="idPag" value="<?= $escape($idpag) ?>">
        <input type="hidden" name="checkout_token" value="<?= $escape($token) ?>">
        <input type="hidden" name="recipient_billing_nonce" value="<?= $escape($nonce) ?>">
<?php if ($freshAuthorization !== null): ?>
        <input type="hidden" name="fresh_authorization" value="<?= $escape($freshAuthorization) ?>">
<?php endif; ?>
<?php if (!$resumingBankAttempt): ?>
        <input type="hidden" name="<?= $escape($tokenField) ?>" value="<?= $escape($token) ?>">
        <input type="hidden" name="billing_csrf" value="<?= $escape($csrf) ?>">
<?php endif; ?>
        <div class="billing-actions billing-actions--split">
<?php if (!$resumingBankAttempt): ?>
          <button class="billing-secondary billing-icon-button" type="submit"
            formaction="<?= $escape(PrismaPayUrls::url($formPath)) ?>"
            name="recipient_edit" value="1" formnovalidate>
            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L9 17l-4 1 1-4Z"/></svg>
            Tornar a les dades fiscals
          </button>
<?php endif; ?>
          <button class="boto-blau billing-icon-button" type="submit">
            <svg aria-hidden="true" viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>
            <?= $resumingBankAttempt ? 'Reprendre o consultar el pagament anterior' : 'Continuar al pagament amb targeta' ?>
          </button>
        </div>
      </form>
<?php else: ?>
      <form autocomplete="off" id="recipient-billing-entry-form" data-province-suggested="<?= $escape($billingProvinceSuggested) ?>" class="billing-form" method="post" action="<?= $escape(PrismaPayUrls::url($formPath)) ?>" data-recipient-summary="<?= $recipientCollapsedByDefault ? '1' : '0' ?>">
        <input type="hidden" name="idPag" value="<?= $escape($idpag) ?>">
        <input type="hidden" name="<?= $escape($tokenField) ?>" value="<?= $escape($token) ?>">
        <input type="hidden" name="billing_csrf" value="<?= $escape($csrf) ?>">
        <input type="hidden" name="recipient_confirm" value="1">
<?php if ($freshAuthorization !== null): ?>
        <input type="hidden" name="fresh_authorization" value="<?= $escape($freshAuthorization) ?>">
<?php endif; ?>
<?php if ($recipientFiscalSummaryAvailable): ?>
        <section id="recipient-billing-initial-summary" class="billing-initial-summary" hidden aria-labelledby="recipient-billing-summary-heading">
          <div class="billing-initial-summary-header">
            <h2 id="recipient-billing-summary-heading">Dades de facturació</h2>
            <button id="recipient-billing-edit-toggle" class="boto-blau billing-icon-button billing-edit-primary" type="button" hidden
              aria-controls="recipient-billing-editable-fields" aria-expanded="false">
              <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L9 17l-4 1 1-4Z"/></svg>
              Modificar dades fiscals
            </button>
          </div>
<?php if ($sourceType === 'GRUP'): ?>
          <p class="billing-fiscal-recipient-note">Aquestes són les dades del responsable del grup indicades a la inscripció. Comprova que són les dades fiscals correctes abans de continuar. Pots modificar-les si el destinatari real de la factura és un altre.</p>
<?php else: ?>
          <p class="billing-fiscal-recipient-note">La factura pot anar a nom de l'alumne o d'una altra persona o entitat, segons qui sigui el destinatari real del servei. No cal que coincideixi amb el titular de la targeta.</p>
<?php endif; ?>
          <dl class="billing-review-grid">
            <div><dt>Nom o raó social</dt><dd><?= $escape($billing['name'] ?? '') ?></dd></div>
            <div><dt>NIF o document fiscal</dt><dd><?= $escape($billing['nif'] ?? '') ?></dd></div>
            <div class="billing-review-wide"><dt>Adreça fiscal</dt><dd><?= $escape($billing['address'] ?? '') ?></dd></div>
            <div><dt>Codi postal</dt><dd><?= $escape($billing['cp'] ?? '') ?></dd></div>
            <div><dt>Població</dt><dd><?= $escape($billing['city'] ?? '') ?></dd></div>
            <div><dt>Província o regió</dt><dd id="recipient-billing-summary-province"><?= trim((string) ($billing['province'] ?? '')) !== '' ? $escape($billing['province']) : 'Pendent de completar' ?></dd></div>
            <div><dt>País del domicili</dt><dd><?= $escape($billing['country'] ?? '') ?></dd></div>
            <div><dt>Correu de facturació</dt><dd><?= $escape($billing['email'] ?? '') ?></dd></div>
            <div><dt>Tipus de document fiscal</dt><dd><?= $escape($billing['id_type'] ?? 'NIF') ?></dd></div>
          </dl>
        </section>
<?php endif; ?>
        <div id="recipient-billing-editable-fields">
          <p class="billing-fiscal-recipient-note">Pots corregir les dades fiscals abans de revisar-les.</p>
          <p class="billing-fiscal-recipient-note">La factura pot anar a nom de l'alumne o d'una altra persona o entitat, segons qui sigui el destinatari real del servei. No cal que coincideixi amb el titular de la targeta.</p>
          <?php // These non-editable controls keep the authorised SIF receipt scope,
          // initial amount and prior-step payer on the original POST. They do not
          // infer the card holder or bypass server-side financial validation. ?>
          <?php // Fiscal choice and payer remain private transport values;
          // selection and amount stay user-editable only in an optional
          // disclosure, not in the standard CURS-style fiscal form. ?>
          <input type="radio" name="billing_source_choice" value="<?= $escape(in_array($fiscalChoice, array_merge(['other'], array_column($billingProposals, 'choice')), true) ? $fiscalChoice : 'other') ?>" checked required hidden>
          <input type="hidden" name="payer_name" value="<?= $escape($payer['name']) ?>">
          <input type="hidden" name="payer_document" value="<?= $escape($payer['document']) ?>">
          <div class="billing-fields" id="recipient-billing-fields">
<?php foreach ([
    'name'=>'Nom i cognoms o raó social',
    'nif'=>'NIF',
    'email'=>'Correu per a la factura',
    'address'=>'Adreça fiscal',
    'cp'=>'Codi postal',
    'city'=>'Població',
    'province'=>'Província (obligatòria si país ES)',
    'country'=>'País (ISO, 2 lletres)',
] as $field=>$labelText): ?>
            <div class="billing-field<?= in_array($field, ['name','address'], true) ? ' billing-field--wide' : '' ?>">
              <label for="billing-<?= $escape($field) ?>"><?= $escape($labelText) ?></label>
              <input class="form-control" id="billing-<?= $escape($field) ?>" name="billing_<?= $escape($field) ?>"
                <?= $field !== 'province' ? 'required' : '' ?> type="<?= $field === 'email' ? 'email' : 'text' ?>"
                maxlength="<?= match ($field) { 'name' => '120', 'nif', 'cp' => '20', 'email' => '190', 'city', 'province' => '100', 'country' => '2', default => '180' } ?>"
                value="<?= $escape($billing[$field] ?? '') ?>">
<?php if ($field === 'province'): ?>
              <p class="billing-province-hint" id="recipient-billing-province-hint">Si el país és Espanya, proposem la província segons el codi postal. Pots corregir-la.</p>
<?php endif; ?>
            </div>
<?php endforeach; ?>
          </div>
          <details class="billing-document-details"<?= (($billing['country'] ?? 'ES') !== 'ES' || in_array($billing['id_type'] ?? '', ['02','03','04','05','06'], true)) ? ' open' : '' ?>>
            <summary>Document fiscal: informació addicional quan correspongui</summary>
            <?= FiscalRecipientIdentification::fieldsHtml($billing) ?>
          </details>
          <details id="recipient-payment-options" class="billing-payment-options"<?= $sourceType === 'GRUP' ? ' hidden' : '' ?>>
            <summary>Necessites fraccionar o separar el pagament?</summary>
            <p>Només si vols pagar una part o necessites facturar inscripcions a destinataris diferents, tria quines inclou aquest rebut i revisa l'import. Cada rebut continuarà tenint un únic destinatari fiscal.</p>
            <div class="billing-choices" role="group" aria-label="Inscripcions per a aquest rebut">
<?php foreach ($scope['lines'] as $line): if (RedsysExactMoney::cents($line['pending_amount']) <= 0) continue; ?>
              <label class="billing-choice">
                <input type="checkbox" name="selected_inscription_ids[]" data-pending-amount="<?= $escape($line['pending_amount']) ?>" value="<?= $escape($line['id_insc']) ?>" <?= in_array($line['id_insc'], $selectedIds, true) ? 'checked' : '' ?>>
                <span class="billing-choice-text"><?= $escape($line['title']) ?><small>Pendent: <?= $escape($line['pending_amount']) ?> €</small></span>
              </label>
<?php endforeach; ?>
            </div>
            <div class="billing-fields" style="margin-top:16px">
              <div class="billing-field">
                <label for="recipient-amount">Import que pagaràs ara (€)</label>
                <input class="form-control" type="text" id="recipient-amount" name="recipient_amount" required inputmode="decimal" maxlength="13" value="<?= $escape($amount) ?>">
              </div>
            </div>
          </details>
        </div>
        <section class="billing-fiscal-advisory" aria-labelledby="billing-fiscal-advisory-heading">
          <span class="billing-fiscal-advisory-icon" aria-hidden="true">i</span>
          <div class="billing-fiscal-advisory-copy">
            <h2 id="billing-fiscal-advisory-heading">Important: revisa les dades de facturació abans de continuar</h2>
            <p><strong>Un cop emesa una factura, no es pot modificar directament ni canviar-ne la data, el número o el titular.</strong>
              Per aquest motiu, és important que comprovis que les dades fiscals introduïdes són correctes abans de confirmar-les.</p>
            <p>Si necessites una factura a nom d'una empresa, entitat o una altra persona, assegura't d'indicar les dades fiscals corresponents abans de finalitzar el procés.</p>
            <p>Si detectes un error després de l'emissió, hauràs de contactar amb la <strong>Secretaria de PrisMa</strong>.
              Quan legalment correspongui, es podrà tramitar una factura rectificativa, que tindrà la seva pròpia data d'emissió i farà referència a la factura original.</p>
            <p><strong>Tingues en compte que una rectificació no permet canviar retroactivament la data de compra ni la data d'emissió de la factura original.</strong></p>
          </div>
        </section>
        <p class="billing-help billing-edit-message" id="recipient-billing-edit-message" role="status" hidden></p>
        <div class="billing-actions billing-actions--split">
<?php if ($errorMessage === null): ?>
          <button type="button" id="billing-back-to-previous" class="billing-back-link" hidden aria-label="Tornar a la pàgina anterior">← Tornar a la pàgina anterior</button>
<?php endif; ?>
          <button class="boto-blau billing-icon-button billing-continue-button" type="submit">
            Continuar amb el pagament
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
