<?php
declare(strict_types=1);
// Offline route boundary test; no server, credentials or database needed.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/app/IntranetAccessManagerRoute.php';
require_once dirname(__DIR__) . '/app/IntranetPublicBoundary.php';

$check = static function (bool $ok, string $name): void {
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $name . "\n");
        exit(1);
    }
};

$canonical = '/developer/gestionar-accessos/';
$previousCanonical = '/superadministracio/gestionar-accessos/';
$legacy = '/gestionar-accessos.php';
$check(IntranetAccessManagerRoute::CANONICAL === $canonical, 'canonical path');
$check(IntranetAccessManagerRoute::LEGACY === $legacy, 'old PHP path recognized');
$check(IntranetAccessManagerRoute::PREVIOUS_CANONICAL === $previousCanonical,
    'previous top-level route recognized');
$check(IntranetAccessManagerRoute::isProtected($canonical), 'canonical is protected');
$check(IntranetAccessManagerRoute::isProtected($legacy), 'legacy is protected');
$check(IntranetAccessManagerRoute::isProtected($previousCanonical), 'previous route stays protected');
foreach (['/admin/', '/superadministracio/', '/gestionar-accessos/', '/developer/gestionar-accessos/extra'] as $bad) {
    $check(!IntranetAccessManagerRoute::isProtected($bad), 'unexpected protected route ' . $bad);
}

$public = realpath(dirname(__DIR__) . '/public');
$gateway = realpath(dirname(__DIR__) . '/public/gestionar-accessos.php');
$check(is_string($public) && is_string($gateway), 'gateway must exist');
$base = [
    'DOCUMENT_ROOT' => $public,
    'SCRIPT_FILENAME' => $gateway,
    'HTTP_HOST' => 'intranet-dev.prisma.cat',
    'HTTPS' => 'on',
    'SERVER_PORT' => '443',
    'REQUEST_URI' => $canonical,
];
$check(IntranetPublicBoundary::inspect($base, $gateway) === null, 'clean route allowed');
$check(IntranetPublicBoundary::inspect(array_replace($base,
    ['REQUEST_URI'=>'/developer/gestionar-accessos']), $gateway) === null,
    'clean route without trailing slash allowed');
$check(IntranetPublicBoundary::inspect(array_replace($base,
    ['REQUEST_URI'=>$legacy]), $gateway) === null, 'legacy GET redirect remains valid');
$check(IntranetPublicBoundary::inspect(array_replace($base,
    ['REQUEST_URI'=>$previousCanonical]), $gateway) === null,
    'previous clean URL redirect remains valid');
$check(IntranetPublicBoundary::inspect(array_replace($base,
    ['REQUEST_URI'=>'/superadministracio/gestionar-accessos/extra']), $gateway) === 'PATH_ONLY',
    'no wildcard route');
$check(IntranetPublicBoundary::inspect(array_replace($base,
    ['HTTP_HOST'=>'intranet.prisma.cat']), $gateway) === 'HOST_ONLY',
    'only DEV host');
$check(IntranetPublicBoundary::inspect(array_replace($base,
    ['HTTPS'=>'off','SERVER_PORT'=>'80']), $gateway) === 'HTTPS_REQUIRED',
    'HTTPS required');

echo "PASS SUPERADMIN clean URL and exact gateway restrictions\n";
