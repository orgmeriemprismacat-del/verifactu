<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use Prisma\Sif\Http\PayBrowserPrivacy as Privacy;
use Prisma\Sif\Http\HistoricalPaymentAccessController as Historical;

$count = 0;
function check(bool $ok): void {
    global $count;
    if (!$ok) throw new RuntimeException('Fragment POST assertion failed #' . ($count + 1));
    ++$count;
}
$hosts = ['development' => 'pay-dev.prisma.cat', 'test' => 'pay-test.prisma.cat',
    'preproduction' => 'pay-pre.prisma.cat', 'production' => 'pay.prisma.cat'];
$historicalOrigin = new ReflectionMethod(Historical::class, 'sameOrigin');
foreach ($hosts as $env => $host) {
    $request = ['HTTP_HOST' => $host, 'HTTP_ORIGIN' => 'null',
        'HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_SEC_FETCH_MODE' => 'navigate',
        'HTTP_SEC_FETCH_DEST' => 'document'];
    check(Privacy::acceptsFragmentPost($env, $request));
    check(Privacy::acceptsFragmentPost($env, ['HTTP_HOST' => $host, 'HTTP_ORIGIN' => 'https://' . $host]));
    foreach ([
        ['HTTP_HOST' => 'attacker.example'],
        ['HTTP_ORIGIN' => 'https://attacker.example'],
        ['HTTP_ORIGIN' => ''],
        ['HTTP_SEC_FETCH_SITE' => 'same-site'],
        ['HTTP_SEC_FETCH_SITE' => 'cross-site'],
        ['HTTP_SEC_FETCH_SITE' => 'none'],
        ['HTTP_SEC_FETCH_SITE' => ''],
    ] as $bad) check(!Privacy::acceptsFragmentPost($env, array_replace($request, $bad)));
    if ($env !== 'development') {
        foreach ([
            ['HTTP_SEC_FETCH_MODE' => 'cors'],
            ['HTTP_SEC_FETCH_MODE' => ''],
            ['HTTP_SEC_FETCH_DEST' => 'iframe'],
            ['HTTP_SEC_FETCH_DEST' => ''],
        ] as $bad) check(!Privacy::acceptsFragmentPost($env, array_replace($request, $bad)));
    }
    putenv('SIF_ENV=' . $env);
    $_SERVER = $request;
    check($historicalOrigin->invoke(null) === ($env !== 'test'));
    $_SERVER['HTTP_SEC_FETCH_SITE'] = 'cross-site';
    check(!$historicalOrigin->invoke(null));
}
check(!Privacy::acceptsFragmentPost('unknown', []));
putenv('SIF_ENV=production');
$_SERVER = ['HTTP_HOST' => 'pay.prisma.cat', 'HTTP_ORIGIN' => 'null',
    'HTTP_SEC_FETCH_SITE' => 'cross-site', 'HTTP_SEC_FETCH_MODE' => 'navigate',
    'HTTP_SEC_FETCH_DEST' => 'document'];
$_POST = ['accessToken' => 'synthetic.test.token'];
$route = ['file' => 'pagina_pagament_automatic.php', 'key' => ''];
http_response_code(200);
check(Privacy::exchange($route, '/pagament/', 'POST'));
check(http_response_code() === 403);
$_SERVER['HTTP_SEC_FETCH_SITE'] = 'same-origin';
http_response_code(200);
check(Privacy::exchange($route, '/pagament/', 'POST'));
check(http_response_code() === 303);
echo "PASS Fragment POST origin: $count assertions\n";
