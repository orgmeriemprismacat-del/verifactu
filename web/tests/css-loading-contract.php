<?php
declare(strict_types=1);

/**
 * Standalone WEB CSS-loading regression, no DB and no network.
 * Run: php web/tests/css-loading-contract.php
 *
 * CSS visual/effective-style equivalence remains a separate browser QA gate.
 */
require_once dirname(__DIR__) . '/app/inc/PublicPrismaShell.php';

function expectCss(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}
function countCss(string $html, string $needle): int
{
    return substr_count($html, $needle);
}
function fixture(string $head): string
{
    return '<!doctype html><html lang="ca"><head>' . $head .
        '</head><body><header><p>old</p></header>' .
        '<main><h1>Test</h1></main><footer><p>old</p></footer></body></html>';
}
$header = '<nav class="prisma-header" aria-label="Navegació">' .
    '<div id="navBarPrisma">Menu</div></nav>';
$bundle = '/css1619773569/prisma-core-legacy.bundle.css?ver=20261103a';
$legacy = '/css1619773569/estructura.min.css';

$cases = [
    'legacy version' => '<link rel="stylesheet" href="' . $legacy . '?ver=5.5">',
    'legacy no version' => '<link href="' . $legacy . '" rel="stylesheet">',
    'legacy remote URL' => '<link rel="stylesheet" href="https://web-dev.prisma.cat' . $legacy . '?ver=6.3">',
    'bundle old version' => '<link rel="stylesheet" href="/css1619773569/prisma-core-legacy.bundle.css?ver=old">',
    'no core present' => '<link rel="stylesheet" href="/css1619773569/pagina.min.css?ver=7">',
    'two core stylesheets' => '<link rel="stylesheet" href="' . $legacy . '?ver=5">' .
        '<link rel="stylesheet" href="' . $bundle . '">',
];
foreach ($cases as $label => $link) {
    $html = PublicPrismaShell::decorateWithHeader(
        fixture($link . '<link rel="stylesheet" href="/css1619773569/contacte.min.css">'),
        $header
    );
    expectCss(countCss($html, $bundle) === 1, $label . ': non-canonical or duplicated bundle');
    expectCss(!str_contains($html, $legacy), $label . ': legacy import wrapper still present');
    expectCss(countCss($html, '/css1619773569/contacte.min.css') === 1,
        $label . ': page CSS lost');
    expectCss(
        strpos($html, $bundle) < strpos($html, '/css1619773569/contacte.min.css'),
        $label . ': the base bundle must precede page-specific CSS'
    );
    expectCss(countCss($html, '/css1619773569/header_mbl.min.css') === 1,
        $label . ': responsive header missing/duplicated');
    expectCss(str_contains($html, 'media="screen and (max-width:768px)"'),
        $label . ': mobile breakpoint missing');
    expectCss(countCss($html, '/js1619773569/bootstrap-4.5.0.min.js') === 1,
        $label . ': JS Bootstrap unexpectedly duplicated');
    expectCss(countCss($html, '<main class="prisma-container"') === 1,
        $label . ': main landmark changed');
    $twice = PublicPrismaShell::decorateWithHeader($html, $header);
    expectCss(countCss($twice, $bundle) === 1, $label . ': shell not idempotent');
}
$root = dirname(__DIR__);
foreach (['index.php','pagina_curs.php','pagina_pack.php','pagina_cursos.php','pagina_packs.php'] as $name) {
    $source = (string) file_get_contents($root . '/public/' . $name);
    expectCss(countCss($source, 'prisma-core-legacy.bundle.css?ver=20261103a') === 1,
        $name . ': core version mismatch');
    expectCss(!str_contains($source, 'headerCSS') && !str_contains($source, 'footerCSS'),
        $name . ': JS-injected render-blocking styles remain');
    expectCss(!str_contains($source, '/404.min.css'),
        $name . ': 404 CSS unnecessarily preloaded');
    expectCss(!str_contains($source, 'estructura.min.css'),
        $name . ': old @import entrypoint still linked');
    expectCss(countCss($source, '/css1619773569/curs.min.css?ver=9.3') === 1,
        $name . ': inconsistent course CSS cache key');
    expectCss(countCss($source, '/css1619773569/font-awesome-prisma.min.css?ver=1.2') >= 1,
        $name . ': inconsistent Font Awesome CSS version');
    if (in_array($name, ['pagina_curs.php', 'pagina_pack.php'], true)) {
        expectCss(countCss($source, '/css1619773569/info.min.css?ver=8.7') === 1,
            $name . ': info CSS cache version must be aligned to the current main');
    }

    expectCss(countCss($source, 'header_wind.min.css') === 1
        && countCss($source, 'header_mbl.min.css') === 1,
        $name . ': missing or duplicated header media CSS');
    expectCss(str_contains($source, 'media="screen and (min-width:769px)"')
        && str_contains($source, 'media="screen and (max-width:768px)"'),
        $name . ': responsive media breakpoint changed');
    $split = explode('</head>', $source);
    expectCss(count($split) === 2, $name . ': malformed head');
    expectCss(!preg_match('~<link\s+rel=["\x27]stylesheet["\x27]~i', $split[1]),
        $name . ': stylesheet remains in body');
}
echo "PASS: canonical CSS bundle, shell deduplication, responsive head links and no 404 preloads\n";
