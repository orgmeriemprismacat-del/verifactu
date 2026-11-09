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

if (!$courseCutoverEnabled && $legacyDrainConfirmed) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Configuració de tall de pagament no vàlida.');
}
$useSifCourseCheckout = $courseCutoverEnabled && $legacyDrainConfirmed;
if ($courseCutoverEnabled && !$legacyDrainConfirmed) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Tall SIF en preparació. No es creen noves sessions TPV fins confirmar el drenatge legacy.');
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
    $gatewayUrl = CourseRedsysGatewayGuard::fromEnvironment();
    $expectedGatewayHost = strtolower(trim((string) getenv('SIF_REDSYS_EXPECTED_GATEWAY_HOST')));
    CourseRedsysGatewayGuard::assertTrusted(
        $gatewayUrl,
        strtolower(trim((string) getenv('SIF_ENV'))),
        $expectedGatewayHost
    );
} catch (RuntimeException $gatewayException) {
    error_log('UC014 REDSYS_GATEWAY_REJECTED ' . $gatewayException->getMessage());
    http_response_code(503);
    exit('La passarel·la de pagament no està disponible.');
}
$sifMerchantUrl = trim((string) getenv('SIF_REDSYS_CALLBACK_URL'));
if ($useSifCourseCheckout) {
    $expectedPayHost = strtolower(trim((string) getenv('SIF_REDSYS_EXPECTED_PAY_HOST')));
    $actualPayHost = strtolower((string) parse_url(PrismaPayUrls::base(), PHP_URL_HOST));
    if ($expectedPayHost === '' || !hash_equals($actualPayHost, $expectedPayHost)) {
        http_response_code(503);
        exit('El circuit de pagament no està configurat.');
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
        exit('El callback del circuit SIF no està configurat.');
    }
    // Check merchant credentials before authorising enrollment or persisting a SIF intent.
    // Otherwise a missing key/code can strand a pending order before the TPV form exists.
    if ($redsysMerchantCode === '' || $redsysMerchantKey === ''
        || preg_match('/^[0-9]{1,3}$/D', $redsysTerminal) !== 1) {
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        exit('El TPV de pagament no està configurat.');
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
                $database = new ConnexioBBDDSTMT();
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
        $paymentGateDb = new ConnexioBBDDSTMT();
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
    exit('Aquest pagament no està disponible. Torna a la inscripció o contacta amb secretaria.');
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
        exit('Aquest enllaç de pagament ja no està disponible. Contacta amb secretaria.');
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
        if (str_starts_with($message, 'SIF course intent rejected: ')) {
            $safeReason = 'SIF_API_REJECTED';
        } elseif (str_starts_with($message, 'SIF course intent request failed: ')) {
            $safeReason = 'SIF_API_TRANSPORT_FAILED';
        }
        $traceId = bin2hex(random_bytes(8));
        header('X-Prisma-Checkout-Trace: ' . $traceId);
        error_log('UC014_SIF_COURSE_CHECKOUT_FAILED trace=' . $traceId
            . ' phase=' . $checkoutIntentPhase
            . ' reason=' . $safeReason . ' class=' . get_class($exception));
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        exit('No podem preparar aquest pagament ara mateix. Contacta amb secretaria.');
    }
}
?>
<!DOCTYPE HTML PUBLIC "-/W3C/DTD HTML 4.01/EN" "http:/www.w3.org/TR/html4/strict.dtd">
<html lang="ca" prefix="og: http:/ogp.me/ns# fb: http:/ogp.me/ns/fb# video: http:/ogp.me/ns/video#">
<head>
<script src="/js1619773569/pay-browser-privacy.js?ver=1"></script>
<script defer src="/js1619773569/fontawesome-free-7.3.1.min.js"></script>
<script src="/js1619773569/prisma-pay.js?ver=2"></script>


   <meta charset="utf-8">
   <meta http-equiv="X-UA-Compatible" content="IE=edge">
   <meta name="viewport" content="width=device-width, initial-scale=1">
   <title>Pagament amb targeta | PrisMa</title>
   <meta name="robots" content="noindex,nofollow,noarchive">
   <style>.url-no-mostrar{display:none}</style>
   <link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/estructura.min.css?ver=5.0' />
   <script src="/js1619773569/jquery-3.5.1.min.js"></script>
   <link rel='shortcut icon' type='image/x-icon' href='<?= PrismaPayUrls::webBase() ?>/favicon.ico'/>

</head>
<body class="index">
   <header></header>

   <div id='cnt-pagament' class="prisma-container container separacio-peu" role="main">
      <div id='codiCurs' style='display:none'><?php echo htmlspecialchars($validatedCheckout['course_code'], ENT_QUOTES, 'UTF-8'); ?></div>
      <div id='titol' style='display:none'><?php echo htmlspecialchars($validatedCheckout['course_title'], ENT_QUOTES, 'UTF-8'); ?></div>
      <div id='dni' style='display:none'><?php echo htmlspecialchars((string) ($_POST['dni'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
      <div id='nom-titular' style='display:none'><?php echo htmlspecialchars((string) ($_POST['nom-titular'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
      <div id='nom-alumne' style='display:none'><?php echo htmlspecialchars((string) ($_POST['nom-alumne'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
      <div id='import' style='display:none'><?php echo htmlspecialchars($validatedCheckout['total_amount'], ENT_QUOTES, 'UTF-8'); ?></div>
      <div id='importPagat' style='display:none'><?php echo htmlspecialchars($validatedCheckout['already_paid_amount'], ENT_QUOTES, 'UTF-8'); ?></div>
      <div id='frac' style='display:none'><?php echo $validatedCheckout['fractional'] ? '1' : '0'; ?></div>
      <div id='email' style='display:none'><?php echo htmlspecialchars((string) ($_POST['email'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>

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
      <h1>Pagament amb targeta</h1>
      <div class='d-flex flex-column tota-pagina'><div class='container'><div class='row'>
         <div class='d-flex flex-column cnt_enviar_dades border-0 align-items-center w-100 mb-4'>
            <p><span class='font-weight-bold'>Titular de la targeta: </span><?php echo htmlspecialchars($nomTitularPag, ENT_QUOTES, 'UTF-8'); ?></p>
            <p><span class='font-weight-bold'>DNI: </span><?php echo htmlspecialchars($dniTitularPag, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php
               if ($frac=='0') {
            ?>
               <p><span class='font-weight-bold'>Import a pagar: </span><?php echo htmlspecialchars($importPagare, ENT_QUOTES, 'UTF-8'); ?> euros</p>
            <?php
               }
               else {
            ?>
               <p><span class='font-weight-bold'>Preu del curs: </span><?php echo htmlspecialchars($importAPagar, ENT_QUOTES, 'UTF-8'); ?> euros</p>
               <p><span class='font-weight-bold'>Import pagat: </span><?php echo htmlspecialchars($importPagat, ENT_QUOTES, 'UTF-8'); ?> euros</p>
               <p><span class='font-weight-bold'>Import a pagar ara: </span><?php echo htmlspecialchars($importPagare, ENT_QUOTES, 'UTF-8'); ?> euros</p>
            <?php
               }
            ?>
         </div>
         <form id='frm' name='frm' action="<?php echo htmlspecialchars($gatewayUrl, ENT_QUOTES, 'UTF-8'); ?>" method='post'>
   		   <input type="hidden" name="producto" value="<?php echo htmlspecialchars($producto, ENT_QUOTES, 'UTF-8'); ?>"/>
            <input type="hidden" name="rebut" value="<?php echo $id; ?>"/>
            <input type="hidden" name="Ds_SignatureVersion" value="<?php echo $version; ?>"/>
            <input type="hidden" name="Ds_MerchantParameters" value="<?php echo $params; ?>"/>
            <input type="hidden" name="Ds_Signature" value="<?php echo $signature; ?>"/>
         </form>
         <div class='d-flex cnt_enviar_dades border-0 justify-content-center w-100'>
            <a id='form_cancelar_dades' role='button' class='boto-blau-disable
               position-relative border-0 border-radius-2 text-center
               w-100 mr-0 mr-md-2 px-4 py-2 my-2'>En un altre moment</a>
            <a id='form_enviar_dades' role='button' class='boto-blau
               position-relative border-0 border-radius-2 text-white text-center
               w-100 mr-0 mr-md-2 px-4 py-2 my-2'>Confirmo el pagament</a>
         </div>
      </div></div></div>

   </div>
   <footer class="prisma-footer"></footer>
   <script async>
      var headerCSS = "<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/header.min.css?ver=5.2' />";
      if(/Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent)) {
         headerCSS += "<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/header_mbl.min.css?ver=5.0' />";
      }
      else {
         headerCSS += "<link rel='stylesheet' media='screen and (min-width: 769px)' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/header_wind.min.css?ver=5.0' />";
         headerCSS += "<link rel='stylesheet' media='screen and (max-width: 768px)' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/header_mbl.min.css?ver=5.0' />";
      }
      var footerCSS = "<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/footer.min.css?ver=6.0' />";
      $('head').append(headerCSS);
      $('head').append(footerCSS);
   </script>
   <script async src="/js1619773569/mostrarEfectuarPagamentAutomatic.js?ver=pay-privacy-1-web-flow-20261030"></script>
   <link rel="stylesheet" href="<?= PrismaPayUrls::webBase() ?>/css1619773569/efectuarPagament.min.css?ver=5.0"/>

   <link rel="stylesheet" href="<?= PrismaPayUrls::webBase() ?>/css1619773569/404.min.css?ver=1.0"/>
   <script async src="/js1619773569/bootstrap-4.5.0.min.js"></script>
</body>
</html>
