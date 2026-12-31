<?php
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');

require_once PrismaWebLayout::path('inc/RecipientScopedCheckout.php');
if (RecipientScopedCheckout::enabled()) {
    header('Cache-Control: private, no-store, max-age=0');
    header('Referrer-Policy: no-referrer');
    http_response_code(409);
    exit('Torna a obrir la confirmació de la compra per seleccionar les inscripcions i el destinatari d’aquest pagament.');
}
require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
require_once PrismaWebLayout::path('inc/CourseRedsysGatewayGuard.php');
require_once PrismaWebLayout::path('inc/RedsysExactMoney.php');
require_once PrismaWebLayout::path('inc/RedsysGroupIntentSourceIdGuard.php');
require_once PrismaWebLayout::path('inc/GroupBillingScopeReader.php');
// The PAY route receives a POST handoff, never a browser GET payment request.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed');
}
// The PACK/GRUP handoff is a browser POST on the configured PAY host.
// Reject foreign Host/Origin/Fetch-Site before the *shared* enrollment-type
// SELECT, not only inside the PACK/GRUP intent builders. Reuse the GRUP
// capability's established predicate, which is equivalent to PACK's and is
// checked again when the return capability is written.
try {
    require_once PrismaWebLayout::path('inc/PayGroupReturnContext.php');
    PayGroupReturnContext::assertSameOriginPost();
} catch (Throwable $error) {
    error_log('PAY grouped checkout origin denied: ' . get_class($error));
    http_response_code($error->getCode() === 403 ? 403 : 503);
    exit('Aquest pagament no està disponible. Escriu a suport.informatic@prisma.cat.');
}
// Resolve ALL PAY/WEB origins and the Redsys gateway before creating an
// SIF intent. In particular, PAY-TEST has no approved independent WEB origin;
// discovering that only while rendering HTML would strand a pending intent.
// Never leak internal configuration or DSNs in the public error response.
try {
    $configuredCallback = trim((string) getenv('SIF_REDSYS_CALLBACK_URL'));
    if ($configuredCallback === '') {
        throw new RuntimeException('SIF_REDSYS_CALLBACK_URL_NOT_CONFIGURED');
    }
    PrismaPayUrls::assertSignedRedsysCallbackUrl($configuredCallback);
    $webAssetBase = PrismaPayUrls::webBase();
    $packPaymentUrl = CourseRedsysGatewayGuard::fromEnvironment();
} catch (Throwable $error) {
    error_log('PAY grouped checkout runtime origin unavailable: ' . get_class($error));
    http_response_code(503);
    exit('El pagament no està disponible temporalment. Escriu a suport.informatic@prisma.cat si el problema continua.');
}
// UC-015: prepare PACK checkouts from server-side data and create the SIF intent
// before building any Redsys merchant parameters.
$validatedPackCheckout = null;
$validatedGroupIntent = null;
$validatedGroupBilling = null;
$packOrder = null;
$groupOrder = null;
$packCallbackUrl = null;
$groupCallbackUrl = null;
$groupReturnView = null;
// Both PACK and GRUP below create SIF intents and use the signed SIF
// callback. Never compose that identity with legacy WEB credentials or a
// guessed terminal, even while the old commercial flow is draining.
$redsysMerchantKey = trim((string) getenv('SIF_REDSYS_MERCHANT_KEY'));
$packMerchantCode = trim((string) getenv('SIF_REDSYS_MERCHANT_CODE'));
$packTerminal = trim((string) getenv('SIF_REDSYS_TERMINAL'));
$groupCutoverEnabled = filter_var(
    getenv('SIF_REDSYS_GROUP_CUTOVER_ENABLED') ?: '0',
    FILTER_VALIDATE_BOOLEAN
);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if ($redsysMerchantKey === '') {
        http_response_code(503);
        exit('El pagament no està disponible temporalment. Escriu a suport.informatic@prisma.cat si el problema continua.');
    }

    try {
        $preflightIdpag = GroupBillingScopeReader::canonicalIdpag($_POST['idPag'] ?? null);
    } catch (RuntimeException) {
        http_response_code(409);
        exit('Identificador de pagament no autoritzat. Escriu a suport.informatic@prisma.cat si és el teu enllaç de pagament.');
    }
    if ($preflightIdpag > 0) {
        try {
            if (!preg_match('/^[0-9]{1,12}$/D', $packMerchantCode)
                || !preg_match('/^[0-9]{1,3}$/D', $packTerminal)) {
                throw new RuntimeException('SIF_GROUPED_MERCHANT_IDENTITY_INVALID');
            }
            $expectedPayHost = strtolower(trim((string) getenv('SIF_REDSYS_EXPECTED_PAY_HOST')));
            if (!hash_equals((string) parse_url(PrismaPayUrls::base(), PHP_URL_HOST), $expectedPayHost)) {
                throw new RuntimeException('SIF_GROUPED_PAY_HOST_INVALID');
            }
            require_once PrismaWebLayout::path('inc/RecipientScopedGateway.php');
            RecipientScopedGateway::assertCryptoReady($redsysMerchantKey);
        } catch (Throwable $error) {
            error_log('PAY grouped merchant configuration unavailable: ' . get_class($error));
            http_response_code(503);
            exit('El pagament no està disponible temporalment. Escriu a suport.informatic@prisma.cat si el problema continua.');
        }
        require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');

        try {
            $preflightDb = new ConnexioBBDDSTMT('READ_ONLY');
            $preflightDb->connectarBD();
        } catch (Throwable $error) {
            // No intent or bank order has been created yet. Never disclose
            // DSNs or private DB configuration in the public checkout.
            error_log('PAY shared group/pack DB preflight unavailable: ' . get_class($error));
            http_response_code(503);
            exit('El pagament no està disponible temporalment. Escriu a suport.informatic@prisma.cat si el problema continua.');
        }
        $preflightTypes = [];

        try {
            // A single source owns the bounded, complete member-type query;
            // it closes its mysqli statement even if any SQL step fails.
            $preflightTypes[] = GroupBillingScopeReader::activePaymentType(
                $preflightDb->connexio, $preflightIdpag
            );

            // This handler is a PACK/GRUP-only payment route. Unknown/mixed
            // enrollments cannot fall through to a synthetic legacy DS_ORDER.
            if ($preflightTypes !== ['G'] && $preflightTypes !== ['P']) {
                $preflightDb->desconectarBD();
                http_response_code(409);
                exit('Tipus de pagament no compatible amb aquest circuit. Escriu a suport.informatic@prisma.cat.');
            }

            // The unsigned legacy GRUP callback is review-only. Never open
            // a new untraceable Redsys V1 order for that legacy route.
            if (in_array('G', $preflightTypes, true) && !$groupCutoverEnabled) {
                $preflightDb->desconectarBD();
                http_response_code(503);
                exit('Els nous pagaments de grup requereixen el circuit SIF verificat. Escriu a suport.informatic@prisma.cat.');
            }

            if (in_array('P', $preflightTypes, true)) {
                $paymentAllowed = $packPaymentUrl === CourseRedsysGatewayGuard::expected((string) getenv('SIF_ENV'));
                if ($packMerchantCode === '' || $packTerminal === '' || !$paymentAllowed) {
                    throw new RuntimeException('REDSYS_PACK_CONFIGURATION_NOT_AVAILABLE');
                }
                if ($preflightTypes !== ['P']) {
                    throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
                }

                // Validate the browser's typed fiscal capability BEFORE the
                // PACK member SELECT; never turn a forged PHP array into "Array"
                // or prepare a new bank intent after a malformed nonce.
                $packBillingConfirmationEnabled = filter_var(
                    getenv('SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED') ?: '0',
                    FILTER_VALIDATE_BOOLEAN
                );
                // Billing confirmation is mandatory for every NEW PACK bank
                // intent. Flag OFF is a temporary unavailability, not a
                // permission to bypass UC-112 by posting directly to Redsys.
                if (!$packBillingConfirmationEnabled) {
                    $preflightDb->desconectarBD();
                    http_response_code(503);
                    exit('Aquest pagament no està disponible. Escriu a suport.informatic@prisma.cat.');
                }
                require_once PrismaWebLayout::path('inc/PackPaymentConfirmationPost.php');
                $packConfirmedPost = PackPaymentConfirmationPost::requireFields($_POST);

                require_once PrismaWebLayout::path('inc/PackPaymentGate.php');
                require_once PrismaWebLayout::path('inc/SifPaymentIntentClient.php');

                $validatedPackCheckout = PackPaymentGate::assertCanPrepare(
                    $preflightDb->connexio,
                    $_POST
                );

                $packBillingConfirmation = null;
                if ($packBillingConfirmationEnabled) {
                    require_once PrismaWebLayout::path('PackCheckoutToken.php');
                    require_once PrismaWebLayout::path('inc/CourseBillingConfirmation.php');
                    require_once PrismaWebLayout::path('inc/PackBillingScope.php');
                    require_once PrismaWebLayout::path('inc/PackBillingConfirmation.php');
                    $packBillingConfirmation = PackBillingConfirmation::requireConfirmed(
                        PackBillingScope::fromApproved($validatedPackCheckout),
                        $packConfirmedPost['checkout_token'],
                        $packConfirmedPost['billing_nonce']
                    );
                }

                $packOrder = (string) random_int(100000000000, 999999999999);
                $packIntentRequest = [
                    'ds_order' => $packOrder,
                    'idpag' => (int) $validatedPackCheckout['idpag'],
                    'source_type' => 'PACK',
                    'source_id' => (string) $validatedPackCheckout['source_id'],
                    'expected_amount' => (string) $validatedPackCheckout['payment_amount'],
                    'currency' => 'EUR',
                    'terminal' => $packTerminal,
                    'snapshot' => $validatedPackCheckout['snapshot'],
                    'billing_confirmation' => $packBillingConfirmation,
                ];
                $access=$GLOBALS['prisma_payment_verified_payer']['grouped_payment_access']??null;
                if ($access!==null) $packIntentRequest['payment_access']=$access;
                $intent=(new SifPaymentIntentClient())->create($packIntentRequest);

                // The HTTPS SIF response to our HMAC-authenticated request is untrusted JSON
                // until every typed identity, UUID, amount and Redsys field
                // matches the frozen WEB/PAY request. No PHP numeric aliases.
                require_once PrismaWebLayout::path('inc/PackIntentResponseGuard.php');
                $canonicalPackOrder = PackIntentResponseGuard::canonicalOrder(
                    $intent,
                    (int) $validatedPackCheckout['idpag'],
                    (string) $validatedPackCheckout['source_id'],
                    (string) $validatedPackCheckout['payment_amount'],
                    $packTerminal
                );
                $packOrder = $canonicalPackOrder;

                $packCallbackUrl = trim((string) getenv('SIF_REDSYS_CALLBACK_URL'));
                $callbackParts = parse_url($packCallbackUrl);
                $callbackScheme = is_array($callbackParts)
                    ? strtolower((string) ($callbackParts['scheme'] ?? ''))
                    : '';
                $callbackHost = is_array($callbackParts)
                    ? strtolower((string) ($callbackParts['host'] ?? ''))
                    : '';
                $allowLocalHttp = filter_var(
                    getenv('SIF_INTERNAL_API_ALLOW_HTTP') ?: '0',
                    FILTER_VALIDATE_BOOLEAN
                );
                $callbackSecure = $callbackScheme === 'https'
                    || ($allowLocalHttp
                        && $callbackScheme === 'http'
                        && in_array($callbackHost, ['127.0.0.1', 'localhost', '::1'], true));
                if ($packCallbackUrl === '' || !$callbackSecure) {
                    throw new RuntimeException('SIF_REDSYS_CALLBACK_URL_NOT_CONFIGURED');
                }
            }

            if ($groupCutoverEnabled && in_array('G', $preflightTypes, true)) {
                $paymentAllowed = $packPaymentUrl === CourseRedsysGatewayGuard::expected((string) getenv('SIF_ENV'));
                if ($packMerchantCode === '' || $packTerminal === '' || !$paymentAllowed) {
                    throw new RuntimeException('REDSYS_GROUP_CONFIGURATION_NOT_AVAILABLE');
                }
                if ($preflightTypes !== ['G']) {
                    throw new RuntimeException('GROUP_PAYMENT_NOT_AVAILABLE');
                }
                // A forged/foreign POST must be rejected BEFORE reserving an
                // SIF intent. remember() rechecks the same invariant later.
                require_once PrismaWebLayout::path('inc/PayGroupReturnContext.php');
                PayGroupReturnContext::assertSameOriginPost();

                // Reject malformed PHP POST types before string casts. The
                // amount keeps its original format for the canonical money
                // parser; token and nonce remain the exact submitted strings.
                $groupFields = GroupBillingScopeReader::groupFormFields(
                    $_POST['importPagare'] ?? null,
                    $_POST['group_checkout_token'] ?? null,
                    $_POST['group_billing_nonce'] ?? null
                );
                $requestedGroupAmount = RedsysExactMoney::canonicalizeRequest(
                    $groupFields['amount']
                );
                if (RedsysExactMoney::cents($requestedGroupAmount) <= 0) {
                    throw new RuntimeException('GROUP_PAYMENT_AMOUNT_INVALID');
                }

                require_once PrismaWebLayout::path('GroupCheckoutToken.php');
                require_once PrismaWebLayout::path('inc/GroupBillingScopeReader.php');
                require_once PrismaWebLayout::path('inc/CourseBillingConfirmation.php');
                require_once PrismaWebLayout::path('inc/GroupBillingConfirmation.php');
                $verifiedScope = GroupBillingScopeReader::read(
                    $preflightDb->connexio, (int) $preflightIdpag, $requestedGroupAmount
                );
                $validatedGroupBilling = GroupBillingConfirmation::requireConfirmed(
                    $verifiedScope,
                    $groupFields['checkout_token'],
                    $groupFields['billing_nonce']
                );

                require_once PrismaWebLayout::path('inc/SifRedsysGroupIntentClient.php');
                $validatedGroupIntent = (new SifRedsysGroupIntentClient())->create(
                    (int) $preflightIdpag,
                    $requestedGroupAmount,
                    $packTerminal,
                    $validatedGroupBilling
                );
                $groupOrder = trim((string) ($validatedGroupIntent['ds_order'] ?? ''));
                // SIF indexes each real installment by IDPAG and the preceding
                // confirmed amount in integer cents, not by IDPAG alone.
                RedsysGroupIntentSourceIdGuard::assertMatches(
                    (int) $preflightIdpag, $validatedGroupIntent
                );
                // Independently check exact SIF echo identity and all bank
                // fields without lossy numeric/array-to-string casts. The
                // signed client already verifies balances and amount cents.
                if (!GroupBillingScopeReader::groupIntentEchoMatches(
                    $validatedGroupIntent, $preflightIdpag,
                    $requestedGroupAmount, $packTerminal
                )) {
                    throw new RuntimeException('GROUP_INTENT_CONTRACT_MISMATCH');
                }

                $groupCallbackUrl = trim((string) getenv('SIF_REDSYS_CALLBACK_URL'));
                $callbackParts = parse_url($groupCallbackUrl);
                $callbackScheme = is_array($callbackParts)
                    ? strtolower((string) ($callbackParts['scheme'] ?? ''))
                    : '';
                $callbackHost = is_array($callbackParts)
                    ? strtolower((string) ($callbackParts['host'] ?? ''))
                    : '';
                $allowLocalHttp = filter_var(
                    getenv('SIF_INTERNAL_API_ALLOW_HTTP') ?: '0',
                    FILTER_VALIDATE_BOOLEAN
                );
                $callbackSecure = $callbackScheme === 'https'
                    || ($allowLocalHttp
                        && $callbackScheme === 'http'
                        && in_array($callbackHost, ['127.0.0.1', 'localhost', '::1'], true));
                if ($groupCallbackUrl === '' || !$callbackSecure) {
                    throw new RuntimeException('SIF_REDSYS_CALLBACK_URL_NOT_CONFIGURED');
                }
                // Browser return remains read-only. Create its opaque PAY session
                // BEFORE emitting HTML and only after validating the signed intent.
                $groupReturnView = PayGroupReturnContext::remember(
                    $validatedGroupIntent, (int) $preflightIdpag
                );
            }
        } catch (Throwable $exception) {
            // Critical: if type classification itself failed, preflightTypes
            // is still empty. Never fall through into the legacy fallback
            // order based on a later DB read or browser POST.
            try {
                $preflightDb->desconectarBD();
            } catch (Throwable) {
                // Preserve the original fail-closed outcome.
            }
            error_log('PAY grouped checkout preflight denied: ' . get_class($exception));
            $knownType = in_array('P', $preflightTypes, true)
                || in_array('G', $preflightTypes, true);
            // Preserve explicit 403 for foreign Host/Origin; other validated
            // preflight conflicts remain 409 and unknown SQL state stays 503.
            $denialStatus = $exception->getCode() === 403
                ? 403 : ($knownType ? 409 : 503);
            http_response_code($denialStatus);
            exit('Aquest pagament no està disponible. Escriu a suport.informatic@prisma.cat.');
        }

        $preflightDb->desconectarBD();
    }
}
// This endpoint is PACK/GRUP only: a new bank form must have exactly ONE
// SIF-validated intent bound to the authoritative preflight type. Never
// manufacture a legacy time()-based Redsys order if an intent is missing.
$authorizedType = $preflightTypes[0] ?? null;
try {
    GroupBillingScopeReader::assertPreparedIntent(
        $authorizedType, $validatedPackCheckout, $validatedGroupIntent
    );
} catch (RuntimeException) {
    http_response_code(409);
    exit('Aquest pagament requereix una intenció SIF verificada. Escriu a suport.informatic@prisma.cat.');
}
$hasPackIntent = is_array($validatedPackCheckout);
$hasGroupIntent = is_array($validatedGroupIntent);
// Display values must derive exclusively from the validated SIF checkout
// and the confirmed payer. Array-valued browser fields are untrusted and
// must not trigger warnings or reach the HTML, even transiently.
// UC-015: PACK's browser return is a read-only capability for exactly one
// frozen, SIF-verified intent. The PAY origin/session check runs BEFORE any
// bank form is generated; never use URLOK alone to mark a payment settled.
$packReturnView = null;
if ($hasPackIntent && $packBillingConfirmation !== null) {
    require_once PrismaWebLayout::path('inc/PayPackReturnContext.php');
    $packReturnView = PayPackReturnContext::remember(
        $intent, (int) $validatedPackCheckout['idpag']
    );
}
$checkoutDisplayDni = '';
$checkoutDisplayName = '';
$checkoutDisplayImport = '';
$checkoutDisplayPaid = '';
$checkoutDisplayEmail = '';

if ($validatedPackCheckout !== null) {
    $checkoutDisplayDni = (string) ($packBillingConfirmation['payer']['document']
        ?? $validatedPackCheckout['snapshot']['billing']['nif'] ?? '');
    $checkoutDisplayName = (string) ($packBillingConfirmation['payer']['name']
        ?? $validatedPackCheckout['snapshot']['billing']['name'] ?? '');
    $checkoutDisplayImport = (string) $validatedPackCheckout['total_amount'];
    $checkoutDisplayPaid = (string) $validatedPackCheckout['already_paid_amount'];
    $checkoutDisplayEmail = (string) ($validatedPackCheckout['snapshot']['billing']['email'] ?? '');
}
if ($validatedGroupIntent !== null) {
    $checkoutDisplayDni = (string) ($validatedGroupBilling['payer']['document'] ?? '');
    $checkoutDisplayName = (string) ($validatedGroupBilling['payer']['name'] ?? '');
    $checkoutDisplayEmail = (string) ($validatedGroupIntent['billing']['email'] ?? '');
    $checkoutDisplayImport = (string) $validatedGroupIntent['total_amount'];
    $checkoutDisplayPaid = (string) $validatedGroupIntent['paid_before'];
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
   <?php include PrismaWebLayout::path('inc/buscarMetaTags.php');flush();?>
   <style>.url-no-mostrar{display:none}</style>
   <link rel='stylesheet' href='<?= $webAssetBase ?>/css1619773569/estructura.min.css?ver=5.0' />
   <script src="/js1619773569/jquery-3.5.1.min.js"></script>
   <link rel='shortcut icon' type='image/x-icon' href='<?= $webAssetBase ?>/favicon.ico'/>

</head>
<body class="index">
   <header></header>

   <div id='cnt-pagament' class="prisma-container container separacio-peu" role="main">
      <div id='dni' style='display:none'><?php echo htmlspecialchars($checkoutDisplayDni, ENT_QUOTES, 'UTF-8'); ?></div>
      <div id='nom-titular' style='display:none'><?php echo htmlspecialchars($checkoutDisplayName, ENT_QUOTES, 'UTF-8'); ?></div>
      <div id='import' style='display:none'><?php echo htmlspecialchars($checkoutDisplayImport, ENT_QUOTES, 'UTF-8'); ?></div>
      <div id='importPagat' style='display:none'><?php echo htmlspecialchars($checkoutDisplayPaid, ENT_QUOTES, 'UTF-8'); ?></div>
      <div id='email' style='display:none'><?php echo htmlspecialchars($checkoutDisplayEmail, ENT_QUOTES, 'UTF-8'); ?></div>

      <?php
      require_once PrismaWebLayout::path('inc/apiRedsys.php');
      // The authoritative preflight has already classified every participant,
      // and SIF has confirmed the complete intent. A second legacy SQL SELECT
      // here could fail after intent creation or replace a validated group type
      // with an arbitrary enrollment's course. Never re-read it for a bank form.
      $idPag = $preflightIdpag;
      $dniTitularPag = '';
      $nomTitularPag = '';
      $email = '';
      $importAPagar = '';
      $importPagare = '';
      $importPagat = '';
      $frac = 0;

      if ($validatedPackCheckout !== null) {
         $idPag = (int) $validatedPackCheckout['idpag'];
         $dniTitularPag = trim((string) ($packBillingConfirmation['payer']['document']
             ?? $validatedPackCheckout['snapshot']['billing']['nif'] ?? ''));
         $nomTitularPag = (string) ($packBillingConfirmation['payer']['name']
             ?? $validatedPackCheckout['snapshot']['billing']['name'] ?? '');
         $email = (string) ($validatedPackCheckout['snapshot']['billing']['email'] ?? '');
         if ($dniTitularPag === '' || trim($nomTitularPag) === '' || trim($email) === '') {
            http_response_code(409);
            exit('Aquest pagament de pack no està disponible. Escriu a suport.informatic@prisma.cat.');
         }
         $importAPagar = (string) $validatedPackCheckout['total_amount'];
         $importPagare = (string) $validatedPackCheckout['payment_amount'];
         $importPagat = (string) $validatedPackCheckout['already_paid_amount'];
         $frac = $validatedPackCheckout['fraccionat'] ? 1 : 0;
      }
      if ($validatedGroupIntent !== null) {
         $idPag = (int) $validatedGroupIntent['idpag'];
         $dniTitularPag = trim((string) ($validatedGroupBilling['payer']['document'] ?? ''));
         $nomTitularPag = (string) ($validatedGroupBilling['payer']['name'] ?? '');
         $email = (string) ($validatedGroupIntent['billing']['email'] ?? '');
         if ($dniTitularPag === '' || trim($nomTitularPag) === '') {
            http_response_code(409);
            exit('Aquest pagament de grup no està disponible. Escriu a suport.informatic@prisma.cat.');
         }
         $importAPagar = (string) $validatedGroupIntent['total_amount'];
         $importPagare = (string) $validatedGroupIntent['amount'];
         $importPagat = (string) $validatedGroupIntent['paid_before'];
         $frac = RedsysExactMoney::cents((string) $validatedGroupIntent['pending_before'])
            > RedsysExactMoney::cents($importPagare) ? 1 : 0;
      }

      // The signed SIF checkout already determines the displayed card payer.
      // Do not reference obsolete/uninitialized legacy student-name variables.
      $miObj = new RedsysAPI;

      // Valores de entrada
      // No legacy merchant defaults in the canonical PACK/GRUP SIF-only route.
      $fuc = $packMerchantCode;
      $terminal = $packTerminal;
      $moneda="978";
      $trans="0";
      $order = $hasPackIntent ? (string) $packOrder : (string) $groupOrder;
      if (preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1) {
         http_response_code(409);
         exit('Ordre SIF no disponible. Escriu a suport.informatic@prisma.cat.');
      }
      $urlOK=PrismaPayUrls::url('/respostaOkPagamentAutomatic.php');
      $urlKO=PrismaPayUrls::url('/respostaKoPagamentAutomatic.php');
      if ($packReturnView !== null) {
         if (!$hasPackIntent || !is_string($packReturnView)
             || preg_match('/^[a-f0-9]{32}$/D', $packReturnView) !== 1) {
            throw new RuntimeException('PACK_RETURN_CONTEXT_UNAVAILABLE');
         }
         // Both bank return directions lead to the same conservative reader.
         // Settlement is performed only by signed SIF callback/worker.
         $packStatusReturnUrl = PrismaPayUrls::url('/respostaPagamentPack.php?view=' . $packReturnView);
         $urlOK = $packStatusReturnUrl;
         $urlKO = $packStatusReturnUrl;
      }
      if ($validatedGroupIntent !== null) {
         // One selector per DS_ORDER/IDPAG held privately in the PAY session.
         // Do not expose the bank order, participant or recipient to the URL.
         if (!is_string($groupReturnView) || !preg_match('/^[a-f0-9]{32}$/D', $groupReturnView)) {
            throw new RuntimeException('GROUP_RETURN_CONTEXT_UNAVAILABLE');
         }
         $urlOK .= '?groupview=' . $groupReturnView;
         $urlKO .= '?groupview=' . $groupReturnView;
      }
      if ($hasGroupIntent) {
         if (!$groupCutoverEnabled || !is_string($groupCallbackUrl) || $groupCallbackUrl === '') {
            http_response_code(409);
            exit('Aquest pagament de grup no està disponible. Escriu a suport.informatic@prisma.cat.');
         }
         $url = $groupCallbackUrl;
      } else {
         if (!is_string($packCallbackUrl) || $packCallbackUrl === '') {
            http_response_code(409);
            exit('Aquest pagament de pack no està disponible. Escriu a suport.informatic@prisma.cat.');
         }
         $url = $packCallbackUrl;
      }

      // echo $url."<br />";

      // The gateway accepts integer cents, never a rounded floating-point amount.
      // Legacy POST values remain untrusted; only the SIF authorizes new receipts.
      $importPagare = RedsysExactMoney::canonicalizeRequest((string) $importPagare);
      $amount = RedsysExactMoney::cents($importPagare);
      if ($amount <= 0) {
         throw new RuntimeException('REDSYS_CHECKOUT_AMOUNT_INVALID');
      }

      $redsysPaymentUrl = $packPaymentUrl;

      $name='Associaci&oacute; per al Desenvolupament Infantil i Familiar PrisMa';

      if ($hasPackIntent) {
         $producto = 'Pack P' . (string) $validatedPackCheckout['pack_id'];
         $redsysTitular = trim($nomTitularPag);
      } else {
         $producto = 'Grup ' . (int) $idPag;
         $redsysTitular = $nomTitularPag;
      }

      // Se Rellenan los campos
      $miObj->setParameter("DS_MERCHANT_AMOUNT",$amount);
      $miObj->setParameter("DS_MERCHANT_ORDER",$order);
      $miObj->setParameter("DS_MERCHANT_MERCHANTCODE",$fuc);
      $miObj->setParameter("DS_MERCHANT_CURRENCY",$moneda);
      $miObj->setParameter("DS_MERCHANT_PRODUCTDESCRIPTION",$producto);
      $miObj->setParameter("DS_MERCHANT_TITULAR",$redsysTitular);
      $miObj->setParameter("DS_MERCHANT_TRANSACTIONTYPE",$trans);
      $miObj->setParameter("DS_MERCHANT_TERMINAL",$terminal);
      $miObj->setParameter("DS_MERCHANT_MERCHANTURL",$url);
      $miObj->setParameter("DS_MERCHANT_URLOK",$urlOK);
      $miObj->setParameter("DS_MERCHANT_URLKO",$urlKO);

      //Datos de configuración
      $version="HMAC_SHA256_V1";
		$kc = $redsysMerchantKey;

      // Se generan los parámetros de la petición
      $request = "";
      $params = $miObj->createMerchantParameters();
      $signature = $miObj->createMerchantSignature($kc);

      ?>
      <h1>Pagament amb targeta</h1>
      <div class='d-flex flex-column tota-pagina'><div class='container'><div class='row'>
         <div class='d-flex flex-column cnt_enviar_dades border-0 align-items-center w-100 mb-4'>
            <p><span class='font-weight-bold'>Titular de la targeta: </span><?php echo htmlspecialchars((string) $nomTitularPag, ENT_QUOTES, 'UTF-8'); ?></p>
            <p><span class='font-weight-bold'>DNI: </span><?php echo htmlspecialchars((string) $dniTitularPag, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php if ($validatedPackCheckout !== null || $validatedGroupIntent !== null): ?>
               <p><span class='font-weight-bold'>Import d'aquest rebut: </span><?php
                  echo htmlspecialchars((string) $importPagare, ENT_QUOTES, 'UTF-8'); ?> euros</p>
            <?php elseif ($frac == '0'): ?>
               <p><span class='font-weight-bold'>Import a pagar: </span><?php
                  echo htmlspecialchars((string) $importAPagar, ENT_QUOTES, 'UTF-8'); ?> euros</p>
            <?php endif; ?>
         </div>
         <form id='frm' name='frm' action='<?php echo htmlspecialchars($redsysPaymentUrl, ENT_QUOTES, 'UTF-8'); ?>' method='post'>
   		   <input type="hidden" name="producto" value="<?php echo htmlspecialchars((string) $producto, ENT_QUOTES, 'UTF-8'); ?>"/>
            <input type="hidden" name="rebut" value="<?php echo htmlspecialchars((string) $order, ENT_QUOTES, 'UTF-8'); ?>"/>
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
      var headerCSS = "<link rel='stylesheet' href='<?= $webAssetBase ?>/css1619773569/header.min.css?ver=5.2' />";
      if(/Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent)) {
         headerCSS += "<link rel='stylesheet' href='<?= $webAssetBase ?>/css1619773569/header_mbl.min.css?ver=5.0' />";
      }
      else {
         headerCSS += "<link rel='stylesheet' media='screen and (min-width: 769px)' href='<?= $webAssetBase ?>/css1619773569/header_wind.min.css?ver=5.0' />";
         headerCSS += "<link rel='stylesheet' media='screen and (max-width: 768px)' href='<?= $webAssetBase ?>/css1619773569/header_mbl.min.css?ver=5.0' />";
      }
      var footerCSS = "<link rel='stylesheet' href='<?= $webAssetBase ?>/css1619773569/footer.min.css?ver=6.0' />";
      $('head').append(headerCSS);
      $('head').append(footerCSS);
   </script>
   <link rel="stylesheet" href="<?= $webAssetBase ?>/css1619773569/efectuarPagamentGrup.min.css?ver=5.0"/>
   <script async src="/js1619773569/mostrarEfectuarPagamentGrupAutomatic.min.js?ver=pay-privacy-1-web-flow-20261030"></script>
   <link rel="stylesheet" href="<?= $webAssetBase ?>/css1619773569/404.min.css?ver=1.0"/>
   <script async src="/js1619773569/bootstrap-4.5.0.min.js"></script>
</body>
</html>
