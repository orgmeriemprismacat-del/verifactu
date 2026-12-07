<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');
require_once PrismaWebLayout::path('inc/RecipientScopedReturnContext.php');

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: strict-origin');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
// Same PrisMa shell as CURS. Only signed PAY/SIF reads can confirm the receipt.
$webAssets = PrismaPayUrls::webBase();
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self' 'unsafe-inline' " . $webAssets
    . "; img-src 'self' " . $webAssets . " data:; font-src 'self' " . $webAssets
    . " data:; connect-src 'self'; form-action 'self' " . $webAssets . "; base-uri 'none'; frame-ancestors 'none'");
try {
    if (!array_key_exists('view', $_GET)) throw new RuntimeException('INVALID_VIEW', 410);
    $query = (string) ($_SERVER['QUERY_STRING'] ?? '');
    $viewFields = 0;
    foreach (explode('&', $query) as $pair) {
        if (urldecode(explode('=', $pair, 2)[0]) === 'view') ++$viewFields;
    }
    if ($query !== '' && $viewFields !== 1) throw new RuntimeException('INVALID_VIEW', 410);
    RecipientScopedReturnContext::resolve($_GET['view']);
    // Redsys may append return parameters: they never decide the payment state.
    $canonicalQuery = 'view=' . rawurlencode((string) $_GET['view']);
    if (count($_GET) !== 1 || ($query !== '' && $query !== $canonicalQuery)) {
        header('Location: ' . PrismaPayUrls::url('/respostaPagamentReceptor.php?' . $canonicalQuery), true, 303);
        return;
    }
    $continuation = RecipientScopedReturnContext::continuation($_GET['view']);
} catch (Throwable $e) {
    http_response_code(410);
    exit('La consulta d’aquest rebut no està disponible. Contacta amb secretaria abans de tornar a pagar.');
}
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$contact = $escape(PrismaPayUrls::webUrl('/contacte'));
?>
<!doctype html>
<html lang="ca">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <title>Estat del pagament · PrisMa</title>
    <link rel="stylesheet" href="<?= $escape($webAssets) ?>/css1619773569/estructura.min.css?ver=5.0">
    <link rel="stylesheet" href="<?= $escape($webAssets) ?>/css1619773569/header.min.css?ver=5.0">
    <link rel="stylesheet" media="screen and (min-width: 769px)" href="<?= $escape($webAssets) ?>/css1619773569/header_wind.min.css?ver=5.0">
    <link rel="stylesheet" href="<?= $escape($webAssets) ?>/css1619773569/footer.min.css?ver=5.0">
    <link rel="stylesheet" href="<?= $escape($webAssets) ?>/css1619773569/mostrarRespostaOkPagamentAutomatic.min.css?ver=2.0">
    <link rel="shortcut icon" type="image/x-icon" href="<?= $escape($webAssets) ?>/favicon.ico">
    <style>
        /* CURS return visual rhythm; additional checkout stays secondary and conditional. */
        #recipient-payment-status { display:flex; flex-direction:column; align-items:center; gap:.75rem; width:100%; }
        #recipient-payment-continue { box-sizing:border-box; display:flex; flex-direction:column; align-items:center;
            gap:.75rem; width:100%; max-width:540px; margin:.35rem auto 0; padding-top:1.25rem;
            border-top:1px solid #e5e9f0; }
        #recipient-payment-continue[hidden] { display:none !important; }
        #recipient-payment-continue p { max-width:500px; margin:0; color:#596673; font-size:.94rem; }
        #recipient-payment-continue .prisma-course-return-retry { margin:0 auto; }
    </style>
    <script src="/js1619773569/jquery-3.5.1.min.js"></script>
    <script defer src="/js1619773569/fontawesome-free-7.3.1.min.js"></script>
</head>
<body class="index">
    <header></header>
    <div id="contingut" class="prisma-container container separacio-peu" role="main">
        <div class="container">
            <div class="col-md-12">
                <div id="pay-course-return-status" class="page-error-content prisma-course-return text-center"
                     role="status" aria-live="polite" aria-atomic="false" data-state="PROCESSING">
                    <span class="prisma-course-return-spinner" aria-hidden="true"></span>
                    <section id="recipient-payment-status">
                        <h1>Estem confirmant el teu pagament</h1>
                        <p class="prisma-course-return-message">Estem comprovant que el pagament s’hagi registrat correctament. Aquest procés pot trigar uns instants.</p>
                    </section>
                    <p class="prisma-course-return-advice">No cal que facis res ni que tornis a pagar.</p>
                    <p class="prisma-course-return-document-note" hidden></p>
                    <p class="prisma-course-return-progress">Actualitzant l’estat automàticament…</p>
                    <button type="button" id="recipient-payment-refresh" class="prisma-course-return-retry" hidden>Torna a consultar l’estat</button>
                    <?php if ($continuation !== null): ?>
                    <form hidden id="recipient-payment-continue" method="post"
                          action="<?= $escape(PrismaPayUrls::url($continuation['source_type'] === 'PACK' ? '/confirmarFacturacioPack/' : '/confirmarFacturacioGrup/')) ?>">
                        <p>Pots comprovar si queden imports pendents abans de preparar un altre pagament, sense repetir el cobrament actual.</p>
                        <input type="hidden" name="idPag" value="<?= $escape($continuation['idpag']) ?>">
                        <input type="hidden" name="recipient_previous_view" value="<?= $escape($_GET['view']) ?>">
                        <input type="hidden" name="<?= $continuation['source_type'] === 'PACK' ? 'pack_checkout_token' : 'group_checkout_token' ?>" value="<?= $escape($continuation['checkout_token']) ?>">
                        <button type="submit" class="prisma-course-return-retry">Consultar la compra</button>
                    </form>
                    <?php endif; ?>
                    <p class="prisma-course-return-contact" hidden><a href="<?= $contact ?>">Contacta amb secretaria</a></p>
                    <noscript><p>La consulta automàtica requereix JavaScript. Contacta amb secretaria si necessites comprovar el cobrament. No tornis a pagar.</p><p><a href="<?= $contact ?>">Contacta amb secretaria</a></p></noscript>
                </div>
            </div>
        </div>
    </div>
    <footer class="prisma-footer"></footer>
    <script defer src="/js1619773569/mostrarRespostaOkPagamentAutomatic.min.js?ver=pay-privacy-1-web-flow-20261030"></script>
    <script defer src="/js1619773569/pay-recipient-return.js?ver=4"></script>
</body>
</html>
