<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/DescompteGrup.php';

/**
 * No DB, SMTP, IDPAG or HTTP. The private completed-journal reader is tested
 * with a statement double, and the writer/recovery share exact PHP hashes.
 */
final class Uc118RecoveryStatementFake {
    public int $num_rows;
    public int $errno = 0;
    public bool $closed = false;
    private array $bound = [];
    private int $cursor = 0;
    public function __construct(private array $rows, private string $expectedKey) {
        $this->num_rows = count($rows);
    }
    public function bind_param(string $types, &...$refs): bool {
        if ($types !== 's' || count($refs) !== 1
            || $refs[0] !== $this->expectedKey) return false;
        return true;
    }
    public function execute(): bool {return true;}
    public function store_result(): bool {return true;}
    public function bind_result(&...$refs): bool {
        foreach ($refs as &$x) $this->bound[] =& $x;
        return true;
    }
    public function fetch(): ?bool {
        if ($this->cursor >= count($this->rows)) return null;
        $row=$this->rows[$this->cursor++];
        foreach ($this->bound as $i=>&$ref) $ref=$row[$i] ?? null;
        return true;
    }
    public function close(): void {$this->closed = true;}
}
final class Uc118RecoveryDbFake {
    public ?Uc118RecoveryStatementFake $last = null;
    public array $queries=[];
    public function __construct(private array $rows, private string $key) {}
    public function prepare(string $sql): Uc118RecoveryStatementFake {
        $this->queries[]=$sql;
        $this->last=new Uc118RecoveryStatementFake($this->rows,$this->key);
        return $this->last;
    }
}
$checks=0;$failed=[];
$run=static function(string $name,callable $fn)use(&$checks,&$failed):void{
    try{$fn();$checks++;}catch(Throwable $e){$failed[]=$name.': '.$e::class.' '.$e->getMessage();}
};
$reject=static function(callable $fn):void{
    try{$fn();}catch(RuntimeException $error){return;}
    throw new RuntimeException('unsafe recovery was not rejected');
};
$group=(new ReflectionClass(DescompteGrup::class))->newInstanceWithoutConstructor();
$set=static function(string $field,mixed $value)use($group):void{
    (new ReflectionProperty(DescompteGrup::class,$field))->setValue($group,$value);
};
$contacts=[['Centre','Nom','Cognom','12345678Z','600000000','x@example.invalid','Via','08001','Barcelona']];
$students=[['Student','One','12345678Z','600000000','s@example.invalid','Via','08001','Barcelona','docent','grau','','DNI','ES']];
$set('dadesContacte',$contacts);
$set('dadesGrup',$students);
$set('groupQuotedPriceId',15);
$hash=(new ReflectionMethod(DescompteGrup::class,'groupEnrollmentPayloadHashes'));
$key=str_repeat('a',32);
$fields=[$contacts,$students,'CURS-A',2026,'A1','data','80.00','grup','comentaris','yes'];
[$legacy,$current]=$hash->invoke($group,'CURS-A',2026,'A1','data','80.00','grup','comentaris','yes');
$run('both-hashes-byte-for-byte',static function()use($legacy,$current,$fields):void{
    if($legacy!==hash('sha256',serialize($fields)))throw new RuntimeException('legacy digest changed');
    $expected=$fields; $expected[]=['uc118_quoted_price_id'=>15];
    if($current!==hash('sha256',serialize($expected)))throw new RuntimeException('current digest changed');
});
$run('discount-classification-changes-new-hash',static function()use($hash,$group,$current):void{
    [, $different]=$hash->invoke($group,'CURS-A',2026,'A1','data','80.00','grup','comentaris','no');
    if($different===$current)throw new RuntimeException('mailing not hashed');
});
$run('legacy-without-price-id',static function()use($set,$hash,$group,$legacy):void{
    $set('groupQuotedPriceId',null);
    [$historic,$new]=$hash->invoke($group,'CURS-A',2026,'A1','data','80.00','grup','comentaris','yes');
    if($historic!==$legacy||$historic!==$new)throw new RuntimeException('historical hash was changed');
    $set('groupQuotedPriceId',15);
});
$reader=(new ReflectionMethod(DescompteGrup::class,'groupEnrollmentCommittedToken'));
$read=static function(array $rows)use($reader,$group,$key,$current,$legacy):array{
    $db=new Uc118RecoveryDbFake($rows,$key);
    $token=$reader->invoke($group,$db,$key,$current,$legacy);
    if(count($db->queries)!==1||!str_contains($db->queries[0],'LIMIT 2')
        ||!$db->last->closed
        ||preg_match('/\\b(?:INSERT|UPDATE|DELETE)\\b/i',$db->queries[0])) {
        throw new RuntimeException('recovery performed unbounded or mutating SQL');
    }
    return [$token,$db];
};
$run('nothing-committed-means-unknown-not-new-claim',static function()use($read):void{
    [$token]=$read([]);if($token!==null)throw new RuntimeException('unexpected completed token');
});
$run('exact-committed-replay',static function()use($read,$current):void{
    [$token]=$read([[$current,'original-bearer']]);
    if($token!=='original-bearer')throw new RuntimeException('changed original capability');
});
$run('historical-hash-replay-only',static function()use($read,$legacy):void{
    [$token]=$read([[$legacy,'historical-bearer']]);
    if($token!=='historical-bearer')throw new RuntimeException('historical replay unavailable');
});
$run('same-request-key-wrong-payload-denied',static fn()=>
    $reject(static fn()=>$read([[str_repeat('f',64),'token']])));
$run('duplicate-committed-rows-denied',static fn()=>
    $reject(static fn()=>$read([[$current,'A'],[$current,'B']])));

echo 'UC118 read-only committed recovery: '.$checks.' PASS / '.count($failed).' FAIL'.PHP_EOL;
foreach($failed as $failure)echo 'FAIL '.$failure.PHP_EOL;
exit($failed?1:0);
