<?php

// Pure tests; no server, MySQL or configured secrets required.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\DashboardAuthorizationPolicy;

$policy = new DashboardAuthorizationPolicy();
$checks = 0;

$expectForbidden = static function (callable $action) use (&$checks): void {
    try {
        $action();
    } catch (SifException $e) {
        if ((int) $e->getCode() !== 403 && (int) $e->getCode() !== 401) {
            throw new RuntimeException('Unexpected access denial code');
        }
        ++$checks;
        return;
    }
    throw new RuntimeException('Access was unexpectedly permitted');
};

$expectForbidden(static fn () => $policy->assertAllowed(
    ['actor_id' => 'U1', 'roles' => ['SIF_ADMIN']], []
));
$expectForbidden(static fn () => $policy->assertAllowed(
    ['actor_id' => 'U1', 'roles' => ['STUDENT']], ['SIF_ADMIN']
));
$expectForbidden(static fn () => $policy->assertAllowed(
    ['actor_id' => '', 'roles' => ['SIF_ADMIN']], ['SIF_ADMIN']
));

$policy->assertAllowed(
    ['actor_id' => 'U1', 'roles' => ['sif_admin']], ['SIF_ADMIN']
);
++$checks;
if ($policy->roles(['admin', 'ADMIN', '', "role\nother"]) !== ['ADMIN']) {
    throw new RuntimeException('Unexpected role normalization');
}
++$checks;

foreach ([
    'Prisma\\Sif\\Repository\\DashboardMetricsRepository',
    'Prisma\\Sif\\Service\\DashboardNotificationService',
    'Prisma\\Sif\\Service\\DashboardAuthorizationPolicy',
] as $class) {
    if (!class_exists($class)) {
        throw new RuntimeException('Missing dashboard class ' . $class);
    }
    ++$checks;
}

$root = dirname(__DIR__);
$manual = file_get_contents($root . '/../documentacio/05-bases-de-dades/sif_dev_panell_dashboard_additiu_2026-10-11.sql');
$migration = file_get_contents($root . '/database/migrations/2026_10_11_000001_add_sif_panel_dashboard.sql');
if (!is_string($manual) || !is_string($migration)) {
    throw new RuntimeException('Dashboard SQL files not found');
}
if (preg_match('/\\bCHECK\\s*\\(/i', $manual)) {
    throw new RuntimeException('Manual phpMyAdmin script must not depend on CHECK');
}
if (substr_count($manual, 'CREATE TABLE IF NOT EXISTS') !== 5
    || substr_count($migration, 'CREATE TABLE IF NOT EXISTS') !== 5) {
    throw new RuntimeException('Dashboard SQL must contain exactly five tables');
}
++$checks;

echo 'Dashboard pure contract checks PASS: ' . $checks . PHP_EOL;
