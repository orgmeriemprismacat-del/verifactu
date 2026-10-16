<?php require_once __DIR__ . '/inc/PrismaPayUrls.php'; ?>
<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01//EN" "http://www.w3.org/TR/html4/strict.dtd">
<html lang="ca" prefix="og: http://ogp.me/ns# fb: http://ogp.me/ns/fb# video: http://ogp.me/ns/video#">
	<head>
<script>
// A gp2 invitation travels in the fragment, never in HTTP request URLs.
// It is exchanged by the existing same-origin PAY POST gateway for a
// view-scoped Secure/HttpOnly cookie before the payment AJAX can consume it.
// This is a transport step only, NOT payment or enrollment authorization.
(function () {
    'use strict';
    var hash = window.location.hash || '';
    if (hash.slice(0, 5) !== '#gp2.') return;
    var token = hash.slice(1);
    window.history.replaceState(null, '', window.location.pathname + window.location.search);
    if (!/^gp2\.[A-Za-z0-9_-]{40,2000}$/.test(token)) {
        document.addEventListener('DOMContentLoaded', function () {
            document.body.textContent = 'Aquest enllaç de pagament no és vàlid.';
        }, { once: true });
        return;
    }
    document.addEventListener('DOMContentLoaded', function () {
        var form = document.createElement('form');
        form.method = 'POST';
        form.action = '/pagaments/';
        var input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'accessToken';
        input.value = token;
        form.appendChild(input);
        document.body.appendChild(form);
        form.submit();
    }, { once: true });
})();
</script>
<script src="/js1619773569/pay-browser-privacy.js?ver=1"></script>
<script defer src="/js1619773569/fontawesome-free-7.3.1.min.js"></script>
<script src="/js1619773569/prisma-pay.js?ver=2"></script>


		<meta charset="utf-8">
		<meta http-equiv="X-UA-Compatible" content="IE=edge">
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<?php include("./inc/buscarMetaTags.php");flush();?>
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
		<script async src="/js1619773569/mostrarPagamentGrupAutomatic.min.js?ver=pay-privacy-1"></script>
		<script async src="<?= PrismaPayUrls::webBase() ?>/js1619773569/lazysizes.min.js?ver=1.0"></script>
		<script async src="/js1619773569/bootstrap-4.5.0.min.js"></script>
	</body>
</html>
