<?php

declare(strict_types=1);
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');


require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
try { $webAssets = PrismaPayUrls::webBase(); } catch (Throwable) { $webAssets = ''; }
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self' 'unsafe-inline' ".$webAssets."; img-src 'self' ".$webAssets." data:; font-src 'self' ".$webAssets." data:; base-uri 'none'; frame-ancestors 'none'; form-action 'none'; connect-src 'self' ".$webAssets);

// Never suggest a confirmed payment when return consultation is disabled.
if (getenv('SIF_REDSYS_PACK_RETURN_READ_ENABLED') !== '1') {
    http_response_code(503);
    exit('La consulta d’aquest rebut no està disponible. Contacta amb secretaria; no tornis a pagar.');
}
try { $contact = PrismaPayUrls::webUrl('/contacte'); }
catch (Throwable) { $contact = null; }
?>
<!doctype html><html lang="ca"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Estat del pagament · PrisMa</title>
<link rel="stylesheet" href="<?= $webAssets ?>/css1619773569/estructura.min.css?ver=5.0">
<link rel="stylesheet" href="<?= $webAssets ?>/css1619773569/header.min.css?ver=5.0">
<link rel="stylesheet" media="screen and (min-width:769px)" href="<?= $webAssets ?>/css1619773569/header_wind.min.css?ver=5.0">
<link rel="stylesheet" href="<?= $webAssets ?>/css1619773569/footer.min.css?ver=5.0">
<link rel="stylesheet" href="/css1619773569/mostrarRespostaOkPagamentAutomatic.min.css?ver=20270101-return-2">
<script src="/js1619773569/jquery-3.5.1.min.js"></script>
<script defer src="/js1619773569/fontawesome-free-7.3.1.min.js"></script>
</head><body class="index"><header></header>
<main id="contingut" class="prisma-container container separacio-peu">
<div id="pay-pack-return-card" class="page-error-content prisma-course-return text-center" role="status" aria-live="polite" data-state="PROCESSING" data-return-mode="shared">
<span class="prisma-course-return-spinner" aria-hidden="true"></span>
<section id="pay-pack-return-status">
<h1>Estem confirmant el teu pagament</h1>
<p>Estem comprovant que el pagament s'hagi registrat correctament. No cal que el tornis a fer.</p>
</section>
<button type="button" class="prisma-course-return-retry" id="pay-pack-return-recheck" hidden>Torna a consultar l’estat</button>
<a id='pay-return-continue' class='prisma-course-return-retry prisma-pay-return-continue' hidden>Torna a la pàgina de pagament</a>
<?php if ($contact !== null): ?>
<p class="prisma-course-return-contact" hidden><a href="<?= htmlspecialchars($contact, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">Contacta amb secretaria</a></p>
<?php endif; ?>
<noscript><p>Si necessites comprovar el cobrament, contacta amb secretaria. No tornis a pagar.</p></noscript>
</div></main><footer class="prisma-footer"></footer>
<?php if ($webAssets !== ''): ?><script defer src="/js1619773569/mostrarRespostaOkPagamentAutomatic.min.js?ver=pay-privacy-1-web-flow-20261030"></script><?php endif; ?>
<script defer src="/js1619773569/pay-return-ui.js?ver=1"></script>
<script defer src="/js1619773569/pay-pack-return.js?ver=20270101-return-2"></script>
</body></html>
