<?php

declare(strict_types=1);

// Real source-block + real school-assumption guard, composed in checkout order.
// Synthetic PDO only; no DB, bank, document or external service is contacted.
require __DIR__ . '/../src/Exception/SifException.php';
require __DIR__ . '/../src/Service/GroupSchoolPayerTakeoverGuard.php';
require __DIR__ . '/../src/Service/PaymentLinkSourceBlockGuard.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PaymentLinkSourceBlockGuard;

final class Uc020ComposedStmt extends PDOStatement
{
    public array $params = [];
    public function __construct(private array $spec) {}
    public function execute(?array $params = null): bool
    {
        $this->params = $params ?? [];
        if (($this->spec['execute_throw'] ?? false)) throw new PDOException('PRIVATE_COMPOSED_EXECUTE');
        return ($this->spec['execute_false'] ?? false) !== true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT,
        int $orientation = PDO::FETCH_ORI_NEXT, int $offset = 0): mixed
    {
        if (($this->spec['fetch_throw'] ?? false)) throw new PDOException('PRIVATE_COMPOSED_FETCH');
        return $this->spec['row'] ?? false;
    }
    public function fetchColumn(int $column = 0): mixed
    {
        if (($this->spec['fetch_throw'] ?? false)) throw new PDOException('PRIVATE_COMPOSED_FETCH_COLUMN');
        return $this->spec['column'] ?? false;
    }
    public function errorCode(): ?string
    {
        return array_key_exists('state', $this->spec) ? $this->spec['state'] : '00000';
    }
}
final class Uc020ComposedDb extends PDO
{
    private int $step = 0;
    public array $queries = [];
    public array $statements = [];
    public function __construct(private array $spec, private bool $transaction = true) {}
    public function inTransaction(): bool {return $this->transaction;}
    private function next(string $sql, string $kind): PDOStatement|false
    {
        $this->queries[] = $sql;
        if (!array_key_exists($this->step, $this->spec)) {
            throw new LogicException('Unexpected extra query in two-guard checkout');
        }
        $data = $this->spec[$this->step++];
        if (($data[$kind.'_throw'] ?? false)) throw new PDOException('PRIVATE_COMPOSED_'.$kind);
        if (($data[$kind.'_false'] ?? false)) return false;
        return $this->statements[] = new Uc020ComposedStmt($data);
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false
    {
        return $this->next($query, 'query');
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return $this->next($query, 'prepare');
    }
}
function composedDb(array $changes = [], bool $tx = true): Uc020ComposedDb
{
    $spec = [
        ['column' => 'sif_dev'],
        ['column' => '1'],
        ['row' => false],
        ['column' => false],
    ];
    foreach ($changes as $key => $data) $spec[$key] = array_replace($spec[$key], $data);
    return new Uc020ComposedDb($spec, $tx);
}
function flags(bool $school, bool $source): void
{
    putenv('SIF_GROUP_SCHOOL_TAKEOVER_COMMIT_ENABLED=' . ($school ? '1':'0'));
    putenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED=' . ($source ? '1':'0'));
}
function runGuards(Uc020ComposedDb $db): void
{
    (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable($db, 41, 700);
}
function allows(callable $fn): bool
{
    try {$fn();return true;} catch (Throwable $e){return false;}
}
function denies(callable $fn, int $code): bool
{
    try {$fn();return false;} catch (Throwable $e) {
        return $e instanceof SifException && $e->getCode() === $code
            && !str_contains($e->getMessage(),'PRIVATE_COMPOSED');
    }
}
$ok=0;$fail=0;
function test(string $name, bool $result): void
{
    global $ok,$fail;
    echo ($result?'PASS ':'FAIL ').$name.PHP_EOL;
    $result?++$ok:++$fail;
}
flags(false,false);
$db=composedDb();
test('school-present-not-transferred-and-source-off',allows(fn()=>runGuards($db))&&count($db->queries)===3);
$db=composedDb([1=>['column'=>'0']]);
test('optional-school-migration-missing-and-flags-off',allows(fn()=>runGuards($db))&&count($db->queries)===2);
$db=composedDb([0=>['column'=>'factures']]);
test('production-no-optional-school-ledger',allows(fn()=>runGuards($db))&&count($db->queries)===1);
$assumed=['STATUS'=>'COMMITTED','PARTICIPANTS_JSON'=>'[{"id_insc":41}]'];
$db=composedDb([2=>['row'=>$assumed]]);
test('school-assumed-blocks-individual-with-source-off',denies(fn()=>runGuards($db),409)&&count($db->queries)===3);
flags(false,true);
$db=composedDb([2=>['row'=>$assumed]]);
test('school-assumed-blocks-before-source-revocation',denies(fn()=>runGuards($db),409)&&count($db->queries)===3);
$db=composedDb([3=>['column'=>'1']]);
test('source-revoked-after-valid-school-read',denies(fn()=>runGuards($db),409)&&count($db->queries)===4);
$db=composedDb();
test('no-school-and-no-source-revocation',allows(fn()=>runGuards($db))&&count($db->queries)===4
    && $db->statements[3]->params===['41',700]);
$db=composedDb([3=>['column'=>false,'state'=>'02000']]);
test('no-row-sqlstate-02000-is-legitimate',allows(fn()=>runGuards($db)));
$db=composedDb([3=>['column'=>false,'state'=>null]]);
test('unknown-source-revocation-state-blocks',denies(fn()=>runGuards($db),503));
foreach ([0,1,2,3] as $point) {
    // PDO::query() is already executed on return. Only prepare/execute() has
    // separate execution status; the fake must not invent a query execute().
    $faults = $point === 0
        ? ['query_false','query_throw','fetch_throw']
        : ['prepare_false','prepare_throw','execute_false','execute_throw','fetch_throw'];
    foreach ($faults as $fault) {
        $db=composedDb([$point=>[$fault=>true]]);
        test('composed-technical-'.$point.'-'.$fault,denies(fn()=>runGuards($db),503)
            && count($db->queries)===$point+1);
    }
}
flags(false,false);
echo "UC-020 composed PAY source guards: $ok PASS / $fail FAIL".PHP_EOL;
exit($fail===0?0:1);
