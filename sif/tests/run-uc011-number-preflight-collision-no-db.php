<?php

declare(strict_types=1);

// UC-011 real HistoricalInvoiceMigrationPreflight, in-memory PDO only.
// No MySQL connection, fiscal sequence write, invoice or SIF event.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\HistoricalInvoiceMigrationPreflight;
use Prisma\Sif\Exception\SifException;

final class Uc011NumberGuardStmt extends \PDOStatement
{
    public function __construct(private Uc011NumberGuardPdo $db, private string $query) {}
    public function execute(?array $params = null): bool
    {
        return !$this->db->failExecute;
    }
    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->db->matches;
    }
    public function fetchColumn(int $column = 0): mixed
    {
        return $this->db->sequence;
    }
    public function errorCode(): ?string
    {
        return str_contains($this->query, 'FROM factura')
            ? $this->db->collisionFetchSqlState
            : $this->db->sequenceFetchSqlState;
    }
}
final class Uc011NumberGuardPdo extends \PDO
{
    public array $queries = [];
    public bool $failPrepare = false;
    public bool $failExecute = false;
    public array $matches = [];
    public mixed $sequence = '200';
    public ?string $sequenceFetchSqlState = '00000';
    public ?string $collisionFetchSqlState = '00000';
    public function __construct() {}
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->queries[] = $query;
        if (str_contains($query, 'FROM factura') && !str_contains($query, 'LIMIT 2')) {
            throw new \RuntimeException('UC011 unsafe LIMIT 1 in historical collision guard');
        }
        if ($this->failPrepare) {
            return false;
        }
        return new Uc011NumberGuardStmt($this, $query);
    }
}

$preflight = new HistoricalInvoiceMigrationPreflight();
$invoice = [
    'num_visible'=>'A2024/000123', 'series'=>'A', 'year'=>2024, 'num_seq'=>123,
    'idempotency_key'=>'HISTORIC|FACT:A2024/000123',
    'issuer'=>['nif'=>'G12345678'],
];
$existing = [
    'UUID_FACTURA'=>'11111111-2222-3333-4444-555555555555',
    'NUM_VISIBLE'=>'A2024/000123',
    'IDEMPOTENCY_KEY'=>'HISTORIC|FACT:A2024/000123',
    'EMISSOR_NIF'=>'G12345678',
];
$passed = 0; $failed = [];
$test = static function(string $label, callable $body) use (&$passed,&$failed): void {
    try {$body();$passed++;echo "[PASS] {$label}\n";}
    catch(\Throwable $e){$failed[]=$label.':'.get_class($e);echo "[FAIL] {$label}\n";}
};
$expectCode = static function(int $expected, callable $fn): void {
    try {$fn();}
    catch(SifException $e) {
        if($e->getCode()===$expected) return;
        throw new \RuntimeException('Expected '.(string)$expected.' got '.(string)$e->getCode());
    }
    throw new \RuntimeException('Expected rejection');
};

$test('one-existing-matching-key-safe-retry', static function()use($preflight,$invoice,$existing):void {
    $db=new Uc011NumberGuardPdo();$db->matches=[$existing];
    $preflight->assertSafe($db,$invoice);
    if(count($db->queries)!==1)throw new \RuntimeException('Expected one locked read');
});
$test('no-existing-with-valid-checkpoint', static function()use($preflight,$invoice):void {
    $db=new Uc011NumberGuardPdo();$preflight->assertSafe($db,$invoice);
    if(count($db->queries)!==2)throw new \RuntimeException('Expected sequence read');
});
$test('different-existing-key-conflicts',static function()use($preflight,$invoice,$existing,$expectCode):void {
    $db=new Uc011NumberGuardPdo();$db->matches=[array_replace($existing,['IDEMPOTENCY_KEY'=>'other'])];
    $expectCode(409,static fn()=>$preflight->assertSafe($db,$invoice));
});
$test('different-issuer-conflicts',static function()use($preflight,$invoice,$existing,$expectCode):void {
    $db=new Uc011NumberGuardPdo();$db->matches=[array_replace($existing,['EMISSOR_NIF'=>'B99999999'])];
    $expectCode(409,static fn()=>$preflight->assertSafe($db,$invoice));
});
$test('first-key-matches-second-record-collides',static function()use($preflight,$invoice,$existing,$expectCode):void {
    $db=new Uc011NumberGuardPdo();$db->matches=[
        $existing,
        array_replace($existing,['UUID_FACTURA'=>'22222222-3333-4444-5555-666666666666',
            'IDEMPOTENCY_KEY'=>'another']),
    ];
    $expectCode(409,static fn()=>$preflight->assertSafe($db,$invoice));
});
$test('empty-number-collision-fetch-with-sqlstate-error-blocks-import',
    static function()use($preflight,$invoice,$expectCode):void {
        $db=new Uc011NumberGuardPdo();
        $db->matches=[];
        $db->collisionFetchSqlState='HY000';
        $expectCode(503,static fn()=>$preflight->assertSafe($db,$invoice));
        if(count($db->queries)!==1) throw new \RuntimeException('Unexpected sequence query after collision fetch error');
    });
$test('nonempty-number-collision-fetch-with-sqlstate-error-blocks-import',
    static function()use($preflight,$invoice,$existing,$expectCode):void {
        $db=new Uc011NumberGuardPdo();
        $db->matches=[$existing];
        $db->collisionFetchSqlState='HY000';
        $expectCode(503,static fn()=>$preflight->assertSafe($db,$invoice));
    });
$test('two-same-keys-remain-ambiguous',static function()use($preflight,$invoice,$existing,$expectCode):void {
    $db=new Uc011NumberGuardPdo();$db->matches=[$existing,$existing];
    $expectCode(409,static fn()=>$preflight->assertSafe($db,$invoice));
});
foreach ([false,true] as $prepareFails) {
    $test('pdo-'.($prepareFails?'prepare':'execute').'-false',static function()use(
        $preflight,$invoice,$expectCode,$prepareFails
    ):void {
        $db=new Uc011NumberGuardPdo();$db->failPrepare=$prepareFails;
        $db->failExecute=!$prepareFails;
        $expectCode(503,static fn()=>$preflight->assertSafe($db,$invoice));
    });
}
foreach (['not-a-number','-1','2147483648','9999999999999999999','1e0','0.5',''] as $i=>$invalid) {
    $test('invalid-checkpoint-'.(string)$i,static function()use($preflight,$invoice,$expectCode,$invalid):void {
        $db=new Uc011NumberGuardPdo();$db->sequence=$invalid;
        $expectCode(503,static fn()=>$preflight->assertSafe($db,$invoice));
    });
}
$test('valid-checkpoint-zero-prefixed',static function()use($preflight,$invoice):void {
    $db=new Uc011NumberGuardPdo();$db->sequence='0000200';
    $preflight->assertSafe($db,$invoice);
});
$test('checkpoint-smaller-than-invoice-blocks',static function()use($preflight,$invoice,$expectCode):void {
    $db=new Uc011NumberGuardPdo();$db->sequence='122';
    $expectCode(409,static fn()=>$preflight->assertSafe($db,$invoice));
});
$test('missing-checkpoint-old-year-allowed',static function()use($preflight,$invoice):void {
    $db=new Uc011NumberGuardPdo();$db->sequence=false;
    $preflight->assertSafe($db,$invoice);
});
$test('fiscal-sequence-fetch-false-with-sqlstate-error-is-not-an-empty-row',
    static function()use($preflight,$invoice,$expectCode):void {
        $db=new Uc011NumberGuardPdo();
        $db->sequence=false;
        $db->sequenceFetchSqlState='HY000';
        $expectCode(503,static fn()=>$preflight->assertSafe($db,$invoice));
    });
$test('fiscal-sequence-fetch-false-with-unknown-sqlstate-is-not-an-empty-row',
    static function()use($preflight,$invoice,$expectCode):void {
        $db=new Uc011NumberGuardPdo();
        $db->sequence=false;
        $db->sequenceFetchSqlState=null;
        $expectCode(503,static fn()=>$preflight->assertSafe($db,$invoice));
    });
foreach (['HY000', null] as $state) {
    $test('plausible-checkpoint-with-'.($state ?? 'unknown').'-sqlstate-blocks',
        static function()use($preflight,$invoice,$expectCode,$state):void {
            $db=new Uc011NumberGuardPdo();
            $db->sequence='200';
            $db->sequenceFetchSqlState=$state;
            $expectCode(503,static fn()=>$preflight->assertSafe($db,$invoice));
        });
}
$test('missing-checkpoint-current-year-blocked',static function()use($preflight,$invoice,$expectCode):void {
    $db=new Uc011NumberGuardPdo();$db->sequence=false;
    $current=(int)(new \DateTimeImmutable('now',new \DateTimeZone('Europe/Madrid')))->format('Y');
    $request=$invoice;$request['year']=$current;
    $expectCode(409,static fn()=>$preflight->assertSafe($db,$request));
});
echo json_encode(['suite'=>'uc011-number-preflight-collision',
    'passed'=>$passed,'failed'=>count($failed),'failures'=>$failed,
    'db_real'=>false,'writes'=>0],JSON_THROW_ON_ERROR),"\n";
exit(count($failed)===0&&$passed===25?0:1);
