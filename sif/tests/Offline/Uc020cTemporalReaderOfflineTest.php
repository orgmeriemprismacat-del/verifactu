<?php
declare(strict_types=1);
// Native PDO-spy test for the exact production temporal reader. Does NOT
// connect to a DB or call the fiscal writer, SMTP, Redsys or AEAT.
require_once dirname(__DIR__, 2) . '/src/Exception/SifException.php';
require_once dirname(__DIR__, 2) . '/src/Repository/TemporalCourseSnapshotReader.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\TemporalCourseSnapshotReader;

final class Uc020cTemporalSpyDb extends PDO
{
    public array $queries = [];
    public array $arguments = [];
    public bool $prepareFails = false;
    public bool $executeFails = false;
    public function __construct(public array $rows) {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;
        return $this->prepareFails ? false : new Uc020cTemporalSpyStatement($this);
    }
}
final class Uc020cTemporalSpyStatement extends PDOStatement
{
    public function __construct(private Uc020cTemporalSpyDb $db) {}
    public function execute(?array $params = null): bool
    {
        $this->db->arguments[] = $params;
        return !$this->db->executeFails;
    }
    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        return array_shift($this->db->rows);
    }
}
$count = 0;
$ok = static function (bool $condition, string $label) use (&$count): void {
    if (!$condition) throw new LogicException('UC020C ' . $label . ' failed');
    ++$count;
};
$reject = static function (callable $fn, int $status, string $label) use (&$count): void {
    try { $fn(); }
    catch (SifException $error) {
        if ($error->getCode() !== $status) {
            throw new LogicException('UC020C ' . $label . ' wrong status');
        }
        ++$count;
        return;
    }
    throw new LogicException('UC020C ' . $label . ' not rejected');
};
$reader = new TemporalCourseSnapshotReader();
$record = ['IDPAG' => '8123', 'ID_PREU' => '4', 'TIPUS' => '20'];
$db = new Uc020cTemporalSpyDb([$record]);
$result = $reader->load($db,91);
$ok($result === $record, 'exact single-row read');
$ok(count($db->queries) === 1, 'one read only');
$ok($db->arguments[0] === [91], 'lookup only by frozen enrollment ID');
$ok(str_contains($db->queries[0], 'WHERE ID_INSC = ?'), 'prepared ID_INSC lookup');
$ok(!str_contains($db->queries[0], 'FROM descomptes'), 'never reread mutable catalogue');
$ok(str_contains($db->queries[0], 'ENROLLMENT_HOURS'), 'original commercial context included');
$reject(static fn()=> $reader->load(new Uc020cTemporalSpyDb([]),91),409,'missing snapshot');
$reject(static fn()=> $reader->load(new Uc020cTemporalSpyDb([$record,$record]),91),409,'duplicate snapshot');
$reject(static fn()=> $reader->load(new Uc020cTemporalSpyDb([$record]),0),422,'invalid enrollment ID');
$unprepared = new Uc020cTemporalSpyDb([$record]);$unprepared->prepareFails = true;
$reject(static fn()=> $reader->load($unprepared,91),409,'prepare failed');
$unexecuted = new Uc020cTemporalSpyDb([$record]);$unexecuted->executeFails = true;
$reject(static fn()=> $reader->load($unexecuted,91),409,'execute failed');
echo "UC-020c temporal strict PDO reader: {$count} PASS (no DB / no invoice)\n";
