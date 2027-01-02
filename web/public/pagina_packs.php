<?php
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');
 require_once PrismaWebLayout::path('inc/PrismaPayUrls.php'); ?>
<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01//EN" "http://www.w3.org/TR/html4/strict.dtd">
<html lang="ca" prefix="og: http://ogp.me/ns# fb: http://ogp.me/ns/fb# video: http://ogp.me/ns/video#">
	<head><script src="/js1619773569/prisma-pay.js?ver=2"></script>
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
		<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/estructura.min.css?ver=6.4' />
		<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.5.1/jquery.min.js"></script>
		<script async>
			$.getJSON("/json/packs.jsonld",function(data){$("<script/>",{"type":"application/ld+json",html:JSON.stringify(data)}).appendTo("head");});
		</script>
	<?php if (in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
    && strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) === (getenv('SIF_ENV') === 'preproduction' ? 'web-pre.prisma.cat' : 'web-dev.prisma.cat')
    && getenv('WEB_CATALOG_READ_ONLY_ENABLED') === '1'): ?>
<link rel="stylesheet" href="/css1619773569/prisma-resum.css?ver=7">
<script defer src="/js1619773569/prisma-resum.js?ver=7-prod-20270102"></script>
<?php endif; ?>
</head>
	<body class="index">
		<header></header>

		<div id='cursos' class="cnt-packs prisma-container" role="main">
			<div class='container mb-3'>
		      <div class='row'>
		         <div class='cnt-titol-filtres col-12 d-flex justify-content-start align-items-center'></div>
					<div id='frase' class='col-12 hide' style='margin-top: -10px; margin-bottom: 20px;'></div>
		         <div class='cnt-bloc-filtres col-3'></div>
		         <div class='cnt-bloc-cursos col-9'></div>
		      </div>
		   </div>
		   <div class='modal' id='modalLoading' tabindex='-1' role='dialog'
		   	aria-labelledby='modalLoading' style='display: none' aria-modal='true'>
		      <div class='modal-dialog modal-dialog-centered' role='document'>
		         <div class='modal-content w-100 border-0'>
		            <div class='modal-body'>
		               <div id='loading-wrapper'>
		                  <div id='loading-text'>Buscant...</div>
		                  <div id='loading-content'></div>
		               </div>
		            </div>
		         </div>
		      </div>
		 	</div>
		   <div class='cnt-baner regala'></div>
		   <div class='cnt-baner descomptes d-none'></div>
		</div>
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

		<script async src="<?= PrismaPayUrls::webBase() ?>/js1619773569/mostrarPacks.min.js?ver=20.6"></script>
		<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/packs.min.css?ver=1.1' />
		<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/curs.min.css?ver=9.3' />
		<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/pack.min.css?ver=9.3' />

		<script async src="<?= PrismaPayUrls::webBase() ?>/js1619773569/lazysizes.min.js?ver=1.0"></script>
		<script async src="https://stackpath.bootstrapcdn.com/bootstrap/4.5.0/js/bootstrap.min.js"></script>
		<script defer src="<?= PrismaPayUrls::webBase() ?>/js1619773569/mostrarPacksPostLoad.min.js?ver=20.2-web-flow-20261030"></script>

		<link rel="preload" href="<?= PrismaPayUrls::webBase() ?>/css1619773569/font-awesome-prisma.min.css?ver=1.0" as="style" onload="this.onload=null;this.rel='stylesheet'">
		<noscript><link rel="stylesheet" href="<?= PrismaPayUrls::webBase() ?>/css1619773569/font-awesome-prisma.min.css?ver=1.0"></noscript>

		<link rel="preload" href="<?= PrismaPayUrls::webBase() ?>/css1619773569/404.min.css?ver=2.0" as="style" onload="this.onload=null;this.rel='stylesheet'">
		<noscript><link rel="stylesheet" href="<?= PrismaPayUrls::webBase() ?>/css1619773569/404.min.css?ver=2.0"></noscript>

		<link rel="preload" href="https://fonts.googleapis.com/css?family=Roboto:100,100i,300,400,400i,500,500i,700,700i|Nunito+Sans&display=swap" as="style" onload="this.onload=null;this.rel='stylesheet'">
		<noscript><link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Roboto:100,100i,300,400,400i,500,500i,700,700i|Nunito+Sans&display=swap"></noscript>

	</body>
</html>
