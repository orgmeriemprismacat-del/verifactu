<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/inc/PublicPrismaShell.php';
require_once dirname(__DIR__) . '/app/inc/PublicGenericContentPage.php';

function must(bool $ok, string $why): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: " . $why . PHP_EOL);
        exit(1);
    }
}

$sample = '<!doctype html><html lang="ca"><head><meta charset="utf-8">' .
    '<title>Qui som · PrisMa</title>' .
    '<link rel="stylesheet" href="/css1619773569/estructura.min.css">' .
    '</head><body><header class="custom"><nav>Un menú duplicat</nav></header>' .
    '<main class="container"><h1>Contingut editorial</h1><p>Text original</p></main>' .
    '<footer><p>Peu diferent</p></footer></body></html>';
$shared = '<div id="top-menu"><span>PrisMa</span></div>' .
    '<div class="prisma-header"><nav id="navBarPrisma">Navegació comuna</nav></div>';
$html = PublicPrismaShell::decorateWithHeader($sample, $shared);

must(substr_count($html, '<header>') === 1, 'Exactly one shared header');
must(str_contains($html, 'id="navBarPrisma"'), 'Canonical navigation preserved');
must(!str_contains($html, 'Un menú duplicat'), 'Standalone navigation removed');
must(str_contains($html, 'Contingut editorial') && str_contains($html, 'Text original'),
    'CMS body preserved byte-for-byte');
must(str_contains($html, '<main class="container prisma-container">'),
    'Shared main landmark');
must(str_contains($html, '<body class="index">'), 'Shared body class');
must(str_contains($html, '<footer class="prisma-footer"'), 'Shared footer fallback');
must(!str_contains($html, 'Peu diferent'), 'Standalone footer removed');
must(substr_count($html, '/css1619773569/estructura.min.css') === 1,
    'No duplicate base CSS');
foreach (['header.min.css', 'header_wind.min.css', 'header_mbl.min.css',
    'footer.min.css', 'font-awesome-prisma.min.css'] as $css) {
    must(str_contains($html, '/css1619773569/' . $css), 'Shared CSS ' . $css);
}
must(str_contains($html, '/js1619773569/public-prisma-shell.js'),
    'Dedicated shared behavior');
must(str_contains($html, '/js1619773569/bootstrap-4.5.0.min.js'),
    'Local bootstrap');
must(!str_contains($html, 'gtag(') && !str_contains($html, 'googletagmanager'),
    'No tracker injected');
must(str_contains(PublicPrismaShell::csp(), "script-src 'self'"),
    'Same-origin script only');
must(str_contains(PublicPrismaShell::csp(), "form-action 'none'"),
    'Read-only forms denied');
must(str_contains(PublicPrismaShell::csp(true), "form-action 'self'"),
    'Contact form remains same-origin only');
must(!str_contains(PublicPrismaShell::csp(), "'unsafe-inline';"),
    'No inline script permission');

$cdd = str_replace('</head>', '<script defer src="/js1619773569/public-prisma-cdd-shell.js"></script></head>', $sample);
$cddOutput = PublicPrismaShell::decorateWithHeader($cdd, $shared);
must(!str_contains($cddOutput, '/js1619773569/public-prisma-shell.js'),
    'CDD does not install a second event handler');
must(str_contains($cddOutput, '/js1619773569/public-prisma-cdd-shell.js'),
    'CDD existing script retained');

foreach (['<html><head></head></html>', $sample] as $bad) {
    try {
        PublicPrismaShell::decorateWithHeader($bad, '<nav>Not canonical</nav>');
        must(false, 'Invalid shell should throw');
    } catch (RuntimeException $e) {
        must($e->getMessage() === 'WEB_SHELL_INVALID_MARKUP',
            'Specific safe error on malformed chrome');
    }
}

$bodyMethod = new ReflectionMethod(PublicGenericContentPage::class, 'contentMarkup');
$body = '<div id="editorial">Qui som</div>';
must($bodyMethod->invoke(null, $body, '', null) === $body,
    'No banner: return CMS HTML unchanged');
must(!str_contains($bodyMethod->invoke(null, $body, '<img src="/img/x.jpg">', null),
    '<h1>'), 'Banner with optional NULL title has no invented heading');
must(str_contains($bodyMethod->invoke(null, $body, '<img src="/img/x.jpg">', 'Títol'),
    '<h1>Títol</h1>'), 'Banner with title renders legacy heading');

putenv('SIF_ENV=development');
$_SERVER['HTTP_HOST'] = 'web-dev.prisma.cat';
$live = PublicPrismaShell::decorate($sample);
must(str_contains($live, 'id=\'navBarPrisma\''), 'Real WEB PHP header source rendered');
must(str_contains($live, '/img/logo-prisma-light.png'),
    'Original PrisMa logo comes from shared header');
must(str_contains($live, "id='boto-tancar' role='button' class='closebtn position-absolute' onclick='closeNav()' style='display:none'"),
    'Mobile menu close button initially hidden in canonical header');
must(!str_contains($live, 'Un menú duplicat'), 'No local menu in actual header');

echo "Public PrisMa shared shell: PASS (PHP only; no DB/network/FTP)" . PHP_EOL;
