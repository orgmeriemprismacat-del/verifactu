<?php
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');

require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
?>
<!DOCTYPE HTML PUBLIC "-/W3C/DTD HTML 4.01/EN" "http:/www.w3.org/TR/html4/strict.dtd">
<html lang="ca" prefix="og: http:/ogp.me/ns# fb: http:/ogp.me/ns/fb# video: http:/ogp.me/ns/video#">
<head>
<script src="/js1619773569/pay-browser-privacy.js?ver=3"></script>
<script defer src="/js1619773569/fontawesome-free-7.3.1.min.js"></script>
<script src="/js1619773569/prisma-pay.js?ver=2"></script>


   <meta charset="utf-8">
   <meta http-equiv="X-UA-Compatible" content="IE=edge">
   <meta name="viewport" content="width=device-width, initial-scale=1">
   <title>Estat del pagament · PrisMa</title>
   <style>.url-no-mostrar{display:none}</style>
		<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/estructura.min.css?ver=5.0' />
   <script src="/js1619773569/jquery-3.5.1.min.js"></script>
   <link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/header.min.css?ver=5.0' />
   <link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/footer.min.css?ver=5.0' />
   <link rel='shortcut icon' type='image/x-icon' href='<?= PrismaPayUrls::webBase() ?>/favicon.ico'/>

   <link rel="stylesheet" href="/css1619773569/mostrarRespostaOkPagamentAutomatic.min.css?ver=20270101-return-2"/>
   <script defer src="/js1619773569/pay-return-ui.js?ver=1"></script>
   <script defer src="/js1619773569/pay-gift-return.js?ver=20270101-return-2"></script>
</head>
<body class="index">
   <header></header>
   <?php


   $mostrar = "<div id='contingut' class='prisma-container container separacio-peu' role='main'>
      <div class='container'>
         <div class='col-md-12'>
            <div id='pay-gift-return-status' class='page-error-content prisma-course-return text-center' role='status' aria-live='polite' aria-atomic='false' data-state='PROCESSING' data-return-mode='ko'>
               <span class='prisma-course-return-spinner' aria-hidden='true'></span>
               <h1>Estem confirmant el teu pagament</h1>
               <p class='prisma-course-return-message'>Estem comprovant que el pagament del regal s’hagi registrat correctament. Aquest procés pot trigar uns instants.</p>
               <p class='prisma-course-return-advice'>No cal que facis res ni que tornis a pagar.</p>
               <p class='prisma-course-return-document-note' hidden></p>
               <p class='prisma-course-return-progress'>Actualitzant l’estat automàticament…</p>
               <button id='pay-gift-return-retry' class='prisma-course-return-retry' type='button' hidden>Torna a consultar l’estat</button>
                  <a id='pay-return-continue' class='prisma-course-return-retry prisma-pay-return-continue' hidden>Torna a la pàgina de pagament</a>
               <p class='prisma-course-return-contact'><a href='" . PrismaPayUrls::webUrl('/contacte') . "'>Contacta amb secretaria</a></p>
               <noscript><p>La consulta automàtica requereix JavaScript. Contacta amb secretaria per comprovar el pagament. No tornis a pagar.</p></noscript>
            </div>
         </div>
      </div>
	</div>";

   echo $mostrar;
   ?>
	<footer class="prisma-footer"></footer>
   <script async>
      var headerCSS = '';
      if(/Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent)) {
         headerCSS += "<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/header.min.css?ver=5.0' />";
      }
      else {
         headerCSS += "<link rel='stylesheet' media='screen and (min-width: 769px)' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/header_wind.min.css?ver=5.0' />";
         headerCSS += "<link rel='stylesheet' media='screen and (max-width: 768px)' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/header.min.css?ver=5.0' />";
      }
      $('head').append(headerCSS);
   </script>
   <script async src="/js1619773569/mostrarRespostaPagamentRegal.min.js?ver=pay-privacy-1-web-flow-20261030"></script>
   <script async src="<?= PrismaPayUrls::webBase() ?>/js1619773569/obrirTancar.min.js?ver=1.0"></script>
   <script async src="<?= PrismaPayUrls::webBase() ?>/js1619773569/lazysizes.min.js"></script>
   <script async src="/js1619773569/bootstrap-4.5.0.min.js?ver=1.0"></script>
</body>
</html>
