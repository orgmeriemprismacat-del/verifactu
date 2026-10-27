<?php

declare(strict_types=1);

/**
 * UC-058: a failed PDO selection must never look like an empty batch or
 * a missing notification. Exercises the real private worker in DRY_RUN only.
 * No real PDO, SMTP, outbox claim, payment, DDL or HTTP.
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 1
    || in_array(strtolower(trim((string) getenv('SIF_ENV'))), ['preproduction', 'production'], true)) {
    fwrite(STDERR, "UC-058 private selection regression is local CLI-only\n");
    exit(2);
}

$source = dirname(__DIR__) . '/src/Service/PrivatePaymentNotificationWorker.php';
if (!is_file($source)) {
    throw new RuntimeException('UC-058 private notification worker is unavailable');
}
require_once $source;

use Prisma\Sif\Service\PrivatePaymentNotificationWorker;

final class Uc058PrivateSelectProbePdo extends PDO
{
    public int $queries = 0;
    public int $executions = 0;
    public function __construct(public string $scenario) {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->queries;
        if (str_ends_with($this->scenario, '_prepare_false')) {
            return false;
        }
        return new Uc058PrivateSelectProbeStatement($this);
    }
}

final class Uc058PrivateSelectProbeStatement extends PDOStatement
{
    public function __construct(private Uc058PrivateSelectProbePdo $pdo) {}

    public function execute(?array $params = null): bool
    {
        ++$this->pdo->executions;
        return !str_ends_with($this->pdo->scenario, '_execute_false');
    }

    #[\ReturnTypeWillChange]
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args)
    {
        if ($this->pdo->scenario === 'batch_fetch_false') {
            return false;
        }
        return [];
    }

    #[\ReturnTypeWillChange]
    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ) {
        return false; // legitimate zero matching rows after a successful SELECT
    }
}

// No constructor: no real NotificationMailComposer, transport or delivery
// service is created. Every tested case ends before any of those dependencies.
$worker = (new ReflectionClass(PrivatePaymentNotificationWorker::class))
    ->newInstanceWithoutConstructor();
$uuid = 'b7ba29c2-aae7-43e3-ae59-073912575b15';
$checks = 0;

foreach (['batch_prepare_false', 'batch_execute_false', 'batch_fetch_false'] as $scenario) {
    $sif = new Uc058PrivateSelectProbePdo($scenario);
    $web = new Uc058PrivateSelectProbePdo('forbidden');
    $blocked = false;
    try {
        $worker->runBatch($sif, $web, '', 25, false);
    } catch (RuntimeException) {
        $blocked = true;
    }
    if (!$blocked || $sif->queries !== 1 || $web->queries !== 0) {
        throw new RuntimeException('A failed batch SELECT was reported as empty: ' . $scenario);
    }
    ++$checks;
}

foreach (['single_prepare_false', 'single_execute_false'] as $scenario) {
    $sif = new Uc058PrivateSelectProbePdo($scenario);
    $web = new Uc058PrivateSelectProbePdo('forbidden');
    $blocked = false;
    try {
        $worker->processOne($sif, $web, $uuid, '', false);
    } catch (RuntimeException) {
        $blocked = true;
    }
    if (!$blocked || $sif->queries !== 1 || $web->queries !== 0) {
        throw new RuntimeException('Failed UUID SELECT was reported as NOT_FOUND: ' . $scenario);
    }
    ++$checks;
}

$empty = new Uc058PrivateSelectProbePdo('empty');
$web = new Uc058PrivateSelectProbePdo('forbidden');
if ($worker->runBatch($empty, $web, '', 25, false) !== []
    || $empty->queries !== 1 || $web->queries !== 0) {
    throw new RuntimeException('Genuine empty batch no longer works');
}
++$checks;

$missing = new Uc058PrivateSelectProbePdo('single_missing');
$result = $worker->processOne($missing, $web, $uuid, '', false);
if (($result['status'] ?? '') !== 'NOT_FOUND'
    || $missing->queries !== 1 || $web->queries !== 0) {
    throw new RuntimeException('Genuine missing UUID no longer returns NOT_FOUND');
}
++$checks;

$invalid = new Uc058PrivateSelectProbePdo('forbidden');
try {
    $worker->processOne($invalid, $web, 'not-a-uuid', '', false);
    throw new RuntimeException('Malformed UUID was accepted');
} catch (InvalidArgumentException) {
    if ($invalid->queries !== 0 || $web->queries !== 0) {
        throw new RuntimeException('Malformed UUID reached the database');
    }
}
++$checks;

// This write occurs only in the WAIT_DOCUMENT preparer branch. A silent
// UPDATE must not be returned as though postponement succeeded.
$workerCode = file_get_contents($source);
if (!is_string($workerCode)
    || !str_contains($workerCode, "throw new \\RuntimeException('Notification document postponement failed')")) {
    throw new RuntimeException('UC-058 WAIT_DOCUMENT postpone must fail closed');
}
++$checks;

echo "UC-058 private PDO selection: {$checks} PASS / 0 FAIL (fake PDO, no SMTP)\n";
