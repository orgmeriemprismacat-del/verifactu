<?php

declare(strict_types=1);

/**
 * UC-058/111: a silent journal membership SELECT must never make a
 * journal-bound notice eligible for a generic outbox claim.
 *
 * Real UC-111 gate, fake PDO. No journal writes, SMTP, MySQL, HTTP or payments.
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 1
    || in_array(strtolower(trim((string) getenv('SIF_ENV'))), ['preproduction', 'production'], true)) {
    fwrite(STDERR, "UC-058/111 membership probe is local CLI-only\n");
    exit(2);
}

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\NoviceSecretaryOutboxDeliveryGate;

final class Uc058JournalMemberProbePdo extends PDO
{
    public int $prepares = 0;
    public int $executes = 0;
    public int $fetches = 0;
    public function __construct(public string $scenario) {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->prepares;
        if (!str_contains($query, 'FROM novice_secretary_decision_journal')) {
            throw new RuntimeException('Unexpected UC-111 query');
        }
        if ($this->scenario === 'prepare_false') {
            return false;
        }
        if (str_starts_with($this->scenario, 'pdo_exception_')) {
            $missing = $this->scenario !== 'pdo_exception_other';
            $exception = new PDOException('Synthetic journal failure');
            // PDO itself creates SQLSTATE codes as strings; PHP userland's
            // Exception constructor only accepts an integer code.
            (new ReflectionProperty(Exception::class, 'code'))
                ->setValue($exception, $missing ? '42S02' : 'HY000');
            $exception->errorInfo = [$missing ? '42S02' : 'HY000',
                $this->scenario === 'pdo_exception_missing_table' ? 1146 : 1064,
                'Synthetic only'];
            throw $exception;
        }
        return new Uc058JournalMemberProbeStatement($this);
    }
}

final class Uc058JournalMemberProbeStatement extends PDOStatement
{
    public function __construct(private Uc058JournalMemberProbePdo $db) {}

    public function execute(?array $params = null): bool
    {
        ++$this->db->executes;
        if ($params !== [
            '12345678-1234-4234-8234-123456789abc',
            '12345678-1234-4234-8234-123456789abc',
        ]) {
            throw new RuntimeException('Journal identity was not scoped to the same UUID');
        }
        return $this->db->scenario !== 'execute_false';
    }

    public function fetchColumn(int $column = 0): mixed
    {
        ++$this->db->fetches;
        return $this->db->scenario === 'bound'
            ? '12345678-1234-4234-8234-123456789abc'
            : false;
    }

    public function errorCode(): ?string
    {
        return match ($this->db->scenario) {
            'fetch_error' => 'HY000',
            'empty_02000' => '02000',
            default => '00000',
        };
    }
}

$gate = new NoviceSecretaryOutboxDeliveryGate();
$uuid = '12345678-1234-4234-8234-123456789abc';
$cases = [
    'prepare_false' => 'UNAVAILABLE',
    'execute_false' => 'UNAVAILABLE',
    'fetch_error' => 'UNAVAILABLE',
    'empty_00000' => 'ABSENT',
    'empty_02000' => 'ABSENT',
    'bound' => 'BOUND',
    'pdo_exception_missing_table' => 'ABSENT',
    'pdo_exception_wrong_errno' => 'UNAVAILABLE',
    'pdo_exception_other' => 'UNAVAILABLE',
];
$assertions = 0;
foreach ($cases as $scenario => $expected) {
    $db = new Uc058JournalMemberProbePdo($scenario);
    $actual = null;
    try {
        $present = $gate->hasJournalBinding($db, $uuid);
        $actual = $present ? 'BOUND' : 'ABSENT';
    } catch (SifException $error) {
        if ($error->getCode() !== 503) {
            throw new RuntimeException('Wrong journal membership error status: ' . $scenario);
        }
        $actual = 'UNAVAILABLE';
    }
    if ($actual !== $expected || $db->prepares !== 1
        || ($scenario === 'prepare_false' && $db->executes !== 0)
        || ($scenario === 'execute_false' && $db->fetches !== 0)) {
        throw new RuntimeException('Unsafe journal membership lookup: ' . $scenario);
    }
    ++$assertions;
}

echo "UC-058/111 journal membership: {$assertions} PASS / 0 FAIL (fake PDO)\n";
