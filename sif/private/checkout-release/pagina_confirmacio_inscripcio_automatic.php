<?php
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');
 require_once PrismaWebLayout::path('inc/PrismaPayUrls.php'); ?>
<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01//EN" "http://www.w3.org/TR/html4/strict.dtd">
<html lang="ca" prefix="og: http://ogp.me/ns# fb: http://ogp.me/ns/fb# video: http://ogp.me/ns/video#">
	<head>
<?php
$payView = $_GET['view'] ?? '';
if (!is_string($payView) || !preg_match('/^[a-f0-9]{16}$/D', $payView)) $payView = '';
?>
<script>window.prismaPayBrowserView = <?= json_encode($payView) ?>;</script>
<script src="/js1619773569/pay-browser-privacy.js?ver=1"></script>
<script defer src="/js1619773569/fontawesome-free-7.3.1.min.js"></script>
<script src="/js1619773569/prisma-pay.js?ver=2"></script>


		<meta charset="utf-8">
		<meta http-equiv="X-UA-Compatible" content="IE=edge">
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<title>Confirmació de la inscripció · PrisMa</title>
		<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/estructura.min.css?ver=5.0' />
		<script src="/js1619773569/jquery-3.5.1.min.js"></script>
        <style>
          /* Course-only: the academic document selector and input must not overlap. */
          .prisma-course-student-document .prisma-student-doc-type-label,
          .prisma-course-student-document #input_doc .prisma-student-doc-value-label {
            position:static!important;display:block!important;left:auto!important;top:auto!important;
            transform:none!important;pointer-events:auto!important;margin:0 0 6px!important;
            padding:0!important;background:transparent!important;color:var(--color-label-input,#505050);
            font-size:.9rem;font-weight:500;line-height:1.4;white-space:normal
          }
          .prisma-course-student-document #doc{height:43px;min-height:43px;overflow:visible;padding-right:30px}
          .prisma-course-student-document #doc .element-selected{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;padding-right:8px}
          .prisma-course-student-document #input_doc .form-control{height:43px;min-height:43px}
          .prisma-course-student-document #input_doc .field-wrap{padding-top:4px!important}
          @media(max-width:767px){
            .prisma-course-student-document #input_doc{margin-top:12px}
          }
        </style>

	</head>
	<body class="index" style='height: 100vh !important'>
		<header></header>

		<div id='cnt-inscripcio' class="prisma-container container separacio-peu" role="main"></div>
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
			var footerCSS = "<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/footer.min.css?ver=6.0' />";
			$('head').append(headerCSS);
			$('head').append(footerCSS);
		</script>
		<link rel='stylesheet' href='<?= PrismaPayUrls::webBase() ?>/css1619773569/confirmacioInscripcio.min.css?ver=5.0' />
		<script async src="/js1619773569/mostrarConfirmacioInscripcioAutomatic.min.js?ver=pay-course-path-20261108-uc014-student-20261109-ux-validation-20261109-uc014-doc-20261109"></script>
		<script async src="<?= PrismaPayUrls::webBase() ?>/js1619773569/lazysizes.min.js?ver=1.0"></script>
		<script async src="/js1619773569/bootstrap-4.5.0.min.js"></script>
	</body>
</html>
