<?php
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');

require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
require_once PrismaWebLayout::path('inc/CourseRedsysGatewayGuard.php');
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
// Legacy hardening ONLY: a replacement SIF checkout + billing confirmation is still required.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    exit('Mètode no permès.');
}
// No production initiation may use this unsecured legacy callback.
// This temporary route can only be exercised against the Redsys sandbox.
require_once PrismaWebLayout::path('inc/TransitionalLegacyWriterGuard.php');
if (TransitionalLegacyWriterGuard::requested()
    || getenv('SIF_REDSYS_TALLER_SANDBOX_ONLY') !== '1'
    || trim((string) getenv('REDSYS_GATEWAY_URL')) !== CourseRedsysGatewayGuard::TEST_URL
    || strtolower(trim((string) getenv('SIF_REDSYS_EXPECTED_GATEWAY_HOST'))) !== 'sis-t.redsys.es') {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    exit('El pagament del taller està temporalment indisponible. Contacta amb secretaria.');
}
require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
require_once PrismaWebLayout::path('inc/TallerLegacyAmountGuard.php');
try {
    $tallerDb = new ConnexioBBDDSTMT('READ_ONLY');
    $tallerDb->connectarBD();
    try {
        $tallerAuthorized = TallerLegacyAmountGuard::authorize($tallerDb->connexio, $_POST);
    } finally {
        $tallerDb->desconectarBD();
    }
} catch (Throwable $exception) {
    error_log('TALLER payment preflight denied: ' . get_class($exception));
    http_response_code(409);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Aquest pagament no està disponible. Torna a la inscripció o contacta amb secretaria.');
}
function tallerPayEscape(mixed $value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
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
   <link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/estructura.min.css?ver=5.0' />
   <script src="/js1619773569/jquery-3.5.1.min.js"></script>
   <link rel='shortcut icon' type='image/x-icon' href='<?= PrismaPayUrls::webBase() ?>/favicon.ico'/>

</head>
<body class="index">
   <header></header>

   <div id='cnt-pagament' class="prisma-container container separacio-peu" role="main">
      <div id='codiCurs' style='display:none'><?php echo tallerPayEscape($tallerAuthorized['course_code']); ?></div>
      <div id='titol' style='display:none'><?php echo tallerPayEscape($_POST['titol'] ?? ''); ?></div>
      <div id='dni' style='display:none'><?php echo tallerPayEscape($_POST['dni'] ?? ''); ?></div>
      <div id='nom-titular' style='display:none'><?php echo tallerPayEscape($_POST['nom-titular'] ?? ''); ?></div>
      <div id='nom-alumne' style='display:none'><?php echo tallerPayEscape($_POST['nom-alumne'] ?? ''); ?></div>
      <div id='import' style='display:none'><?php echo tallerPayEscape($tallerAuthorized['total_amount']); ?></div>
      <div id='importPagat' style='display:none'><?php echo tallerPayEscape($tallerAuthorized['already_paid_amount']); ?></div>
      <div id='frac' style='display:none'><?php echo tallerPayEscape($tallerAuthorized['fractional'] ? '1' : '0'); ?></div>
      <div id='email' style='display:none'><?php echo tallerPayEscape($_POST['email'] ?? ''); ?></div>

      <?php
      include_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
      include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
      include PrismaWebLayout::path('inc/missatgesError.php');
      include PrismaWebLayout::path('inc/apiRedsys.php');
      include PrismaWebLayout::path('Mail.php');

      $idPag = $tallerAuthorized['idpag'];
      $cursPag = $tallerAuthorized['course_code'];
      $titolPag = $_POST['titol'];
      $dniTitularPag = $_POST['dni'];//
      $nomTitularPag = $_POST['nom-titular'];
      $email = $_POST['email'];
      $importAPagar = $tallerAuthorized['total_amount'];
      $importPagare = $tallerAuthorized['payment_amount'];
      $importPagat = $tallerAuthorized['already_paid_amount'];
      $frac = $tallerAuthorized['fractional'] ? '1' : '0';

      $nomAlumnePag = (string) ($_POST['nom-alumne'] ?? '');
      $titular=stripslashes($nomTitularPag);
      $alumn=stripslashes($nomAlumnePag);

      $miObj = new RedsysAPI;

      // Valores de entrada
      $fuc = trim((string) getenv('REDSYS_MERCHANT_CODE'));
      $terminal = trim((string) getenv('REDSYS_TERMINAL'));
      if ($fuc === '' || !preg_match('/^[0-9]{1,3}$/D', $terminal)) {
         http_response_code(503);
         exit('Configuració Redsys de tallers no disponible.');
      }
      $moneda="978";
      $trans="0";
      $id=time();
      $order = strval($id);

      // Legacy contract still includes payer identifiers in query. Encode until SIF migration.
      $url = PrismaPayUrls::url('/realitzaPagamentTallerAutomatic.php')
         . '?idPag=' . rawurlencode((string) $idPag)
         . '&codiCurs=' . rawurlencode((string) $cursPag)
         . '&dni=' . rawurlencode((string) $dniTitularPag)
         . '&order=' . rawurlencode((string) $order)
         . '&frac=' . rawurlencode((string) $frac)
         . '&import=' . rawurlencode((string) $importPagare);
      $urlOK=PrismaPayUrls::url('/respostaOkPagamentAutomatic.php');
      $urlKO=PrismaPayUrls::url('/respostaKoPagamentAutomatic.php');

      $amount = $tallerAuthorized['payment_cents'];

      $name='Associaci&oacute; per al Desenvolupament Infantil i Familiar PrisMa';

      $producto = $dniTitularPag . ' | ' . stripslashes($titolPag);
      $gatewayUrl = CourseRedsysGatewayGuard::fromEnvironment();
      $gatewayParts = parse_url($gatewayUrl);
      $expectedHost = strtolower(trim((string) getenv('SIF_REDSYS_EXPECTED_GATEWAY_HOST')));
      if ($gatewayUrl !== CourseRedsysGatewayGuard::expected((string) getenv('SIF_ENV'))
          || $expectedHost === ''
          || !is_array($gatewayParts)
          || strtolower((string) ($gatewayParts['host'] ?? '')) !== $expectedHost
          || isset($gatewayParts['user']) || isset($gatewayParts['pass'])
          || isset($gatewayParts['query']) || isset($gatewayParts['fragment'])) {
         http_response_code(503);
         exit('Passarel·la Redsys de tallers no disponible.');
      }

      // Se Rellenan los campos
      $miObj->setParameter("DS_MERCHANT_AMOUNT",$amount);
      $miObj->setParameter("DS_MERCHANT_ORDER",$order);
      $miObj->setParameter("DS_MERCHANT_MERCHANTCODE",$fuc);
      $miObj->setParameter("DS_MERCHANT_CURRENCY",$moneda);
      $miObj->setParameter("DS_MERCHANT_PRODUCTDESCRIPTION",$producto);
      $miObj->setParameter("DS_MERCHANT_TITULAR",$dniTitularPag);
      $miObj->setParameter("DS_MERCHANT_TRANSACTIONTYPE",$trans);
      $miObj->setParameter("DS_MERCHANT_TERMINAL",$terminal);
      $miObj->setParameter("DS_MERCHANT_MERCHANTURL",$url);
      $miObj->setParameter("DS_MERCHANT_URLOK",$urlOK);
      $miObj->setParameter("DS_MERCHANT_URLKO",$urlKO);

      //Datos de configuración
      $version="HMAC_SHA256_V1";
		$kc = trim((string) getenv('REDSYS_MERCHANT_KEY'));
      if ($kc === '') {
         http_response_code(503);
         exit('Clau Redsys del canal de tallers no configurada.');
      }

      // Se generan los parámetros de la petición
      $request = "";
      $params = $miObj->createMerchantParameters();
      $signature = $miObj->createMerchantSignature($kc);

      ?>
      <h1>Pagament amb targeta</h1>
      <div class='d-flex flex-column tota-pagina'><div class='container'><div class='row'>
         <div class='d-flex flex-column cnt_enviar_dades border-0 align-items-center w-100 mb-4'>
            <p><span class='font-weight-bold'>Titular de la targeta: </span><?php echo tallerPayEscape($nomTitularPag); ?></p>
            <p><span class='font-weight-bold'>DNI: </span><?php echo tallerPayEscape($dniTitularPag); ?></p>
            <?php
               if ($frac=='0') {
            ?>
               <p><span class='font-weight-bold'>Import a pagar: </span><?php echo tallerPayEscape($importAPagar); ?> euros</p>
            <?php
               }
               else {
            ?>
               <p><span class='font-weight-bold'>Preu del curs: </span><?php echo tallerPayEscape($importAPagar); ?> euros</p>
               <p><span class='font-weight-bold'>Import pagat: </span><?php echo tallerPayEscape($importPagat); ?> euros</p>
               <p><span class='font-weight-bold'>Import a pagar ara: </span><?php echo tallerPayEscape($importPagare); ?> euros</p>
            <?php
               }
            ?>
         </div>
         <form id='frm' name='frm' action='<?php echo tallerPayEscape($gatewayUrl); ?>' method='post'>
   		   <input type="hidden" name="producto" value="<?php echo tallerPayEscape($producto); ?>"/>
            <input type="hidden" name="rebut" value="<?php echo tallerPayEscape($id); ?>"/>
            <input type="hidden" name="Ds_SignatureVersion" value="<?php echo tallerPayEscape($version); ?>"/>
            <input type="hidden" name="Ds_MerchantParameters" value="<?php echo tallerPayEscape($params); ?>"/>
            <input type="hidden" name="Ds_Signature" value="<?php echo tallerPayEscape($signature); ?>"/>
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
   <script async src="/js1619773569/mostrarEfectuarPagamentTallerAutomatic.js?ver=pay-privacy-1-web-flow-20261030"></script>
   <link rel="stylesheet" href="<?= PrismaPayUrls::webBase() ?>/css1619773569/efectuarPagament.min.css?ver=5.0"/>
   <link rel="stylesheet" href="<?= PrismaPayUrls::webBase() ?>/css1619773569/404.min.css?ver=1.0"/>
   <script async src="/js1619773569/bootstrap-4.5.0.min.js"></script>
</body>
</html>
