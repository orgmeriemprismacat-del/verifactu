<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');
// A legacy PACK capability must never be accepted as a recipient checkout view.
$isLegacyPackReturn = defined('PRISMA_PAY_LEGACY_PACK_RETURN') && PRISMA_PAY_LEGACY_PACK_RETURN === true;
require_once PrismaWebLayout::path($isLegacyPackReturn
    ? 'inc/PayPackReturnContext.php' : 'inc/RecipientScopedReturnContext.php');

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
// Same PrisMa shell as CURS. Only signed PAY/SIF reads can confirm the receipt.
// TEST has PAY but no WEB asset origin. Do not guess a cross-environment host.
try { $webAssets = PrismaPayUrls::webBase(); }
catch (RuntimeException) { $webAssets = ''; }
$webCsp = $webAssets === '' ? '' : ' ' . $webAssets;
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self' 'unsafe-inline'" . $webCsp
    . "; img-src 'self'" . $webCsp . " data:; font-src 'self'" . $webCsp
    . " data:; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
try {
    if (!array_key_exists('view', $_GET)) throw new RuntimeException('INVALID_VIEW', 410);
    $query = (string) ($_SERVER['QUERY_STRING'] ?? '');
    $viewFields = 0;
    foreach (explode('&', $query) as $pair) {
        if (urldecode(explode('=', $pair, 2)[0]) === 'view') ++$viewFields;
    }
    if ($query !== '' && $viewFields !== 1) throw new RuntimeException('INVALID_VIEW', 410);
    if ($isLegacyPackReturn) {
        PayPackReturnContext::resolve($_GET['view']);
    } else {
        RecipientScopedReturnContext::resolve($_GET['view']);
    }
    // Redsys may append return parameters: they never decide the payment state.
    $canonicalQuery = 'view=' . rawurlencode((string) $_GET['view']);
    if (count($_GET) !== 1 || ($query !== '' && $query !== $canonicalQuery)) {
        $returnPath = $isLegacyPackReturn ? '/respostaPagamentPack.php?' : '/respostaPagamentReceptor.php?';
        header('Location: ' . PrismaPayUrls::url($returnPath . $canonicalQuery), true, 303);
        return;
    }
    $continuation = $isLegacyPackReturn ? null : RecipientScopedReturnContext::continuation($_GET['view']);
} catch (Throwable $e) {
    http_response_code(410);
    exit('La consulta d’aquest rebut no està disponible. Contacta amb secretaria abans de tornar a pagar.');
}
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$contact = $escape($webAssets === ''
    ? 'mailto:suport.informatic@prisma.cat' : PrismaPayUrls::webUrl('/contacte'));
$contactLabel = $webAssets === '' ? 'Contacta amb suport informàtic' : 'Contacta amb secretaria';
?>
<!doctype html>
<html lang="ca">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <title>Estat del pagament · PrisMa</title>
    <?php if ($webAssets !== ''): ?>
    <link rel="stylesheet" href="<?= $escape($webAssets) ?>/css1619773569/estructura.min.css?ver=5.0">
    <link rel="stylesheet" href="<?= $escape($webAssets) ?>/css1619773569/header.min.css?ver=5.0">
    <link rel="stylesheet" media="screen and (min-width: 769px)" href="<?= $escape($webAssets) ?>/css1619773569/header_wind.min.css?ver=5.0">
    <link rel="stylesheet" href="<?= $escape($webAssets) ?>/css1619773569/footer.min.css?ver=5.0">
    <link rel="stylesheet" href="<?= $escape($webAssets) ?>/css1619773569/mostrarRespostaOkPagamentAutomatic.min.css?ver=2.0">
    <link rel="shortcut icon" type="image/x-icon" href="<?= $escape($webAssets) ?>/favicon.ico">
    <?php endif; ?>
    <style>
        <?php if ($webAssets === ''): ?>
        body { margin:0; background:#f5f6f8; color:#20242b; font:16px/1.5 system-ui,sans-serif; }
        #contingut { max-width:760px; margin:6vh auto; padding:32px; border-radius:12px; background:#fff; }
        .prisma-course-return { text-align:center; }
        .prisma-course-return-retry { padding:12px 22px; border:0; border-radius:6px; color:#fff; background:#174b86; font:inherit; cursor:pointer; }
        .prisma-course-return-spinner { display:inline-block; width:28px; height:28px; border:3px solid #e2e7ee; border-top-color:#174b86; border-radius:50%; }
        [hidden] { display:none !important; }
        @media(max-width:760px) { #contingut { margin:14px; padding:20px; } }
        <?php endif; ?>
        #recipient-payment-status { display:flex; flex-direction:column; align-items:center; gap:.7rem; width:100%; }
        #recipient-payment-continue { width:100%; max-width:540px; margin:.5rem auto 0; }
        #recipient-payment-continue p { margin:0 auto 1rem; }
        #recipient-payment-continue .prisma-course-return-retry { margin:auto; }
    </style>
    <script src="/js1619773569/jquery-3.5.1.min.js"></script>
    <script defer src="/js1619773569/fontawesome-free-7.3.1.min.js"></script>
</head>
<body class="index" data-prisma-return-context="<?= $isLegacyPackReturn ? 'PACK_LEGACY' : 'RECIPIENT' ?>">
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
                        <p>Pots consultar el saldo restant de la compra i preparar un altre pagament si correspon.</p>
                        <input type="hidden" name="idPag" value="<?= $escape($continuation['idpag']) ?>">
                        <input type="hidden" name="recipient_previous_view" value="<?= $escape($_GET['view']) ?>">
                        <input type="hidden" name="<?= $continuation['source_type'] === 'PACK' ? 'pack_checkout_token' : 'group_checkout_token' ?>" value="<?= $escape($continuation['checkout_token']) ?>">
                        <button type="submit" class="prisma-course-return-retry">Consultar el saldo restant</button>
                    </form>
                    <?php endif; ?>
                    <p class="prisma-course-return-contact" hidden><a href="<?= $contact ?>"><?= $escape($contactLabel) ?></a></p>
                    <noscript><p>La consulta automàtica requereix JavaScript. Contacta amb secretaria si necessites comprovar el cobrament. No tornis a pagar.</p><p><a href="<?= $contact ?>"><?= $escape($contactLabel) ?></a></p></noscript>
                </div>
            </div>
        </div>
    </div>
    <footer class="prisma-footer"></footer>
    <script defer src="/js1619773569/mostrarRespostaOkPagamentAutomatic.min.js?ver=pay-privacy-1-web-flow-20261030"></script>
    <script defer src="/js1619773569/pay-recipient-return.js?ver=3"></script>
</body>
</html>
