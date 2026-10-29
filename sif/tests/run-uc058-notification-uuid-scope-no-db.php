<?php

declare(strict_types=1);

/**
 * UC-058: private SMTP worker and runner must reject a malformed outbox UUID
 * before any database, retry or operator-reconciliation action. No DB/SMTP.
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 1) {
    fwrite(STDERR, "UC-058 notification UUID contract is CLI only\n");
    exit(2);
}

$root = dirname(__DIR__);
$workerFile = $root . '/src/Service/PrivatePaymentNotificationWorker.php';
$runnerFile = $root . '/scripts/run-payment-notifications.php';
$workerSource = file_get_contents($workerFile);
$runnerSource = file_get_contents($runnerFile);
if (!is_string($workerSource) || !is_string($runnerSource)) {
    throw new RuntimeException('UC-058 notification UUID runtime is missing');
}
token_get_all($workerSource, TOKEN_PARSE);
token_get_all($runnerSource, TOKEN_PARSE);
require_once $workerFile;

use Prisma\Sif\Service\PrivatePaymentNotificationWorker;

$assertions = 0;
$valid = [
    'b7ba29c2-aae7-43e3-ae59-073912575b15',
    'B7BA29C2-AAE7-43E3-AE59-073912575B15',
    '12345678-1234-1234-8234-123456789abc',
    '12345678-1234-5234-b234-123456789abc',
];
$invalid = [
    '',
    '------------------------------------',
    '12345678123412348234123456789abc',
    '12345678-12341234-8234-123456789abc',
    '12345678-1234-1234-8234-123456789abc-extra',
    ' 12345678-1234-1234-8234-123456789abc',
    '12345678-1234-1234-8234-123456789abc ',
    '12345678-1234-1234-8234-123456789abc' . "\n",
    '12345678-1234-0234-8234-123456789abc',
    '12345678-1234-6234-8234-123456789abc',
    '12345678-1234-1234-7234-123456789abc',
    '12345678-1234-1234-c234-123456789abc',
    '12345678-1234-1234-8234-123456789abz',
];
foreach ($valid as $uuid) {
    if (!PrivatePaymentNotificationWorker::validNotificationUuid($uuid)) {
        throw new RuntimeException('Valid outbox UUID rejected');
    }
    ++$assertions;
}
foreach ($invalid as $uuid) {
    if (PrivatePaymentNotificationWorker::validNotificationUuid($uuid)) {
        throw new RuntimeException('Malformed outbox UUID accepted');
    }
    ++$assertions;
}

// The runner exposes three different actions on an outbox identity: send,
// manual retry before transport and reconciliation after provider acceptance.
// Every scope uses the SAME worker predicate before opening a DB connection.
// Reconciliation validates both the notice UUID and its attempt UUID.
if (substr_count($runnerSource, 'PrivatePaymentNotificationWorker::validNotificationUuid(') !== 4) {
    throw new RuntimeException('UC-058 runner does not guard all three entrypoints and the reconciliation attempt UUID');
}
++$assertions;
$scopeStart = strpos($runnerSource, 'if ($limit < 1 || $limit > 100');
$createDb = strpos($runnerSource, 'ConnectionFactory::make(', $scopeStart === false ? 0 : $scopeStart);
if ($scopeStart === false || $createDb === false
    || $scopeStart >= $createDb || !str_contains(
        substr($runnerSource, $scopeStart, $createDb - $scopeStart),
        'PrivatePaymentNotificationWorker::validNotificationUuid('
    )) {
    throw new RuntimeException('UC-058 runner validates UUID too late');
}
++$assertions;
$guardCall = strpos($workerSource, 'if (!self::validNotificationUuid($uuid))');
$firstQuery = strpos($workerSource, '$statement = $sif->prepare(', $guardCall === false ? 0 : $guardCall);
if ($guardCall === false || $firstQuery === false || $guardCall >= $firstQuery) {
    throw new RuntimeException('UC-058 private worker queries before UUID validation');
}
++$assertions;

// A real-send request with no transport must be rejected BEFORE its first
// source SELECT, composer preview or delivery claim, even if preview would
// itself throw. Otherwise a missing SMTP setup can mark outbox FAILED.
$transportAt = strpos($workerSource, 'if ($sendReal && $this->transport === null)',
    $guardCall === false ? 0 : $guardCall);
if ($transportAt === false || !($guardCall < $transportAt && $transportAt < $firstQuery)) {
    throw new RuntimeException('UC-058 transport guard must precede all worker I/O');
}
++$assertions;

$batchEntry = strpos($workerSource, 'public function runBatch(');
$batchGuard = strpos($workerSource, 'if ($sendReal && $this->transport === null)', $batchEntry === false ? 0 : $batchEntry);
$batchSelect = strpos($workerSource, '$query = $sif->prepare(', $batchEntry === false ? 0 : $batchEntry);
if ($batchEntry === false || $batchGuard === false || $batchSelect === false
    || !($batchEntry < $batchGuard && $batchGuard < $batchSelect)) {
    throw new RuntimeException('Batch real SMTP transport guard must precede SELECT');
}
++$assertions;

// Verify a malformed UUID is blocked before even a synthetic PDO prepare.
// Do not construct transports or delivery-service objects in this test.
final class Uc058UuidGuardProbePdo extends PDO
{
    public int $queries = 0;
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->queries;
        throw new RuntimeException('Untrusted notification UUID reached PDO');
    }
}
$worker = (new ReflectionClass(PrivatePaymentNotificationWorker::class))
    ->newInstanceWithoutConstructor();
$sif = new Uc058UuidGuardProbePdo();
$legacy = new Uc058UuidGuardProbePdo();
foreach ($invalid as $uuid) {
    $blocked = false;
    try {
        $worker->processOne($sif, $legacy, $uuid, '', false);
    } catch (InvalidArgumentException) {
        $blocked = true;
    }
    if (!$blocked || $sif->queries !== 0 || $legacy->queries !== 0) {
        throw new RuntimeException('Malformed UC-058 UUID was not rejected before PDO');
    }
    ++$assertions;
}

// Reflection-only construction avoids creating a real connection or email
// transport while exercising the method entrypoint unchanged.
$transport = new ReflectionProperty(PrivatePaymentNotificationWorker::class, 'transport');
$transport->setValue($worker, null);
$blockedTransport = false;
try {
    $worker->processOne($sif, $legacy, $valid[0], '', true);
} catch (LogicException $error) {
    $blockedTransport = str_contains($error->getMessage(), 'no configured transport');
}
if (!$blockedTransport || $sif->queries !== 0 || $legacy->queries !== 0) {
    throw new RuntimeException('Missing transport must not reach SELECT/claim');
}
++$assertions;
$blockedBatch = false;
try {
    $worker->runBatch($sif, $legacy, '', 25, true);
} catch (LogicException $error) {
    $blockedBatch = str_contains($error->getMessage(), 'no configured transport');
}
if (!$blockedBatch || $sif->queries !== 0 || $legacy->queries !== 0) {
    throw new RuntimeException('Missing batch transport must not enumerate outbox');
}
++$assertions;

echo "UC-058 notification UUID and SMTP scope: {$assertions} PASS / 0 FAIL (no DB/SMTP)\n";
