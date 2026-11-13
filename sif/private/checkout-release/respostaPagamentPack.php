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
$packReturnWebBase = '';
try { $packReturnWebBase = PrismaPayUrls::webBase(); } catch (Throwable) { /* no independent WEB TEST */ }
header("Content-Security-Policy: default-src 'none'; script-src 'self'; img-src 'self'" .
    ($packReturnWebBase !== '' ? ' ' . $packReturnWebBase : '') .
    "; style-src 'unsafe-inline'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'; connect-src 'self'");
// Never suggest a confirmed payment when return consultation is disabled.
if (getenv('SIF_REDSYS_PACK_RETURN_READ_ENABLED') !== '1') {
    http_response_code(503);
    exit('La consulta d’aquest rebut no està disponible. Contacta amb secretaria; no tornis a pagar.');
}
try { $contact = PrismaPayUrls::webUrl('/contacte'); }
catch (Throwable) { $contact = null; }
?>
<!doctype html>
<html lang="ca">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow,noarchive">
<meta name="referrer" content="no-referrer">
<title>Estat del pagament de pack · PrisMa</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#f5f7fa;color:#273442;font:16px/1.65 Arial,system-ui,sans-serif}
.prisma-pack-head{background:#496baa;color:#fff}
.prisma-pack-head .inner{max-width:1140px;margin:auto;display:flex;align-items:center;justify-content:space-between;gap:20px;min-height:80px;padding:15px 18px}
.prisma-pack-head a{color:#fff;text-decoration:none;font-weight:700}
.prisma-pack-head img{display:block;width:139px;max-width:100%;height:auto}
main{max-width:745px;margin:38px auto 50px;padding:32px 28px;border-radius:9px;background:#fff;box-shadow:0 4px 24px rgba(35,56,86,.06);text-align:center}
h1{font-size:1.6rem;line-height:1.3;color:#27436f}
.prisma-course-return-spinner{display:block;margin:8px auto 17px;width:28px;height:28px;border:3px solid #dce4ed;border-top-color:#496baa;border-radius:50%;animation:prisma-spin .9s linear infinite}
[data-state=CONFIRMED] .prisma-course-return-spinner,[data-state=REJECTED] .prisma-course-return-spinner,[data-state=REVIEW] .prisma-course-return-spinner,[data-state=CANCELLED] .prisma-course-return-spinner,[data-state=UNAVAILABLE] .prisma-course-return-spinner{display:none}
@keyframes prisma-spin{to{transform:rotate(360deg)}}
.prisma-course-return-advice{font-weight:600}
.prisma-course-return-document-note{font-size:.9rem;color:#52647b}
.prisma-course-return-progress{font-size:.88rem;color:#52647b}
button{padding:12px 20px;border:0;border-radius:5px;background:#496baa;color:#fff;font:inherit;font-weight:600;cursor:pointer}
button:focus-visible,a:focus-visible{outline:3px solid #345f9b;outline-offset:3px}
.prisma-pack-footer{background:#f7f8fa;color:#505c6c;padding:23px 15px;text-align:center;font-size:.9rem}
.prisma-pack-footer a{color:#496baa}
[hidden]{display:none!important}
@media(max-width:750px){main{margin:16px 12px 30px;padding:24px 16px}h1{font-size:1.35rem}}
</style>
</head>
<body>
<header class="prisma-pack-head" aria-label="Capçalera de PrisMa"><div class="inner">
<?php if ($packReturnWebBase !== ''): ?>
<a href="<?= htmlspecialchars($packReturnWebBase, ENT_QUOTES, 'UTF-8') ?>/" aria-label="Anar al web de PrisMa"><img src="<?= htmlspecialchars($packReturnWebBase, ENT_QUOTES, 'UTF-8') ?>/img/logo-prisma-light.png" alt="PrisMa"></a>
<?php else: ?><strong>PrisMa</strong><?php endif; ?>
<span>Estat del pagament de pack</span>
</div></header>
<main role="main">
<section id="pay-pack-return-status" class="prisma-course-return" data-state="PROCESSING" role="status" aria-live="polite" aria-atomic="false">
<span class="prisma-course-return-spinner" aria-hidden="true"></span>
<h1>Estem confirmant el teu pagament</h1>
<p class="prisma-course-return-message">Estem comprovant que el pagament s'hagi registrat correctament. Aquest procés pot trigar uns instants.</p>
<p class="prisma-course-return-advice">No cal que facis res ni que tornis a pagar.</p>
<p class="prisma-course-return-document-note" hidden></p>
<p class="prisma-course-return-progress">Actualitzant l'estat automàticament…</p>
<button type="button" id="pay-pack-return-recheck" hidden>Torna a consultar l'estat</button>
<p class="prisma-course-return-contact" hidden>
<?php if ($contact !== null): ?><a href="<?= htmlspecialchars($contact, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">Contactar amb secretaria</a>
<?php else: ?>Contacta amb secretaria<?php endif; ?>
</p>
<noscript><p>La consulta automàtica requereix JavaScript. Contacta amb secretaria per verificar el resultat; no tornis a pagar.</p></noscript>
</section>
</main>
<footer class="prisma-pack-footer">PrisMa<?php if ($packReturnWebBase !== ''): ?> ·
<a href="<?= htmlspecialchars(PrismaPayUrls::webUrl('/avis-legal'), ENT_QUOTES, 'UTF-8') ?>">Avís legal</a> ·
<a href="<?= htmlspecialchars(PrismaPayUrls::webUrl('/politica-privacitat'), ENT_QUOTES, 'UTF-8') ?>">Privacitat</a> ·
<a href="<?= htmlspecialchars(PrismaPayUrls::webUrl('/contacte'), ENT_QUOTES, 'UTF-8') ?>">Contacte</a><?php endif; ?>
</footer>
<script defer src="/js1619773569/pay-pack-return.js?ver=2-uc015-autoestado-20261113"></script>
</body>
</html>
