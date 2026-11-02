<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/web/app/inc/SifLegacySummaryReader.php';
final class FakeConnection {
    public string $fail = '';
    public function __construct(public array $rows) {}
    public function prepare(string $sql): FakeStmt|false {
        if ($this->fail === 'prepare') throw new RuntimeException('private mysql host and username');
        if ($this->fail === 'false-prepare') return false;
        return new FakeStmt($this);
    }
}
final class FakeStmt {
    public readonly int $num_rows;
    private array $refs = [];
    public function __construct(private FakeConnection $c) {$this->num_rows=count($c->rows);}
    public function bind_param(string $types, mixed &...$values): bool {
        if($this->c->fail==='bind') throw new RuntimeException('private bind error');
        return true;
    }
    public function execute(): bool {
        if($this->c->fail==='execute') throw new RuntimeException('private execute error');
        if($this->c->fail==='false-execute') return false;
        return true;
    }
    public function store_result(): bool {
        if($this->c->fail==='store') throw new RuntimeException('private store error');
        return true;
    }
    public function bind_result(mixed &...$values): bool {
        if($this->c->fail==='bind-result') throw new RuntimeException('private result binding error');
        foreach($values as &$v) $this->refs[] = &$v;
        return true;
    }
    public function fetch(): bool {
        if($this->c->fail==='fetch') throw new RuntimeException('private fetch error');
        if($this->c->fail==='false-fetch') return false;
        foreach(array_values($this->c->rows[0]) as $i=>$v) $this->refs[$i]=$v;
        return true;
    }
}
$pass=0;
function ok(bool $cond, string $msg):void { global $pass; if(!$cond)throw new RuntimeException('FAIL '.$msg);$pass++; }
function rejected(callable $cb, int $code, string $message):void {
    try{$cb();throw new LogicException('Did not reject');}
    catch(RuntimeException $e) { ok($e->getCode()===$code && $e->getMessage()===$message, 'expected '.$message); }
}
function row(string $state):array { $n='A2026/7';return ['11111111-1111-4111-8111-111111111111','2',$n,$state,hash('sha256',json_encode([$n,$state],JSON_THROW_ON_ERROR))]; }
foreach(['PENDING','PARTIAL','PAID','OVERPAID','REFUNDED','PARTIALLY_REFUNDED'] as $state){
    $v=SifLegacySummaryReader::read(new FakeConnection([row($state)]),'REGAL',77);
    ok($v['estat_cobrament']===$state,'status value');
    ok(SifLegacySummaryReader::paid($v)===in_array($state,['PAID','OVERPAID'],true),'paid state');
}
ok(SifLegacySummaryReader::read(new FakeConnection([]),'REGAL',77)===null,'no projection');
rejected(fn()=>SifLegacySummaryReader::read(new FakeConnection([row('PAID'),row('PARTIAL')]),'REGAL',77),409,'SIF_SUMMARY_INVOICE_AMBIGUOUS');
foreach(['prepare','false-prepare','bind','execute','false-execute','store','bind-result','fetch','false-fetch'] as $mode){
    $c=new FakeConnection([row('PAID')]);$c->fail=$mode;
    rejected(fn()=>SifLegacySummaryReader::read($c,'REGAL',77),503,'SIF_SUMMARY_UNAVAILABLE');
}
$broken=row('PAID');$broken[2]="\xC3\x28";
rejected(fn()=>SifLegacySummaryReader::read(new FakeConnection([$broken]),'REGAL',77),409,'SIF_SUMMARY_CORRUPT');
$broken=row('PAID');$broken[4]=str_repeat('0',64);
rejected(fn()=>SifLegacySummaryReader::read(new FakeConnection([$broken]),'REGAL',77),409,'SIF_SUMMARY_CORRUPT');
rejected(fn()=>SifLegacySummaryReader::read(new FakeConnection([]),'REGAL',0),422,'SIF_SUMMARY_SOURCE_INVALID');
echo "UC047 strict reader no-DB PHP " . PHP_VERSION . ": {$pass} PASS / 0 FAIL\n";
