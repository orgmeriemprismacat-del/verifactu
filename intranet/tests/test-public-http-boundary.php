<?php
declare(strict_types=1);
/** Synthetic DEV boundary cases; no HTTP or business code execution. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/app/IntranetPublicBoundary.php';
$root = dirname(__DIR__);
$page = realpath($root . '/public/alumnes-factura.php');
$ajax = realpath($root . '/public/ajax/alumnes/mostrarTotesFacturesUsuari_Factures.php');
$pub = realpath($root . '/public');
if ($page === false || $ajax === false || $pub === false) exit(2);
$base = ['HTTP_HOST'=>'intranet-dev.prisma.cat',
         'SCRIPT_FILENAME'=>$page, 'DOCUMENT_ROOT'=>$pub,
         'REQUEST_URI'=>'/alumnes-factura.php', 'HTTPS'=>'on'];
$cases = [
    ['page', $base, $page, null],
    ['ajax', array_replace($base, [
        'SCRIPT_FILENAME'=>$ajax,
        'REQUEST_URI'=>'/ajax/alumnes/mostrarTotesFacturesUsuari_Factures.php'
    ]), $ajax, null],
    ['deep link', array_replace($base, [
        'REQUEST_URI'=>'/alumnes/factura/'
    ]), $page, null],
    ['port TLS', array_replace($base, [
        'HTTP_HOST'=>'intranet-dev.prisma.cat:443', 'HTTPS'=>'', 'SERVER_PORT'=>'443'
    ]), $page, null],
    ['prod host', array_replace($base, [
        'HTTP_HOST'=>'intranet.prisma.cat'
    ]), $page, 'HOST_ONLY'],
    ['old DEV prefix rejected', array_replace($base, [
        'REQUEST_URI'=>'/intranet-dev/alumnes-factura.php'
    ]), $page, 'PATH_ONLY'],
    ['PRE prefix', array_replace($base, [
        'REQUEST_URI'=>'/intranet-pre/alumnes-factura.php'
    ]), $page, 'PATH_ONLY'],
    ['HTTP', array_replace($base, [
        'HTTPS'=>'', 'SERVER_PORT'=>'80'
    ]), $page, 'HTTPS_REQUIRED'],
    ['intranet DocumentRoot', array_replace($base, [
        'DOCUMENT_ROOT'=>$root
    ]), $page, 'PRIVATE_DOCUMENT_ROOT'],
    ['ancestor DocumentRoot', array_replace($base, [
        'DOCUMENT_ROOT'=>dirname($root)
    ]), $page, 'PRIVATE_DOCUMENT_ROOT'],
    ['sibling DocumentRoot', array_replace($base, [
        'DOCUMENT_ROOT'=>sys_get_temp_dir()
    ]), $page, 'PRIVATE_DOCUMENT_ROOT'],
    ['PRE hostname', array_replace($base, [
        'HTTP_HOST'=>'intranet-pre.prisma.cat'
    ]), $page, 'HOST_ONLY'],
    ['script mismatch', array_replace($base, [
        'SCRIPT_FILENAME'=>$ajax
    ]), $page, 'SCRIPT_MISMATCH'],
    ['private controller', array_replace($base, [
        'SCRIPT_FILENAME'=>$root . '/app/IntranetPublicBoundary.php'
    ]), $root . '/app/IntranetPublicBoundary.php', 'GATEWAY_INVALID'],
];
$bad = [];
foreach ($cases as [$name, $request, $script, $expected]) {
    $actual = IntranetPublicBoundary::inspect($request, $script);
    if ($actual !== $expected) $bad[] = $name . ': ' . var_export($actual, true);
}
if ($bad) { fwrite(STDERR, "NO_GO_BOUNDARY\n" . implode("\n", $bad) . "\n"); exit(2); }
echo "PASS " . count($cases) . " synthetic DEV boundary checks\n";
echo "NOT VERIFIED: Apache dedicated virtual host, HTTP login, DB, RBAC, CSRF or manifest pins\n";
