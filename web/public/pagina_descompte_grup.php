<!DOCTYPE HTML PUBLIC "-/W3C/DTD HTML 4.01/EN" "http://www.w3.org/TR/html4/strict.dtd">
<html lang="ca" prefix="og: http:/ogp.me/ns# fb: http:/ogp.me/ns/fb# video: http:/ogp.me/ns/video#">
<head>
    <script defer src="/js1619773569/prisma-autocomplete-off.js?ver=20261121"></script>
	<script src="/js1619773569/prisma-pay.js?ver=2"></script>
	<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  if ( !localStorage.getItem("acceptCookies") ) {
    console.log('consent default');
    gtag('consent', 'default', {
      'ad_storage': 'denied',
      'ad_user_data': 'denied',
      'ad_personalization': 'denied',
      'analytics_storage': 'denied'
    });
  }
	else {
		console.log('consent');
		gtag('consent', 'default', {
      'ad_storage': 'granted',
      'ad_user_data': 'granted',
      'ad_personalization': 'granted',
      'analytics_storage': 'granted'
    });
	}
</script>
<script async src="https://www.googletagmanager.com/gtag/js?id=G-DD77YFRVS0"></script>
<script>
  gtag('js', new Date());
  gtag('config', 'G-DD77YFRVS0');gtag('config', 'AW-10936157157');

  function consentGrantedAdStorage() {
    console.log('consentGrantedAdStorage');
    gtag('consent', 'update', {
      'ad_storage': 'granted'
    });
  }
  function consentGrantedAdUserData() {
    console.log('consentGrantedAdUserData');
    gtag('consent', 'update', {
      'ad_user_data': 'granted'
    });
  }
  function consentGrantedAdPersonalization() {
    console.log('consentGrantedAdPersonalization');
    gtag('consent', 'update', {
      'ad_personalization': 'granted'
    });
  }
  function consentGrantedAnalyticsStorage() {
    console.log('consentGrantedAnalyticsStorage');
    gtag('consent', 'update', {
      'analytics_storage': 'granted'
    });
  }
</script>
   <meta charset="utf-8">
   <meta http-equiv="X-UA-Compatible" content="IE=edge">
   <meta name="viewport" content="width=device-width, initial-scale=1">
	 <meta name="theme-color" content="#496BAA"/>
 	<?php
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');
 include PrismaWebLayout::path('inc/buscarMetaTagsStmt.php');flush();?>
 	<link rel="manifest" href="/manifest.json">
 	<link rel="apple-touch-icon" href="/apple-touch-icon-120x120.png">
 	<link rel='shortcut icon' type='image/x-icon' href='/favicon.ico'/>
 	<style>.url-no-mostrar{display:none}</style>
   <link rel='stylesheet' href='/css1619773569/estructura.min.css?ver=5.0' />
   <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.5.1/jquery.min.js"></script>
   <script>
      let path = window.location.pathname.split('?')[0];
      if (path.substr(-1) == "/") path = path.substr(0, path.length - 1);
      let vectPath = path.split('/'),
          pathNom = vectPath[2];
      if (vectPath[2]) pathNom="/json/descompte_curs"+vectPath[2]+".jsonld";
      else pathNom="/json/descompte_curs.jsonld";
      $.getJSON(pathNom,function(data){$("<script/>",{"type":"application/ld+json",html:JSON.stringify(data)}).appendTo("head");});
   </script>
</head>
<body class="index">
   <header></header>
   <div id="contingut" class="prisma-container" role="main">
      <div class="container py-4" role="status">S'està carregant la pàgina de descomptes per a grups…</div>
   </div>
   <footer class="prisma-footer"></footer>
   <script async>
      var headerCSS = "<link rel='stylesheet' href='/css1619773569/header.min.css?ver=5.2' />";
      if(/Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent)) {
         headerCSS += "<link rel='stylesheet' href='/css1619773569/header_mbl.min.css?ver=5.2' />";
      }
      else {
         headerCSS += "<link rel='stylesheet' media='screen and (min-width: 769px)' href='/css1619773569/header_wind.min.css?ver=5.0' />";
         headerCSS += "<link rel='stylesheet' media='screen and (max-width: 768px)' href='/css1619773569/header_mbl.min.css?ver=5.2' />";
      }
      var footerCSS = "<link rel='stylesheet' href='/css1619773569/footer.min.css?ver=6.1' />";
      $('head').append(headerCSS);
      $('head').append(footerCSS);
   </script>
   <link rel='stylesheet' href='/css1619773569/descompte-grup.min.css?ver=uc118-document-spacing-20261118-uc118-inline-20261207' />
		<link rel='stylesheet' href='/css1619773569/mailing-consent.css?ver=20261104-4' />
   <script defer src="/js1619773569/prisma-email-reentry.js?ver=20261120"></script>
<script async src="/js1619773569/mostrarDescompteGrup.min.js?ver=uc118-post-409-diagnostics-20261115-uc107-pending-20261116-uc118-gc2-hash-ui-20261116-uc118-uppercase-code-20261118-uc118-inline-20261207"></script>
   <script async src="/js1619773569/obrirTancar.min.js?ver=1.0"></script>
   <script async src="/js1619773569/lazysizes.min.js?ver=1.0"></script>
   <script async src="https://stackpath.bootstrapcdn.com/bootstrap/4.5.0/js/bootstrap.min.js"></script>
</body>
</html>
