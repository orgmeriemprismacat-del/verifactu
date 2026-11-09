<?php
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');

require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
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
   <title>Estat del pagament · PrisMa</title>
   <style>.url-no-mostrar{display:none}</style>
		<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/estructura.min.css?ver=5.0' />
   <script src="/js1619773569/jquery-3.5.1.min.js"></script>
   <link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/header.min.css?ver=5.0' />
   <link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/footer.min.css?ver=5.0' />
   <link rel='shortcut icon' type='image/x-icon' href='<?= PrismaPayUrls::webBase() ?>/favicon.ico'/>

</head>
<body class="index">
   <header></header>
   <?php

   $mostrar = ("<div id='contingut' class='prisma-container container separacio-peu' role='main'>
      <div class='container' id='notfound'>
         <div class='col-md-12'>
            <div id='pay-course-return-status' class='page-error-content text-center' aria-live='polite'>
               <h1>Pagament pendent de verificació</h1>
               <p class='mb-4'>No podem confirmar l'estat definitiu del cobrament des d'aquesta pàgina. No repeteixis el pagament fins que el sistema o secretaria n'hagi comprovat el resultat.</p>
               <p><a href='" . PrismaPayUrls::webUrl('/contacte') . "'>Contacta amb secretaria</a></p>
            </div>
         </div>
      </div>
	</div>");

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
   <script async src="/js1619773569/mostrarRespostaKoPagamentAutomatic.min.js?ver=pay-privacy-1-web-flow-20261030"></script>
   <script async src="<?= PrismaPayUrls::webBase() ?>/js1619773569/obrirTancar.min.js?ver=1.0"></script>
   <script async src="/js1619773569/bootstrap-4.5.0.min.js?ver=1.0"></script>
   <link rel="stylesheet" href="<?= PrismaPayUrls::webBase() ?>/css1619773569/mostrarRespostaKoPagamentAutomatic.min.css?ver=1.0"/>

   <?php if (isset($_GET['groupview'])): ?>
   <script defer src="/js1619773569/pay-group-return.js?ver=1"></script>
   <?php else: ?>
   <script defer src="/js1619773569/pay-course-return.js?ver=1"></script>
   <?php endif; ?>
</body>
</html>
