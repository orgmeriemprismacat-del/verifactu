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
    <link rel="stylesheet" href="/css1619773569/mostrarRespostaOkPagamentAutomatic.min.css?ver=20270101-return-2">
    <link rel="shortcut icon" type="image/x-icon" href="<?= $escape($webAssets) ?>/favicon.ico">
    <style>
        #recipient-payment-status { display:flex; flex-direction:column; align-items:center; gap:.75rem; width:100%; }
        #recipient-summary { max-width:420px; width:100%; margin:1.25rem auto; color:#394966; }
        #recipient-summary[hidden] { display:none !important; }
        #recipient-summary p { margin:0 0 .45rem; color:#596673; font-size:.95rem; }
        #recipient-summary dl { margin:0; }
        #recipient-summary dl div { display:flex; justify-content:space-between; gap:1rem; flex-wrap:wrap;
            border-top:1px solid #dfe6f2; padding:.75rem .25rem; }
        #recipient-summary dt, #recipient-summary dd { margin:0; font-size:1rem; }
        #recipient-summary dd { font-weight:700; color:#486aa9; font-variant-numeric:tabular-nums; }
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
                     role="status" aria-live="polite" aria-atomic="false" data-state="PROCESSING" data-return-mode="shared">
                    <span class="prisma-course-return-spinner" aria-hidden="true"></span>
                    <section id="recipient-payment-status">
                        <h1>Estem confirmant el teu pagament</h1>
                        <p class="prisma-course-return-message">Estem comprovant que el pagament s’hagi registrat correctament. Aquest procés pot trigar uns instants.</p>
                    </section>
                    <p class="prisma-course-return-advice">No cal que facis res ni que tornis a pagar.</p>
                    <section id="recipient-summary" hidden aria-label="Resum del pagament">
                        <p>Resum de les inscripcions seleccionades en el moment del pagament</p>
                        <dl>
                            <div><dt>Import pagat</dt><dd id="recipient-paid"></dd></div>
                            <div><dt>Import pendent</dt><dd id="recipient-pending"></dd></div>
                        </dl>
                    </section>
                    <p class="prisma-course-return-document-note" hidden></p>
                    <p class="prisma-course-return-progress">Actualitzant l’estat automàticament…</p>
                    <button type="button" id="recipient-payment-refresh" class="prisma-course-return-retry" hidden>Torna a consultar l’estat</button>
                    <a id='pay-return-continue' class='prisma-course-return-retry prisma-pay-return-continue' hidden>Torna a la pàgina de pagament</a>
                    <p class="prisma-course-return-contact" hidden><a href="<?= $contact ?>">Contacta amb secretaria</a></p>
                    <noscript><p>La consulta automàtica requereix JavaScript. Contacta amb secretaria si necessites comprovar el cobrament. No tornis a pagar.</p><p><a href="<?= $contact ?>">Contacta amb secretaria</a></p></noscript>
                </div>
            </div>
        </div>
    </div>
    <footer class="prisma-footer"></footer>
    <script defer src="/js1619773569/mostrarRespostaOkPagamentAutomatic.min.js?ver=pay-privacy-1-web-flow-20261030"></script>
    <script defer src="/js1619773569/pay-return-ui.js?ver=1"></script>
    <script defer src="/js1619773569/pay-recipient-return.js?ver=20270101-return-2"></script>
</body>
</html>
