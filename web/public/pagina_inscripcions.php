<?php
try {
    require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');
    require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
    require_once PrismaWebLayout::path('inc/WebDatabaseConfig.php');
    WebDatabaseConfig::read();
} catch (Throwable $error) {
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, private');
    error_log('WEB_COURSE_ENROLLMENT_CONFIGURATION_UNAVAILABLE type=' . get_class($error));
    exit('<!doctype html><html lang="ca"><meta charset="utf-8"><title>Inscripció no disponible</title><p>No es pot consultar la inscripció en aquest moment. Torna-ho a provar més tard o contacta amb Secretaria.</p></html>');
}
?>
<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01//EN" "http://www.w3.org/TR/html4/strict.dtd">
<html lang="ca" prefix="og: http://ogp.me/ns# fb: http://ogp.me/ns/fb# video: http://ogp.me/ns/video#">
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
		<?php include PrismaWebLayout::path('inc/buscarMetaTagsStmt.php');flush();?>
		<link rel="manifest" href="<?= PrismaPayUrls::webBase() ?>/manifest.json">
		<link rel="apple-touch-icon" href="<?= PrismaPayUrls::webBase() ?>/apple-touch-icon-120x120.png">
		<link rel='shortcut icon' type='image/x-icon' href='<?= PrismaPayUrls::webBase() ?>/favicon.ico'/>
		<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/estructura.min.css?ver=6.0' />
		<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.5.1/jquery.min.js"></script>
	</head>
	<body class="index">
		<header></header>

		<div id='cnt-inscripcio' class="prisma-container container separacio-peu" role="main"></div>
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
		<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/inscripcio.min.css?ver=20261109-acreditacio-doc-1' />
		<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/mailing-consent.css?ver=20261104-4' />
		<script defer src="/js1619773569/prisma-email-reentry.js?ver=20261120"></script>
<script src="/js1619773569/prisma-postal-address.js?ver=20261128-population-a11y"></script>
   <script src="/js1619773569/prisma-form-accessibility.js?ver=20261128-dynamic-fields"></script>
   <link rel="stylesheet" href="/css1619773569/prisma-form-accessibility.css?ver=20261128-regal-visual-3">
<script async src="/js1619773569/mostrarInscripcions.min.js?ver=20261109-uc020b-confirmacio-correus-1-uc107-path-hash-1-uc107-duplicat-20261115-1-uc020-ap-doc-20261118-1-fresh-session-20261117-postal-2063-a11y-20261128-population-a11y-dynamic-fields-uc107-duplicat-20261229-1-uc107-pay-20261230-v2-uc020-price-cycle-20261231-1"></script>
		<script async src="<?= PrismaPayUrls::webBase() ?>/js1619773569/lazysizes.min.js?ver=1.0"></script>
		<script async src="https://stackpath.bootstrapcdn.com/bootstrap/4.5.0/js/bootstrap.min.js"></script>
	</body>
</html>

