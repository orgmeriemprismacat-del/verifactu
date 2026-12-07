<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/inc/PublicGenericContentPage.php';

function assertImagePolicy(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        exit(1);
    }
}

$url = new ReflectionMethod(PublicGenericContentPage::class, 'normalizeImageUrl');
$srcset = new ReflectionMethod(PublicGenericContentPage::class, 'normalizeImageSrcset');

$valid = [
    '/img/qui-som-gestio.jpg' => '/img/qui-som-gestio.jpg',
    'img/qui-som-suport.jpg' => '/img/qui-som-suport.jpg',
    'https://www.prisma.cat/img/qui-som-secretaria.jpg' => '/img/qui-som-secretaria.jpg',
    'http://www.prisma.cat/img/qui-som-secretaria.jpg' => '/img/qui-som-secretaria.jpg',
    'https://web-dev.prisma.cat/img/qui-som-suport.jpg' => '/img/qui-som-suport.jpg',
    'https://web-pre.prisma.cat/img/qui-som-suport.jpg' => '/img/qui-som-suport.jpg',
    'https://prisma.cat/img/qui-som-suport.jpg' => '/img/qui-som-suport.jpg',
    '/img/banners/una.jpg' => '/img/banners/una.jpg',
    '/img_cursos/secretaria/foto.webp' => '/img_cursos/secretaria/foto.webp',
];
foreach ($valid as $input => $expected) {
    assertImagePolicy($url->invoke(null, $input) === $expected, 'safe image: ' . $input);
}

$invalid = [
    '', '//evil.example/a.jpg', 'https://evil.example/img/a.jpg',
    'https://www.prisma.cat.evil.example/img/a.jpg',
    'https://www.prisma.cat@evil.example/img/a.jpg',
    'https://www.prisma.cat:443/img/a.jpg',
    '/img/../private/a.jpg', '/img/%2e%2e/private/a.jpg',
    'javascript:alert(1)', 'data:image/svg+xml;base64,AA==',
    '/img/unsafe.svg', '/assets/a.jpg',
    '/img/a.jpg?secret=1', '/img/a.jpg#token',
    "https://www.prisma.cat/img/a.jpg\nX-Test: evil",
    '/img/foo" onerror="alert(1).jpg',
];
foreach ($invalid as $input) {
    assertImagePolicy($url->invoke(null, $input) === null,
        'reject unsafe image: ' . bin2hex($input));
}

assertImagePolicy(
    $srcset->invoke(null,
        'https://www.prisma.cat/img/qui-som-gestio.jpg 1x, /img/qui-som-gestio.webp 2x')
    === '/img/qui-som-gestio.jpg 1x, /img/qui-som-gestio.webp 2x',
    'srcset converted to first-party paths'
);
assertImagePolicy(
    $srcset->invoke(null, 'https://www.prisma.cat/img/a.jpg 400w, /img/b.jpg 800w')
    === '/img/a.jpg 400w, /img/b.jpg 800w',
    'width-based srcset accepted'
);
assertImagePolicy(
    $srcset->invoke(null, '/img/a.jpg 1x, https://evil.example/img/attacker.jpg 2x') === null,
    'reject whole srcset on any external candidate'
);
assertImagePolicy(
    $srcset->invoke(null, '/img/a.jpg 1x, /img/b.svg 2x') === null,
    'reject whole srcset on unsafe SVG'
);

echo "CMS image URL policy: PASS (no DB/network/DOM required)\n";
