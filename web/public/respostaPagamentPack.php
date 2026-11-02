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
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'unsafe-inline'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'; connect-src 'self'");
// Never suggest a confirmed payment when return consultation is disabled.
if (getenv('SIF_REDSYS_PACK_RETURN_READ_ENABLED') !== '1') {
    http_response_code(503);
    exit('La consulta d’aquest rebut no està disponible. Contacta amb secretaria; no tornis a pagar.');
}
try { $contact = PrismaPayUrls::webUrl('/contacte'); }
catch (Throwable) { $contact = null; }
?>
<!doctype html>
<html lang="ca"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Consulta del cobrament PACK · PrisMa</title>
<style>
body{margin:0;background:#f5f6f8;font:16px/1.5 system-ui,sans-serif;color:#20242b}
main{max-width:700px;margin:6vh auto;padding:32px;background:white;border-radius:10px}
button{padding:12px 22px;background:#174b86;border:0;border-radius:6px;color:white;font:inherit;cursor:pointer}
@media(max-width:750px){main{margin:14px;padding:18px}}
</style></head><body><main>
<section id="pay-pack-return-status" aria-live="polite" aria-atomic="true">
<h1>Pagament pendent de confirmació</h1>
<p>La resposta del banc no acredita que el cobrament s'hagi registrat al SIF. Consulta l'estat d'aquest rebut abans de tornar a pagar.</p>
</section>
<p><button type="button" id="pay-pack-return-recheck">Tornar a comprovar l'estat</button></p>
<?php if ($contact !== null): ?>
<p><a href="<?= htmlspecialchars($contact, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">Contactar amb secretaria</a></p>
<?php endif; ?>
</main><script defer src="/js1619773569/pay-pack-return.js?ver=1"></script></body></html>
