<?php

declare(strict_types=1);

/**
 * UC-058: the canonical outbox claim/cancel/complete helper methods must not
 * interpret PDO::ERRMODE_SILENT failures as a valid row, next attempt or write.
 *
 * Reflection exercises the real methods in NotificationOutboxDeliveryService.
 * No constructor, MySQL, SMTP, migrations, HTTP or fiscal mutations.
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 1
    || in_array(strtolower(trim((string) getenv('SIF_ENV'))), ['preproduction', 'production'], true)) {
    fwrite(STDERR, "UC-058 outbox PDO guard probe is only for local/DEV CLI\n");
    exit(2);
}

require dirname(__DIR__) . '/src/Service/NotificationOutboxDeliveryService.php';

use Prisma\Sif\Service\NotificationOutboxDeliveryService;

final class Uc058OutboxGuardProbePdo extends PDO
{
    public int $prepares = 0;
    public int $executes = 0;
    public function __construct(public string $scenario) {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->prepares;
        return $this->scenario === 'prepare_false'
            ? false : new Uc058OutboxGuardProbeStatement($this);
    }
}

final class Uc058OutboxGuardProbeStatement extends PDOStatement
{
    public function __construct(private Uc058OutboxGuardProbePdo $db) {}

    public function execute(?array $params = null): bool
    {
        ++$this->db->executes;
        return $this->db->scenario !== 'execute_false';
    }

    #[\ReturnTypeWillChange]
    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ) {
        return in_array($this->db->scenario, ['fetch_empty', 'fetch_error'], true)
            ? false : ['STATUS' => 'PENDING'];
    }

    public function errorCode(): ?string
    {
        return $this->db->scenario === 'fetch_error' ? 'HY000' : '02000';
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return match ($this->db->scenario) {
            'scalar_false' => false,
            'scalar_null' => null,
            'scalar_zero' => 0,
            'scalar_string_zero' => '0',
            'scalar_negative' => -1,
            'scalar_non_numeric' => 'not-a-number',
            'scalar_overflow' => '999999999999999999999',
            'scalar_leading_zero' => '0001',
            'scalar_one' => 1,
            'scalar_string_one' => '1',
            default => 2,
        };
    }

    public function rowCount(): int
    {
        return match ($this->db->scenario) {
            'row_zero' => 0,
            'row_two' => 2,
            default => 1,
        };
    }
}

$service = (new ReflectionClass(NotificationOutboxDeliveryService::class))
    ->newInstanceWithoutConstructor();
$checks = 0;

$probe = static function (string $method, string $scenario, bool $shouldThrow) use ($service, &$checks): mixed {
    $db = new Uc058OutboxGuardProbePdo($scenario);
    $error = null;
    $value = null;
    try {
        $value = (new ReflectionMethod(NotificationOutboxDeliveryService::class, $method))
            ->invoke($service, $db, 'SQL_PROBE', []);
    } catch (RuntimeException $e) {
        $error = $e;
    }
    if (($error !== null) !== $shouldThrow || $db->prepares !== 1
        || $db->executes !== ($scenario === 'prepare_false' ? 0 : 1)) {
        throw new RuntimeException('UC-058 unsafe outbox ' . $method . ' / ' . $scenario);
    }
    ++$checks;
    return $value;
};

foreach (['prepare_false', 'execute_false'] as $scenario) {
    $probe('one', $scenario, true);
    $probe('scalar', $scenario, true);
    $probe('execute', $scenario, true);
}

$row = $probe('one', 'valid', false);
if (!is_array($row) || ($row['STATUS'] ?? null) !== 'PENDING') {
    throw new RuntimeException('Valid notification row was rejected');
}
++$checks;
if ($probe('one', 'fetch_empty', false) !== null) {
    throw new RuntimeException('No-row SELECT must remain NOT_FOUND');
}
++$checks;
$probe('one', 'fetch_error', true);

foreach ([
    'scalar_false', 'scalar_null', 'scalar_zero', 'scalar_string_zero',
    'scalar_negative', 'scalar_non_numeric', 'scalar_overflow',
    'scalar_leading_zero',
] as $scenario) {
    $probe('scalar', $scenario, true);
}
if ($probe('scalar', 'scalar_one', false) !== 1
    || $probe('scalar', 'scalar_string_one', false) !== '1') {
    throw new RuntimeException('Valid outbox attempt number rejected');
}
++$checks;

foreach (['row_zero', 'row_two'] as $scenario) {
    $probe('execute', $scenario, true);
}
if ($probe('execute', 'row_one', false) !== null) {
    throw new RuntimeException('Acknowledged single-row outbox write should return void');
}
++$checks;

echo "UC-058 canonical outbox PDO guards: {$checks} PASS / 0 FAIL (fake PDO)\n";
