<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');


require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
require_once PrismaWebLayout::path('CourseCheckoutToken.php');
require_once PrismaWebLayout::path('CourseCheckoutPostGuard.php');
require_once PrismaWebLayout::path('inc/CourseBillingConfirmation.php');
require_once PrismaWebLayout::path('inc/Uc087StudentDocument.php');
require_once PrismaWebLayout::path('inc/Uc019DeniedOfferConsentPolicy.php');
require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
require_once PrismaWebLayout::path('inc/JasomNovicePaymentGate.php');

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
// PAY's browser policy allows trusted same-environment WEB assets. Keep this
// form-only page narrower: no inline JS, no remote scripts, no third-party
// connections, and POST destinations exclusively on the PAY origin.
// PAY-TEST has no paired WEB-TEST host. Do not depend on WEB-DEV or WEB-PROD
// assets in that environment; the self-contained fallback remains usable.
$billingWebAssetsBase = (string) getenv('SIF_ENV') === 'test' ? '' : PrismaPayUrls::webBase();
$billingMarketingBase = $billingWebAssetsBase !== '' ? $billingWebAssetsBase : 'https://www.prisma.cat';
header("Content-Security-Policy: default-src 'none'; script-src 'self'; connect-src 'self'; "
    . "style-src 'self' " . $billingWebAssetsBase . " 'unsafe-inline'; "
    . "img-src 'self' " . $billingWebAssetsBase . " data:; "
    // Only icon font hosts already referenced by PrisMa's shared Font Awesome CSS.
    . "font-src 'self' " . $billingWebAssetsBase
    . " https://cdnjs.cloudflare.com https://use.fontawesome.com data:; "
    . "form-action 'self'; base-uri 'none'; frame-ancestors 'none'; "
    . "frame-src 'none'; object-src 'none'");
header('Content-Type: text/html; charset=utf-8');
// Operational revision marker: permits detecting a partially deployed PAY checkout.
header('X-Prisma-Billing-Revision: uc014-409-trace-20261109');

$enabled = filter_var(getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN);
$drain = filter_var(getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED') ?: '0', FILTER_VALIDATE_BOOLEAN);
$expectedPayHost = (string) parse_url(PrismaPayUrls::base(), PHP_URL_HOST);
$origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
$fetchSite = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));
$fetchMode = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_MODE'] ?? ''));
$fetchDest = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? ''));
$host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
// The billing step runs on the private PAY host only, never on WEB.
// Keep the same fail-closed checks, but log one fixed diagnostic code so a
// legitimate PAY-DEV browser checkout rejected with 403 can be diagnosed
// without recording fiscal data, tokens, cookies, IPs, URLs or request headers.
$billingEntryDenyReason = null;
if (!hash_equals($expectedPayHost, $host)) {
    $billingEntryDenyReason = 'HOST_MISMATCH';
} elseif ($origin !== '' && !hash_equals('https://' . $expectedPayHost, $origin)
    && !CourseBillingConfirmation::isPrivacyNullOriginSameOriginNavigation(
        $origin, $fetchSite, $fetchMode, $fetchDest
    )) {
    $billingEntryDenyReason = 'ORIGIN_MISMATCH';
} elseif ($fetchSite !== '' && $fetchSite !== 'same-origin') {
    $billingEntryDenyReason = 'FETCH_SITE_MISMATCH';
} elseif (!$enabled) {
    $billingEntryDenyReason = 'COURSE_CUTOVER_DISABLED';
} elseif (!$drain) {
    $billingEntryDenyReason = 'LEGACY_DRAIN_NOT_CONFIRMED';
} elseif (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    $billingEntryDenyReason = 'METHOD_NOT_POST';
}
if ($billingEntryDenyReason !== null) {
    error_log('UC014_BILLING_ENTRY_DENIED reason=' . $billingEntryDenyReason);
    http_response_code(403);
    exit('Aquest pas només està disponible durant el checkout SIF autoritzat.');
}

function billingEscape(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$billingError = null;
$posted = $_POST;
$otpEnabled = getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') === '1';
$db = null;
$billingStage = 'AUTHORIZE_CHECKOUT';
try {
    $approved = CourseCheckoutPostGuard::authorize('POST', $posted, static function (array $values) use (&$billingStage): array {
        // Distinguish a bad/missing browser token from a server DB recheck.
        $billingStage = 'CHECKOUT_DATABASE_RECHECK';
        $conn = new ConnexioBBDDSTMT();
        $conn->connectarBD();
        try {
            return JasomNovicePaymentGate::assertCanPrepare($conn->connexio, $values);
        } finally {
            $conn->desconectarBD();
        }
    });

    $billingStage = 'APPROVED_CONTEXT';
    $idPag = (string) $approved['idpag'];
    $checkoutToken = (string) $posted['checkout_token'];
    $amount = (string) $approved['payment_amount'];
    // All three amounts are decimal strings revalidated from WEB; integer cents
    // avoid floats and never create a payment, invoice or fiscal date.
    $totalCents = (int) str_replace('.', '', (string) $approved['total_amount']);
    $paidCents = (int) str_replace('.', '', (string) $approved['already_paid_amount']);
    $nowCents = (int) str_replace('.', '', $amount);
    $afterCents = max(0, $totalCents - $paidCents - $nowCents);
    $pendingAfter = intdiv($afterCents, 100) . '.' . str_pad((string) ($afterCents % 100), 2, '0', STR_PAD_LEFT);
    // The approved WEB denial offer, if present, is reread by the PAY POST
    // gate. Bind its immutable REQUEST_ID, target and full NET amount to the
    // same billing session; never derive assent from the payment amount.
    $uc019AcceptanceRequired = Uc019DeniedOfferConsentPolicy::identity($approved) !== null;
    // UC-014 two-step decision: preview (no fiscal nonce), then final
    // confirmation on /efectPagAuto/. No GET or browser data can skip review.
    $billingAction = $posted['billing_action'] ?? null;
    $attemptedReview = $billingAction === 'review';
    $attemptedEdit = $billingAction === 'edit';
    $reviewScreen = false;
    if (!$attemptedReview && !$attemptedEdit
        && ($billingAction !== null || array_key_exists('billing_csrf', $posted)
            || array_key_exists('confirmar_facturacio', $posted))) {
        throw new RuntimeException('BILLING_REVIEW_ACTION_INVALID');
    }
    if ($attemptedReview) {
        $billingCsrf = $posted['billing_csrf'] ?? null;
        if (!is_string($billingCsrf) || preg_match('/^[a-f0-9]{64}$/D', $billingCsrf) !== 1) {
            throw new RuntimeException('BILLING_REVIEW_STALE');
        }
        $input = [];
        $billingInputRecoverable = true;
        foreach (['name','nif','address','cp','city','province','country','email'] as $key) {
            $input[$key] = $posted['billing_' . $key] ?? null;
            $billingInputRecoverable = $billingInputRecoverable && is_string($input[$key]);
        }
        foreach (['id_type', 'id_country'] as $field) {
            if (array_key_exists('billing_' . $field, $posted)) {
                $input[$field] = $posted['billing_' . $field];
                $billingInputRecoverable = $billingInputRecoverable && is_string($input[$field]);
            }
        }
        $acceptedOffer = !$uc019AcceptanceRequired
            || ($posted['uc019_accept_offer'] ?? null) === '1';
        $billingStage = 'REVIEW_SESSION';
        $review = CourseBillingConfirmation::review(
            $approved, $checkoutToken, $billingCsrf, $input, $acceptedOffer
        );
        $billing = $review['billing'];
        $payer = $review['payer'];
        $student = $review['student'];
        $reviewNonce = $review['review_nonce'];
        $csrf = $review['csrf'];
        $reviewScreen = true;
    } elseif ($attemptedEdit) {
        $billingCsrf = $posted['billing_csrf'] ?? null;
        $oldReviewNonce = $posted['billing_review_nonce'] ?? null;
        if (!is_string($billingCsrf) || !is_string($oldReviewNonce)) {
            throw new RuntimeException('BILLING_REVIEW_STALE');
        }
        $billingStage = 'EDIT_SESSION';
        $edit = CourseBillingConfirmation::editReviewed(
            $approved, $checkoutToken, $billingCsrf, $oldReviewNonce
        );
        $billing = $edit['billing'];
        $payer = $edit['payer'];
        $student = $edit['student'];
        $csrf = $edit['csrf'];
    } else {
        $billingStage = 'ENROLLMENT_READ';
        $db = new ConnexioBBDDSTMT();
        $db->connectarBD();
        $billingStage = 'ENROLLMENT_FETCH';
        $stmt = $db->connexio->prepare(
            'SELECT NOM, COGNOMS, DNI, ADRECA, Codi_Postal, Poblacio, CORREU, TIPUS_DOCUMENT, PAIS_EMISSOR_DOCUMENT
               FROM inscripcions WHERE IDPAG = ? AND ID = ? LIMIT 1'
        );
        $enrollmentId = (int) $approved['enrollment_id'];
        $stmt->bind_param('si', $idPag, $enrollmentId);
        $stmt->execute();
        $stmt->bind_result($name, $surname, $nif, $address, $postcode, $city, $email, $studentDocumentType, $studentIssuerCountry);
        if (!$stmt->fetch()) {
            throw new RuntimeException('BILLING_ENROLLMENT_NOT_FOUND');
        }
        $stmt->close();
        // Legacy rows legitimately have both document fields NULL. New rows
        // must be consistent; this is a format check, never a proof of authenticity.
        $studentDocument = null;
        if ($studentDocumentType !== null || $studentIssuerCountry !== null) {
            if (!is_string($studentDocumentType) || !is_string($studentIssuerCountry)) {
                throw new RuntimeException('UC087_STUDENT_DOCUMENT_INCOMPLETE');
            }
            try {
                $studentDocument = Uc087StudentDocument::fromRequest([
                    'dni' => (string) $nif,
                    'tipus_document' => $studentDocumentType,
                    'pais_emissor_document' => $studentIssuerCountry,
                ]);
            } catch (InvalidArgumentException $error) {
                throw new RuntimeException('UC087_STUDENT_DOCUMENT_INVALID', 0, $error);
            }
        }
        $db->desconectarBD();
        $db = null;
        if ($otpEnabled) {
            // PAY's native router has already validated the email-granted
            // server-side session for this exact CURS checkout token.
            $verified = $GLOBALS['prisma_payment_verified_payer'] ?? null;
            if (!is_array($verified)
                || ($verified['source'] ?? null) !== 'PAY_ACCESS_EMAIL_VERIFIED'
                || !is_string($verified['name'] ?? null)
                || !in_array($verified['kind'] ?? '', ['ALUMNE', 'PAGADOR_AUTORITZAT'], true)) {
                throw new RuntimeException('PAYMENT_OTP_VERIFICATION_REQUIRED');
            }
            $payer = [
                'name' => $verified['name'],
                // Student's existing academic document remains server-only.
                // An authorized centre has no declared NIF until fiscal review.
                'document' => $verified['kind'] === 'ALUMNE'
                    ? (string) $verified['document'] : '',
                'source' => 'PAY_ACCESS_EMAIL_VERIFIED',
            ];
            $student = $verified['kind'] === 'ALUMNE'
                ? ['name' => trim((string) $name . ' ' . (string) $surname),
                   'document' => (string) $nif, 'email' => (string) $email]
                : ['name' => '', 'document' => '', 'email' => ''];
        } else {
            if (!is_string($posted['nom-titular'] ?? null)
                || !is_string($posted['dni'] ?? null)) {
                throw new RuntimeException('BILLING_PAYER_POST_MALFORMED');
            }
            $payer = [
                'name' => $posted['nom-titular'],
                'document' => $posted['dni'],
            ];
            $student = [
                'name' => trim((string) $name . ' ' . (string) $surname),
                'document' => (string) $nif,
                'email' => (string) $email,
            ];
        }
        $billingStage = 'BEGIN_BILLING_SESSION';
        $csrf = CourseBillingConfirmation::begin(
            $approved, $checkoutToken, $payer, $student
        );
        $billing = [
            'name' => trim((string) $name . ' ' . (string) $surname),
            'nif' => (string) $nif,
            'address' => (string) $address,
            'cp' => (string) $postcode,
            'city' => (string) $city,
            'province' => '',
            'country' => 'ES',
            'email' => (string) $email,
        ];
        if ($otpEnabled && ($verified['kind'] ?? '') === 'PAGADOR_AUTORITZAT') {
            // The centre may review its OWN fiscal data. An email grant is not
            // permission to expose the student's NIF, email or address.
            $billing = [
                'name' => (string) $verified['name'], 'nif' => '',
                'address' => '', 'cp' => '', 'city' => '',
                'province' => '', 'country' => 'ES',
                'email' => (string) $verified['email'],
            ];
        }
        // UC-087: the academic student document is only an EDITABLE
        // suggestion if the fiscal recipient is the student. Do not silently
        // represent a declared passport as AEAT NIF merely because the
        // default domicile is ES. An expressly different fiscal recipient
        // is still entered and confirmed independently by the buyer.
        if (is_array($studentDocument)
            && !($otpEnabled && ($verified['kind'] ?? '') === 'PAGADOR_AUTORITZAT')) {
            $academicType = $studentDocument['type'];
            $billing['id_type'] = match ($academicType) {
                'DNI', 'NIE' => 'NIF',
                'PASSAPORT' => '03',
                'DOC_ID_ESTRANGER' => '04',
                'ALTRE_ACREDITATIU' => '06',
            };
            if ($academicType !== 'DNI' && $academicType !== 'NIE') {
                $billing['id_country'] = $studentDocument['country'];
            }
        }
    }
} catch (Throwable $error) {
    if ($db !== null) {
        try { $db->desconectarBD(); } catch (Throwable $ignored) {}
    }
    $billingError = CourseBillingConfirmation::validationMessage($error);
    // Only a safe field identifier is exposed, never the rejected fiscal data.
    $billingInvalidField = '';
    if ($billingError !== null && $error instanceof RuntimeException
        && str_starts_with($error->getMessage(), 'BILLING_FIELD_INVALID_')) {
        $candidateField = substr($error->getMessage(), strlen('BILLING_FIELD_INVALID_'));
        if (in_array($candidateField, ['name','nif','address','cp','city','province','country','email'], true)) {
            $billingInvalidField = $candidateField;
        }
    }
    if (($attemptedReview ?? false) && $billingError !== null
        && ($billingInputRecoverable ?? false) && isset($input)) {
        // Validation did not create a nonce; retain edits and the submitted
        // challenge. A subsequent POST still passes normal CSRF/scope checks.
        $billing = $input;
        $csrf = $billingCsrf;
        $reviewScreen = false;
        http_response_code(422);
    } else {
        // Known fixed reasons only: never log the raw exception message,
        // request payload, fiscal data, enrollment IDs, cookies or HMAC.
        $safeReasons = [
            'PAYMENT_NOT_AVAILABLE', 'NOVICE_REVIEW_PENDING',
            'COURSE_CHECKOUT_TOKEN_INVALID', 'COURSE_CHECKOUT_TOKEN_EXPIRED',
            'COURSE_CHECKOUT_IDENTITY_INVALID',
            'UC014_COURSE_CHECKOUT_HMAC_SECRET_NOT_CONFIGURED',
            'BILLING_REVIEW_ACTION_INVALID', 'BILLING_REVIEW_STALE',
            'BILLING_REVIEW_POST_MALFORMED', 'BILLING_CONFIRMATION_STALE',
            'BILLING_CONFIRMATION_IDENTITY_MISMATCH',
            'BILLING_PAYER_POST_MALFORMED', 'PAYMENT_PAYER_DATA_INVALID',
            'BILLING_ENROLLMENT_NOT_FOUND',
            'UC087_STUDENT_DOCUMENT_INCOMPLETE', 'UC087_STUDENT_DOCUMENT_INVALID',
            'UC019_DENIAL_BILLING_PROOF_MISSING', 'UC019_DENIED_OFFER_PREVIEW_MISSING',
            'UC019_DENIED_OFFER_PREVIEW_CHANGED',
            'BILLING_SESSION_ALREADY_ACTIVE', 'BILLING_SESSION_UNAVAILABLE',
        ];
        $rawReason = $error instanceof RuntimeException ? $error->getMessage() : '';
        $reason = in_array($rawReason, $safeReasons, true) ? $rawReason : 'UNCLASSIFIED';
        $errorKind = match (get_class($error)) {
            'RuntimeException' => 'RUNTIME',
            'mysqli_sql_exception' => 'DATABASE',
            'TypeError' => 'TYPE',
            'Error' => 'PHP_ERROR',
            default => 'OTHER',
        };
        $traceId = bin2hex(random_bytes(8));
        header('X-Prisma-Billing-Trace: ' . $traceId);
        error_log('UC014_BILLING_409 trace=' . $traceId
            . ' stage=' . $billingStage . ' reason=' . $reason . ' kind=' . $errorKind);
        http_response_code(409);
        exit('No s\'ha pogut confirmar la facturació. Torna a la pàgina de pagament o escriu a suport.informatic@prisma.cat i indica la referència ' . $traceId . '.');
    }
}
// Guidance only, never a substitute for CourseBillingConfirmation::normalize().
// Pre-existing WEB data may contain a one-character address or no province;
// warn before the first review rather than making the buyer discover a 422.
$billingPrefillWarnings = [];
if (!$reviewScreen && $billingError === null) {
    $advisoryFields = [
        'name' => ['el nom o la raó social', 2],
        'address' => ["l'adreça fiscal", 3],
        'cp' => ['el codi postal', 2],
        'city' => ['la població', 2],
    ];
    foreach ($advisoryFields as $field => [$label, $minimum]) {
        $count = preg_match_all('/./us', trim((string) ($billing[$field] ?? '')));
        if (!is_int($count) || $count < $minimum) {
            $billingPrefillWarnings[] = 'Cal completar ' . $label . ' (mínim ' . $minimum . ' caràcters).';
        }
    }
    if (strtoupper(trim((string) ($billing['country'] ?? ''))) === 'ES'
        && trim((string) ($billing['province'] ?? '')) === '') {
        $billingPrefillWarnings[] = 'Cal completar la província del domicili fiscal.';
    }
    if (filter_var((string) ($billing['email'] ?? ''), FILTER_VALIDATE_EMAIL) === false) {
        $billingPrefillWarnings[] = 'Cal revisar el correu de facturació.';
    }
}
?>
<!doctype html>
<html lang="ca">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="robots" content="noindex,nofollow,noarchive">
  <title>Confirmació de dades de facturació · PrisMa</title>
  <?php // The shared WEB stylesheet is presentation-only; billing data stays on PAY. ?>
<?php if ($billingWebAssetsBase !== ''): ?>
  <link rel="stylesheet" href="<?= billingEscape($billingWebAssetsBase) ?>/css1619773569/estructura.min.css?ver=6.3">
  <link rel="stylesheet" href="<?= billingEscape($billingWebAssetsBase) ?>/css1619773569/header.min.css?ver=5.2">
  <link rel="stylesheet" media="screen and (min-width:769px)" href="<?= billingEscape($billingWebAssetsBase) ?>/css1619773569/header_wind.min.css?ver=5.0">
  <link rel="stylesheet" media="screen and (max-width:768px)" href="<?= billingEscape($billingWebAssetsBase) ?>/css1619773569/header_mbl.min.css?ver=5.2">
  <link rel="stylesheet" href="<?= billingEscape($billingWebAssetsBase) ?>/css1619773569/footer.min.css?ver=6.1">
  <link rel="stylesheet" href="<?= billingEscape($billingWebAssetsBase) ?>/css1619773569/font-awesome-prisma.min.css?ver=1.2">
<?php endif; ?>
  <style>
<?php require PrismaWebLayout::path('inc/PrismaBillingSharedStyles.php'); ?>
  </style>
  <script defer src="/js1619773569/pay-billing-confirmation-shell.js?ver=uc014-independent-shell-20261109-ux-20261109b-postal-20261109"></script>
</head>
<body class="index billing-checkout" data-prisma-shell="<?= $billingWebAssetsBase !== '' ? 'enabled' : 'fallback' ?>">
<a class="billing-skip-link" href="#contingut-principal">Salta al formulari de facturació</a>
<header id="prisma-checkout-header" aria-label="Capçalera de PrisMa">
  <div class="billing-fallback-header">
    <div class="container">
      <a href="<?= billingEscape($billingMarketingBase) ?>/" title="Anar al web de PrisMa">
<?php if ($billingWebAssetsBase !== ''): ?>
        <img src="<?= billingEscape($billingWebAssetsBase) ?>/img/logo-prisma-light.png" alt="PrisMa">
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
    <li class="is-complete" aria-label="Accés al pagament verificat"><?= $otpEnabled ? 'Accés verificat' : "Dades de l'alumne" ?></li>
    <li class="is-current" aria-current="step">Dades fiscals</li>
    <li>Pagament</li>
  </ol>
  <section class="billing-card" aria-labelledby="billing-heading">
    <div class="billing-card-heading">
      <h1 id="billing-heading">Confirma les dades de facturació</h1>
      <p class="billing-intro">Comprova les dades de la persona o entitat que rebrà la factura abans de continuar.</p>
    </div>
    <div class="billing-summary">
      <div>
        <span class="billing-summary-label">Inscripció</span>
        <p class="billing-course"><?= billingEscape($approved['course_title']) ?></p>
      </div>
      <div>
        <span class="billing-summary-label">Import a pagar ara</span>
        <div class="billing-price"><?= billingEscape($amount) ?> €</div>
      </div>
    </div>
    <div class="billing-content">
<?php if ($billingError !== null): ?>
      <div class="billing-notice billing-warning" role="alert"><?= billingEscape($billingError) ?></div>
<?php endif; ?>
<?php if ($reviewScreen): ?>
      <section class="billing-review" aria-labelledby="billing-review-title">
        <h2 id="billing-review-title">Revisió final de les dades</h2>
        <p class="billing-help">Comprova el destinatari fiscal, les dades de la matrícula i l'import. Si cal corregir alguna dada fiscal, selecciona «Modificar dades fiscals».</p>
<?php if (trim((string) ($student['name'] ?? '')) !== ''): ?>
        <section class="billing-review-section" aria-labelledby="billing-student-heading">
          <h3 id="billing-student-heading">Dades de la matrícula</h3>
          <dl class="billing-review-grid">
            <div><dt>Alumne</dt><dd><?= billingEscape($student['name'] ?? '') ?></dd></div>
            <div><dt>Document de l'alumne</dt><dd><?= billingEscape($student['document'] ?? '') ?></dd></div>
            <div><dt>Correu de la matrícula</dt><dd><?= billingEscape($student['email'] ?? '') ?></dd></div>
            <div><dt>Curs</dt><dd><?= billingEscape($approved['course_title']) ?></dd></div>
          </dl>
        </section>
<?php endif; ?>
        <section class="billing-review-section" aria-labelledby="billing-fiscal-heading">
          <h3 id="billing-fiscal-heading">Destinatari de la factura</h3>
          <dl class="billing-review-grid">
            <div><dt>Nom o raó social</dt><dd><?= billingEscape($billing['name']) ?></dd></div>
            <div><dt>Document fiscal</dt><dd><?= billingEscape($billing['nif']) ?></dd></div>
            <div class="billing-review-wide"><dt>Adreça fiscal</dt><dd><?= billingEscape($billing['address']) ?>, <?= billingEscape($billing['cp']) ?> <?= billingEscape($billing['city']) ?><?= $billing['province'] !== '' ? ', ' . billingEscape($billing['province']) : '' ?> · <?= billingEscape($billing['country']) ?></dd></div>
            <div><dt>Correu de la factura</dt><dd><?= billingEscape($billing['email']) ?></dd></div>
            <div><dt>Tipus de document fiscal</dt><dd><?= billingEscape($billing['id_type'] ?? 'NIF') ?><?= isset($billing['id_country']) ? ' · ' . billingEscape($billing['id_country']) : '' ?></dd></div>
          </dl>
        </section>
        <section class="billing-review-section" aria-labelledby="billing-payment-heading">
          <h3 id="billing-payment-heading">Dades del pagament</h3>
<?php if ($uc019AcceptanceRequired): ?>
          <p class="billing-notice">Has acceptat expressament l'oferta
            <?= ((int) $approved['discount_type'] === 1) ? 'Alumne PrisMa' : 'ordinària' ?>
            per <?= billingEscape($approved['total_amount']) ?> €, íntegrament a càrrec teu i sense import a càrrec d'USOC.
            Aquesta acceptació no implica cap cobrament.</p>
<?php endif; ?>
          <dl class="billing-review-grid">
            <div><dt>Import total del curs</dt><dd><?= billingEscape($approved['total_amount']) ?> €</dd></div>
            <div><dt>Import abonat anteriorment</dt><dd><?= billingEscape($approved['already_paid_amount']) ?> €</dd></div>
            <div><dt>Import a pagar ara</dt><dd><strong><?= billingEscape($amount) ?> €</strong></dd></div>
            <div><dt>Pendent després d'aquest pagament, si es confirma</dt><dd><?= billingEscape($pendingAfter) ?> €</dd></div>
<?php if (!$otpEnabled): ?>
            <div><dt>Dades de l'alumne introduïdes en accedir al pagament</dt><dd><?= billingEscape($payer['name'] ?? '') ?> · <?= billingEscape($payer['document'] ?? '') ?></dd></div>
<?php endif; ?>
          </dl>
        </section>
      </section>
      <form id="billing-final-review-form" class="billing-form" action="<?= billingEscape(PrismaPayUrls::url('/efectPagAuto/')) ?>" method="post">
        <input type="hidden" name="idPag" value="<?= billingEscape($idPag) ?>">
        <input type="hidden" name="checkout_token" value="<?= billingEscape($checkoutToken) ?>">
        <input type="hidden" name="importPagare" value="<?= billingEscape($amount) ?>">
        <input type="hidden" name="billing_csrf" value="<?= billingEscape($csrf) ?>">
        <input type="hidden" name="billing_review_nonce" value="<?= billingEscape($reviewNonce) ?>">
        <div class="billing-actions">
          <button class="billing-secondary billing-icon-button" type="submit" formaction="<?= billingEscape(PrismaPayUrls::url('/confirmarFacturacioAuto/')) ?>" name="billing_action" value="edit" formnovalidate>
            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L9 17l-4 1 1-4Z"/></svg>
            Modificar dades fiscals
          </button>
          <button class="boto-blau billing-icon-button" id="billing-final-submit" type="submit" name="billing_final_action" value="confirm">
            <svg aria-hidden="true" viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>
            Confirmar dades fiscals i continuar al pagament
          </button>
        </div>
      </form>
<?php else: ?>
      <form id="billing-edit-form" class="billing-form" data-billing-input-error="<?= $billingError !== null ? '1' : '0' ?>" data-billing-error-field="<?= billingEscape($billingInvalidField ?? '') ?>" action="<?= billingEscape(PrismaPayUrls::url('/confirmarFacturacioAuto/')) ?>" method="post">
        <input type="hidden" name="idPag" value="<?= billingEscape($idPag) ?>">
        <input type="hidden" name="checkout_token" value="<?= billingEscape($checkoutToken) ?>">
        <input type="hidden" name="importPagare" value="<?= billingEscape($amount) ?>">
        <input type="hidden" name="billing_csrf" value="<?= billingEscape($csrf) ?>">
        <input type="hidden" name="billing_action" value="review">
<?php if ($uc019AcceptanceRequired): ?>
        <div class="billing-notice">
          <p>El descompte USOC s'ha denegat. L'import total de l'oferta
          <?= ((int) $approved['discount_type'] === 1) ? 'Alumne PrisMa' : 'ordinària' ?>
          és de <strong><?= billingEscape($approved['total_amount']) ?> €</strong>,
          íntegrament a càrrec teu, sense import a càrrec d'USOC.
          La confirmació no efectua el cobrament.</p>
        </div>
        <label class="billing-consent" for="uc019-accept-offer">
          <input required type="checkbox" id="uc019-accept-offer" name="uc019_accept_offer" value="1">
          <span>Accepto expressament aquesta oferta i el seu preu abans de continuar</span>
        </label>
<?php endif; ?>
        <section id="billing-initial-summary" class="billing-initial-summary" aria-labelledby="billing-initial-summary-heading" hidden>
          <div class="billing-initial-summary-header">
            <h2 id="billing-initial-summary-heading">Dades de facturació</h2>
            <button id="billing-edit-toggle" class="boto-blau billing-icon-button billing-edit-primary" type="button" hidden aria-controls="billing-editable-fields" aria-expanded="false">
              <svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L9 17l-4 1 1-4Z"/></svg>
              Modificar dades fiscals
            </button>
          </div>
          <p class="billing-fiscal-recipient-note">La factura pot anar a nom de l'alumne o d'una altra persona o entitat, segons qui sigui el destinatari real del servei. No cal que coincideixi amb el titular de la targeta.</p>
          <dl class="billing-review-grid">
            <div><dt>Nom o raó social</dt><dd><?= billingEscape($billing['name'] ?? '') ?></dd></div>
            <div><dt>NIF o document fiscal</dt><dd><?= billingEscape($billing['nif'] ?? '') ?></dd></div>
            <div class="billing-review-wide"><dt>Adreça fiscal</dt><dd><?= billingEscape($billing['address'] ?? '') ?></dd></div>
            <div><dt>Codi postal</dt><dd><?= billingEscape($billing['cp'] ?? '') ?></dd></div>
            <div><dt>Població</dt><dd><?= billingEscape($billing['city'] ?? '') ?></dd></div>
            <div><dt>Província o regió</dt><dd id="billing-summary-province"><?= trim((string) ($billing['province'] ?? '')) !== '' ? billingEscape($billing['province']) : 'Pendent de completar' ?></dd></div>
            <div><dt>País del domicili</dt><dd><?= billingEscape($billing['country'] ?? '') ?></dd></div>
            <div><dt>Correu de facturació</dt><dd><?= billingEscape($billing['email'] ?? '') ?></dd></div>
            <div><dt>Tipus de document fiscal</dt><dd><?= billingEscape($billing['id_type'] ?? (($billing['country'] ?? '') === 'ES' ? 'NIF' : 'Pendent de confirmar')) ?><?= !empty($billing['id_country']) ? ' · ' . billingEscape($billing['id_country']) : '' ?></dd></div>
          </dl>
        </section>
<?php if ($billingPrefillWarnings !== []): ?>
        <div class="billing-notice billing-warning billing-prefill-warning" role="alert">
          <strong>Cal completar les dades fiscals abans de continuar:</strong>
          <ul>
<?php foreach ($billingPrefillWarnings as $warning): ?>
            <li<?= $warning === 'Cal completar la província del domicili fiscal.' ? ' data-billing-province-warning' : '' ?>><?= billingEscape($warning) ?></li>
<?php endforeach; ?>
          </ul>
        </div>
<?php endif; ?>
        <div id="billing-client-error" class="billing-notice billing-warning" role="alert" hidden></div>
        <p id="billing-edit-message" class="billing-help billing-edit-message" role="status" hidden></p>
        <div id="billing-editable-fields">
          <p class="billing-fiscal-recipient-note">La factura pot anar a nom de l'alumne o d'una altra persona o entitat, segons qui sigui el destinatari real del servei. No cal que coincideixi amb el titular de la targeta.</p>
          <div class="billing-fields">
          <div class="billing-field billing-field--wide form-group field-wrap">
            <label for="bill-name">Nom i cognoms o raó social</label>
            <input class="form-control" required id="bill-name" maxlength="120" name="billing_name" value="<?= billingEscape($billing['name']) ?>">
          </div>
          <div class="billing-field">
            <label for="bill-nif">NIF/CIF o document fiscal</label>
            <input class="form-control" required id="bill-nif" maxlength="20" name="billing_nif" value="<?= billingEscape($billing['nif']) ?>">
          </div>
          <div class="billing-field">
            <label for="bill-email">Correu per a la factura</label>
            <input class="form-control" required type="email" id="bill-email" maxlength="190" name="billing_email" value="<?= billingEscape($billing['email']) ?>">
          </div>
          <div class="billing-field billing-field--wide form-group field-wrap">
            <label for="bill-address">Adreça fiscal</label>
            <input class="form-control" required id="bill-address" maxlength="180" name="billing_address" value="<?= billingEscape($billing['address']) ?>">
          </div>
          <div class="billing-field">
            <label for="bill-cp">Codi postal</label>
            <input class="form-control" required id="bill-cp" maxlength="20" name="billing_cp" value="<?= billingEscape($billing['cp']) ?>">
          </div>
          <div class="billing-field">
            <label for="bill-city">Població</label>
            <input class="form-control" required id="bill-city" maxlength="100" name="billing_city" value="<?= billingEscape($billing['city']) ?>">
          </div>
          <div class="billing-field">
            <label for="bill-province">Província (obligatòria si país ES)</label>
            <input class="form-control" id="bill-province" maxlength="100" name="billing_province" aria-describedby="billing-province-hint" value="<?= billingEscape($billing['province']) ?>">
            <p class="billing-province-hint" id="billing-province-hint">Si el país és Espanya, proposem la província segons el codi postal. Pots corregir-la.</p>
          </div>
          <div class="billing-field">
            <label for="bill-country">País (ISO, 2 lletres)</label>
            <input class="form-control" required id="bill-country" maxlength="2" name="billing_country" value="<?= billingEscape($billing['country']) ?>">
          </div>
        </div>
        <details id="billing-document-details" class="billing-document-details"<?= (($billing['country'] ?? 'ES') !== 'ES' || in_array($billing['id_type'] ?? '', ['02','03','04','05','06'], true)) ? ' open' : '' ?>>
          <summary>Document fiscal: informació addicional quan correspongui</summary>
          <?= FiscalRecipientIdentification::fieldsHtml($billing) ?>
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
        <div class="billing-actions billing-actions--split">
<?php if ($billingError === null): ?>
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
      <a href="<?= billingEscape($billingMarketingBase) ?>/avis-legal">Avís legal</a> ·
      <a href="<?= billingEscape($billingMarketingBase) ?>/politica-privacitat">Privacitat</a> ·
      <a href="<?= billingEscape($billingMarketingBase) ?>/cookies">Cookies</a>
    </p>
  </div>
</footer>
</body>
</html>
