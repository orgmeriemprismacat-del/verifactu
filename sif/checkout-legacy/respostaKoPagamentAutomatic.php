<?php
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
?>
<!DOCTYPE HTML PUBLIC "-/W3C/DTD HTML 4.01/EN" "http:/www.w3.org/TR/html4/strict.dtd">
<html lang="ca" prefix="og: http:/ogp.me/ns# fb: http:/ogp.me/ns/fb# video: http:/ogp.me/ns/video#">
<head>
  <!-- PAY: sense tracking extern als retorns de Redsys. -->
  <meta charset="utf-8">
   <meta http-equiv="X-UA-Compatible" content="IE=edge">
   <meta name="viewport" content="width=device-width, initial-scale=1">
   <?php include("./inc/buscarMetaTags.php");flush();?>
   <style>.url-no-mostrar{display:none}</style>
		<link rel='stylesheet' href='https://www.prisma.cat/css1619773569/estructura.min.css?ver=5.0' />
   <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.5.1/jquery.min.js"></script>
   <link rel='stylesheet' href='https://www.prisma.cat/css1619773569/header.min.css?ver=5.0' />
   <link rel='stylesheet' href='https://www.prisma.cat/css1619773569/footer.min.css?ver=5.0' />
   <link rel='shortcut icon' type='image/x-icon' href='https://www.prisma.cat/favicon.ico'/>
   <script defer src="https://kit.fontawesome.com/5b3303ad4a.js" crossorigin="anonymous"></script>
</head>
<body class="index">
   <header></header>
   <?php

   $mostrar = "<div id='contingut' class='prisma-container container separacio-peu' role='main'>
      <div class='container' id='notfound'>
         <div class='col-md-12'>
            <div class='page-error-content text-center'>
               <img src='https://www.prisma.cat/img/error-pagament.png' alt='Error en el pagament amb targeta'/>
               <h1>Pagament denegat</h1>
               <p class='mb-4'>Hi ha hagut un error a l'hora de fer el pagament.
               Consulta la safata d'entrada o el correu brossa (<em>spam</em>)
               per comprovar si has rebut més informació del pagament.</p>
            </div>
         </div>
      </div>
	</div>";

   echo $mostrar;

   ?>
	<footer class="prisma-footer"></footer>
   <script async>
      var headerCSS;
      if(/Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent)) {
         headerCSS += "<link rel='stylesheet' href='https://www.prisma.cat/css1619773569/header.min.css?ver=5.0' />";
      }
      else {
         headerCSS += "<link rel='stylesheet' media='screen and (min-width: 769px)' href='https://www.prisma.cat/css1619773569/header_wind.min.css?ver=5.0' />";
         headerCSS += "<link rel='stylesheet' media='screen and (max-width: 768px)' href='https://www.prisma.cat/css1619773569/header.min.css?ver=5.0' />";
      }
      $('head').append(headerCSS);
   </script>
   <script async src="/js1619773569/mostrarRespostaKoPagamentAutomatic.min.js?ver=2.0"></script>
   <script async src="/js1619773569/obrirTancar.min.js?ver=1.0"></script>
   <script async src="https://stackpath.bootstrapcdn.com/bootstrap/4.5.0/js/bootstrap.min.js"></script>
   <link rel='stylesheet' href='https://fonts.googleapis.com/css?family=Roboto:100,100i,300,400,500,700|Nunito+Sans&display=swap' />
   <link rel="stylesheet" href="https://www.prisma.cat/css1619773569/mostrarRespostaKoPagamentAutomatic.min.css?ver=1.0"/>

</body>
</html>
