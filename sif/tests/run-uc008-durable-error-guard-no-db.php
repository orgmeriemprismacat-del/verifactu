<?php
declare(strict_types=1);

// UC-008 pure PHP policy checks; no HTTP/session, DB or external I/O.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\IncidentDurableRequestGuard;

$assertions = [];
$test = static function (string $name, callable $fn) use (&$assertions): void {
    $assertions[$name] = $fn;
};
$check = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};

$test('default OFF never treats legacy mutations as durable', function () use ($check): void {
    putenv('SIF_UC008_DURABLE_PREPARE_ENABLED');
    foreach (['prepare', 'prepared_status', 'assign', 'evidence', 'resolve', 'dismiss', 'reopen'] as $action) {
        $check(!IncidentDurableRequestGuard::isGuarded($action), 'unexpected guarded action');
    }
});
$test('exact opt-in only guards durable requests', function () use ($check): void {
    putenv('SIF_UC008_DURABLE_PREPARE_ENABLED=1');
    foreach (['prepare', 'prepared_status', 'assign', 'evidence', 'resolve', 'dismiss', 'reopen'] as $action) {
        $check(IncidentDurableRequestGuard::isGuarded($action), 'unguarded durable action ' . $action);
    }
    foreach (['logout', '', 'ASSIGN', 'unknown'] as $action) {
        $check(!IncidentDurableRequestGuard::isGuarded($action), 'overbroad guard ' . $action);
    }
});
$test('read-only UC-008 panel failures are redacted regardless of durable flag', function () use ($check): void {
    foreach (['0', '1', 'false', ''] as $flag) {
        putenv('SIF_UC008_DURABLE_PREPARE_ENABLED=' . $flag);
        foreach (['recover', 'view', 'summary', 'list'] as $action) {
            $check(IncidentDurableRequestGuard::isGuarded($action),
                'unprotected UC-008 read action ' . $action . ' flag=' . $flag);
        }
    }
});
$test('nonexact opt-in remains OFF', function () use ($check): void {
    foreach (['true', '01', '1 ', '0'] as $flag) {
        putenv('SIF_UC008_DURABLE_PREPARE_ENABLED=' . $flag);
        $check(!IncidentDurableRequestGuard::isGuarded('assign'), 'loose opt-in ' . $flag);
    }
});
foreach ([
    'pdo' => static fn (): Throwable => new PDOException('SELECT FROM secret_table WHERE PASSWORD=hidden'),
    'runtime' => static fn (): Throwable => new RuntimeException('mysql:host=secret-host; user=secret-user', 500),
    'error' => static fn (): Throwable => new Error('Internal stack trace leaked'),
    'app503' => static fn (): Throwable => SifException::unavailable('Private DSN/path details'),
] as $kind => $factory) {
    $test('sanitize confidential ' . $kind . ' error', function () use ($check, $factory): void {
        $original = $factory();
        $result = IncidentDurableRequestGuard::sanitize($original);
        $check($result instanceof SifException && $result->getCode() === 503,
            'expected standardized unavailability');
        $check($result->getMessage() === 'Durable incident command service unavailable',
            'untrusted text leaked');
        $check($result !== $original, 'exception was not replaced');
    });
}
foreach ([
    401 => static fn (): Throwable => SifException::unauthorized('No session'),
    403 => static fn (): Throwable => SifException::forbidden('Denied role'),
    404 => static fn (): Throwable => SifException::notFound('Missing incident'),
    409 => static fn (): Throwable => SifException::conflict('Prepared action already dispatched'),
    422 => static fn (): Throwable => SifException::validation('Invalid command identity'),
] as $status => $factory) {
    $test('preserve functional SIF denial ' . $status, function () use ($check, $factory): void {
        $original = $factory();
        $result = IncidentDurableRequestGuard::sanitize($original);
        $check($result === $original, 'functional denial was altered');
    });
}

$priorFlag = getenv('SIF_UC008_DURABLE_PREPARE_ENABLED');
$failures=0;
foreach ($assertions as $name => $fn) {
    try { $fn(); echo 'PASS ' . $name . PHP_EOL; }
    catch (Throwable $error) { $failures++; echo 'FAIL ' . $name . ': ' . $error->getMessage() . PHP_EOL; }
}
$priorFlag === false ? putenv('SIF_UC008_DURABLE_PREPARE_ENABLED')
    : putenv('SIF_UC008_DURABLE_PREPARE_ENABLED=' . $priorFlag);
echo count($assertions)-$failures, ' PASS / ', $failures, ' FAIL / ', count($assertions), ' cases', PHP_EOL;
exit($failures ? 1 : 0);
