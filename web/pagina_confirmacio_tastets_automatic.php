<?php
require_once __DIR__ . '/inc/PrismaPayUrls.php';
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow, noarchive');
?>
<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01//EN" "http://www.w3.org/TR/html4/strict.dtd">
<html lang="ca" prefix="og: http://ogp.me/ns# fb: http://ogp.me/ns/fb# video: http://ogp.me/ns/video#">
	<head>
<script src="/js1619773569/pay-browser-privacy.js?ver=1"></script>
<script defer src="/js1619773569/fontawesome-free-7.3.1.min.js"></script>
<script src="/js1619773569/prisma-pay.js?ver=2"></script>
		<!-- Sense analytics: aquesta pàgina conté un token de confirmació sensible. -->
		<meta charset="utf-8">
		<meta http-equiv="X-UA-Compatible" content="IE=edge">
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<?php include("./inc/buscarMetaTags.php");flush();?>
		<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/estructura.min.css?ver=5.0' />
		<script src="/js1619773569/jquery-3.5.1.min.js"></script>
	</head>
	<body class="index" style='height: 100vh !important'>
		<header></header>

		<div id='cnt-inscripcio' class="prisma-container container separacio-peu" role="main" aria-live="polite">
            <p>S'està consultant la sol·licitud. Si no apareix el resultat, pots recarregar aquesta pàgina per tornar a consultar-lo. No tornis a enviar el formulari d'inscripció.</p>
            <p>Si l'enllaç no funciona, contacta amb secretaria@prisma.cat perquè comprovi la petició i la teva identitat.</p>
        </div>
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
		<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/confirmacioInscripcio.min.css?ver=5.0' />
        <script id="uc108-confirmation-recovery">
        (function ($) {
            // Only handles this read-only lookup; never retries enrollment or sends a token elsewhere.
            $(document).ajaxError(function (event, xhr, settings) {
                var endpoint = '/ajax/mostrar_confirmacio_inscripcio_tastet_automatic.php';
                var url = settings.url || '';
                if ((settings.type || '').toUpperCase() !== 'POST' ||
                    (url !== endpoint && url !== window.location.origin + endpoint)) return;
                var message = xhr.status === 400 || xhr.status === 403 ?
                    "No es pot validar aquest enllaç de confirmació. Contacta amb secretaria@prisma.cat perquè comprovi la petició i la teva identitat. No tornis a enviar el formulari d'inscripció." :
                    "No s'ha pogut consultar la confirmació. Pots recarregar aquesta pàgina per repetir només la consulta. Si el problema continua, contacta amb secretaria@prisma.cat. No tornis a enviar el formulari d'inscripció.";
                // Never inject responseText, tokens, request URLs or arbitrary server HTML.
                $('#cnt-inscripcio').text(message);
            });
        })(jQuery);
        </script>
		<script async src="/js1619773569/mostrarConfirmacioInscripcioTastetAutomatic.min.js?ver=pay-privacy-1"></script>
		<script async src="<?= PrismaPayUrls::webBase() ?>/js1619773569/lazysizes.min.js?ver=1.0"></script>
		<script async src="/js1619773569/bootstrap-4.5.0.min.js"></script>
	</body>
</html>
