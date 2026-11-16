<?php

declare(strict_types=1);

/**
 * No-DB test: an explicitly configured authenticated INTRA actor can read
 * incidents, but cannot open/assign/resolve without the established roles.
 * Run: php sif/tests/run-aeat-incident-viewer-access-no-db.php
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\IncidentActionRepository;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Service\IncidentLifecycleService;

final class IncidentViewerNoDbPdo extends PDO
{
    public function __construct() {}
}

$pdo = new IncidentViewerNoDbPdo();
$service = new IncidentLifecycleService(
    $pdo, new TransactionRunner($pdo), new IncidentRepository(),
    new IncidentActionRepository(),
    ['ADMIN'], ['MANAGE'], null, null, false, ['pablo_login']
);
$reflection = new ReflectionClass($service);
$read = $reflection->getMethod('assertRead');
$manage = $reflection->getMethod('assertManage');
$pass = 0;
$fail = 0;
$test = static function (string $label, callable $run, bool $expectedAllowed) use (&$pass, &$fail): void {
    $allowed = false;
    try {
        $run();
        $allowed = true;
    } catch (Throwable) {
        $allowed = false;
    }
    if ($allowed === $expectedAllowed) {
        ++$pass;
        echo '[PASS] ' . $label . PHP_EOL;
    } else {
        ++$fail;
        echo '[FAIL] ' . $label . PHP_EOL;
    }
};
$viewer = ['actor_id' => 'pablo_login', 'roles' => ['VIEWER']];
$test('signed configured actor can read', static fn() => $read->invoke($service, $viewer), true);
$test('configured actor cannot manage', static fn() => $manage->invoke($service, $viewer), false);
$test('other actor with same role cannot read',
    static fn() => $read->invoke($service, ['actor_id' => 'another', 'roles' => ['VIEWER']]), false);
$test('missing authenticated roles cannot read',
    static fn() => $read->invoke($service, ['actor_id' => 'pablo_login', 'roles' => []]), false);
$test('normal administrator role remains authorized',
    static fn() => $read->invoke($service, ['actor_id' => 'administrator', 'roles' => ['ADMIN']]), true);
$test('manager role remains authorized',
    static fn() => $manage->invoke($service, ['actor_id' => 'manager', 'roles' => ['MANAGE']]), true);
echo "$pass passed, $fail failed" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
