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
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow, noarchive');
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
    exit('Aquest pagament no està disponible. Contacta amb secretaria.');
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
    exit('El pagament no està disponible temporalment.');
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
$redsysMerchantKey = trim((string) getenv('SIF_REDSYS_MERCHANT_KEY'));
$packMerchantCode = trim((string) getenv('REDSYS_MERCHANT_CODE'));
$packTerminal = trim((string) (getenv('REDSYS_TERMINAL') ?: '1'));
// Validate Redsys HMAC/3DES dependencies before making a new SIF intent.
try {
    require_once PrismaWebLayout::path('inc/RecipientScopedGateway.php');
    RecipientScopedGateway::assertCryptoReady($redsysMerchantKey);
    if (!preg_match('/^[0-9]{1,12}$/D', $packMerchantCode)
        || !preg_match('/^[0-9]{1,3}$/D', $packTerminal)) {
        throw new RuntimeException('REDSYS_PACK_GROUP_MERCHANT_CONFIG_INVALID');
    }
} catch (Throwable $error) {
    error_log('PAY grouped checkout Redsys preflight unavailable: ' . get_class($error));
    http_response_code(503);
    exit('El TPV de pagament no està configurat.');
}
$groupCutoverEnabled = filter_var(
    getenv('SIF_REDSYS_GROUP_CUTOVER_ENABLED') ?: '0',
    FILTER_VALIDATE_BOOLEAN
);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if ($redsysMerchantKey === '') {
        http_response_code(503);
        exit('El pagament no està disponible temporalment.');
    }

    try {
        $preflightIdpag = GroupBillingScopeReader::canonicalIdpag($_POST['idPag'] ?? null);
    } catch (RuntimeException) {
        http_response_code(409);
        exit('Identificador de pagament no autoritzat.');
    }
    if ($preflightIdpag > 0) {
        require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');

        try {
            $preflightDb = new ConnexioBBDDSTMT();
            $preflightDb->connectarBD();
        } catch (Throwable $error) {
            // No intent or bank order has been created yet. Never disclose
            // DSNs or private DB configuration in the public checkout.
            error_log('PAY shared group/pack DB preflight unavailable: ' . get_class($error));
            http_response_code(503);
            exit('El pagament no està disponible temporalment.');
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
                exit('Tipus de pagament no compatible amb aquest circuit.');
            }

            // The unsigned legacy GRUP callback is review-only. Never open
            // a new untraceable Redsys V1 order for that legacy route.
            if (in_array('G', $preflightTypes, true) && !$groupCutoverEnabled) {
                $preflightDb->desconectarBD();
                http_response_code(503);
                exit('Els nous pagaments de grup requereixen el circuit SIF verificat.');
            }

            if (in_array('P', $preflightTypes, true)) {
                $paymentAllowed = $packPaymentUrl === CourseRedsysGatewayGuard::expected((string) getenv('SIF_ENV'));
                if ($packMerchantCode === '' || $packTerminal === '' || !$paymentAllowed) {
                    throw new RuntimeException('REDSYS_PACK_CONFIGURATION_NOT_AVAILABLE');
                }
                if ($preflightTypes !== ['P']) {
                    throw new RuntimeException('PACK_PAYMENT_NOT_AVAILABLE');
                }
                // PayPackReturnContext::remember() requires this flag. Checking
                // it only after SIF has reserved an intent could strand a
                // PENDING payment without any valid browser return capability.
                if (getenv('SIF_REDSYS_PACK_RETURN_READ_ENABLED') !== '1') {
                    throw new RuntimeException('PACK_RETURN_NOT_CONFIGURED', 503);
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
                    exit('Aquest pagament no està disponible. Contacta amb secretaria.');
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
                $intent = (new SifPaymentIntentClient())->create([
                    'ds_order' => $packOrder,
                    'idpag' => (int) $validatedPackCheckout['idpag'],
                    'source_type' => 'PACK',
                    'source_id' => (string) $validatedPackCheckout['source_id'],
                    'expected_amount' => (string) $validatedPackCheckout['payment_amount'],
                    'currency' => 'EUR',
                    'terminal' => $packTerminal,
                    'snapshot' => $validatedPackCheckout['snapshot'],
                    'billing_confirmation' => $packBillingConfirmation,
                ]);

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
            exit('Aquest pagament no està disponible. Contacta amb secretaria.');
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
    exit('Aquest pagament requereix una intenció SIF verificada.');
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
// Nothing may be rendered before the confirmed intent, return capability and
// Redsys form have been completely validated and signed.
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
            exit('Aquest pagament de pack no està disponible.');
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
            exit('Aquest pagament de grup no està disponible.');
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
         exit('Ordre SIF no disponible.');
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
            exit('Aquest pagament de grup no està disponible.');
         }
         $url = $groupCallbackUrl;
      } else {
         if (!is_string($packCallbackUrl) || $packCallbackUrl === '') {
            http_response_code(409);
            exit('Aquest pagament de pack no està disponible.');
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

      // Generate and validate the signed bank form BEFORE emitting HTML.
      $params = $miObj->createMerchantParameters();
      $signature = $miObj->createMerchantSignature($kc);
      if (!is_string($params) || $params === '' || !is_string($signature)
          || !is_string(base64_decode($params, true))
          || strlen((string) base64_decode($signature, true)) !== 32) {
          throw new RuntimeException('REDSYS_GROUPED_SIGNED_FORM_INVALID');
      }

?>
<!doctype html>
<html lang="ca">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow,noarchive">
<meta name="referrer" content="no-referrer">
<title>Pagament segur · PrisMa</title>
<link rel="stylesheet" href="<?= htmlspecialchars($webAssetBase, ENT_QUOTES, 'UTF-8') ?>/css1619773569/estructura.min.css?ver=6.3">
<link rel="stylesheet" href="<?= htmlspecialchars($webAssetBase, ENT_QUOTES, 'UTF-8') ?>/css1619773569/header.min.css?ver=5.2">
<link rel="stylesheet" media="screen and (min-width:769px)" href="<?= htmlspecialchars($webAssetBase, ENT_QUOTES, 'UTF-8') ?>/css1619773569/header_wind.min.css?ver=5.0">
<link rel="stylesheet" media="screen and (max-width:768px)" href="<?= htmlspecialchars($webAssetBase, ENT_QUOTES, 'UTF-8') ?>/css1619773569/header_mbl.min.css?ver=5.2">
<link rel="stylesheet" href="<?= htmlspecialchars($webAssetBase, ENT_QUOTES, 'UTF-8') ?>/css1619773569/footer.min.css?ver=6.2-uc014-svg">
<style>
.billing-fallback-header{background:#496baa;color:#fff;padding:14px 0}
.billing-fallback-header .container{max-width:1140px;margin:auto;padding:0 16px;display:flex;justify-content:space-between;align-items:center;gap:18px}
.billing-fallback-header a{color:#fff;text-decoration:none;font-weight:700}
.billing-fallback-header img{width:139px;max-width:100%;height:auto}
.billing-fallback-title{font-size:.95rem;font-weight:600}
.prisma-handoff{max-width:780px;margin:35px auto 55px;padding:24px 18px 52px;text-align:center;color:#444}
.prisma-handoff h1{font-size:1.6rem;margin:0 0 16px;font-weight:700}
.prisma-handoff p{max-width:630px;margin:0 auto 24px;line-height:1.65}
.prisma-handoff .boto-blau{display:inline-block;width:auto;min-height:46px;max-width:100%;padding:12px 22px;border:0;border-radius:2px;background:#496baa;color:#fff;font:inherit;font-weight:600;text-transform:uppercase;cursor:pointer}
.prisma-handoff .boto-blau:focus-visible{outline:3px solid #234273;outline-offset:3px}
.billing-fallback-footer{padding:23px 15px;text-align:center;background:#f7f8fa;color:#505c6c;font-size:.89rem}
.billing-fallback-footer a{color:#496baa;text-decoration:underline}
@media(max-width:575px){.prisma-handoff{margin:22px auto 35px}.prisma-handoff h1{font-size:1.38rem}.billing-fallback-title{font-size:.83rem}}
</style>
<script defer src="/js1619773569/pay-billing-confirmation-shell.js?ver=uc015-016-handoff-20261113"></script>
</head>
<body class="index billing-checkout" data-prisma-shell="enabled">
<header id="prisma-checkout-header" aria-label="Capçalera de PrisMa">
<div class="billing-fallback-header"><div class="container">
<a href="<?= htmlspecialchars($webAssetBase, ENT_QUOTES, 'UTF-8') ?>/" aria-label="Anar al web de PrisMa"><img src="<?= htmlspecialchars($webAssetBase, ENT_QUOTES, 'UTF-8') ?>/img/logo-prisma-light.png" alt="PrisMa"></a>
<span class="billing-fallback-title">Pagament segur</span>
</div></div>
</header>
<main class="prisma-handoff prisma-container container separacio-peu" role="main" aria-live="polite">
<h1>Connectant amb el TPV segur…</h1>
<p>Estem obrint Redsys per completar el pagament. Si no s’obre automàticament, utilitza el botó següent.</p>
<form id="frm" name="frm" action="<?= htmlspecialchars($redsysPaymentUrl, ENT_QUOTES, 'UTF-8') ?>" method="post" accept-charset="UTF-8">
<input type="hidden" name="producto" value="<?= htmlspecialchars((string) $producto, ENT_QUOTES, 'UTF-8') ?>">
<input type="hidden" name="rebut" value="<?= htmlspecialchars((string) $order, ENT_QUOTES, 'UTF-8') ?>">
<input type="hidden" name="Ds_SignatureVersion" value="<?= htmlspecialchars($version, ENT_QUOTES, 'UTF-8') ?>">
<input type="hidden" name="Ds_MerchantParameters" value="<?= htmlspecialchars($params, ENT_QUOTES, 'UTF-8') ?>">
<input type="hidden" name="Ds_Signature" value="<?= htmlspecialchars($signature, ENT_QUOTES, 'UTF-8') ?>">
<button type="submit" class="boto-blau">Continuar al pagament segur</button>
</form>
</main>
<footer id="prisma-checkout-footer" class="prisma-footer" aria-label="Peu de pàgina de PrisMa">
<div class="billing-fallback-footer">PrisMa ·
<a href="<?= htmlspecialchars(PrismaPayUrls::webUrl('/avis-legal'), ENT_QUOTES, 'UTF-8') ?>">Avís legal</a> ·
<a href="<?= htmlspecialchars(PrismaPayUrls::webUrl('/politica-privacitat'), ENT_QUOTES, 'UTF-8') ?>">Privacitat</a> ·
<a href="<?= htmlspecialchars(PrismaPayUrls::webUrl('/contacte'), ENT_QUOTES, 'UTF-8') ?>">Contacte</a>
</div>
</footer>
<script>
// The server-side PACK/GRUP confirmation already authenticated the fiscal
// consent and signed this specific SIF intent. This navigates to Redsys,
// never creates a second consent step or asserts that payment succeeded.
(function () {
    var form = document.getElementById('frm');
    if (form) form.submit();
})();
</script>
</body>
</html>
