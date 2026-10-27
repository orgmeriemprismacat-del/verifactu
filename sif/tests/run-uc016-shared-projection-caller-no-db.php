<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SharedReceiptLegacyProjectionService;

/**
 * UC-016: run the actual postcommit WEB projection caller using deterministic
 * fake PDO rows. This checks IDPAG / invoice / enrollment scope and rollback.
 * No MySQL, HTTP, Redsys, real payment, email or invoice is used here.
 */
final class Uc016ProjectionResult extends PDOStatement {
    private array $rows = [];
    private int $position = 0;
    public function __construct(private Uc016ProjectionDb $db, private string $sql) {}
    public function execute(?array $params = null): bool {
        $this->rows = $this->db->queryRows($this->sql, $params ?? []);
        $this->position = 0;
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed {
        return $this->rows[$this->position++] ?? false;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array {
        $rows = array_slice($this->rows, $this->position);
        $this->position = count($this->rows);
        return $rows;
    }
    public function fetchColumn(int $column = 0): mixed {
        $row = $this->fetch();
        return $row === false ? false : (array_values($row)[$column] ?? false);
    }
}

final class Uc016ProjectionDb extends PDO {
    public array $data = [];
    public array $writes = [];
    public int $commits = 0;
    public int $rollbacks = 0;
    private bool $tx = false;
    private array $backup = [];
    public function __construct(private string $kind) {}
    public function prepare(string $query, array $options = []): PDOStatement|false {
        return new Uc016ProjectionResult($this, $query);
    }
    public function inTransaction(): bool { return $this->tx; }
    public function beginTransaction(): bool {
        if ($this->tx) throw new LogicException('Nested fake transaction');
        $this->backup = $this->data; $this->tx = true; return true;
    }
    public function commit(): bool {
        if (!$this->tx) throw new LogicException('Missing transaction');
        ++$this->commits; $this->tx = false; return true;
    }
    public function rollBack(): bool {
        if (!$this->tx) throw new LogicException('Missing transaction');
        $this->data = $this->backup; ++$this->rollbacks; $this->tx = false; return true;
    }
    public function queryRows(string $sql, array $p): array {
        if ($this->kind === 'sif') {
            if (str_contains($sql, 'SELECT UUID_PAYMENT FROM payment_transaction')) {
                return match ($p) {
                    ['GROUPORDER1504', 1500] => [['UUID_PAYMENT'=>'00000000-0000-4000-8000-000000001504']],
                    ['GROUPORDER1502', 1500] => [['UUID_PAYMENT'=>'00000000-0000-4000-8000-000000001502']],
                    default => [],
                };
            }
            if (str_contains($sql, 'FROM commercial_operation' . "\n") && !str_contains($sql, 'commercial_operation_line')) {
                return $p === ['00000000-0000-4000-8000-000000001501'] ? [$this->data['operation']] : [];
            }
            if (str_contains($sql, 'FROM commercial_operation_line' . "\n")) return $this->data['lines'];
            if (str_contains($sql, 'SELECT COUNT(*) FROM payment_allocation pa')) return [['count' => $this->data['adjustments'] ?? 0]];
            if (str_contains($sql, 'FROM payment_allocation pa' . "\n")) return $this->data['assignments'];
            if (str_contains($sql, 'FROM enrollment_fund_movement fm')) return $this->data['lots'];
            throw new LogicException('Unknown SIF query');
        }
        if (str_contains($sql, 'FROM inscripcions WHERE ID = ? FOR UPDATE')) {
            return isset($this->data['enrollments'][$p[0]]) ? [$this->data['enrollments'][$p[0]]] : [];
        }
        if (str_contains($sql, 'UPDATE inscripcions SET PAGAMENT = ?')) {
            if (!$this->tx) throw new LogicException('WEB write outside transaction');
            $id = $p[4]; $this->data['enrollments'][$id]['PAGAMENT'] = $p[0];
            $this->writes[] = [$id, $p[0]]; return [];
        }
        throw new LogicException('Unknown WEB query');
    }
}

function uc016Fixture(): array {
    $sif = new Uc016ProjectionDb('sif'); $web = new Uc016ProjectionDb('web');
    $operation = '00000000-0000-4000-8000-000000001501';
    $invoice = '00000000-0000-4000-8000-000000001500';
    $payments = [
        '00000000-0000-4000-8000-000000001502',
        '00000000-0000-4000-8000-000000001503',
        '00000000-0000-4000-8000-000000001504',
    ];
    $sif->data['operation'] = ['SOURCE_TYPE'=>'GRUP_INVOICE','SOURCE_ID'=>'IDPAG:1500','NET_AMOUNT'=>'300.00'];
    foreach ([701,702,703] as $id) {
        $sif->data['lines'][] = [
            'SNAPSHOT_JSON'=>json_encode(['source_type'=>'INSCRIPCIO','source_id'=>$id], JSON_THROW_ON_ERROR),
            'NET_AMOUNT'=>'100.00'
        ];
        $web->data['enrollments'][$id] = ['ID'=>$id,'IDPAG'=>1500,'TIPUS_INSC'=>'G','A_PAGAR'=>'100.00','PAGAMENT'=>'0.00'];
    }
    foreach ([['80.00',[701=>'80.00']],['120.00',[701=>'20.00',702=>'100.00']],['100.00',[703=>'100.00']]] as $i=>[$total,$parts]) {
        $sif->data['assignments'][] = [
            'UUID_PAYMENT'=>$payments[$i],'UUID_FACTURA'=>$invoice,'AMOUNT'=>$total,
            'RECEIPT_AMOUNT'=>$total,'GLOBAL_ALLOCATED'=>$total,
            'PAYMENT_STATUS'=>'CONFIRMED','PAYMENT_TYPE'=>'CHARGE'
        ];
        foreach ($parts as $id=>$amount) {
            $sif->data['lots'][] = [
                'UUID_PAYMENT'=>$payments[$i],'UUID_FACTURA'=>$invoice,'ID_FACTURA_LINIA'=>$id-690,
                'ID_INSC_DESTI'=>$id,'IMPORT'=>$amount,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION',
                'OWNER_EVIDENCE'=>"immutable-{$i}-{$id}",'OWNER_SOURCE_TYPE'=>'GRUP',
                'FISCAL_SOURCE_TYPE'=>'INSCRIPCIO','FISCAL_SOURCE_ID'=>$id,
                'LINE_OPERATION'=>$operation,'LINK_TYPE'=>'MATERIALISED_AS'
            ];
        }
    }
    return [$sif,$web,[
        'uuid_operation'=>$operation,'ds_order'=>'GROUPORDER1504','source_type'=>'GRUP',
        'idpag'=>1500,'movement_date'=>'2026-10-24 16:30:00'
    ]];
}

function uc016Equal(mixed $expected,mixed $actual): void {
    if ($expected !== $actual) throw new RuntimeException('Expected '.json_encode($expected).' got '.json_encode($actual));
}
function uc016Blocked(callable $callback): void {
    try { $callback(); } catch (SifException $e) { uc016Equal(409,$e->getCode()); return; }
    throw new RuntimeException('Expected fail-closed SifException 409');
}

$service = new SharedReceiptLegacyProjectionService();
$tests = [
    'three receipts, one IDPAG, three confirmed enrollment balances' => static function () use ($service): void {
        [$s,$w,$i]=uc016Fixture(); uc016Equal(['ok'=>true,'inscription_count'=>3,'fully_paid'=>true,'projection_scope'=>'COMMERCIAL_FAMILY'],$service->sync($s,$w,$i));
        uc016Equal([[701,'100.00'],[702,'100.00'],[703,'100.00']],$w->writes);
        uc016Equal(1,$w->commits);
    },
    'idempotent replay keeps the absolute confirmed balance' => static function () use ($service): void {
        [$s,$w,$i]=uc016Fixture(); $a=$service->sync($s,$w,$i); $b=$service->sync($s,$w,$i);
        uc016Equal($a,$b); uc016Equal('100.00',$w->data['enrollments'][703]['PAGAMENT']);
    },
    'first 80 EUR receipt does not mark the 300 EUR group paid' => static function () use ($service): void {
        [$s,$w,$i]=uc016Fixture(); $s->data['assignments']=array_slice($s->data['assignments'],0,1);
        $s->data['lots']=array_slice($s->data['lots'],0,1); $i['ds_order']='GROUPORDER1502';
        uc016Equal(['ok'=>true,'inscription_count'=>3,'fully_paid'=>false,'projection_scope'=>'COMMERCIAL_FAMILY'],$service->sync($s,$w,$i));
        uc016Equal([[701,'80.00'],[702,'0.00'],[703,'0.00']],$w->writes);
    },
    'string numeric IDPAG retains the same legitimate commercial identity' => static function () use ($service): void {
        [$s,$w,$i]=uc016Fixture(); $i['idpag']='1500';
        uc016Equal(['ok'=>true,'inscription_count'=>3,'fully_paid'=>true,'projection_scope'=>'COMMERCIAL_FAMILY'],$service->sync($s,$w,$i));
        uc016Equal(1,$w->commits);
    },
    'invalid IDPAG forms fail before any payment lookup or WEB write' => static function () use ($service): void {
        foreach (['1500bad', '1.5e3', '1500.0', '0', '99999999999999999999999', true, [], null] as $id) {
            [$s,$w,$i]=uc016Fixture(); $i['idpag']=$id;
            try { $service->sync($s,$w,$i); }
            catch (SifException $e) {
                uc016Equal(422,$e->getCode());
                uc016Equal([],$w->writes);
                continue;
            }
            throw new RuntimeException('Expected strict 422 rejection');
        }
    },
    'canonical numeric fiscal and legacy IDs still project confirmed group funds' => static function () use ($service): void {
        [$s,$w,$i]=uc016Fixture();
        $s->data['lines'][0]['SNAPSHOT_JSON']=json_encode([
            'source_type'=>'INSCRIPCIO','source_id'=>'701'
        ], JSON_THROW_ON_ERROR);
        $w->data['enrollments'][701]['IDPAG']='1500';
        uc016Equal(['ok'=>true,'inscription_count'=>3,'fully_paid'=>true,'projection_scope'=>'COMMERCIAL_FAMILY'],$service->sync($s,$w,$i));
        uc016Equal(1,$w->commits);
    },
    'malformed immutable fiscal enrollment ID must not alias an existing student' => static function () use ($service): void {
        foreach (['701bad', '0701', '7.01e2', '99999999999999999999999', true, []] as $source) {
            [$s,$w,$i]=uc016Fixture();
            $s->data['lines'][0]['SNAPSHOT_JSON']=json_encode([
                'source_type'=>'INSCRIPCIO','source_id'=>$source
            ], JSON_THROW_ON_ERROR);
            uc016Blocked(static fn()=> $service->sync($s,$w,$i));
            uc016Equal([],$w->writes);
        }
    },
    'malformed legacy enrollment IDPAG must roll back earlier member updates' => static function () use ($service): void {
        foreach (['1500bad', '01500', '1.5e3', true, []] as $alias) {
            [$s,$w,$i]=uc016Fixture();
            $w->data['enrollments'][702]['IDPAG']=$alias;
            uc016Blocked(static fn()=> $service->sync($s,$w,$i));
            uc016Equal('0.00',$w->data['enrollments'][701]['PAGAMENT']);
            uc016Equal(1,$w->rollbacks);
            uc016Equal(0,$w->commits);
        }
    },
    'wrong commercial IDPAG cannot select a different bank charge' => static function () use ($service): void {
        [$s,$w,$i]=uc016Fixture(); $i['idpag']=1501;
        uc016Blocked(static fn()=> $service->sync($s,$w,$i)); uc016Equal([],$w->writes);
    },
    'foreign SIF obligation cannot project into this group' => static function () use ($service): void {
        [$s,$w,$i]=uc016Fixture(); $s->data['operation']['SOURCE_ID']='IDPAG:9999';
        uc016Blocked(static fn()=> $service->sync($s,$w,$i)); uc016Equal([],$w->writes);
    },
    'foreign enrollment IDPAG rolls back earlier WEB updates' => static function () use ($service): void {
        [$s,$w,$i]=uc016Fixture(); $w->data['enrollments'][702]['IDPAG']=9999;
        uc016Blocked(static fn()=> $service->sync($s,$w,$i));
        uc016Equal('0.00',$w->data['enrollments'][701]['PAGAMENT']);
        uc016Equal(1,$w->rollbacks); uc016Equal(0,$w->commits);
    },
    'partial owner fund ledger blocks any projection' => static function () use ($service): void {
        [$s,$w,$i]=uc016Fixture(); array_pop($s->data['lots']);
        uc016Blocked(static fn()=> $service->sync($s,$w,$i)); uc016Equal([],$w->writes);
    },
    'malformed fund destination ID cannot alias another enrollment' => static function () use ($service): void {
        foreach (['701tail', '0701', '7.01e2', true, []] as $alias) {
            [$s,$w,$i]=uc016Fixture();
            $s->data['lots'][0]['ID_INSC_DESTI']=$alias;
            uc016Blocked(static fn()=> $service->sync($s,$w,$i));
            uc016Equal([],$w->writes);
        }
    },
    'malformed immutable fiscal fund SOURCE_ID blocks WEB projection' => static function () use ($service): void {
        foreach (['701tail', '0701', '7.01e2', true, []] as $alias) {
            [$s,$w,$i]=uc016Fixture();
            $s->data['lots'][0]['FISCAL_SOURCE_ID']=$alias;
            uc016Blocked(static fn()=> $service->sync($s,$w,$i));
            uc016Equal([],$w->writes);
        }
    },
    'malformed invoice line ID blocks the entire fiscal lot' => static function () use ($service): void {
        foreach (['11tail', '011', '1.1e1', true, []] as $alias) {
            [$s,$w,$i]=uc016Fixture();
            $s->data['lots'][0]['ID_FACTURA_LINIA']=$alias;
            uc016Blocked(static fn()=> $service->sync($s,$w,$i));
            uc016Equal([],$w->writes);
        }
    },
    'historical refund or adjustment blocks the ordinary projector' => static function () use ($service): void {
        [$s,$w,$i]=uc016Fixture(); $s->data['adjustments']=1;
        uc016Blocked(static fn()=> $service->sync($s,$w,$i));
        uc016Equal([],$w->writes);
    },
    'foreign legacy group membership cannot receive fiscal funds' => static function () use ($service): void {
        [$s,$w,$i]=uc016Fixture(); $w->data['enrollments'][703]['TIPUS_INSC']='P';
        uc016Blocked(static fn()=> $service->sync($s,$w,$i));
        uc016Equal('0.00',$w->data['enrollments'][701]['PAGAMENT']);
        uc016Equal(1,$w->rollbacks);
    },
    'WEB amount ahead of SIF verified funds rolls back' => static function () use ($service): void {
        [$s,$w,$i]=uc016Fixture(); $s->data['assignments']=array_slice($s->data['assignments'],0,1);
        $s->data['lots']=array_slice($s->data['lots'],0,1); $i['ds_order']='GROUPORDER1502';
        $w->data['enrollments'][701]['PAGAMENT']='90.00';
        uc016Blocked(static fn()=> $service->sync($s,$w,$i));
        uc016Equal('90.00',$w->data['enrollments'][701]['PAGAMENT']);
        uc016Equal(1,$w->rollbacks);
    },
];
$passed=0;$failed=0;
foreach ($tests as $name=>$test) {
    try {$test(); echo "[PASS] {$name}\n"; ++$passed;}
    catch (Throwable $error) {echo "[FAIL] {$name}: {$error->getMessage()}\n"; ++$failed;}
}
echo "{$passed} PASS / {$failed} FAIL (real projection service, fake PDO; no DB)\n";
exit($failed===0?0:1);
