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
header("Content-Security-Policy: default-src 'none'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'; style-src 'unsafe-inline'");
header('Content-Type: text/html; charset=utf-8');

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
$db = null;
try {
    $approved = CourseCheckoutPostGuard::authorize('POST', $posted, static function (array $values): array {
        $conn = new ConnexioBBDDSTMT();
        $conn->connectarBD();
        try {
            return JasomNovicePaymentGate::assertCanPrepare($conn->connexio, $values);
        } finally {
            $conn->desconectarBD();
        }
    });

    $idPag = (string) $approved['idpag'];
    $checkoutToken = (string) $posted['checkout_token'];
    $amount = (string) $approved['payment_amount'];
    // The approved WEB denial offer, if present, is reread by the PAY POST
    // gate. Bind its immutable REQUEST_ID, target and full NET amount to the
    // same billing session; never derive assent from the payment amount.
    $uc019AcceptanceRequired = Uc019DeniedOfferConsentPolicy::identity($approved) !== null;
    // An existing billing challenge always denotes a correction attempt,
    // including a missing/malformed action marker. It must not fall back to
    // begin(), where the old nonce could survive a rejected initial payload.
    $confirmed = array_key_exists('billing_csrf', $posted)
        || array_key_exists('confirmar_facturacio', $posted);
    // Missing assent to the same UC019 offer is an invalid correction too.
    // Authenticate and revoke its old fiscal nonce at confirm() before denying
    // the replacement; a rejected checkbox must not preserve stale consent.
    $confirmationActionValid = ($posted['confirmar_facturacio'] ?? null) === '1'
        && (!$uc019AcceptanceRequired || ($posted['uc019_accept_offer'] ?? null) === '1');

    if ($confirmed) {
        // Typed opaque challenge: arrays never become "Array" on recovery.
        $billingCsrf = $posted['billing_csrf'] ?? null;
        if (!is_string($billingCsrf)
            || preg_match('/^[a-f0-9]{64}$/D', $billingCsrf) !== 1) {
            throw new RuntimeException('BILLING_CONFIRMATION_STALE');
        }
        $input = [];
        $billingInputRecoverable = true;
        foreach (['name','nif','address','cp','city','province','country','email'] as $key) {
            $input[$key] = $posted['billing_' . $key] ?? null;
            $billingInputRecoverable = $billingInputRecoverable && is_string($input[$key]);
        }
        foreach (['id_type', 'id_country'] as $identityField) {
            if (array_key_exists('billing_' . $identityField, $posted)) {
                $input[$identityField] = $posted['billing_' . $identityField];
                $billingInputRecoverable = $billingInputRecoverable
                    && is_string($input[$identityField]);
            }
        }
        // Authenticate the existing CSRF/scope/expiry before fiscal validation.
        // Even a malformed authenticated correction must revoke the old nonce;
        // only all-string inputs may be reflected in the editable 422 form.
        $result = CourseBillingConfirmation::confirm(
            $approved, $checkoutToken, $billingCsrf, $input, $confirmationActionValid
        );
        $billing = $result['billing'];
        $nonce = $result['nonce'];
    } else {
        $db = new ConnexioBBDDSTMT();
        $db->connectarBD();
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
        if (!is_string($posted['nom-titular'] ?? null)
            || !is_string($posted['dni'] ?? null)) {
            throw new RuntimeException('BILLING_PAYER_POST_MALFORMED');
        }
        $payer = [
            'name' => $posted['nom-titular'],
            'document' => $posted['dni'],
        ];
        $csrf = CourseBillingConfirmation::begin($approved, $checkoutToken, $payer);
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
        // UC-087: the academic student document is only an EDITABLE
        // suggestion if the fiscal recipient is the student. Do not silently
        // represent a declared passport as AEAT NIF merely because the
        // default domicile is ES. An expressly different fiscal recipient
        // is still entered and confirmed independently by the buyer.
        if (is_array($studentDocument)) {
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
    if (($confirmed ?? false) && $billingError !== null
        && ($billingInputRecoverable ?? false) && isset($input)) {
        // Validation did not create a nonce; retain edits and the submitted
        // challenge. A subsequent POST still passes normal CSRF/scope checks.
        $billing = $input;
        $csrf = $billingCsrf;
        $confirmed = false;
        http_response_code(422);
    } else {
        error_log('UC014 billing confirmation denied: ' . get_class($error));
        http_response_code(409);
        exit('No s\'ha pogut confirmar la facturació. Torna a la pàgina de pagament o contacta amb secretaria.');
    }
}
?>
<!doctype html>
<html lang="ca">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Confirmació de dades de facturació · PrisMa</title>
  <style>
    body{font-family:Arial,Helvetica,sans-serif;line-height:1.5;color:#222;background:#f5f6f8;margin:0;padding:24px}
    main{max-width:720px;margin:0 auto;background:white;padding:30px;border-radius:10px}
    h1{font-size:1.7rem} label{display:block;margin:16px 0 6px;font-weight:bold}
    input{box-sizing:border-box;width:100%;border:1px solid #9ca3af;padding:12px;font:inherit;border-radius:5px}
    .row{display:grid;grid-template-columns:1fr 1fr;gap:16px}
    button{padding:13px 22px;border:0;border-radius:5px;background:#174b86;color:white;font:inherit;cursor:pointer}
    p.info{background:#f2f4f7;padding:14px;border-radius:5px}
    @media(max-width:600px){main{padding:18px}.row{display:block}}
  </style>
</head>
<body>
<main>
  <h1>Confirma les dades de facturació</h1>
<?php if (!$confirmed && isset($studentDocument) && is_array($studentDocument)): ?>
  <p>Document declarat a la matrícula: <?= billingEscape($studentDocument['type']) ?>;
  país emissor: <?= billingEscape($studentDocument['country']) ?>.
  Hem comprovat automàticament el format, no l'autenticitat del document.
  El destinatari fiscal pot ser una persona o entitat diferent.</p>
<?php endif; ?>
  <p class="info">Inscripció: <?= billingEscape($approved['course_title']) ?> · Import a pagar ara: <strong><?= billingEscape($amount) ?> €</strong>.</p>
  <p>Revisa el destinatari de la factura abans de continuar. Aquestes dades són diferents del titular de la targeta. La confirmació no efectua cap cobrament.</p>
<?php if ($billingError !== null): ?>
<p role="alert"><?= billingEscape($billingError) ?></p>
<?php endif; ?>
<?php if ($confirmed): ?>
  <h2>Dades confirmades</h2>
  <p><strong><?= billingEscape($billing['name']) ?></strong> · <?= billingEscape($billing['nif']) ?></p>
<?= FiscalRecipientIdentification::summaryHtml($billing) ?>
  <p><?= billingEscape($billing['address']) ?>, <?= billingEscape($billing['cp']) ?> <?= billingEscape($billing['city']) ?> (<?= billingEscape($billing['country']) ?>)</p>
<?php if (trim((string) ($billing['province'] ?? '')) !== ''): ?>
  <p>Província / regió: <?= billingEscape($billing['province']) ?></p>
<?php endif; ?>
  <p><?= billingEscape($billing['email']) ?></p>
  <form action="<?= billingEscape(PrismaPayUrls::url('/efectPagAuto/')) ?>" method="post">
    <input type="hidden" name="idPag" value="<?= billingEscape($idPag) ?>">
    <input type="hidden" name="checkout_token" value="<?= billingEscape($checkoutToken) ?>">
    <input type="hidden" name="importPagare" value="<?= billingEscape($amount) ?>">
    <input type="hidden" name="billing_confirmation_nonce" value="<?= billingEscape($nonce) ?>">
    <button type="submit">Continuar a efectuar el pagament</button>
  </form>
  <p>Si vols corregir les dades, torna a la pàgina anterior i inicia una nova confirmació abans de pagar.</p>
<?php else: ?>
  <form action="<?= billingEscape(PrismaPayUrls::url('/confirmarFacturacioAuto/')) ?>" method="post">
    <input type="hidden" name="idPag" value="<?= billingEscape($idPag) ?>">
    <input type="hidden" name="checkout_token" value="<?= billingEscape($checkoutToken) ?>">
    <input type="hidden" name="importPagare" value="<?= billingEscape($amount) ?>">
    <input type="hidden" name="billing_csrf" value="<?= billingEscape($csrf) ?>">
    <input type="hidden" name="confirmar_facturacio" value="1">
<?php if ($uc019AcceptanceRequired): ?>
    <p class="info">El descompte USOC s'ha denegat. L'import total de l'oferta
    <?= ((int) $approved['discount_type'] === 1) ? 'Alumne PrisMa' : 'ordinària' ?>
    és de <strong><?= billingEscape($approved['total_amount']) ?> €</strong>,
    íntegrament a càrrec teu, sense import a càrrec d'USOC.
    La confirmació no efectua el cobrament.</p>
    <label for="uc019-accept-offer">
      <input required type="checkbox" id="uc019-accept-offer" name="uc019_accept_offer"
             value="1" style="width:auto;margin-right:8px">
      Accepto expressament aquesta oferta i el seu preu abans de continuar
    </label>
<?php endif; ?>
    <label for="bill-name">Nom i cognoms o raó social</label>
    <input required id="bill-name" maxlength="120" name="billing_name" value="<?= billingEscape($billing['name']) ?>">
    <label for="bill-nif">NIF/CIF o document fiscal</label>
    <input required id="bill-nif" maxlength="20" name="billing_nif" value="<?= billingEscape($billing['nif']) ?>">
    <label for="bill-address">Adreça fiscal</label>
    <input required id="bill-address" maxlength="180" name="billing_address" value="<?= billingEscape($billing['address']) ?>">
    <div class="row"><div>
      <label for="bill-cp">Codi postal</label>
      <input required id="bill-cp" maxlength="20" name="billing_cp" value="<?= billingEscape($billing['cp']) ?>">
    </div><div>
      <label for="bill-city">Població</label>
      <input required id="bill-city" maxlength="100" name="billing_city" value="<?= billingEscape($billing['city']) ?>">
    </div></div>
    <div class="row"><div>
      <label for="bill-province">Província (obligatòria si país ES)</label>
      <input id="bill-province" maxlength="100" name="billing_province" value="<?= billingEscape($billing['province']) ?>">
    </div><div>
      <label for="bill-country">País (ISO, 2 lletres)</label>
      <input required id="bill-country" maxlength="2" name="billing_country" value="<?= billingEscape($billing['country']) ?>">
    </div></div>
    <label for="bill-email">Correu per a la factura</label>
    <input required type="email" id="bill-email" maxlength="190" name="billing_email" value="<?= billingEscape($billing['email']) ?>">
    <?= FiscalRecipientIdentification::fieldsHtml($billing) ?>
<p><button type="submit">Confirmar dades de facturació</button></p>
  </form>
<?php endif; ?>
</main>

</body>
</html>
