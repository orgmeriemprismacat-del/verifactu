<?php
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');
 require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: strict-origin');
header('X-Robots-Tag: noindex, nofollow, noarchive');
// An opaque per-AJAX view is not the V2 bearer token; keep the bearer in path + scoped HttpOnly cookie.
$prismaPayBrowserView = $_GET['view'] ?? null;
$prismaPayBrowserView = is_string($prismaPayBrowserView)
    && preg_match('/^[a-f0-9]{16}$/D', $prismaPayBrowserView) === 1 ? $prismaPayBrowserView : '';
?>
<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01//EN" "http://www.w3.org/TR/html4/strict.dtd">
<html lang="ca" prefix="og: http://ogp.me/ns# fb: http://ogp.me/ns/fb# video: http://ogp.me/ns/video#">
	<head>
<script>window.prismaPayBrowserView = <?= json_encode($prismaPayBrowserView, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS) ?>;</script>
<script src="/js1619773569/pay-browser-privacy.js?ver=1"></script>
<script defer src="/js1619773569/fontawesome-free-7.3.1.min.js"></script>
<script src="/js1619773569/prisma-pay.js?ver=2"></script>
<script src="/js1619773569/fresh-paid-access-code.js?ver=20270102-otp-mask"></script>


		<meta charset="utf-8">
		<meta http-equiv="X-UA-Compatible" content="IE=edge">
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<title>Pagament del curs · PrisMa</title>
        <meta name="robots" content="noindex,nofollow,noarchive">
        <meta name="referrer" content="no-referrer">
		<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/estructura.min.css?ver=5.0' />
        <link rel="stylesheet" href="<?= PrismaPayUrls::webBase() ?>/css1619773569/header.min.css?ver=5.2">
        <link rel="stylesheet" href="<?= PrismaPayUrls::webBase() ?>/css1619773569/footer.min.css?ver=6.2-uc014-svg">
        <style>
          .prisma-route-fallback-head{min-height:76px;padding:16px max(16px,calc((100% - 1140px)/2));display:flex;align-items:center;justify-content:space-between;gap:20px;background:#496baa;color:#fff}
          .prisma-route-fallback-head a{color:#fff;font-weight:700;text-decoration:none}
          .prisma-route-fallback-head img{display:block;width:139px;max-width:100%;height:auto}
          .prisma-route-fallback-head span{font-size:.95rem;font-weight:600;text-align:right}
          .prisma-route-fallback-foot{padding:23px 15px;text-align:center;background:#f7f8fa;color:#505c6c;font-size:.89rem}
          .prisma-route-fallback-foot a{color:#496baa;text-decoration:underline}
          @media(max-width:575px){.prisma-route-fallback-head{padding:16px;gap:12px}.prisma-route-fallback-head span{font-size:.8rem}}
        </style>
		<script src="/js1619773569/jquery-3.5.1.min.js"></script>
	</head>
	<body class="index" data-prisma-pay-view="<?= htmlspecialchars($prismaPayBrowserView, ENT_QUOTES, 'UTF-8') ?>">
		<header><div class="prisma-route-fallback-head">
          <a href="<?= htmlspecialchars(PrismaPayUrls::webBase(), ENT_QUOTES, 'UTF-8') ?>/" aria-label="PrisMa, anar al web"><img src="<?= htmlspecialchars(PrismaPayUrls::webBase(), ENT_QUOTES, 'UTF-8') ?>/img/logo-prisma-light.png" alt="PrisMa"></a>
          <span>Pagament del curs</span>
        </div></header>

		<div id='cnt-pagament-inscripcio' class="prisma-container container separacio-peu" role="main"></div>
		<footer class="prisma-footer"><div class="prisma-route-fallback-foot">PrisMa · <a href="<?= htmlspecialchars(PrismaPayUrls::webUrl('/avis-legal'), ENT_QUOTES, 'UTF-8') ?>">Avís legal</a> · <a href="<?= htmlspecialchars(PrismaPayUrls::webUrl('/politica-privacitat'), ENT_QUOTES, 'UTF-8') ?>">Privacitat</a> · <a href="<?= htmlspecialchars(PrismaPayUrls::webUrl('/contacte'), ENT_QUOTES, 'UTF-8') ?>">Contacte</a></div></footer>
		<script async>
			var headerCSS = "<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/header.min.css?ver=5.2' />";
			if(/Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent)) {
				headerCSS += "<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/header_mbl.min.css?ver=5.0' />";
			}
			else {
				headerCSS += "<link rel='stylesheet' media='screen and (min-width: 769px)' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/header_wind.min.css?ver=5.0' />";
				headerCSS += "<link rel='stylesheet' media='screen and (max-width: 768px)' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/header_mbl.min.css?ver=5.0' />";
			}
			var footerCSS = "<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/footer.min.css?ver=6.2-uc014-svg' />";
			$('head').append(headerCSS);
			$('head').append(footerCSS);
		</script>
		<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/pagamentInscripcio.min.css?ver=5.2-uc014-document-row-20261109-uc014-form-parity-20261109-uc014-form-svg-20261110-uc1764-otp-503-ui-20261114-uc014-ui-20261116f' />
		<script async src="/js1619773569/mostrarPagamentAutomatic.min.js?ver=pay-uc087-academic-lookup-20261026-web-flow-20261030-uc014-student-20261109-ux-validation-20261109-uc014-live-20261109b-uc014-reload-20261109c-uc014-form-parity-20261109-uc014-path-hash-selector-20261109-uc014-form-svg-20261110-uc1764-otp-20261114-uc1764-otp-503-ui-20261114-uc014-ui-20261116f-uc1764-request-click-20261116-uc1764-mask-20261117-uc2172-20261213-fac036-20261228-20261231-otp-inline-20270102-preflight"></script>
		<script async src="<?= PrismaPayUrls::webBase() ?>/js1619773569/lazysizes.min.js?ver=1.0"></script>
		<script async src="/js1619773569/bootstrap-4.5.0.min.js"></script>
	</body>
</html>
