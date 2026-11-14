<?php
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');
 require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
 // PAY gateway injects only an opaque selector; the HASH stays in the path.
 $payView = $_GET['view'] ?? '';
 if (!is_string($payView) || preg_match('/^[a-f0-9]{16}$/D', $payView) !== 1) $payView = '';
 ?>
<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01//EN" "http://www.w3.org/TR/html4/strict.dtd">
<html lang="ca" prefix="og: http://ogp.me/ns# fb: http://ogp.me/ns/fb# video: http://ogp.me/ns/video#">
	<head>
<script>window.prismaPayBrowserView = <?= json_encode($payView, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="/js1619773569/pay-browser-privacy.js?ver=1"></script>
<script defer src="/js1619773569/fontawesome-free-7.3.1.min.js"></script>
<script src="/js1619773569/prisma-pay.js?ver=2"></script>


		<meta charset="utf-8">
		<meta http-equiv="X-UA-Compatible" content="IE=edge">
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<title>Pagament de grup · PrisMa</title>
		<meta name="robots" content="noindex,nofollow,noarchive">
		<meta name="referrer" content="no-referrer">
		<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/estructura.min.css?ver=5.0' />
		<script src="/js1619773569/jquery-3.5.1.min.js"></script>
	</head>
	<body class="index">
		<header></header>

		<div id='cnt-pagament-inscripcio' class="prisma-container container separacio-peu" role="main"></div>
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
			var footerCSS = "<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/footer.min.css?ver=6.1' />";
			$('head').append(headerCSS);
			$('head').append(footerCSS);
		</script>
		<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/pagamentGrup.min.css?ver=5.0' />
		<script async src="/js1619773569/mostrarPagamentGrupAutomatic.min.js?ver=pay-original-path-20261105"></script>
		<script async src="<?= PrismaPayUrls::webBase() ?>/js1619773569/lazysizes.min.js?ver=1.0"></script>
		<script async src="/js1619773569/bootstrap-4.5.0.min.js"></script>
	</body>
</html>
