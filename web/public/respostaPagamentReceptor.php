<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');

require_once PrismaWebLayout::path('inc/RecipientScopedReturnContext.php');
header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer'); header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'unsafe-inline'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'; connect-src 'self'");
try {
    if (!array_key_exists('view', $_GET)) throw new RuntimeException('INVALID_VIEW', 410);
    $query = (string) ($_SERVER['QUERY_STRING'] ?? '');
    $viewFields = 0;
    foreach (explode('&', $query) as $pair) {
        if (urldecode(explode('=', $pair, 2)[0]) === 'view') ++$viewFields;
    }
    if ($query !== '' && $viewFields !== 1) throw new RuntimeException('INVALID_VIEW', 410);
    RecipientScopedReturnContext::resolve($_GET['view']);
    // A bank may append signed return parameters. They never decide state;
    // remove them before rendering or loading the same-origin read client.
    $canonicalQuery = 'view=' . rawurlencode((string) $_GET['view']);
    if (count($_GET) !== 1 || ($query !== '' && $query !== $canonicalQuery)) {
        header('Location: ' . PrismaPayUrls::url('/respostaPagamentReceptor.php?' . $canonicalQuery), true, 303);
        return;
    }
    $continuation = RecipientScopedReturnContext::continuation($_GET['view']);
} catch (Throwable $e) { http_response_code(410); exit('La consulta d’aquest rebut no està disponible. Contacta amb secretaria abans de tornar a pagar.'); }
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html><html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Estat d’aquest pagament · PrisMa</title>
<style>body{padding:24px;background:#f5f6f8;color:#20242b;font:16px/1.5 system-ui,sans-serif}main{max-width:680px;margin:auto;padding:28px;background:white;border-radius:10px}button{font:inherit;padding:12px 20px;background:#174b86;color:white;border:0;border-radius:5px}</style></head><body><main>
<section id="recipient-payment-status" aria-live="polite"><h1>Pagament pendent de confirmació</h1><p>Consulta l’estat d’aquest rebut abans de tornar a pagar. El retorn del banc encara no acredita el registre del cobrament.</p></section>
<button type="button" id="recipient-payment-refresh">Comprovar l’estat</button>
<?php if ($continuation !== null): ?>
<form hidden id="recipient-payment-continue" method="post" action="<?= $escape(PrismaPayUrls::url($continuation['source_type'] === 'PACK' ? '/confirmarFacturacioPack/' : '/confirmarFacturacioGrup/')) ?>">
<p>Pots consultar el saldo restant i preparar un altre pagament per al destinatari que correspongui.</p>
<input type="hidden" name="idPag" value="<?= $escape($continuation['idpag']) ?>">
<input type="hidden" name="recipient_previous_view" value="<?= $escape($_GET['view']) ?>">
<input type="hidden" name="<?= $continuation['source_type'] === 'PACK' ? 'pack_checkout_token' : 'group_checkout_token' ?>" value="<?= $escape($continuation['checkout_token']) ?>">
<button type="submit">Consultar el saldo restant</button></form>
<?php endif; ?></main><script defer src="/js1619773569/pay-recipient-return.js?ver=1"></script></body></html>
