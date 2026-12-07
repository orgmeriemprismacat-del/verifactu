<?php

declare(strict_types=1);

// Regression of the real recovery method. PDO stops at the first clock SELECT bind;
// no SQL, queue mutation, network or remote transport can execute.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Contract\AeatTransport;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\FiscalQueueRepository;
use Prisma\Sif\Service\FiscalQueueProcessor;

final class Uc054ClockProbeStopped extends RuntimeException {}
final class Uc054ClockStatement extends PDOStatement
{
    public function __construct(private Uc054ClockPdo $owner) {}
    public function execute(?array $params = null): bool
    {
        $this->owner->parameters = $params;
        throw new Uc054ClockProbeStopped();
    }
}
final class Uc054ClockPdo extends PDO
{
    public ?array $parameters = null;
    public string $sql = '';
    private bool $transaction = false;
    public function __construct() {}
    public function beginTransaction(): bool { return $this->transaction = true; }
    public function inTransaction(): bool { return $this->transaction; }
    public function rollBack(): bool { $this->transaction = false; return true; }
    public function commit(): bool { throw new LogicException('Probe must stop before commit'); }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_starts_with(ltrim($query), 'SELECT DATE_SUB(')
            && !str_starts_with(ltrim($query), 'SELECT ID, UUID_FACTURA')) {
            throw new LogicException('Unexpected SQL before recovery SELECT');
        }
        $this->sql = $query;
        return new Uc054ClockStatement($this);
    }
}
$transport = new class implements AeatTransport {
    public function send(array $fiscalPayload): array { throw new LogicException('Transport forbidden'); }
};
$instant = new DateTimeImmutable('2026-10-26T12:00:00+00:00');
$observations = [];
foreach (['UTC', 'Pacific/Honolulu'] as $zone) {
    $db = new Uc054ClockPdo();
    $processor = new FiscalQueueProcessor(new TransactionRunner($db), new FiscalQueueRepository(), $transport);
    try {
        $processor->recoverStaleLocks(900, $instant->setTimezone(new DateTimeZone($zone)));
        throw new LogicException('Recovery did not reach probe');
    } catch (Uc054ClockProbeStopped) {
        $observations[$zone] = ['sql' => $db->sql, 'parameters' => $db->parameters];
    }
}
$pass = $observations['UTC'] === $observations['Pacific/Honolulu'];
echo json_encode(['test' => 'same_instant_same_recovery_cutoff',
    'status' => $pass ? 'PASS' : 'FAIL', 'observations' => $observations,
    'limit' => 'Real PHP method with PDO double; no MySQL clock or SQL execution.'],
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($pass ? 0 : 1);
