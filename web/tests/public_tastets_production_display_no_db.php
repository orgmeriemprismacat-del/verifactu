<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/inc/PublicTastetsReadOnlyPage.php';
function checkTastets(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
$cases = [
    ['production','www.prisma.cat','', 'production'],
    ['production','prisma.cat','0', 'production'],
    ['production','web-dev.prisma.cat','1', null],
    ['production','evil.example','1', null],
    ['development','www.prisma.cat','1', null],
    ['development','web-dev.prisma.cat','1', 'preview'],
    ['development','web-dev.prisma.cat','0', null],
    ['preproduction','web-pre.prisma.cat','1', 'preview'],
    ['preproduction','web-pre.prisma.cat','0', null],
    ['test','www.prisma.cat','1', null],
    ['', 'www.prisma.cat','1', null],
];
foreach ($cases as [$env,$host,$flag,$expected]) {
    checkTastets(PublicTastetsReadOnlyPage::audience($env,$host,$flag) === $expected, "$env/$host/$flag");
}
$row = ['Tastet de prova', '/tastets/prova'];
foreach ([false,true] as $prod) {
    $list = PublicTastetsReadOnlyPage::renderList([$row], null, $prod);
    $detail = PublicTastetsReadOnlyPage::renderDetail($row, $prod);
    checkTastets(str_contains($list, 'Tastet de prova'), 'list');
    checkTastets(str_contains($detail, 'href="/inscripcions/tastets/prova"'), 'original CTA');
    checkTastets(str_contains($list, 'noindex') === !$prod, 'list robots');
    checkTastets(str_contains($detail, 'noindex') === !$prod, 'detail robots');
    if ($prod) {
        checkTastets(str_contains($list, 'rel="canonical" href="https://www.prisma.cat/tastets"'), 'list canonical');
        checkTastets(str_contains($detail, 'rel="canonical" href="https://www.prisma.cat/tastets/prova"'), 'detail canonical');
    }
}
echo "Tastets policy and presentation PASS\n";
