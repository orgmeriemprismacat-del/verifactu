<?php
declare(strict_types=1);
require dirname(__DIR__) . '/inc/CourseRedsysGatewayGuard.php';

$accepted = [
    ['development', 'https://sis-t.redsys.es:25443/sis/realizarPago', 'sis-t.redsys.es'],
    ['test', 'https://sis-t.redsys.es:25443/sis/realizarPago', 'sis-t.redsys.es'],
    ['preproduction', 'https://sis-t.redsys.es:25443/sis/realizarPago', 'sis-t.redsys.es'],
    ['production', 'https://sis.redsys.es/sis/realizarPago', 'sis.redsys.es'],
];
$rejected = [
    ['development', 'https://sis.redsys.es/sis/realizarPago', 'sis.redsys.es'],
    ['preproduction', 'https://sis.redsys.es/sis/realizarPago', 'sis.redsys.es'],
    ['production', 'https://sis-t.redsys.es:25443/sis/realizarPago', 'sis-t.redsys.es'],
    ['development', 'https://sis-t.redsys.es/sis/realizarPago', 'sis-t.redsys.es'],
    ['development', 'https://sis-t.redsys.es:25444/sis/realizarPago', 'sis-t.redsys.es'],
    ['development', 'http://sis-t.redsys.es:25443/sis/realizarPago', 'sis-t.redsys.es'],
    ['development', 'https://sis-t.redsys.es:25443/sis/realizarPago?x=1', 'sis-t.redsys.es'],
    ['development', 'https://sis-t.redsys.es:25443/sis/realizarPago#test', 'sis-t.redsys.es'],
    ['development', 'https://user@/sis/realizarPago', 'sis-t.redsys.es'],
    ['development', 'https://sis-t.redsys.es.evil.com:25443/sis/realizarPago', 'sis-t.redsys.es'],
    ['development', 'https://sis-t.redsys.es:25443/sis/../sis/realizarPago', 'sis-t.redsys.es'],
    ['development', 'https://sis-t.redsys.es:25443/sis/realizarPago', 'sis.redsys.es'],
    ['unknown', 'https://sis-t.redsys.es:25443/sis/realizarPago', 'sis-t.redsys.es'],
];
$count = 0;
foreach ($accepted as [$env, $url, $host]) {
    if (CourseRedsysGatewayGuard::assertTrusted($url, $env, $host) !== $url) {
        throw new RuntimeException("Expected accepted gateway for {$env}");
    }
    $count++;
}
foreach ($rejected as [$env, $url, $host]) {
    try {
        CourseRedsysGatewayGuard::assertTrusted($url, $env, $host);
    } catch (RuntimeException) {
        $count++;
        continue;
    }
    throw new RuntimeException("Gateway unexpectedly accepted for {$env}");
}
echo "Redsys gateway: {$count} deterministic cases PASS\n";
