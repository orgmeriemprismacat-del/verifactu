<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Database\UsocValidationSerializationSchemaInspector;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\UsocValidationDecisionRepository;

final class Uc019SchemaRows extends PDOStatement
{
    public function __construct(private array $rows) {}
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
}
final class Uc019SchemaPdo extends PDO
{
    public function __construct(private array $index, private array $column) {}
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if (str_contains($query, 'information_schema.STATISTICS')) { return new Uc019SchemaRows($this->index); }
        if (str_contains($query, 'information_schema.COLUMNS')) { return new Uc019SchemaRows($this->column); }
        throw new RuntimeException('Unexpected query in pure schema-policy test');
    }
}
$repository = new UsocValidationDecisionRepository(new UuidGenerator());
$guard = new ReflectionMethod($repository, 'assertSerializationReady');
$index = [['NON_UNIQUE' => 0, 'SEQ_IN_INDEX' => 1, 'COLUMN_NAME' => 'ACTIVE_ID_INSC']];
$column = [['EXTRA' => 'STORED GENERATED', 'GENERATION_EXPRESSION' => "case when (`STATE` = _utf8mb4'REQUESTED') then `ID_INSC` else NULL end"]];
$cases = [
    ['canonical index and generated expression', $index, $column, true],
    ['MySQL 8.4 metadata escapes literal quotes', $index, [['EXTRA'=>'STORED GENERATED','GENERATION_EXPRESSION'=>str_replace("'", "\\'", $column[0]['GENERATION_EXPRESSION'])]], true],
    ['escaped wrong state still rejected', $index, [['EXTRA'=>'STORED GENERATED','GENERATION_EXPRESSION'=>str_replace("'", "\\'", "case when STATE = 'COMMITTED' then ID_INSC else NULL end")]], false],
    ['missing index', [], $column, false],
    ['nonunique index', [['NON_UNIQUE'=>1,'SEQ_IN_INDEX'=>1,'COLUMN_NAME'=>'ACTIVE_ID_INSC']], $column, false],
    ['composite unique does not serialize inscription alone', array_merge($index, [['NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>2,'COLUMN_NAME'=>'REQUEST_ID']]), $column, false],
    ['wrong index column', [['NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>1,'COLUMN_NAME'=>'ID_INSC']], $column, false],
    ['missing generated column', $index, [], false],
    ['ordinary column', $index, [['EXTRA'=>'','GENERATION_EXPRESSION'=>'']], false],
    ['virtual column rejected', $index, [['EXTRA'=>'VIRTUAL GENERATED','GENERATION_EXPRESSION'=>$column[0]['GENERATION_EXPRESSION']]], false],
    ['wrong active state rejected', $index, [['EXTRA'=>'STORED GENERATED','GENERATION_EXPRESSION'=>"case when STATE = 'COMMITTED' then ID_INSC else NULL end"]], false],
    ['different partition key rejected', $index, [['EXTRA'=>'STORED GENERATED','GENERATION_EXPRESSION'=>"case when STATE = 'REQUESTED' then ID else NULL end"]], false],
];
$passes=0;
foreach ($cases as [$name, $indexRows, $columnRows, $expected]) {
    $allowed=true;
    try { $guard->invoke($repository, new Uc019SchemaPdo($indexRows, $columnRows)); }
    catch (SifException $exception) { $allowed=false; }
    if ($allowed !== $expected) { fwrite(STDERR, "FAIL: {$name}\n"); exit(1); }
    $state = (new UsocValidationSerializationSchemaInspector())->inspect(new Uc019SchemaPdo($indexRows, $columnRows));
    if ($state['ready'] !== $expected) { throw new RuntimeException('Preflight/runtime schema policy differs'); }
    ++$passes;
    echo "PASS: {$name}\n";
}
final class Uc019ExistingRow extends PDOStatement
{
    public function __construct(private array $row) {}
    public function execute(?array $params = null): bool { return true; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $orientation = PDO::FETCH_ORI_NEXT, int $offset = 0): mixed { return $this->row; }
}
final class Uc019ReplayPdo extends PDO
{
    public int $schemaQueries = 0;
    public function __construct(private array $row, private array $index, private array $column) {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_starts_with($query, 'SELECT')) { throw new RuntimeException('Unexpected write during replay test'); }
        return new Uc019ExistingRow($this->row);
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false
    {
        ++$this->schemaQueries;
        return (new Uc019SchemaPdo($this->index, $this->column))->query($query);
    }
}
foreach ([
    ['pending replay requires schema', 'REQUESTED', [], [], 'actor-A', false, 2],
    ['pending replay with canonical schema', 'REQUESTED', $index, $column, 'actor-A', true, 2],
    ['completed replay remains readable without schema', 'COMMITTED', [], [], 'actor-A', true, 0],
    ['another actor rejected before schema', 'REQUESTED', $index, $column, 'actor-B', false, 0],
] as [$name, $status, $indexRows, $columnRows, $actor, $expected, $queries]) {
    $db = new Uc019ReplayPdo([
        'ID_INSC'=>10, 'DESIRED_VALID_DESC'=>1, 'ACTOR_ID'=>'actor-A', 'STATE'=>$status,
    ], $indexRows, $columnRows);
    $allowed=true;
    try { $repository->begin($db, 'request-test', 'correlation-test', 10, 1, $actor, [], 0); }
    catch (SifException $exception) { $allowed=false; }
    if ($allowed !== $expected || $db->schemaQueries !== $queries) { throw new RuntimeException('Replay contract failed: '.$name); }
    ++$passes; echo "PASS: {$name}\n";
}
echo "UC019 schema policy: {$passes} PASS / 0 FAIL (PDO metadata fixtures; not MySQL integration)\n";
