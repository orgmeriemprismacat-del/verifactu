<?php
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');

require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

session_set_cookie_params([
    'secure' => true,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();
if (!isset($_SESSION['uc017_gift_csrf']) || !is_string($_SESSION['uc017_gift_csrf'])) {
    $_SESSION['uc017_gift_csrf'] = bin2hex(random_bytes(32));
}
$uc017GiftCsrf = htmlspecialchars($_SESSION['uc017_gift_csrf'], ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE HTML PUBLIC "-/W3C/DTD HTML 4.01/EN" "http:/www.w3.org/TR/html4/strict.dtd">
<html lang="ca" prefix="og: http:/ogp.me/ns# fb: http:/ogp.me/ns/fb# video: http:/ogp.me/ns/video#">
<head>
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
   <meta name="uc017-gift-csrf" content="<?php echo $uc017GiftCsrf; ?>">
	 <meta name="theme-color" content="#496BAA"/>
 	<?php include PrismaWebLayout::path('inc/buscarMetaTagsStmt.php');flush();?>
 	<link rel="manifest" href="<?= PrismaPayUrls::webBase() ?>/manifest.json">
 	<link rel="apple-touch-icon" href="<?= PrismaPayUrls::webBase() ?>/apple-touch-icon-120x120.png">
 	<link rel='shortcut icon' type='image/x-icon' href='<?= PrismaPayUrls::webBase() ?>/favicon.ico'/>
 	<style>.url-no-mostrar{display:none}</style>
   <link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/estructura.min.css?ver=6.0' />
   <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.5.1/jquery.min.js"></script>
   <script>
      let path = window.location.pathname.split('?')[0];
      if (path.substr(-1) == "/") path = path.substr(0, path.length - 1);
      let vectPath = path.split('/'),
          pathNom = vectPath[2];
      if (vectPath[2]) pathNom="/json/regal_curs_"+vectPath[2]+".jsonld";
      else pathNom="/json/regal_curs.jsonld";
      $.getJSON(pathNom,function(data){$("<script/>",{"type":"application/ld+json",html:JSON.stringify(data)}).appendTo("head");});
   </script>
</head>
<body class="index">
   <header></header>

   <div id="contingut" class="prisma-container" role="main"></div>
   <footer class="prisma-footer"></footer>
   <script async>
      var headerCSS = "<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/header.min.css?ver=5.2' />";
      if(/Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent)) {
         headerCSS += "<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/header_mbl.min.css?ver=5.2' />";
      }
      else {
         headerCSS += "<link rel='stylesheet' media='screen and (min-width: 769px)' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/header_wind.min.css?ver=5.0' />";
         headerCSS += "<link rel='stylesheet' media='screen and (max-width: 768px)' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/header_mbl.min.css?ver=5.2' />";
      }
      var footerCSS = "<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/footer.min.css?ver=6.1' />";
      $('head').append(headerCSS);
      $('head').append(footerCSS);
   </script>
   <link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/regal.min.css?ver=uc087-postal-2062-20261128' />
   <script src="/js1619773569/prisma-postal-address.js?ver=20261128-population-a11y"></script>
   <script src="/js1619773569/prisma-form-accessibility.js?ver=20261128-dynamic-fields"></script>
   <link rel="stylesheet" href="/css1619773569/prisma-form-accessibility.css?ver=20261128-visual-1-regal-responsive-2">
<script async src="/js1619773569/mostrarRegal.min.js?ver=uc087-postal-a11y-20261128-population-dynamic-fields"></script>
   <script async src="<?= PrismaPayUrls::webBase() ?>/js1619773569/obrirTancar.min.js?ver=1.0"></script>
   <script async src="<?= PrismaPayUrls::webBase() ?>/js1619773569/lazysizes.min.js?ver=1.0"></script>
   <script async src="https://stackpath.bootstrapcdn.com/bootstrap/4.5.0/js/bootstrap.min.js"></script>
</body>
</html>
