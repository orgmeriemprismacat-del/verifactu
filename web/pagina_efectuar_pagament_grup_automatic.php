<?php
require_once __DIR__ . '/inc/PrismaPayUrls.php';
require_once __DIR__ . '/inc/CourseRedsysGatewayGuard.php';
require_once __DIR__ . '/inc/RedsysExactMoney.php';
require_once __DIR__ . '/inc/RedsysGroupIntentSourceIdGuard.php';
// The PAY route receives a POST handoff, never a browser GET payment request.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed');
}
// Validate the direct callback origin before any SIF intent can be created.
if (trim((string) getenv('SIF_REDSYS_CALLBACK_URL')) !== '') {
    PrismaPayUrls::assertPayUrl(trim((string) getenv('SIF_REDSYS_CALLBACK_URL')));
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
$packPaymentUrl = CourseRedsysGatewayGuard::fromEnvironment();
$groupCutoverEnabled = filter_var(
    getenv('SIF_REDSYS_GROUP_CUTOVER_ENABLED') ?: '0',
    FILTER_VALIDATE_BOOLEAN
);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if ($redsysMerchantKey === '') {
        http_response_code(503);
        exit('El pagament no està disponible temporalment.');
    }

    // HTTP form values must already be canonical decimal integers. Do not
    // trim/cast arrays, exponent syntax, leading zeroes or whitespace into an
    // IDPAG; the confirmed billing scope is tied to the exact original value.
    $idpagInput = $_POST['idPag'] ?? null;
    $idpagText = is_string($idpagInput) ? $idpagInput : '';
    if (!preg_match('/^[1-9][0-9]*$/D', $idpagText)
        || (string) (int) $idpagText !== $idpagText) {
        http_response_code(409);
        exit('Identificador de pagament no autoritzat.');
    }
    $preflightIdpag = (int) $idpagText;
    if ($preflightIdpag > 0) {
        require_once __DIR__ . '/ConnexioBBDD_PreparedStatment.php';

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
            $stmtPreflight = $preflightDb->prepare(
                "SELECT TIPUS_INSC
                 FROM inscripcions
                 WHERE IDPAG=?
                   AND (`INSC CURS`='0' OR `INSC CURS`='1' OR `INSC CURS`='M')
                 GROUP BY TIPUS_INSC LIMIT 2"
            );
            if (!$stmtPreflight) {
                throw new RuntimeException('PAYMENT_NOT_AVAILABLE');
            }
            try {
                // One type exactly: a second distinct type is mixed checkout,
                // and a truncated/error result is never valid evidence.
                if (!$stmtPreflight->bind_param('i', $preflightIdpag)
                    || !$stmtPreflight->execute()
                    || !$stmtPreflight->store_result()
                    || $stmtPreflight->num_rows !== 1
                    || !$stmtPreflight->bind_result($preflightType)
                    || $stmtPreflight->fetch() !== true) {
                    throw new RuntimeException('PAYMENT_GROUP_TYPE_UNAVAILABLE');
                }
                $preflightTypes[] = (string) $preflightType;
            } finally {
                $preflightDb->closeStmt();
            }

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

                require_once __DIR__ . '/inc/PackPaymentGate.php';
                require_once __DIR__ . '/inc/SifPaymentIntentClient.php';

                $validatedPackCheckout = PackPaymentGate::assertCanPrepare(
                    $preflightDb->connexio,
                    $_POST
                );

                $packBillingConfirmation = null;
                if (filter_var(getenv('SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)) {
                    require_once __DIR__ . '/PackCheckoutToken.php';
                    require_once __DIR__ . '/inc/CourseBillingConfirmation.php';
                    require_once __DIR__ . '/inc/PackBillingScope.php';
                    require_once __DIR__ . '/inc/PackBillingConfirmation.php';
                    $packBillingConfirmation = PackBillingConfirmation::requireConfirmed(
                        PackBillingScope::fromApproved($validatedPackCheckout),
                        (string) ($_POST['pack_checkout_token'] ?? ''),
                        (string) ($_POST['pack_billing_nonce'] ?? '')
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

                $canonicalPackOrder = trim((string) ($intent['ds_order'] ?? ''));
                if (preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $canonicalPackOrder) !== 1) {
                    throw new RuntimeException('PACK_INTENT_ORDER_MISMATCH');
                }
                // DS_ORDER may be reused canonically by SIF; never trust the
                // remaining contract of an intent until all fields match.
                $amountFromSif = trim((string) ($intent['expected_amount'] ?? ''));
                $packContractValid =
                    trim((string) ($intent['uuid_intent'] ?? '')) !== ''
                    && (int) ($intent['idpag'] ?? 0) === (int) $validatedPackCheckout['idpag']
                    && strtoupper(trim((string) ($intent['source_type'] ?? ''))) === 'PACK'
                    && (string) ($intent['source_id'] ?? '') === (string) $validatedPackCheckout['source_id']
                    && preg_match('/^\d{1,10}\.\d{2}$/D', $amountFromSif) === 1
                    && $amountFromSif === (string) $validatedPackCheckout['payment_amount']
                    && strtoupper(trim((string) ($intent['currency'] ?? ''))) === 'EUR'
                    && (string) ($intent['terminal'] ?? '') === $packTerminal
                    && strtoupper(trim((string) ($intent['status'] ?? ''))) === 'PENDING';
                if (!$packContractValid) {
                    throw new RuntimeException('PACK_INTENT_CONTRACT_MISMATCH');
                }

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

                $requestedGroupAmount = RedsysExactMoney::canonicalizeRequest(
                    (string) ($_POST['importPagare'] ?? '')
                );
                if (RedsysExactMoney::cents($requestedGroupAmount) <= 0) {
                    throw new RuntimeException('GROUP_PAYMENT_AMOUNT_INVALID');
                }

                require_once __DIR__ . '/GroupCheckoutToken.php';
                require_once __DIR__ . '/inc/GroupBillingScopeReader.php';
                require_once __DIR__ . '/inc/CourseBillingConfirmation.php';
                require_once __DIR__ . '/inc/GroupBillingConfirmation.php';
                $verifiedScope = GroupBillingScopeReader::read(
                    $preflightDb->connexio, (int) $preflightIdpag, $requestedGroupAmount
                );
                $validatedGroupBilling = GroupBillingConfirmation::requireConfirmed(
                    $verifiedScope,
                    (string) ($_POST['group_checkout_token'] ?? ''),
                    (string) ($_POST['group_billing_nonce'] ?? '')
                );

                require_once __DIR__ . '/inc/SifRedsysGroupIntentClient.php';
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
                // Validate the immutable SIF contract before preparing Redsys.
                if (!preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $groupOrder)
                    || trim((string) ($validatedGroupIntent['uuid_intent'] ?? '')) === ''
                    || (int) ($validatedGroupIntent['idpag'] ?? 0) !== (int) $preflightIdpag
                    || (string) ($validatedGroupIntent['source_type'] ?? '') !== 'GRUP'
                    || (string) ($validatedGroupIntent['expected_amount'] ?? '') !== $requestedGroupAmount
                    || (string) ($validatedGroupIntent['amount'] ?? '') !== $requestedGroupAmount
                    || (string) ($validatedGroupIntent['currency'] ?? '') !== 'EUR'
                    || (string) ($validatedGroupIntent['terminal'] ?? '') !== $packTerminal
                    || (string) ($validatedGroupIntent['status'] ?? '') !== 'PENDING') {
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
                require_once __DIR__ . '/inc/PayGroupReturnContext.php';
                $groupReturnView = PayGroupReturnContext::remember(
                    $validatedGroupIntent, (int) $preflightIdpag
                );
            }
        } catch (Throwable $exception) {
            if (in_array('P', $preflightTypes, true)) {
                $preflightDb->desconectarBD();
                http_response_code(409);
                exit('Aquest pagament de pack no està disponible. Contacta amb secretaria.');
            }
            if ($groupCutoverEnabled && in_array('G', $preflightTypes, true)) {
                $preflightDb->desconectarBD();
                http_response_code(409);
                exit('Aquest pagament de grup no està disponible. Contacta amb secretaria.');
            }
        }

        $preflightDb->desconectarBD();
    }
}
$checkoutDisplayDni = (string) ($_POST['dni'] ?? '');
$checkoutDisplayName = (string) ($_POST['nom-titular'] ?? '');
$checkoutDisplayImport = (string) ($_POST['import'] ?? '');
$checkoutDisplayPaid = (string) ($_POST['importPagat'] ?? '');
$checkoutDisplayEmail = (string) ($_POST['email'] ?? '');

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
   <?php include("./inc/buscarMetaTags.php");flush();?>
   <style>.url-no-mostrar{display:none}</style>
   <link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/estructura.min.css?ver=5.0' />
   <script src="/js1619773569/jquery-3.5.1.min.js"></script>
   <link rel='shortcut icon' type='image/x-icon' href='<?= PrismaPayUrls::webBase() ?>/favicon.ico'/>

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
      include("./ConnexioBBDD_PreparedStatment.php");
      include("./inc/buscarPaginaStmt.php");
      include("./inc/missatgesError.php");
      include("./inc/apiRedsys.php");
      include("./Mail.php");

      // Use only the canonical integer validated before the first DB query.
      $idPag = $preflightIdpag;

      //Buscar el curs i el nom del titol del cursos
      $connexio = new ConnexioBBDDSTMT();
   	$connexio->connectarBD();

      $cns = "SELECT c.NOM_CURS, c.CURS, i.TIPUS_INSC FROM inscripcions as i INNER JOIN curs as c
       ON c.ANY = i.ANY AND c.MES = i.MES AND c.CURS = i.CURS WHERE IDPAG=? ORDER BY A_PAGAR DESC LIMIT 1";
		if ( $stmt=$connexio->prepare($cns) ) {
   		$stmt->bind_param("i", $idPag);
   		$stmt->execute();
   		$stmt->store_result();
   		if ( $stmt->num_rows() > 0 ) {
   			$stmt->bind_result($titolPag, $cursPag, $tipusInsc);
            $stmt->fetch();
         }
      }
      $connexio->closeStmt();
      $connexio->desconectarBD();

      // No direct fallback after an incomplete/missing SIF GRUP preflight.
      if ($tipusInsc === 'G' && $validatedGroupIntent === null) {
         http_response_code(503);
         exit('Aquest pagament de grup requereix autorització SIF.');
      }

      $dniTitularPag = trim((string) ($_POST['dni'] ?? ''));
      $nomTitularPag = (string) ($_POST['nom-titular'] ?? '');
      $email = (string) ($_POST['email'] ?? '');
      $importAPagar = (string) ($_POST['import'] ?? '');
      $importPagare = (string) ($_POST['importPagare'] ?? '');
      $importPagat = (string) ($_POST['importPagat'] ?? '');
      $frac = (string) ($_POST['frac'] ?? '0');

      if ($validatedPackCheckout !== null) {
         $idPag = (int) $validatedPackCheckout['idpag'];
         $tipusInsc = 'P';
         $cursPag = 'P' . (string) $validatedPackCheckout['pack_id'];
         $titolPag = (string) $validatedPackCheckout['pack_title'];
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
         $tipusInsc = 'G';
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

      $titular=stripslashes($nomTitularPag);
      $alumn=stripslashes($nomAlumnePag);

      $miObj = new RedsysAPI;

      // Valores de entrada
      $fuc="11250743";
      $terminal="1";
      if ($validatedPackCheckout !== null || $validatedGroupIntent !== null) {
         $fuc = $packMerchantCode;
         $terminal = $packTerminal;
      }
      $moneda="978";
      $trans="0";
      if ($validatedPackCheckout !== null) {
         $order = (string) $packOrder;
         $id = $order;
      }
      else if ($validatedGroupIntent !== null) {
         $order = (string) $groupOrder;
         $id = $order;
      }
      else {
         $id = time();
         $order = strval($id);
      }

      $url=PrismaPayUrls::url('/realitzaPagamentGrupAutomatic.php?idPag=').$idPag."&dni=".$dniTitularPag."&order=".$order."&import=".$importPagare."&tipusInsc=".$tipusInsc;
      $urlOK=PrismaPayUrls::url('/respostaOkPagamentAutomatic.php');
      $urlKO=PrismaPayUrls::url('/respostaKoPagamentAutomatic.php');
      if ($validatedGroupIntent !== null) {
         // One selector per DS_ORDER/IDPAG held privately in the PAY session.
         // Do not expose the bank order, participant or recipient to the URL.
         if (!is_string($groupReturnView) || !preg_match('/^[a-f0-9]{32}$/D', $groupReturnView)) {
            throw new RuntimeException('GROUP_RETURN_CONTEXT_UNAVAILABLE');
         }
         $urlOK .= '?groupview=' . $groupReturnView;
         $urlKO .= '?groupview=' . $groupReturnView;
      }
      if ($validatedPackCheckout === null) {


      }

      if ( $tipusInsc == 'G' ) {
         if ($groupCutoverEnabled) {
            if ($validatedGroupIntent === null || $groupCallbackUrl === null) {
               http_response_code(409);
               exit('Aquest pagament de grup no està disponible.');
            }
            $url = $groupCallbackUrl;
         }
         else {
            $url=PrismaPayUrls::url('/realitzaPagamentGrupAutomatic.php?idPag=').$idPag."&dni=".$dniTitularPag."&order=".$order."&import=".$importPagare."&tipusInsc=".$tipusInsc;
         }
      }
      if ( $tipusInsc == 'P' ) {
         if ($validatedPackCheckout === null || $packCallbackUrl === null) {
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

      $redsysPaymentUrl = ($validatedPackCheckout !== null || $validatedGroupIntent !== null)
         ? $packPaymentUrl
         : $packPaymentUrl;

      $name='Associaci&oacute; per al Desenvolupament Infantil i Familiar PrisMa';

      if ($validatedPackCheckout !== null) {
         $producto = 'Pack P' . (string) $validatedPackCheckout['pack_id'];
         $redsysTitular = trim($nomTitularPag);
      }
      else if ($validatedGroupIntent !== null) {
         $producto = 'Grup ' . (int) $idPag;
         $redsysTitular = $nomTitularPag;
      }
      else {
         $producto = $dniTitularPag." | ".stripslashes($titolPag);
         $redsysTitular = $dniTitularPag;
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
            <input type="hidden" name="rebut" value="<?php echo htmlspecialchars((string) $id, ENT_QUOTES, 'UTF-8'); ?>"/>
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
   <link rel="stylesheet" href="<?= PrismaPayUrls::webBase() ?>/css1619773569/efectuarPagamentGrup.min.css?ver=5.0"/>
   <script async src="/js1619773569/mostrarEfectuarPagamentGrupAutomatic.min.js?ver=pay-privacy-1"></script>
   <link rel="stylesheet" href="<?= PrismaPayUrls::webBase() ?>/css1619773569/404.min.css?ver=1.0"/>
   <script async src="/js1619773569/bootstrap-4.5.0.min.js"></script>
</body>
</html>
