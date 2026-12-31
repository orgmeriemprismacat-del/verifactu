<?php
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');

require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');

$courseCutoverEnabled = filter_var(
    getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED') ?: '0',
    FILTER_VALIDATE_BOOLEAN
);
$legacyDrainConfirmed = filter_var(
    getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED') ?: '0',
    FILTER_VALIDATE_BOOLEAN
);

require_once PrismaWebLayout::path('inc/TransitionalCourseLegacyGuard.php');
if (!TransitionalCourseLegacyGuard::permitsCheckout($courseCutoverEnabled,$legacyDrainConfirmed)) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Tall SIF en preparació. No es creen noves sessions TPV fins confirmar el drenatge legacy.');
}
if (!$courseCutoverEnabled && $legacyDrainConfirmed) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Configuració de tall de pagament no vàlida. Escriu a suport.informatic@prisma.cat.');
}
$useSifCourseCheckout = $courseCutoverEnabled && $legacyDrainConfirmed;
if ($courseCutoverEnabled && !$legacyDrainConfirmed) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Tall SIF en preparació. No es creen noves sessions TPV fins confirmar el drenatge legacy. Escriu a suport.informatic@prisma.cat.');
}

// The SIF checkout runs under PAY's SIF-only private INI loader.
// Never ask it for WEB/legacy REDSYS_* credentials: the fiscal callback
// and signed browser request must use the same test/live merchant identity.
// Legacy WEB still uses its REDSYS_* environment while cutover is disabled.
$redsysMerchantCode = trim((string) getenv(
    $useSifCourseCheckout ? 'SIF_REDSYS_MERCHANT_CODE' : 'REDSYS_MERCHANT_CODE'
));
$redsysMerchantKey = trim((string) getenv(
    $useSifCourseCheckout ? 'SIF_REDSYS_MERCHANT_KEY' : 'REDSYS_MERCHANT_KEY'
));
$redsysTerminal = trim((string) getenv(
    $useSifCourseCheckout ? 'SIF_REDSYS_TERMINAL' : 'REDSYS_TERMINAL'
));

// Validate transaction destinations before accessing the enrollment or creating an intent.
// Redsys' official test endpoint uses port 25443. Allow it only for DEV,
// TEST and PRE; production is bound to the canonical live endpoint.
require_once PrismaWebLayout::path('inc/CourseRedsysGatewayGuard.php');
try {
    // Standard sandbox policy unless DEV explicitly opts into LIVE
    // diagnostics and confirms its expected host/merchant gateway.
    $gatewayUrl = CourseRedsysGatewayGuard::forCourseCheckout();
} catch (RuntimeException $gatewayException) {
    error_log('UC014 REDSYS_GATEWAY_REJECTED ' . $gatewayException->getMessage());
    http_response_code(503);
    exit('La passarel·la de pagament no està disponible. Escriu a suport.informatic@prisma.cat.');
}
$sifMerchantUrl = trim((string) getenv('SIF_REDSYS_CALLBACK_URL'));
if ($useSifCourseCheckout) {
    $expectedPayHost = strtolower(trim((string) getenv('SIF_REDSYS_EXPECTED_PAY_HOST')));
    $actualPayHost = strtolower((string) parse_url(PrismaPayUrls::base(), PHP_URL_HOST));
    if ($expectedPayHost === '' || !hash_equals($actualPayHost, $expectedPayHost)) {
        http_response_code(503);
        exit('El circuit de pagament no està configurat. Escriu a suport.informatic@prisma.cat.');
    }
    try {
        PrismaPayUrls::assertPayUrl($sifMerchantUrl);
        $callbackParts = parse_url($sifMerchantUrl);
        if (($callbackParts['path'] ?? '') !== '/api/redsys/callback.php'
            || isset($callbackParts['query'])) {
            throw new RuntimeException('SIF_CALLBACK_PATH_MISMATCH');
        }
    } catch (Throwable $exception) {
        http_response_code(503);
        exit('El circuit de confirmació del pagament no està configurat. Escriu a suport.informatic@prisma.cat.');
    }
    // Check merchant credentials before authorising enrollment or persisting a SIF intent.
    // Otherwise a missing key/code can strand a pending order before the TPV form exists.
    if ($redsysMerchantCode === '' || $redsysMerchantKey === ''
        || preg_match('/^[0-9]{1,3}$/D', $redsysTerminal) !== 1) {
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        exit('El TPV de pagament no està configurat. Escriu a suport.informatic@prisma.cat.');
    }
}

// UC-111: authoritative payment gate BEFORE rendering or building Redsys data.
// This legacy bridge reads the enrollment and secretary decision, never the
// course/amount/approval from the POST form as its source of truth.
require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
require_once PrismaWebLayout::path('inc/JasomNovicePaymentGate.php');
try {
    if ($useSifCourseCheckout) {
        // Verify short-lived handoff before opening any database connection.
        require_once PrismaWebLayout::path('CourseCheckoutToken.php');
        require_once PrismaWebLayout::path('CourseCheckoutPostGuard.php');
        $validatedCheckout = CourseCheckoutPostGuard::authorize(
            (string) ($_SERVER['REQUEST_METHOD'] ?? ''),
            $_POST,
            static function (array $posted): array {
                $database = new ConnexioBBDDSTMT('READ_ONLY');
                $database->connectarBD();
                try {
                    return JasomNovicePaymentGate::assertCanPrepare($database->connexio, $posted);
                } finally {
                    $database->desconectarBD();
                }
            }
        );
    } else {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            throw new RuntimeException('PAYMENT_NOT_AVAILABLE');
        }
        $paymentGateDb = new ConnexioBBDDSTMT('READ_ONLY');
        $paymentGateDb->connectarBD();
        try {
            $validatedCheckout = JasomNovicePaymentGate::assertCanPrepare($paymentGateDb->connexio, $_POST);
        } finally {
            $paymentGateDb->desconectarBD();
        }
    }
} catch (Throwable $exception) {
    http_response_code(409);
    header('Content-Type: text/plain; charset=utf-8');
    // Do not leak whether the participant's academic documents were approved.
    exit('Aquest pagament no està disponible. Torna a la inscripció o escriu a suport.informatic@prisma.cat.');
}

// Check the exact original IDPAG enrollment authorization immediately
// before creating a Redsys intent. A stale browser token cannot bypass a
// newly blocked link. The SIF creation transaction rechecks under its lock.
if (getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED') === '1') {
    try {
        if (!$useSifCourseCheckout) {
            throw new RuntimeException('Revocation requires canonical SIF checkout');
        }
        require_once PrismaWebLayout::path('SifPaymentLinkStatusClient.php');
        (new SifPaymentLinkStatusClient())->assertUsable(
            (int) $validatedCheckout['enrollment_id'],
            (int) $validatedCheckout['idpag']
        );
    } catch (Throwable $exception) {
        error_log('UC014 blocked course link preflight: ' . get_class($exception));
        http_response_code(409);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Aquest enllaç de pagament ja no està disponible. Escriu a suport.informatic@prisma.cat.');
    }
}

// Require the matching, unexpired server-held billing version BEFORE any Redsys intent.
$billingConfirmation = null;
if ($useSifCourseCheckout) {
    try {
        require_once PrismaWebLayout::path('inc/CourseBillingConfirmation.php');
        // UC-014: the reviewed fiscal data becomes CONFIRMED only when the
        // final button is pressed. This happens after authorising the checkout
        // and before creating any SIF/Redsys intent. No billing fields from the
        // final browser POST are trusted to replace the server-held review.
        if (array_key_exists('billing_review_nonce', $_POST)) {
            if (array_key_exists('billing_confirmation_nonce', $_POST)
                || ($_POST['billing_final_action'] ?? null) !== 'confirm'
                || !is_string($_POST['billing_csrf'] ?? null)
                || !is_string($_POST['billing_review_nonce'])) {
                throw new RuntimeException('BILLING_REVIEW_POST_MALFORMED');
            }
            $final = CourseBillingConfirmation::confirmReviewed(
                $validatedCheckout,
                (string) ($_POST['checkout_token'] ?? ''),
                $_POST['billing_csrf'],
                $_POST['billing_review_nonce']
            );
            $confirmedNonce = $final['nonce'];
        } else {
            // Compatibility for sessions confirmed by the previous page
            // version while a staged release is being deployed.
            if (array_key_exists('billing_final_action', $_POST)
                || array_key_exists('billing_csrf', $_POST)) {
                throw new RuntimeException('BILLING_REVIEW_POST_MALFORMED');
            }
            $confirmedNonce = (string) ($_POST['billing_confirmation_nonce'] ?? '');
        }
        $billingConfirmation = CourseBillingConfirmation::requireConfirmed(
            $validatedCheckout,
            (string) ($_POST['checkout_token'] ?? ''),
            $confirmedNonce
        );
        // The cardholder is operational data, not the fiscal invoice recipient.
        $_POST['nom-titular'] = $billingConfirmation['payer']['name'];
        $_POST['dni'] = $billingConfirmation['payer']['document'];
    } catch (Throwable $exception) {
        http_response_code(409);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Cal confirmar les dades de facturació abans d\'efectuar el pagament.');
    }
}

// Stage and validate the SIF intent before emitting any HTML or Redsys form.
$sifCourseIntent = null;
$courseReturnView = null;
if ($useSifCourseCheckout) {
    require_once PrismaWebLayout::path('SifRedsysCourseIntentClient.php');
    $checkoutIntentPhase = 'CREATE_SIF_INTENT';
    try {
        $terminalForIntent = $redsysTerminal;
        if (!preg_match('/^[0-9]{1,3}$/D', $terminalForIntent)) {
            throw new RuntimeException('INVALID_REDSYS_TERMINAL');
        }
        $sifCourseIntent = (new SifRedsysCourseIntentClient())->create(
            (int) $validatedCheckout['idpag'],
            (string) $validatedCheckout['payment_amount'],
            $terminalForIntent,
            $billingConfirmation
        );
        // Some SIF flows (e.g. financed USOC) return an explicit billing
        // recipient. Validate it BEFORE remembering the browser return and
        // before output starts; an ordinary CURS need not return this field.
        $checkoutIntentPhase = 'VERIFY_AUTHORISED_BILLING';
        if (array_key_exists('billing', $sifCourseIntent)) {
            $authorisedBilling = $sifCourseIntent['billing'];
            if (!is_array($authorisedBilling)) {
                throw new RuntimeException('SIF_AUTHORISED_BILLING_MISMATCH');
            }
            foreach (['name', 'nif', 'address', 'cp', 'city', 'province', 'country', 'email'] as $field) {
                if (!is_string($authorisedBilling[$field] ?? null)
                    || $authorisedBilling[$field] !== $billingConfirmation['billing'][$field]) {
                    throw new RuntimeException('SIF_AUTHORISED_BILLING_MISMATCH');
                }
            }
        }
        $checkoutIntentPhase = 'REMEMBER_RETURN_CONTEXT';
        require_once PrismaWebLayout::path('inc/PayCourseReturnContext.php');
        $courseReturnView = PayCourseReturnContext::remember(
            $sifCourseIntent, (int) $validatedCheckout['idpag']
        );
    } catch (Throwable $exception) {
        // Fixed, non-sensitive reason codes and a random trace: never log the
        // checkout token, fiscal recipient, payer, cookies, SQL or raw cURL errors.
        $safeReasons = [
            'SIF internal API is not configured' => 'SIF_INTERNAL_API_CONFIG_MISSING',
            'SIF internal API must use HTTPS' => 'SIF_INTERNAL_API_HTTPS_REQUIRED',
            'SIF expected pay host is not configured' => 'SIF_EXPECTED_HOST_MISSING',
            'SIF internal API origin mismatch' => 'SIF_INTERNAL_API_ORIGIN_MISMATCH',
            'SIF course intent response is incomplete' => 'SIF_INTENT_RESPONSE_INCOMPLETE',
            'SIF course intent identity or amount mismatch' => 'SIF_INTENT_RESPONSE_MISMATCH',
            'SIF_AUTHORISED_BILLING_MISMATCH' => 'AUTHORISED_BILLING_MISMATCH',
            'RETURN_ORIGIN_INVALID' => 'RETURN_ORIGIN_INVALID',
            'RETURN_IDENTITY_INVALID' => 'RETURN_IDENTITY_INVALID',
            'RETURN_SESSION_UNAVAILABLE' => 'RETURN_SESSION_UNAVAILABLE',
            'RETURN_SESSION_INVALID' => 'RETURN_SESSION_INVALID',
            'RETURN_CONTEXT_LIMIT' => 'RETURN_CONTEXT_LIMIT',
        ];
        $message = $exception instanceof RuntimeException ? $exception->getMessage() : '';
        $safeReason = $safeReasons[$message] ?? 'UNCLASSIFIED';
        $priorReview = $checkoutIntentPhase === 'CREATE_SIF_INTENT'
            ? SifRedsysCourseIntentClient::priorIntentReviewReason($exception) : null;
        if ($priorReview !== null) {
            $safeReason = $priorReview;
        } elseif (str_starts_with($message, 'SIF course intent rejected: ')) {
            $safeReason = 'SIF_API_REJECTED';
        } elseif (str_starts_with($message, 'SIF course intent request failed: ')) {
            $safeReason = 'SIF_API_TRANSPORT_FAILED';
        }
        $traceId = bin2hex(random_bytes(8));
        header('X-Prisma-Checkout-Trace: ' . $traceId);
        error_log('UC014_SIF_COURSE_CHECKOUT_FAILED trace=' . $traceId
            . ' phase=' . $checkoutIntentPhase
            . ' reason=' . $safeReason . ' class=' . get_class($exception));
        if ($priorReview !== null) {
            http_response_code(409);
            header('Content-Type: text/plain; charset=utf-8');
            $reviewMessage = $priorReview === 'PRIOR_CHECKOUT_EXPIRED'
                ? 'La sessió de pagament anterior ha caducat.'
                : 'Hi ha un intent de pagament anterior pendent de verificació.';
            exit($reviewMessage . ' Abans de tornar a pagar, cal verificar que no s\'hagi fet el cobrament anterior. Escriu a suport.informatic@prisma.cat i indica la referència ' . $traceId . '.');
        }
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        exit('No podem preparar aquest pagament ara mateix. Escriu a suport.informatic@prisma.cat i indica la referència ' . $traceId . '. Si ja has passat pel TPV, no tornis a pagar fins que s\'hagi verificat el cobrament.');
    }
}
?>
<?php
// Shared brand presentation only: does not issue an intent, collect money or call any database.
$checkoutWebBase = strtolower(trim((string) getenv('SIF_ENV'))) === 'test' ? '' : PrismaPayUrls::webBase();
?>
<!doctype html>
<html lang="ca">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow,noarchive">
<meta name="referrer" content="no-referrer">
<title>Pagament amb targeta | PrisMa</title>
<?php if ($checkoutWebBase !== ''): ?>
<link rel="stylesheet" href="<?= htmlspecialchars($checkoutWebBase, ENT_QUOTES, 'UTF-8') ?>/css1619773569/estructura.min.css?ver=6.3">
<link rel="stylesheet" href="<?= htmlspecialchars($checkoutWebBase, ENT_QUOTES, 'UTF-8') ?>/css1619773569/header.min.css?ver=5.2">
<link rel="stylesheet" media="screen and (min-width:769px)" href="<?= htmlspecialchars($checkoutWebBase, ENT_QUOTES, 'UTF-8') ?>/css1619773569/header_wind.min.css?ver=5.0">
<link rel="stylesheet" media="screen and (max-width:768px)" href="<?= htmlspecialchars($checkoutWebBase, ENT_QUOTES, 'UTF-8') ?>/css1619773569/header_mbl.min.css?ver=5.2">
<link rel="stylesheet" href="<?= htmlspecialchars($checkoutWebBase, ENT_QUOTES, 'UTF-8') ?>/css1619773569/footer.min.css?ver=6.1">
<link rel="stylesheet" href="<?= htmlspecialchars($checkoutWebBase, ENT_QUOTES, 'UTF-8') ?>/css1619773569/font-awesome-prisma.min.css?ver=1.2">
<link rel="icon" href="<?= htmlspecialchars($checkoutWebBase, ENT_QUOTES, 'UTF-8') ?>/favicon.ico">
<?php endif; ?>
<style>
.billing-fallback-header{background:#496baa;color:#fff;padding:14px 0}
.billing-fallback-header .container{max-width:1140px;margin:auto;padding:0 16px;display:flex;justify-content:space-between;align-items:center;gap:18px}
.billing-fallback-header a{color:#fff;text-decoration:none;font-weight:700}
.billing-fallback-header img{width:139px;max-width:100%;height:auto}
.billing-fallback-title{font-size:.95rem;font-weight:600;color:#fff}
.prisma-handoff{max-width:780px;margin:35px auto 55px;padding:24px 18px 52px;text-align:center;color:#444}
.prisma-handoff h1{font-size:1.6rem;margin:0 0 16px;font-weight:700}
.prisma-handoff p{max-width:630px;margin:0 auto 24px;line-height:1.65}
.prisma-handoff .boto-blau{display:inline-block;width:auto;min-height:46px;max-width:100%;padding:12px 22px;border:0;border-radius:2px;background:#496baa;color:#fff;font:inherit;font-weight:600;text-transform:uppercase;cursor:pointer}
.prisma-handoff .boto-blau:focus-visible{outline:3px solid #234273;outline-offset:3px}
.billing-fallback-footer{padding:23px 15px;text-align:center;background:#f7f8fa;color:#505c6c;font-size:.89rem}
.billing-fallback-footer a{color:#496baa;text-decoration:underline}
.prisma-footer .form-footer{display:none!important}
.prisma-footer [hidden]{display:none!important}
.prisma-footer .accordion-footer{border:0}
@media(max-width:575px){.prisma-handoff{margin:22px auto 35px}.prisma-handoff h1{font-size:1.38rem}.billing-fallback-title{font-size:.83rem}}
</style>
<script defer src="/js1619773569/pay-billing-confirmation-shell.js?ver=uc014-prisma-handoff-20261109"></script>
</head>
<body class="index billing-checkout" data-prisma-shell="<?= $checkoutWebBase !== '' ? 'enabled' : 'fallback' ?>">
<header id="prisma-checkout-header" aria-label="Capçalera de PrisMa">
<div class="billing-fallback-header"><div class="container">
<?php if ($checkoutWebBase !== ''): ?>
<a href="<?= htmlspecialchars($checkoutWebBase, ENT_QUOTES, 'UTF-8') ?>/" aria-label="Anar al web de PrisMa"><img src="<?= htmlspecialchars($checkoutWebBase, ENT_QUOTES, 'UTF-8') ?>/img/logo-prisma-light.png" alt="PrisMa"></a>
<?php else: ?><strong>PrisMa</strong><?php endif; ?>
<span class="billing-fallback-title">Pagament segur</span>
</div></div>
</header>
      <?php
      include_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
      include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
      include PrismaWebLayout::path('inc/missatgesError.php');
      include PrismaWebLayout::path('inc/apiRedsys.php');
      include PrismaWebLayout::path('Mail.php');

      $idPag = $validatedCheckout['idpag'];
      $cursPag = $validatedCheckout['course_code'];
      $titolPag = (string) $validatedCheckout['course_title'];
      $dniTitularPag = trim((string) ($_POST['dni'] ?? ''));
      $nomTitularPag = (string) ($_POST['nom-titular'] ?? '');
      $email = (string) ($_POST['email'] ?? '');
      $importAPagar = (string) $validatedCheckout['total_amount'];
      $importPagare = (string) $validatedCheckout['payment_amount'];
      $importPagat = (string) $validatedCheckout['already_paid_amount'];
      $frac = $validatedCheckout['fractional'] ? '1' : '0';

      $nomAlumnePag = (string) ($_POST['nom-alumne'] ?? '');
      $titular=stripslashes($nomTitularPag);
      $alumn=stripslashes($nomAlumnePag);

      $miObj = new RedsysAPI;

      // Valores de entrada
      $fuc = $redsysMerchantCode;
      if ($fuc === '') {
         throw new RuntimeException('REDSYS_MERCHANT_CODE_NOT_CONFIGURED');
      }
      $terminal = $redsysTerminal;
      if ($terminal === '') {
         throw new RuntimeException('REDSYS_TERMINAL_NOT_CONFIGURED');
      }
      $moneda="978";
      $trans="0";
      // Legacy orders remain available only while cutover is disabled.
      // During cutover the signed SIF response owns the stable DS_ORDER/amount.
      if ($useSifCourseCheckout) {
         $order = (string) $sifCourseIntent['ds_order'];
         $importPagare = (string) $sifCourseIntent['amount'];
      } else {
         $order = (string) random_int(100000000000, 999999999999);
      }
      $id = $order;

      $url = $useSifCourseCheckout
         ? $sifMerchantUrl : PrismaPayUrls::url('/realitzaPagamentAutomatic.php');
      // Browser return is not settlement and must not expose DS_ORDER/IDPAG
      // to analytics, history or referrer query strings.
      $urlOK = PrismaPayUrls::url('/respostaOkPagamentAutomatic.php');
      $urlKO = PrismaPayUrls::url('/respostaKoPagamentAutomatic.php');
      if ($courseReturnView !== null) {
         // Public selector only: DS_ORDER and IDPAG remain in the PAY session.
         $urlOK .= '?view=' . $courseReturnView;
         $urlKO .= '?view=' . $courseReturnView;
      }

      if (!preg_match('/^\d{1,10}\.\d{2}$/D', $importPagare)) {
         throw new RuntimeException('INVALID_AUTHORISED_PAYMENT_AMOUNT');
      }
      [$amountEuros, $amountDecimals] = explode('.', $importPagare, 2);
      $amount = ((int) $amountEuros * 100) + (int) $amountDecimals;
      $merchantData = 'UC014I' . (int) $idPag . 'A' . $amount . 'F' . ($frac === '1' ? '1' : '0');

      $name='Associaci&oacute; per al Desenvolupament Infantil i Familiar PrisMa';

      $producto='Curs ' . $cursPag . ' | ' . stripslashes($titolPag);

      // Se Rellenan los campos
      $miObj->setParameter("DS_MERCHANT_AMOUNT",$amount);
      $miObj->setParameter("DS_MERCHANT_ORDER",$order);
      $miObj->setParameter("DS_MERCHANT_MERCHANTDATA",$merchantData);
      $miObj->setParameter("DS_MERCHANT_MERCHANTCODE",$fuc);
      $miObj->setParameter("DS_MERCHANT_CURRENCY",$moneda);
      $miObj->setParameter("DS_MERCHANT_PRODUCTDESCRIPTION",$producto);
      $miObj->setParameter("DS_MERCHANT_TITULAR",$nomTitularPag);
      $miObj->setParameter("DS_MERCHANT_TRANSACTIONTYPE",$trans);
      $miObj->setParameter("DS_MERCHANT_TERMINAL",$terminal);
      $miObj->setParameter("DS_MERCHANT_MERCHANTURL",$url);
      $miObj->setParameter("DS_MERCHANT_URLOK",$urlOK);
      $miObj->setParameter("DS_MERCHANT_URLKO",$urlKO);

      //Datos de configuración
      $version="HMAC_SHA512_V2";
      $kc = $redsysMerchantKey;
      if ($kc === '') {
         throw new RuntimeException('REDSYS_MERCHANT_KEY_NOT_CONFIGURED');
      }

      // Se generan los parámetros de la petición
      $request = "";
      $params = $miObj->createMerchantParametersV2();
      $signature = $miObj->createMerchantSignatureV2($kc);

      ?>
<main class="prisma-handoff prisma-container container separacio-peu" role="main" aria-live="polite">
   <h1>Connectant amb el TPV segur…</h1>
   <p>Estem obrint Redsys per completar el pagament. Si no s'obre automàticament, utilitza el botó següent.</p>
   <form id="frm" name="frm" action="<?php echo htmlspecialchars($gatewayUrl, ENT_QUOTES, 'UTF-8'); ?>" method="post" accept-charset="UTF-8">
      <input type="hidden" name="producto" value="<?php echo htmlspecialchars($producto, ENT_QUOTES, 'UTF-8'); ?>">
      <input type="hidden" name="rebut" value="<?php echo htmlspecialchars((string) $id, ENT_QUOTES, 'UTF-8'); ?>">
      <input type="hidden" name="Ds_SignatureVersion" value="<?php echo htmlspecialchars($version, ENT_QUOTES, 'UTF-8'); ?>">
      <input type="hidden" name="Ds_MerchantParameters" value="<?php echo htmlspecialchars($params, ENT_QUOTES, 'UTF-8'); ?>">
      <input type="hidden" name="Ds_Signature" value="<?php echo htmlspecialchars($signature, ENT_QUOTES, 'UTF-8'); ?>">
      <button type="submit" class="boto-blau">Continuar al pagament segur</button>
   </form>
</main>
<footer id="prisma-checkout-footer" class="prisma-footer" aria-label="Peu de pàgina de PrisMa">
<div class="billing-fallback-footer">PrisMa
<?php if ($checkoutWebBase !== ''): ?> ·
<a href="<?= htmlspecialchars(PrismaPayUrls::webUrl('/avis-legal'), ENT_QUOTES, 'UTF-8') ?>">Avís legal</a> ·
<a href="<?= htmlspecialchars(PrismaPayUrls::webUrl('/politica-privacitat'), ENT_QUOTES, 'UTF-8') ?>">Privacitat</a> ·
<a href="<?= htmlspecialchars(PrismaPayUrls::webUrl('/contacte'), ENT_QUOTES, 'UTF-8') ?>">Contacte</a>
<?php endif; ?>
</div></footer>
<script>
   // The final action on confirmarFacturacioAuto already confirmed the fiscal
   // review. This is only a signed POST transport to Redsys, never a second
   // consent/confirmation step, and it does not assert that money was charged.
   (function () {
      var form = document.getElementById('frm');
      if (form) form.submit();
   })();
</script>
</body>
</html>
