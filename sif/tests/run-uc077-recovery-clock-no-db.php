<?php

declare(strict_types=1);

// Real processor and repository, fake PDO only. No SQL, configuration or SOAP.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Contract\AeatTransport;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\FiscalQueueRepository;
use Prisma\Sif\Service\FiscalQueueProcessor;

final class Uc077RecoveryStatement extends PDOStatement
{
    public function __construct(private Uc077RecoveryPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->db->executed[] = [$this->sql, $params];
        if ($this->db->clockThrows && str_starts_with($this->sql, 'SELECT DATE_SUB(')) {
            throw new PDOException('synthetic clock unavailable');
        }
        return true;
    }
    public function fetchColumn(int $column = 0): mixed { return $this->db->cutoff; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return []; }
    public function rowCount(): int { return 0; }
}
final class Uc077RecoveryPdo extends PDO
{
    public array $executed = [];
    public bool $active = false;
    public bool $committed = false;
    public bool $rolledBack = false;
    public function __construct(public mixed $cutoff = '2026-10-26 11:45:00', public bool $clockThrows = false) {}
    public function beginTransaction(): bool { $this->active = true; return true; }
    public function inTransaction(): bool { return $this->active; }
    public function commit(): bool { $this->committed = true; $this->active = false; return true; }
    public function rollBack(): bool { $this->rolledBack = true; $this->active = false; return true; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!$this->active) { throw new LogicException('Query outside transaction'); }
        if (!str_starts_with(ltrim($query), 'SELECT DATE_SUB(')
            && !str_starts_with(ltrim($query), 'SELECT ID, UUID_FACTURA')
            && !str_starts_with(ltrim($query), 'UPDATE fiscal_queue')) {
            throw new LogicException('Unexpected SQL in clock regression');
        }
        return new Uc077RecoveryStatement($this, $query);
    }
}
function uc077Processor(Uc077RecoveryPdo $db): FiscalQueueProcessor
{
    return new FiscalQueueProcessor(new TransactionRunner($db), new FiscalQueueRepository(),
        new class implements AeatTransport {
            public function send(array $fiscalPayload): array { throw new LogicException('SOAP forbidden'); }
        });
}
function uc077Assert(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}
$cases = [
    'runtime uses database clock and one cutoff for SELECT and UPDATE' => static function (): void {
        $db = new Uc077RecoveryPdo();
        uc077Assert(uc077Processor($db)->recoverStaleLocks(900) === 0, 'Empty recovery count');
        uc077Assert(count($db->executed) === 3, 'Expected clock, selection and update');
        uc077Assert($db->executed[0] === ['SELECT DATE_SUB(NOW(), INTERVAL ? SECOND)', [900]], 'Runtime clock must be MySQL');
        uc077Assert($db->executed[1][1] === [$db->cutoff], 'SELECT must bind database cutoff');
        uc077Assert($db->executed[2][1] === [$db->cutoff], 'UPDATE must reuse identical cutoff');
        uc077Assert(str_contains($db->executed[2][0], "STATUS = 'REVIEW'"), 'Recovery must retain REVIEW');
        uc077Assert($db->committed && !$db->active && !$db->rolledBack, 'Recovery commits atomically');
    },
    'default runtime ignores PHP timezone' => static function (): void {
        $previous = date_default_timezone_get();
        try {
            $logs = [];
            foreach (['UTC', 'Pacific/Honolulu', 'Europe/Madrid'] as $zone) {
                date_default_timezone_set($zone);
                $db = new Uc077RecoveryPdo();
                uc077Processor($db)->recoverStaleLocks(900);
                $logs[] = $db->executed;
            }
            uc077Assert($logs[0] === $logs[1] && $logs[1] === $logs[2], 'Timezone changed SQL or binds');
        } finally { date_default_timezone_set($previous); }
    },
    'injected instant converted by MySQL, independent of representation' => static function (): void {
        $logs = [];
        $instant = new DateTimeImmutable('2026-10-26T12:00:00Z');
        foreach (['UTC', 'Pacific/Honolulu'] as $zone) {
            $db = new Uc077RecoveryPdo();
            uc077Processor($db)->recoverStaleLocks(900, $instant->setTimezone(new DateTimeZone($zone)));
            uc077Assert($db->executed[0] === ['SELECT DATE_SUB(FROM_UNIXTIME(?), INTERVAL ? SECOND)', [1793016000, 900]], 'Clock override must be absolute');
            $logs[] = $db->executed;
        }
        uc077Assert($logs[0] === $logs[1], 'Clock override timezone changed recovery');
    },
    'minimum threshold rejected before transaction' => static function (): void {
        $db = new Uc077RecoveryPdo();
        try { uc077Processor($db)->recoverStaleLocks(59); throw new LogicException('Threshold accepted'); }
        catch (InvalidArgumentException) {}
        uc077Assert($db->executed === [] && !$db->active, 'Invalid threshold accessed DB');
    },
    'clock SQL failure rolls back before queue access' => static function (): void {
        $db = new Uc077RecoveryPdo(clockThrows: true);
        try { uc077Processor($db)->recoverStaleLocks(900); throw new LogicException('Clock failure accepted'); }
        catch (PDOException) {}
        uc077Assert(count($db->executed) === 1 && $db->rolledBack && !$db->committed, 'Clock failure did not stop queue access');
    },
];
$cases['PDO fractional zeros preserve one exact second-resolution cutoff'] = static function (): void {
    $db = new Uc077RecoveryPdo('2026-10-26 11:45:00.000000');
    uc077Processor($db)->recoverStaleLocks(900);
    uc077Assert($db->executed[1][1] === ['2026-10-26 11:45:00'], 'Selection must bind the same SQL instant');
    uc077Assert($db->executed[2][1] === ['2026-10-26 11:45:00'], 'Update must reuse the same canonical cutoff');
};
$cases['non-zero unsupported clock precision is never silently truncated'] = static function (): void {
    $db = new Uc077RecoveryPdo('2026-10-26 11:45:00.000001');
    try { uc077Processor($db)->recoverStaleLocks(900); throw new LogicException('Precision was silently discarded'); }
    catch (RuntimeException $error) {
        uc077Assert($error->getMessage() === 'AEAT stale recovery database clock is unavailable.', 'Unexpected precision error');
    }
    uc077Assert(count($db->executed) === 1 && $db->rolledBack, 'Unsupported precision accessed the queue');
};
foreach ([false, null, '', 'invalid', 123] as $index => $cutoff) {
    $cases['invalid clock value ' . $index . ' fails closed before queue access'] = static function () use ($cutoff): void {
        $db = new Uc077RecoveryPdo($cutoff);
        try { uc077Processor($db)->recoverStaleLocks(900); throw new LogicException('Invalid clock accepted'); }
        catch (RuntimeException $error) {
            uc077Assert($error->getMessage() === 'AEAT stale recovery database clock is unavailable.', 'Unexpected error');
        }
        uc077Assert(count($db->executed) === 1 && $db->rolledBack && !$db->committed, 'Invalid clock accessed queue');
    };
}
$failed = 0;
foreach ($cases as $name => $test) {
    try { $test(); echo '[PASS] UC077 ' . $name . PHP_EOL; }
    catch (Throwable $error) { ++$failed; fwrite(STDERR, '[FAIL] UC077 ' . $name . ': ' . $error->getMessage() . PHP_EOL); }
}
exit($failed === 0 ? 0 : 1);
