<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/inc/PublicReadOnlyRouteUri.php';

$cases = [
    ['/contacte', '/contacte'],
    ['/contacte/', '/contacte/'],
    ['/contacte?utm_source=newsletter', '/contacte'],
    ['/docents/anna-vidal?utm_campaign=oct2026&utm_medium=email', '/docents/anna-vidal'],
    ['/tallers?utm_term=curs&' . 'utm_content=oct', '/tallers'],
    ['/contacte?token=abc', null],
    ['/contacte?idpag=11', null],
    ['/pagament?utm_source=email&token=old', null],
    ['/contacte?utm_source=x&utm_source=y', null],
    ['/contacte?utm_source=', null],
    ['/contacte?utm_source=x&', null],
    ['/contacte?utm_source=x%26token%3Da', null],
    ['/contacte?utm_source=x&foo=y', null],
    ['/contacte?', null],
    ['/contacte#fragment', null],
    ['/contacte%2Ffoo?utm_source=x', null],
    ['//example.com/contacte?utm_source=x', null],
    ['https://web-dev.prisma.cat/contacte?utm_source=x', null],
    ['/contacte\\evil?utm_source=x', null],
    ["/contacte\x00?utm_source=x", null],
    ['/contacte?utm_source=x&' .
        'utm_medium=x&utm_campaign=x&utm_term=x&utm_content=x&utm_source=y', null],
];
foreach ($cases as [$uri, $expected]) {
    $actual = PublicReadOnlyRouteUri::path($uri);
    if ($actual !== $expected) {
        fwrite(STDERR, 'FAIL safe public URI: ' . bin2hex($uri) . PHP_EOL);
        exit(1);
    }
}
echo 'Public read-only URI query allowlist PASS (' . count($cases) . " cases; no DB/network)\n";
