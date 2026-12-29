<?php
declare(strict_types=1);
// No DB, session or SMTP: explicit URL gateway and single ACL key contract.
$root = dirname(__DIR__);
require_once $root . '/app/IntranetPublicBoundary.php';
$acl = '/cursos-previ-inici-cursos-avisar-inici-cursos-pendents.php';
$clean = '/cursos/previ-inici-cursos/avisar-inici-cursos-pendents/';
$gateway = $root . '/public' . $acl;
$request = [
    'DOCUMENT_ROOT' => $root . '/public',
    'SCRIPT_FILENAME' => $gateway,
    'HTTP_HOST' => 'intranet-dev.prisma.cat',
    'HTTPS' => 'on',
];
$checks = [];
foreach ([$acl, $clean, rtrim($clean, '/'), $clean . '?x=1'] as $path) {
    $checks['allows ' . $path] = IntranetPublicBoundary::inspect($request + ['REQUEST_URI' => $path], $gateway) === null;
}
foreach ([$clean . 'unexpected', '/app/pages/avisos-cursos-pendents.php', '/cursos/previ-inici-cursos/estat-cursos/'] as $path) {
    $checks['denies ' . $path] = IntranetPublicBoundary::inspect($request + ['REQUEST_URI' => $path], $gateway) === 'PATH_ONLY';
}
$checks['wrong host denied'] = IntranetPublicBoundary::inspect(array_replace($request, ['HTTP_HOST' => 'intranet.prisma.cat', 'REQUEST_URI' => $clean]), $gateway) === 'HOST_ONLY';
$checks['http denied'] = IntranetPublicBoundary::inspect(array_replace($request, ['HTTPS' => 'off', 'SERVER_PORT' => '80', 'REQUEST_URI' => $clean]), $gateway) === 'HTTPS_REQUIRED';
$checks['wrong script denied'] = IntranetPublicBoundary::inspect(array_replace($request, ['SCRIPT_FILENAME' => $root . '/public/index.php', 'REQUEST_URI' => $clean]), $gateway) === 'SCRIPT_MISMATCH';
$htaccess = file_get_contents($root . '/public/.htaccess');
$access = file_get_contents($root . '/app/IntranetPendingNoticeAccess.php');
$home = file_get_contents($root . '/app/IntranetDevHome.php');
$menu = file_get_contents($root . '/app/ajax/menu.php');
$checks['one exact rewrite rule'] = substr_count($htaccess, 'RewriteRule ^cursos/previ-inici-cursos/avisar-inici-cursos-pendents/?$ cursos-previ-inici-cursos-avisar-inici-cursos-pendents.php [END,QSA]') === 1;
$checks['existing ACL key retained'] = str_contains($access, "public const ROUTE = '" . $clean . "';");
$checks['READ uses existing ACL'] = str_contains($access, 'LegacyInvoiceReadAuthorization::assertCanView($user, self::ROUTE)');
$checks['SEND uses existing ACL'] = str_contains($access, '$route = self::ROUTE;') && str_contains($access, 'SELECT ROLS_ENVIAR_MSG FROM apartats WHERE BINARY URL = BINARY ? LIMIT 2');
$routes = file_get_contents($root . '/app/IntranetNavigationRoutes.php');
$checks['shared menu route'] = str_contains($routes, "'" . $clean . "' => '" . basename($gateway) . "'")
    && str_contains($home, "'" . $clean . "' =>");
$checks['list ACL only'] = str_contains(file_get_contents($root.'/app/ajax/avisos-cursos-pendents-llistat.php'), 'IntranetPendingNoticeAccess::openList();');
foreach (['', '-esborrany', '-preparar', '-observacions'] as $suffix) {
    $source = file_get_contents($root.'/app/ajax/avisos-cursos-pendents'.$suffix.'.php');
    $checks['preview gate and POST '.$suffix] = str_contains($source, 'IntranetPendingNoticeAccess::open();')
        && str_contains($source, 'IntranetPendingNoticeAccess::assertPost(');
}
$failed = 0;
foreach ($checks as $name => $ok) {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    if (!$ok) ++$failed;
}
exit($failed === 0 ? 0 : 1);
