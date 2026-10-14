<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\GroupV1SifReadOnlyPreviewService as Preview;

// These PDO doubles execute the real service, not MySQL SQL or its locks.
final class ReviewStatement extends PDOStatement
{
    public function __construct(private array $rows, private bool $executeOk = true) {}
    public function execute(?array $params = null): bool { return $this->executeOk; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
    public function fetchColumn(int $column = 0): mixed { return $this->rows[0][$column] ?? false; }
}
final class ReviewPdo extends PDO
{
    public array $sql = [];
    public bool $active = false;
    public int $rollbacks = 0;
    public function __construct(public string $database = 'sif_dev', public string $fail = '', public bool $orphan = false) {}
    public function inTransaction(): bool { return $this->active; }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false {
        $this->sql[] = $query;
        if ($query !== 'SELECT DATABASE()') throw new RuntimeException('UNEXPECTED_QUERY');
        return new ReviewStatement([[$this->database]]);
    }
    public function exec(string $statement): int|false {
        $this->sql[] = $statement;
        if (str_starts_with($statement, 'SET ') && $this->fail === 'set') return false;
        if (str_starts_with($statement, 'START ')) {
            if ($this->fail === 'start') return false;
            $this->active = true;
        }
        return 0;
    }
    public function prepare(string $query, array $options = []): PDOStatement|false {
        $this->sql[] = $query;
        if ($this->fail === 'prepare') return false;
        $rows = [];
        if ($this->orphan) {
            if (str_contains($query, 'FROM payment_transaction')) $rows = [payment()];
            if (str_contains($query, 'FROM payment_allocation')) {
                $rows = [allocation()];
                // Model the row that an INNER JOIN would silently remove.
                if (str_contains($query, 'LEFT JOIN')) $rows[] = allocation('10.00', null);
            }
        }
        return new ReviewStatement($rows, $this->fail !== 'execute');
    }
    public function commit(): bool {
        $this->sql[] = 'COMMIT';
        if ($this->fail === 'commit') return false;
        $this->active = false;
        return true;
    }
    public function rollBack(): bool { ++$this->rollbacks; $this->active = false; return true; }
}
function signed(): array { return ['order'=>'123456789012','terminal'=>'1','amount_cents'=>8000,'response_code'=>'0000']; }
function intent(string $id = '10'): array { return ['IDPAG'=>$id,'SOURCE_TYPE'=>'GRUP','STATUS'=>'PENDING','EXPECTED_AMOUNT'=>'80.00','CURRENCY'=>'EUR','TERMINAL'=>'1']; }
function notification(string $id = '10'): array { return ['IDPAG'=>$id,'SIGNATURE_VALID'=>1,'IMPORT'=>'80.00','RESPONSE_CODE'=>'0000']; }
function payment(string $id = '10'): array { return ['UUID_PAYMENT'=>'P1','IDPAG'=>$id,'TIPUS_MOVIMENT'=>'CHARGE','METODE'=>'REDSYS','IMPORT'=>'80.00','ESTAT'=>'CONFIRMED']; }
function allocation(string $amount = '80.00', ?string $state = 'ISSUED'): array { return ['IMPORT_ASSIGNAT'=>$amount,'UUID_FACTURA'=>'F1','ESTAT_FACTURA'=>$state]; }
function check(bool $yes, string $label): void { if (!$yes) throw new RuntimeException($label); }
function denied(callable $fn, string $message): void {
    try { $fn(); } catch (RuntimeException $e) { check($e->getMessage() === $message, 'wrong rejection: '.$e->getMessage()); return; }
    throw new RuntimeException('expected rejection '.$message);
}
$pass = $fail = 0;
function test(string $name, callable $fn): void {
    global $pass, $fail;
    try { $fn(); ++$pass; echo "PASS $name\n"; }
    catch (Throwable $e) { ++$fail; echo "FAIL $name: ".$e->getMessage()."\n"; }
}
test('three-payment sentinel is conflict, not exception', function (): void {
    $r = Preview::classify(signed(), [], [], [payment(),payment(),payment()], ['P1'=>[allocation()]]);
    check($r['result']==='CONFLICT' && $r['sif_query_results_truncated']===true && !$r['ready_for_write'], 'ambiguous receipt accepted');
});
test('intent/payment IDPAG mismatch', function (): void {
    $r = Preview::classify(signed(), [intent()], [notification()], [payment('11')], ['P1'=>[allocation()]]);
    check(in_array('SIF_ORDER_BINDING_CONFLICT',$r['reason_codes'],true), 'missing IDPAG conflict');
});
test('notification/intent IDPAG mismatch', function (): void {
    $r = Preview::classify(signed(), [intent()], [notification('11')], [payment()], ['P1'=>[allocation()]]);
    check(in_array('SIF_ORDER_BINDING_CONFLICT',$r['reason_codes'],true), 'missing IDPAG conflict');
});
test('consistent snapshot still cannot settle money', function (): void {
    $r = Preview::classify(signed(), [intent()], [notification()], [payment()], ['P1'=>[allocation()]]);
    check($r['result']==='PENDING_RECONCILIATION' && !$r['may_create_payment'] && !$r['may_create_invoice'], 'money authorization leaked');
});
test('unknown legacy binding stays explicit', function (): void {
    $r = Preview::classify(signed(), [], [], [], []);
    check(in_array('NO_TRUSTED_SIF_ORDER_ENROLLMENT_BINDING',$r['reason_codes'],true), 'unknown binding lost');
});
test('orphan allocation survives SQL projection', function (): void {
    $db = new ReviewPdo(orphan:true);
    $r = (new Preview())->inspect($db,signed());
    check($r['result']==='CONFLICT', 'INNER JOIN concealed orphan assignment');
});
foreach (['set','start','prepare','execute','commit'] as $failure) {
    test('fail-closed '.$failure, function () use ($failure): void {
        $db = new ReviewPdo(fail:$failure);
        $denied = false;
        try { (new Preview())->inspect($db,signed()); } catch (RuntimeException $e) { $denied = true; }
        check($denied, 'false PDO result became success');
        check(!$db->active, 'transaction left open');
    });
}
test('physical PROD database blocked before transaction', function (): void {
    $db = new ReviewPdo(database:'factures');
    denied(fn () => (new Preview())->inspect($db,signed()),'GROUP_V1_PREVIEW_DATABASE_FORBIDDEN');
    check($db->sql === ['SELECT DATABASE()'],'queried economic PROD tables');
});
test('callers transaction is never committed', function (): void {
    $db = new ReviewPdo(); $db->active=true;
    denied(fn () => (new Preview())->inspect($db,signed()),'GROUP_V1_PREVIEW_REQUIRES_OWN_TRANSACTION');
    check($db->active && $db->sql===[], 'foreign transaction touched');
});
test('only SELECT and read-only transaction controls', function (): void {
    $db = new ReviewPdo();
    (new Preview())->inspect($db,signed());
    foreach ($db->sql as $sql) check(!preg_match('/\b(INSERT|UPDATE|DELETE|REPLACE)\b/i',$sql),'business write: '.$sql);
});

foreach ([
    'mysql:host=fixture.invalid;dbname=factures',
    'mysql:dbname=sif_pre',
    'mysql:dbname=sif_test',
    'mysql:host=fixture.invalid',
    'mysql:dbname=sif_dev;dbname=factures',
    'mysql:dbname=sif_dev;dbname=sif_dev',
    'sqlite::memory:',
] as $dsn) {
    test('reject DSN '.$dsn, fn () => denied(
        fn () => Preview::assertDevelopmentConfiguration(['env'=>'development','db'=>['dsn'=>$dsn]]),
        'GROUP_V1_PREVIEW_DATABASE_CONFIGURATION_FORBIDDEN'));
}
test('development mysql DSN accepted without connection', function (): void {
    Preview::assertDevelopmentConfiguration(['env'=>'development','db'=>['dsn'=>'mysql:host=fixture.invalid;dbname=sif_dev;charset=utf8mb4']]);
});
test('production environment rejected even with DEV DSN', fn () => denied(
    fn () => Preview::assertDevelopmentConfiguration(['env'=>'production','db'=>['dsn'=>'mysql:dbname=sif_dev']]),
    'GROUP_V1_PREVIEW_DATABASE_CONFIGURATION_FORBIDDEN'));
test('endpoint gate ordering (static source contract)', function (): void {
    $source = file_get_contents(dirname(__DIR__).'/public/api/payments/group-v1-review-preview.php');
    $config = strpos($source, '::assertDevelopmentConfiguration(');
    $connect = strpos($source, 'ConnectionFactory::make(');
    $physical = strpos($source, '::assertDevelopmentDatabase(');
    $auth = strpos($source, 'new InternalApiAuthenticator(');
    check($config !== false && $physical !== false && $config < $connect && $connect < $physical && $physical < $auth,
        'database gates must precede connection/auth nonce');
});

echo "$pass passed, $fail failed (real PHP service; PDO doubles, no MySQL/HTTP/bank)\n";
exit($fail ? 1 : 0);
