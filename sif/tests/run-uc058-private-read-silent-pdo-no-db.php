<?php

declare(strict_types=1);

/**
 * UC-058: a failed PDO selection must never look like an empty batch or
 * a missing notification. Exercises the real worker in DRY_RUN for SELECT,
 * and with fake never-send dependencies for WAIT_DOCUMENT UPDATE errors.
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
require_once dirname(__DIR__) . '/src/Service/NotificationMailTransportInterface.php';

// Override only the typed dependencies of the worker inside this new isolated
// PHP process. We never instantiate real PHPMailer, outbox claim or composer.
final class Uc058WaitDocumentComposer
{
    public int $previews = 0;
    public function prepare(PDO $sif, PDO $legacy, array $row, string $root): array
    {
        ++$this->previews;
        return ['ready' => false, 'reason' => 'WAIT_DOCUMENT'];
    }
}
final class Uc058NeverClaimDelivery
{
    public int $claims = 0;
    public function claim(PDO $db, string $uuid): array
    {
        ++$this->claims;
        throw new RuntimeException('WAIT_DOCUMENT is not allowed to claim');
    }
}
final class Uc058NeverSendTransport implements \Prisma\Sif\Service\NotificationMailTransportInterface
{
    public int $sendCalls = 0;
    public function send(array $message, string $messageKey): string
    {
        ++$this->sendCalls;
        throw new RuntimeException('WAIT_DOCUMENT is not allowed to call SMTP');
    }
}
if (!class_alias(Uc058WaitDocumentComposer::class, 'Prisma\\Sif\\Service\\NotificationMailComposer')
    || !class_alias(Uc058NeverClaimDelivery::class, 'Prisma\\Sif\\Service\\NotificationOutboxDeliveryService')) {
    throw new RuntimeException('UC-058 fake delivery collaborators could not be installed');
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
        if ($this->scenario === 'postpone_prepare_false'
            && str_contains($query, 'UPDATE notification_outbox')) {
            return false;
        }
        if (str_ends_with($this->scenario, '_prepare_false')
            && $this->scenario !== 'postpone_prepare_false') {
            return false;
        }
        return new Uc058PrivateSelectProbeStatement($this, $query);
    }
}

final class Uc058PrivateSelectProbeStatement extends PDOStatement
{
    public function __construct(
        private Uc058PrivateSelectProbePdo $pdo,
        private string $query
    ) {}

    public function execute(?array $params = null): bool
    {
        ++$this->pdo->executions;
        if ($this->pdo->scenario === 'postpone_execute_false'
            && str_contains($this->query, 'UPDATE notification_outbox')) {
            return false;
        }
        return !str_ends_with($this->pdo->scenario, '_execute_false')
            || $this->pdo->scenario === 'postpone_execute_false';
    }

    #[\ReturnTypeWillChange]
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args)
    {
        if ($this->pdo->scenario === 'batch_fetch_false') {
            return false;
        }
        // Simulate a driver returning an empty result despite SQL failure.
        return [];
    }

    #[\ReturnTypeWillChange]
    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ) {
        if (str_starts_with($this->pdo->scenario, 'postpone_')) {
            return [
                'UUID_NOTIFICATION' => 'b7ba29c2-aae7-43e3-ae59-073912575b15',
                'STATUS' => 'PENDING',
                'TEMPLATE_CODE' => 'PACK_PAYMENT_CONFIRMED',
                'NEXT_ATTEMPT_AT' => null,
            ];
        }
        return false; // legitimate zero matching rows after a successful SELECT
    }

    public function errorCode(): ?string
    {
        return in_array($this->pdo->scenario,
            ['batch_fetch_sql_error', 'single_fetch_sql_error'], true)
            ? 'HY000' : '00000';
    }

    public function rowCount(): int
    {
        return $this->pdo->scenario === 'postpone_rowcount_zero'
            && str_contains($this->query, 'UPDATE notification_outbox') ? 0 : 1;
    }
}

// No constructor: no real NotificationMailComposer, transport or delivery
// service is created. Every tested case ends before any of those dependencies.
$worker = (new ReflectionClass(PrivatePaymentNotificationWorker::class))
    ->newInstanceWithoutConstructor();
$uuid = 'b7ba29c2-aae7-43e3-ae59-073912575b15';
$checks = 0;

foreach (['batch_prepare_false', 'batch_execute_false', 'batch_fetch_false', 'batch_fetch_sql_error'] as $scenario) {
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

foreach (['single_prepare_false', 'single_execute_false', 'single_fetch_sql_error'] as $scenario) {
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

// A pending PDF postponement remains strictly preclaim. Simulate the two
// failure modes with actual worker source but no real SMTP/claim facilities.
foreach (['postpone_prepare_false', 'postpone_execute_false', 'postpone_rowcount_zero', 'postpone_success'] as $scenario) {
    $db = new Uc058PrivateSelectProbePdo($scenario);
    $web = new Uc058PrivateSelectProbePdo('forbidden');
    $composer = new Uc058WaitDocumentComposer();
    $delivery = new Uc058NeverClaimDelivery();
    $transport = new Uc058NeverSendTransport();
    $configured = new PrivatePaymentNotificationWorker($delivery, $composer, $transport);
    $failed = false;
    $result = null;
    try {
        $result = $configured->processOne($db, $web, $uuid, '', true);
    } catch (RuntimeException) {
        $failed = true;
    }
    if ($failed !== ($scenario !== 'postpone_success')
        || $db->queries !== 2
        || $web->queries !== 0
        || $composer->previews !== 1
        || $delivery->claims !== 0
        || $transport->sendCalls !== 0) {
        throw new RuntimeException('Unsafe WAIT_DOCUMENT postponement: ' . $scenario);
    }
    if ($scenario === 'postpone_success'
        && (($result['status'] ?? null) !== 'WAIT_DOCUMENT'
            || ($result['sent'] ?? null) !== false)) {
        throw new RuntimeException('Confirmed WAIT_DOCUMENT does not retain safe state');
    }
    ++$checks;
}

echo "UC-058 private PDO selection: {$checks} PASS / 0 FAIL (fake PDO, no SMTP)\n";
