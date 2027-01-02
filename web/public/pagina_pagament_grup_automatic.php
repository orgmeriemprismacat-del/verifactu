<?php
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');
 require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
 header('Cache-Control: private, no-store, max-age=0');
 header('Referrer-Policy: strict-origin');
 header('X-Robots-Tag: noindex, nofollow, noarchive');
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
<script src="/js1619773569/fresh-paid-access-code.js?ver=20270102-otp-mask"></script>


		<meta charset="utf-8">
		<meta http-equiv="X-UA-Compatible" content="IE=edge">
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<title>Pagament de grup · PrisMa</title>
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
          /* UC-015: the error state fills the available viewport without a blank area beneath the footer. */
          body[data-prisma-pay-page="grouped"]{display:flex;flex-direction:column;min-height:100vh;min-height:100dvh}
          body[data-prisma-pay-page="grouped"]>header,body[data-prisma-pay-page="grouped"]>footer{flex-shrink:0}
          body[data-prisma-pay-page="grouped"]>#cnt-pagament-inscripcio{flex:1 0 auto;width:100%}
          body[data-prisma-pay-page="grouped"]>#cnt-pagament-inscripcio.prisma-pay-group-error-state{display:flex;align-items:center;justify-content:center;margin-bottom:0;padding-top:32px;padding-bottom:32px}
          .prisma-pay-group-error{box-sizing:border-box;width:100%;max-width:760px;margin:0 auto;padding:clamp(24px,4vw,40px);border:1px solid #e2e6ed;border-radius:12px;background:#fff;color:#24344d;text-align:center;box-shadow:0 2px 12px rgba(18,39,66,.06)}
          .prisma-pay-group-error h2{font-size:clamp(1.5rem,2.4vw,1.9rem);line-height:1.3;font-weight:700;margin:0 0 18px}
          .prisma-pay-group-error p{margin:0 0 12px;line-height:1.6}
          .prisma-pay-group-error p:last-child{margin-bottom:0}
          .prisma-pay-group-error a{color:#305d9a;text-decoration:underline;font-weight:600}
          .prisma-pay-group-error .prisma-pay-group-reference{font-size:.95rem;overflow-wrap:anywhere}
          @media(max-width:575px){.prisma-route-fallback-head{padding:16px;gap:12px}.prisma-route-fallback-head span{font-size:.8rem}body[data-prisma-pay-page="grouped"]>#cnt-pagament-inscripcio.prisma-pay-group-error-state{padding-top:24px;padding-bottom:24px}.prisma-pay-group-error{padding:24px 18px}.prisma-pay-group-error h2{font-size:1.45rem}}
          /* GRUP payment summary uses the same full-width layout as CURS.
             Local styling keeps PAY deployment independent of WEB CSS caching. */
          .prisma-group-summary{box-sizing:border-box;width:100%;max-width:none;margin:15px 0 24px;padding:16px 18px;border:1px solid #dce3eb;border-radius:5px;background:#fff;box-shadow:0 3px 13px rgba(36,57,84,.055)}
          .prisma-group-summary h3,.prisma-group-summary h2{margin:0 0 15px;font-size:1.12rem;color:#444;font-weight:700}
          .prisma-group-summary .prisma-installment-figures{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:0}
          .prisma-group-summary .prisma-installment-figures>div{display:flex;flex-direction:column;align-items:center;text-align:center;min-width:0;gap:5px;padding:5px 8px 12px}
          .prisma-group-summary .prisma-installment-figures>div+div{border-left:1px solid #e1e5eb}
          .prisma-group-summary .prisma-installment-figures span{font-size:.9rem;color:#596574}
          .prisma-group-summary .prisma-installment-figures strong{font-size:1.45rem;font-weight:700;color:#454b55;font-variant-numeric:tabular-nums;overflow-wrap:anywhere}
          .prisma-group-summary .prisma-installment-figures>div:nth-child(2) strong{color:#25724a}
          .prisma-group-summary .prisma-installment-track{height:8px;margin-top:10px;border-radius:12px;background:#e2e7ee;overflow:hidden}
          .prisma-group-summary .prisma-installment-track span{display:block;height:100%;background:#496baa;border-radius:12px}
          .prisma-group-summary .prisma-installment-caption{display:flex;justify-content:space-between;margin-top:8px;color:#667386;font-size:.84rem}
          @media(max-width:575px){.prisma-group-summary{padding:12px 8px}.prisma-group-summary .prisma-installment-figures>div{padding:5px 3px 10px}.prisma-group-summary .prisma-installment-figures span{font-size:.76rem}.prisma-group-summary .prisma-installment-figures strong{font-size:1.12rem}}
        </style>
		<script src="/js1619773569/jquery-3.5.1.min.js"></script>
	</head>
	<body class="index" data-prisma-pay-page="grouped" data-prisma-pay-view="<?= htmlspecialchars($payView, ENT_QUOTES, 'UTF-8') ?>">
        <header><div class="prisma-route-fallback-head">
          <a href="<?= htmlspecialchars(PrismaPayUrls::webBase(), ENT_QUOTES, 'UTF-8') ?>/" aria-label="PrisMa, anar al web"><img src="<?= htmlspecialchars(PrismaPayUrls::webBase(), ENT_QUOTES, 'UTF-8') ?>/img/logo-prisma-light.png" alt="PrisMa"></a>
          <span>Pagament de grup</span>
        </div></header>

		<div id='cnt-pagament-inscripcio' class="prisma-container container separacio-peu" role="main"><noscript><p>Cal tenir JavaScript activat per consultar aquest pagament. Si tens dubtes, contacta amb suport informàtic.</p></noscript></div>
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
		<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/pagamentGrup.min.css?ver=5.3-uc015-uc1764-grouped-otp-20261116' />
		<script async src="/js1619773569/mostrarPagamentGrupAutomatic.min.js?ver=pay-uc015-uc1764-grouped-otp-20261116-uc1764-mask-20261117-legacy-recovery-20261211-uc2172-20261213-20261231-otp-inline-20270102-preflight"></script>
		<script async src="<?= PrismaPayUrls::webBase() ?>/js1619773569/lazysizes.min.js?ver=1.0"></script>
		<script async src="/js1619773569/bootstrap-4.5.0.min.js"></script>
	</body>
</html>
