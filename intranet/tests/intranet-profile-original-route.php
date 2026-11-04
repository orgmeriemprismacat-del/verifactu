<?php

declare(strict_types=1);

// Offline, no DB, passwords, sessions or HTTP. Run with:
// php intranet/tests/intranet-profile-original-route.php

require_once dirname(__DIR__) . '/IntranetProfileReadPage.php';

$assert = static function (bool $condition, string $description): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$description}\n");
        exit(1);
    }
};

$assert(IntranetProfileReadPage::ROUTE === '/perfil/mostra-perfil/', 'original route');
$assert(
    IntranetProfileReadPage::roleIds('1|2|2| 8 |abc|0|-1|01') === ['1', '2', '8'],
    'only distinct database role ids'
);

$assert(
    IntranetProfileReadPage::safeImageUrl('https://intranet.prisma.cat/img/photo.jpg')
        === 'https://intranet.prisma.cat/img/photo.jpg',
    'allow original same-organization image'
);
$assert(IntranetProfileReadPage::safeImageUrl('/img/profile.jpg') === '/img/profile.jpg', 'relative asset');
foreach ([
    'javascript:alert(1)', 'data:image/svg+xml;base64,PHN2Zz4=', '//host.tld/photo',
    'https://prisma.cat.evil.test/photo', 'http://intranet.prisma.cat/photo',
    'https://someone:secret@intranet.prisma.cat/photo',
] as $image) {
    $assert(IntranetProfileReadPage::safeImageUrl($image) === '', 'reject untrusted image URL');
}

$html = IntranetProfileReadPage::render([
    'name' => '<script>alert(1)</script>',
    'surnames' => 'Cognoms',
    'department' => 'Secretaria',
    'image' => 'javascript:alert(1)',
    'roles' => [['id' => '2', 'label' => '<img src=x onerror=alert(1)>']],
]);
$assert(str_contains($html, 'DADES DEL PERFIL'), 'original heading');
$assert(str_contains($html, 'DADES DE L&#039;USUARI'), 'original data labels escape');
$assert(str_contains($html, 'DEPARTAMENT'), 'original department');
$assert(str_contains($html, 'ROLS'), 'original roles');
$assert(str_contains($html, 'rol-2'), 'original role colour class');
$assert(!str_contains($html, '<script>'), 'escape user name');
$assert(!str_contains($html, '<img src=x'), 'escape role name');
$assert(!str_contains($html, 'javascript:'), 'reject untrusted avatar');
$assert(str_contains($html, 'disabled'), 'unsafe legacy password change stays disabled');
$assert(!str_contains($html, 'type="password"'), 'no credential form through GET');

echo "PASS: perfil original DEV, identitat, rols, XSS i accio insegura OFF\n";
