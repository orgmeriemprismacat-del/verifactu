<?php
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');

require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
require_once PrismaWebLayout::path('inc/CourseRedsysGatewayGuard.php');
// Do not prepare a parallel legacy order once the canonical SIF gift cutover
// is enabled. Old signed callbacks remain available at their own endpoint.
if (filter_var(getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)) {
    http_response_code(410);
    header('Cache-Control: private, no-store, max-age=0');
    exit('Aquest circuit antic de pagament de regal està desactivat.');
}
require_once PrismaWebLayout::path('inc/TransitionalLegacyWriterGuard.php');
if (TransitionalLegacyWriterGuard::requested()) {
    http_response_code(503);
    header('Cache-Control: private, no-store, max-age=0');
    exit('Circuit de regal antic pendent de reconciliació.');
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
   <script>
      let pathNom = "/json/efectuar_pagament_regal.jsonld";
      $.getJSON(pathNom,function(data){$("<script/>",{"type":"application/ld+json",html:JSON.stringify(data)}).appendTo("head");});
   </script>
</head>
<body class="index">
   <header></header>
   <?php include PrismaWebLayout::path('inc/analitics.html'); ?>
   <div id='cnt-pagament' class="prisma-container container separacio-peu" role="main">
		<div id='codiCurs' style='display:none'><?php echo htmlspecialchars((string) ($_POST['codiCurs'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></div>
		<div id='codiRegal' style='display:none'><?php echo htmlspecialchars((string) ($_POST['codiRegal'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></div>
		<div id='titol' style='display:none'><?php echo htmlspecialchars((string) ($_POST['titol'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></div>
      <div id='nom-titular' style='display:none'><?php echo htmlspecialchars((string) ($_POST['nom-titular'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></div>
		<div id='dni' style='display:none'><?php echo htmlspecialchars((string) ($_POST['dni'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></div>
		<div id='import' style='display:none'><?php echo htmlspecialchars((string) ($_POST['import'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></div>

      <?php

      require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
      include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
      include PrismaWebLayout::path('inc/missatgesError.php');
      include PrismaWebLayout::path('inc/apiRedsys.php');
      $codiRegalInput = strtoupper(trim((string) ($_POST['codiRegal'] ?? '')));
      $nomTitularPag = trim((string) ($_POST['nom-titular'] ?? ''));
      $dniTitularPag = trim((string) ($_POST['dni'] ?? ''));
      if ($codiRegalInput === '' || strlen($codiRegalInput) > 200) {
         throw new RuntimeException('INVALID_LEGACY_GIFT_CHECKOUT_INPUT');
      }

      // Encara en mode llegat, la identitat i l'import econòmic provenen de BD.
      $connexio = new ConnexioBBDDSTMT('READ_ONLY');
      $connexio->connectarBD();
      $stmtGift = $connexio->prepare(
         "SELECT ID, IMPORT, NOM_CURS, CCURS, FACT_REL
          FROM regal WHERE CODI=? LIMIT 2"
      );
      $stmtGift->bind_param("s", $codiRegalInput);
      $stmtGift->execute();
      $stmtGift->store_result();
      if ($stmtGift->num_rows() !== 1) {
         $connexio->closeStmt();
         $connexio->desconectarBD();
         throw new RuntimeException('LEGACY_GIFT_NOT_FOUND_OR_AMBIGUOUS');
      }
      $stmtGift->bind_result($giftId, $authoritativeAmount, $titolPag, $codiCurs, $factRel);
      $stmtGift->fetch();
      $connexio->closeStmt();
      $connexio->desconectarBD();

      if ((int) $giftId <= 0 || (int) $factRel > 0) {
         throw new RuntimeException('LEGACY_GIFT_NOT_PAYABLE');
      }
      $importPag = trim(str_replace(',', '.', (string) $authoritativeAmount));
      if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $importPag)) {
         throw new RuntimeException('INVALID_AUTHORITATIVE_GIFT_AMOUNT');
      }

      $miObj = new RedsysAPI;

      // Valors de configuració: cap secret o codi comerciant queda versionat.
      $fuc = trim((string) getenv('REDSYS_MERCHANT_CODE'));
      $terminal = trim((string) getenv('REDSYS_TERMINAL'));
      $kc = trim((string) getenv('REDSYS_MERCHANT_KEY'));
      $gatewayUrl = CourseRedsysGatewayGuard::fromEnvironment();
      if ($fuc === '' || !preg_match('/^[0-9]{1,3}$/D', $terminal) || $kc === '') {
         throw new RuntimeException('REDSYS_LEGACY_CONFIG_NOT_AVAILABLE');
      }
      if ($gatewayUrl !== CourseRedsysGatewayGuard::expected((string) getenv('SIF_ENV'))) {
         throw new RuntimeException('REDSYS_GATEWAY_URL_MUST_USE_HTTPS');
      }
      $moneda = "978";
      $trans = "0";
      $id = random_int(100000000000, 999999999999);
      [$legacyEuros, $legacyDecimals] = array_pad(explode('.', $importPag, 2), 2, '');
      $amount = ((int) $legacyEuros * 100) + (int) str_pad($legacyDecimals, 2, '0');
      if ($amount <= 0) {
         throw new RuntimeException('INVALID_AUTHORITATIVE_GIFT_AMOUNT');
      }

      $name = 'Associaci&oacute; per al Desenvolupament Infantil i Familiar PrisMa';
      $producto = 'Val regal PrisMa';
      $order = (string) $id;
      $merchantData = 'UC017G' . (int) $giftId . 'A' . $amount;

      // El context funcional viatja dins MerchantData, que Redsys retorna signat.
      $urlPag = PrismaPayUrls::url('/realitzaPagamentRegalAutomatic.php');
      $urlOK = PrismaPayUrls::url('/respostaOkPagamentRegal.php');
      $urlKO = PrismaPayUrls::url('/respostaKoPagamentRegal.php');

      // Se Rellenan los campos
      $miObj->setParameter("DS_MERCHANT_AMOUNT",$amount);
      $miObj->setParameter("DS_MERCHANT_ORDER",$order);
      $miObj->setParameter("DS_MERCHANT_MERCHANTDATA",$merchantData);
      $miObj->setParameter("DS_MERCHANT_MERCHANTCODE",$fuc);
      $miObj->setParameter("DS_MERCHANT_CURRENCY",$moneda);
      $miObj->setParameter("DS_MERCHANT_PRODUCTDESCRIPTION",$producto);
      $miObj->setParameter("DS_MERCHANT_TITULAR",$dniTitularPag);
      $miObj->setParameter("DS_MERCHANT_TRANSACTIONTYPE",$trans);
      $miObj->setParameter("DS_MERCHANT_TERMINAL",$terminal);
      $miObj->setParameter("DS_MERCHANT_MERCHANTURL",$urlPag);
      $miObj->setParameter("DS_MERCHANT_URLOK",$urlOK);
      $miObj->setParameter("DS_MERCHANT_URLKO",$urlKO);

      // Dades de configuració
      $version="HMAC_SHA256_V1";

      // Se generan los parámetros de la petición
      $request = "";
      $params = $miObj->createMerchantParameters();
      $signature = $miObj->createMerchantSignature($kc);

      ?>
      <h1>Pagament amb targeta</h1>
      <div class='d-flex flex-column tota-pagina'><div class='container'><div class='row'>
         <div class='d-flex flex-column cnt_enviar_dades border-0 align-items-center w-100 mb-4'>
            <p><span class='font-weight-bold'>Titular de la targeta: </span><?php echo htmlspecialchars($nomTitularPag, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></p>
            <p><span class='font-weight-bold'>DNI: </span><?php echo htmlspecialchars($dniTitularPag, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></p>
            <p><span class='font-weight-bold'>Import a pagar: </span><?php echo htmlspecialchars($importPag, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?> euros</p>
         </div>
         <form id='frm' name='frm' action='<?php echo htmlspecialchars($gatewayUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>' method='post'>
   		   <input type="hidden" name="producto" value="<?php echo htmlspecialchars($producto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>"/>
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
   <link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/efectuarPagamentRegal.min.css?ver=5.0' />
   <script async src="/js1619773569/mostrarEfectuarPagamentRegal.min.js?ver=pay-privacy-1-web-flow-20261030"></script>
   <script async src="<?= PrismaPayUrls::webBase() ?>/js1619773569/obrirTancar.min.js?ver=5.0"></script>
   <script async src="<?= PrismaPayUrls::webBase() ?>/js1619773569/lazysizes.min.js?ver=5.0"></script>
   <script async src="/js1619773569/bootstrap-4.5.0.min.js"></script>
</body>
</html>
