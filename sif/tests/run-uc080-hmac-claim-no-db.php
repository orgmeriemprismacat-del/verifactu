<?php

declare(strict_types=1);

// UC-080: the HMAC replay claim must persist even with PDO ERRMODE_SILENT.
// Synthetic PDO only: no network, DB, filesystem writes or real secrets.
if (PHP_SAPI !== 'cli') {
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InternalApiRequestRepository;

final class Uc080ClaimPdo extends PDO
{
    public string $failure = '';
    public array $claims = [];
    public int $prepares = 0;
    public bool $transactionActive = false;
    public bool $transactionBeginsOnInsert = false;

    public function __construct()
    {
    }

    public function inTransaction(): bool
    {
        return $this->transactionActive;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->prepares;
        if ($this->failure === 'PREPARE') {
            return false;
        }
        if (!str_contains($query, 'INSERT INTO internal_api_request')) {
            throw new RuntimeException('Unexpected SQL');
        }
        return new Uc080ClaimStatement($this);
    }
}

final class Uc080ClaimStatement extends PDOStatement
{
    private string $state = '00000';

    public function __construct(private Uc080ClaimPdo $db)
    {
    }

    public function execute(?array $params = null): bool
    {
        if ($this->db->failure === 'SILENT') {
            $this->state = 'HY000';
            return false;
        }
        if ($this->db->failure === 'DUPLICATE_FALSE') {
            $this->state = '23000';
            return false;
        }
        if ($this->db->failure === 'DUPLICATE_THROW') {
            throw new PDOException('Synthetic duplicate', 23000);
        }
        if ($this->db->failure === 'ERROR_THROW') {
            throw new PDOException('Synthetic transport error', 9000);
        }
        if (!is_array($params) || count($params) !== 8) {
            throw new RuntimeException('Unexpected request binding');
        }
        if (isset($this->db->claims[$params[0]])) {
            $this->state = '23000';
            return false;
        }
        if ($this->db->transactionBeginsOnInsert) {
            $this->db->transactionActive = true;
        }
        $this->db->claims[$params[0]] = $params;
        return true;
    }

    public function errorCode(): ?string
    {
        return $this->state;
    }
}

$passed = 0;
$assert = static function (bool $correct, string $message) use (&$passed): void {
    if (!$correct) throw new RuntimeException('[FAIL] ' . $message);
    ++$passed;
    echo '[PASS] ' . $message . PHP_EOL;
};
$expect = static function (callable $operation, int $expected, string $message) use ($assert): void {
    try {
        $operation();
    } catch (SifException $exception) {
        $assert($exception->getCode() === $expected, $message);
        return;
    }
    throw new RuntimeException('[FAIL] Expected refusal: ' . $message);
};
$db = new Uc080ClaimPdo();
$repository = new InternalApiRequestRepository();
$timestamp = new DateTimeImmutable('2026-10-27 03:30:00', new DateTimeZone('UTC'));
$claim = static function (string $id) use ($repository, $db, $timestamp): void {
    $repository->claim($db, $id, 'synthetic-key', 'synthetic-operator', ['FACTURACIO', 'SUPORT'],
        'POST', '/api/documents/download.php', str_repeat('a', 64), $timestamp);
};
$claim('req-first');
$assert(count($db->claims) === 1, 'successful claim persists one row');
$row = $db->claims['req-first'];
$assert($row[0] === 'req-first' && $row[3] === 'FACTURACIO,SUPORT'
    && $row[5] === '/api/documents/download.php', 'claim binds exact request identity and roles');
$assert($row[7] === '2026-10-27 03:30:00', 'claim time is stable');
$expect(fn () => $claim('req-first'), 409, 'second claim with same id is replay and forbidden');
$assert(count($db->claims) === 1, 'replay did not add a row');

foreach ([
    'PREPARE' => 503,
    'SILENT' => 503,
    'DUPLICATE_FALSE' => 409,
    'DUPLICATE_THROW' => 409,
] as $failure => $status) {
    $db->failure = $failure;
    $before = count($db->claims);
    $expect(fn () => $claim('req-' . $failure), $status, $failure . ' never authenticates a request');
    $assert(count($db->claims) === $before, $failure . ' keeps the ledger unchanged');
}
$db->failure = 'ERROR_THROW';
try {
    $claim('req-unexpected-exception');
    throw new RuntimeException('[FAIL] PDO transport exception swallowed');
} catch (PDOException $exception) {
    $assert($exception->getCode() === 9000, 'non-duplicate PDO exception remains a failure');
}
$db->failure = '';
$db->transactionActive = true;
$before = $db->prepares;
$expect(fn () => $claim('req-in-tx'), 503, 'claim refuses uncommitted existing PDO transaction');
$assert($db->prepares === $before, 'claim rejects before prepare on existing transaction');
$db->transactionActive = false;
$db->transactionBeginsOnInsert = true;
$expect(fn () => $claim('req-implicit-tx'), 503, 'implicit transaction after INSERT blocks HMAC authentication');
$assert(isset($db->claims['req-implicit-tx']), 'mock INSERT is still uncommitted at refusal');
// Simulate the caller rolling back the transaction. Never mistake the
// transient mock row for a durable anti-replay claim.
unset($db->claims['req-implicit-tx']);
$db->transactionBeginsOnInsert = false;
$db->transactionActive = false;
$claim('req-second');
$assert(count($db->claims) === 2, 'journal remains operational after isolated rejected claims');
echo "UC-080 HMAC replay claim: {$passed} PASS, 0 FAIL" . PHP_EOL;
