<?php
declare(strict_types=1);

/** UC-008/081: exact idempotency key on SQL collation candidate, no database. */
if (PHP_SAPI !== 'cli') { exit(2); }
require dirname(__DIR__) . '/src/Exception/SifException.php';
require dirname(__DIR__) . '/src/Repository/IncidentActionRepository.php';
require dirname(__DIR__) . '/src/Repository/IncidentRepository.php';

use Prisma\Sif\Repository\IncidentActionRepository;
use Prisma\Sif\Repository\IncidentRepository;

final class Uc008InsensitiveJournalPdo extends \PDO
{
    public array $rows = [];
    public array $executed = [];
    public bool $forceFirstRow = false;
    public function __construct() {}
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        if (!str_starts_with(ltrim($query), 'SELECT ')
            || (!str_contains($query, 'FROM sif_incident_action')
                && !str_contains($query, 'FROM errors_verifactu'))) {
            throw new \RuntimeException('Only SELECT incident and journal lookups are allowed');
        }
        return new Uc008InsensitiveJournalStatement($this, $query);
    }
}
final class Uc008InsensitiveJournalStatement extends \PDOStatement
{
    private array $params = [];
    public function __construct(private Uc008InsensitiveJournalPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->params = $params ?? [];
        $this->db->executed[] = [$this->sql, $this->params];
        return true;
    }
    public function fetch(
        int $mode = \PDO::FETCH_DEFAULT,
        int $cursorOrientation = \PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        if ($this->db->forceFirstRow) return $this->db->rows[0] ?? false;
        foreach ($this->db->rows as $row) {
            // MySQL VARCHAR can match a candidate under a case-insensitive
            // collation even though its persisted bytes differ.
            if (strcasecmp((string) ($row['IDEMPOTENCY_KEY'] ?? ''), (string) ($this->params[0] ?? '')) === 0) {
                return $row;
            }
        }
        return false;
    }
}
$repository = (new ReflectionClass(IncidentActionRepository::class))->newInstanceWithoutConstructor();
$method = new ReflectionMethod(IncidentActionRepository::class, 'findByIdempotencyKey');
$base = 'PANEL|ASSIGN|7|12345678-1234-4234-9234-123456789abc';
$stored = ['ID' => 19, 'INCIDENT_ID' => 7, 'IDEMPOTENCY_KEY' => $base];
$dbFor = static function (array $rows): Uc008InsensitiveJournalPdo {
    $db = new Uc008InsensitiveJournalPdo();
    $db->rows = $rows;
    return $db;
};
$testCases = [];
$test = static function (string $name, callable $run) use (&$testCases): void {
    $testCases[] = [$name, $run];
};
$test('same bytes yield the existing action', function () use ($method, $repository, $dbFor, $stored, $base): void {
    $db = $dbFor([$stored]);
    $row = $method->invoke($repository, $db, $base);
    if (!is_array($row) || $row['ID'] !== 19) throw new \RuntimeException('Exact replay lost');
});
$test('no stored row returns null', function () use ($method, $repository, $dbFor, $base): void {
    if ($method->invoke($repository, $dbFor([]), $base) !== null) {
        throw new \RuntimeException('Absent key reused');
    }
});
foreach ([false, true] as $locked) {
    $test('collation-equivalent key conflicts, currentRead=' . ($locked ? '1' : '0'), function () use (
        $method, $repository, $dbFor, $stored, $base, $locked
    ): void {
        $candidate = $stored;
        $candidate['IDEMPOTENCY_KEY'] = strtoupper($base);
        if (strcmp($candidate['IDEMPOTENCY_KEY'], $base) === 0) {
            throw new \RuntimeException('Negative control must differ');
        }
        $db = $dbFor([$candidate]);
        try {
            $method->invoke($repository, $db, $base, $locked);
        } catch (\Prisma\Sif\Exception\SifException $e) {
            if ($e->getCode() !== 409 || str_contains($e->getMessage(), $base)) {
                throw new \RuntimeException('Conflict should be 409 without key disclosure');
            }
            $sql = $db->executed[0][0] ?? '';
            if (str_contains($sql, 'FOR UPDATE') !== $locked) {
                throw new \RuntimeException('Locking-read behavior changed');
            }
            return;
        }
        throw new \RuntimeException('Collation candidate was reused without byte equality');
    });
}
$test('missing stored key in fetched row fails closed', function () use ($method, $repository, $dbFor, $stored, $base): void {
    $candidate = $stored; unset($candidate['IDEMPOTENCY_KEY']);
    $db = $dbFor([$candidate]);
    $db->forceFirstRow = true; // simulate malformed SQL projection
    try {
        $method->invoke($repository, $db, $base);
    } catch (\Prisma\Sif\Exception\SifException $e) {
        if ($e->getCode() === 409) return;
    }
    throw new \RuntimeException('Missing stored key should not be accepted');
});
$test('successful exact locking read retains FOR UPDATE', function () use ($method, $repository, $dbFor, $stored, $base): void {
    $db = $dbFor([$stored]);
    $row = $method->invoke($repository, $db, $base, true);
    if ($row === null || !str_contains($db->executed[0][0], 'FOR UPDATE')) {
        throw new \RuntimeException('Locking read lost');
    }
});
$incidentRepository = (new ReflectionClass(IncidentRepository::class))->newInstanceWithoutConstructor();
$incidentFind = new ReflectionMethod(IncidentRepository::class, 'findByIdempotencyKey');
$test('OPEN incident reuses exact stored bytes', function () use (
    $incidentFind, $incidentRepository, $dbFor, $stored, $base
): void {
    $row = $incidentFind->invoke($incidentRepository, $dbFor([$stored]), $base);
    if (!is_array($row) || $row['ID'] !== 19) {
        throw new \RuntimeException('Exact incident OPEN replay lost');
    }
});
$test('OPEN incident missing key returns null', function () use (
    $incidentFind, $incidentRepository, $dbFor, $base
): void {
    if ($incidentFind->invoke($incidentRepository, $dbFor([]), $base) !== null) {
        throw new \RuntimeException('Missing incident OPEN reused');
    }
});
foreach ([false, true] as $locked) {
    $test('OPEN incident collation-equivalent key returns 409, currentRead='
        . ($locked ? '1' : '0'), function () use (
            $incidentFind, $incidentRepository, $dbFor, $stored, $base, $locked
        ): void {
        $candidate = $stored;
        $candidate['IDEMPOTENCY_KEY'] = strtoupper($base);
        $db = $dbFor([$candidate]);
        try {
            $incidentFind->invoke($incidentRepository, $db, $base, $locked);
        } catch (\Prisma\Sif\Exception\SifException $e) {
            if ($e->getCode() !== 409 || str_contains($e->getMessage(), $base)) {
                throw new \RuntimeException('Incident OPEN conflict must be safe 409');
            }
            if (str_contains($db->executed[0][0] ?? '', 'FOR UPDATE') !== $locked) {
                throw new \RuntimeException('OPEN locking behavior changed');
            }
            return;
        }
        throw new \RuntimeException('Collation-equivalent incident OPEN was reused');
    });
}
$test('OPEN incident with missing returned key fails closed', function () use (
    $incidentFind, $incidentRepository, $dbFor, $stored, $base
): void {
    $candidate = $stored; unset($candidate['IDEMPOTENCY_KEY']);
    $db = $dbFor([$candidate]);
    $db->forceFirstRow = true;
    try {
        $incidentFind->invoke($incidentRepository, $db, $base);
    } catch (\Prisma\Sif\Exception\SifException $e) {
        if ($e->getCode() === 409) return;
    }
    throw new \RuntimeException('Missing OPEN idempotency key was accepted');
});

$failed = 0;
foreach ($testCases as [$name, $run]) {
    try { $run(); echo 'PASS ' . $name . PHP_EOL; }
    catch (Throwable $e) { ++$failed; echo 'FAIL ' . $name . ': ' . $e->getMessage() . PHP_EOL; }
}
echo count($testCases) - $failed, ' PASS / ', $failed, ' FAIL / ', count($testCases), PHP_EOL;
exit($failed === 0 ? 0 : 1);
