<?php
declare(strict_types=1);

// Isolated CLI includes and constructor guards; no database/HTTP/PDF worker.
$root = dirname(__DIR__, 2);
$paths = [
    'intranet/alumnes-genera-factura-abans-pagar.php',
    'intranet/app/ajax/alumnes/mostrarInformacioInscripcio_generaFactura.php',
    'intranet/app/ajax/alumnes/sifFacturaAbansPagar.php',
    'intranet/app/ajax/alumnes/sifFacturaAbansPagarToken.php',
    'intranet/app/ajax/alumnes/sifFacturaAbansPagarEntitats.php',
    'intranet/app/ajax/alumnes/sifFacturaAbansPagarDocument.php',
    'sif/public/api/factures/before-payment-document.php',
];
$passed = 0;
foreach ($paths as $path) {
    foreach (['GET', 'POST', 'PUT'] as $method) {
        $code = '$_SERVER["REQUEST_METHOD"]=' . var_export($method, true) . ';'
            . 'include ' . var_export($root . '/' . $path, true) . ';'
            . 'if(http_response_code()!==503 || session_status()!==PHP_SESSION_NONE'
            . ' || class_exists("SifUc004DocumentClient",false)'
            . ' || class_exists("Prisma\\Sif\\Service\\InvoiceBeforePaymentDocumentProjectionService",false)) exit(1);';
        $process = proc_open([PHP_BINARY, '-d', 'display_errors=1', '-r', $code],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Cannot start disabled boundary probe');
        $output = stream_get_contents($pipes[1]); $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $exit = proc_close($process); $json = json_decode($output, true);
        if ($exit !== 0 || $errors !== '' || ($json['status'] ?? '') !== 'UNAVAILABLE'
            || ($json['ok'] ?? null) !== false) throw new RuntimeException('Disabled boundary failed: ' . $path);
        $passed++; echo "[PASS] ", $path, " ", $method, " before dependencies/session", PHP_EOL;
    }
}
require dirname(__DIR__) . '/SifUc004DocumentClient.php';
$path = '/api/factures/before-payment-document.php';
$secret = str_repeat('s', 32);
$cases = [
    ['development canonical', 'development', 'https://pay-dev.prisma.cat'.$path, $path, '', $secret, 'key', true],
    ['test canonical', 'test', 'https://pay-test.prisma.cat'.$path, $path, '', $secret, 'key', true],
    ['missing environment', '', 'https://pay-dev.prisma.cat'.$path, $path, '', $secret, 'key', false],
    ['production unqualified', 'production', 'https://pay.prisma.cat'.$path, $path, '', $secret, 'key', false],
    ['preproduction unqualified', 'preproduction', 'https://pay-pre.prisma.cat'.$path, $path, '', $secret, 'key', false],
    ['unknown environment', 'unknown', 'https://pay-dev.prisma.cat'.$path, $path, '', $secret, 'key', false],
    ['cross environment', 'development', 'https://pay.prisma.cat'.$path, $path, '', $secret, 'key', false],
    ['foreign host', 'development', 'https://outside.example'.$path, $path, '', $secret, 'key', false],
    ['wrong URL path', 'development', 'https://pay-dev.prisma.cat/api/wrong.php', $path, '', $secret, 'key', false],
    ['wrong signed path', 'development', 'https://pay-dev.prisma.cat'.$path, '/api/wrong.php', '', $secret, 'key', false],
    ['userinfo rejected', 'development', 'https://user@pay-dev.prisma.cat'.$path, $path, '', $secret, 'key', false],
    ['query rejected', 'development', 'https://pay-dev.prisma.cat'.$path.'?x=1', $path, '', $secret, 'key', false],
    ['fragment rejected', 'development', 'https://pay-dev.prisma.cat'.$path.'#x', $path, '', $secret, 'key', false],
    ['alternate port', 'development', 'https://pay-dev.prisma.cat:444'.$path, $path, '', $secret, 'key', false],
    ['weak secret', 'development', 'https://pay-dev.prisma.cat'.$path, $path, '', str_repeat('s',31), 'key', false],
    ['unsafe key identifier', 'development', 'https://pay-dev.prisma.cat'.$path, $path, '', $secret, "key\r\nx", false],
    ['test loopback exact flag', 'test', 'http://127.0.0.1:4321'.$path, $path, '1', $secret, 'key', true],
    ['test loopback ambiguous flag', 'test', 'http://127.0.0.1:4321'.$path, $path, 'true', $secret, 'key', false],
    ['development loopback denied', 'development', 'http://127.0.0.1:4321'.$path, $path, '1', $secret, 'key', false],
    ['external HTTP denied', 'test', 'http://outside.example'.$path, $path, '1', $secret, 'key', false],
    ['standard HTTPS port', 'development', 'https://pay-dev.prisma.cat:443'.$path, $path, '', $secret, 'key', true],
];
$oldEnv = getenv('SIF_ENV'); $oldFlag = getenv('SIF_INTERNAL_API_ALLOW_HTTP');
try {
    foreach ($cases as [$name,$env,$url,$signedPath,$flag,$key,$id,$expected]) {
        putenv('SIF_ENV='.$env); putenv('SIF_INTERNAL_API_ALLOW_HTTP='.$flag);
        $accepted = true;
        try { new SifUc004DocumentClient($url,$signedPath,$id,$key); }
        catch (RuntimeException $error) { $accepted = false; }
        if ($accepted !== $expected) throw new RuntimeException('Target policy failed: '.$name);
        $passed++; echo "[PASS] ", $name, PHP_EOL;
    }
    putenv('SIF_ENV=development');
    $client = new SifUc004DocumentClient('https://pay-dev.prisma.cat'.$path,$path,'key',$secret);
    putenv('SIF_ENV=test');
    try {
        $client->beforePaymentStatus('staff',['ADMIN'],'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa');
        throw new LogicException('Changed environment reached signed transport');
    } catch (RuntimeException $error) {
        if ($error->getCode() !== 503) throw $error;
    }
    $passed++; echo "[PASS] target revalidated before transport", PHP_EOL;
} finally {
    putenv($oldEnv === false ? 'SIF_ENV' : 'SIF_ENV='.$oldEnv);
    putenv($oldFlag === false ? 'SIF_INTERNAL_API_ALLOW_HTTP' : 'SIF_INTERNAL_API_ALLOW_HTTP='.$oldFlag);
}
if ($passed !== 43) throw new RuntimeException('Unexpected coverage');
echo "UC004 document boundaries: 43 PASS; no DB/HTTP/PDF worker", PHP_EOL;
