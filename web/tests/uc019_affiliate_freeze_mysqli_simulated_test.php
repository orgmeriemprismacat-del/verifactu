<?php

declare(strict_types=1);

if (!class_exists('mysqli')) { class mysqli {} }
require_once dirname(__DIR__) . '/app/inc/Uc019AffiliateEnrollmentPriceFreeze.php';

final class Uc019FakeMysqli extends mysqli
{
    public array $sql=[];
    public array $binds=[];
    public array $engines=[];
    public array $courseRows=[[42,20]];
    public array $tariffRows=[['100.00','80.00',77]];
    public bool $insertSuccess=true;
    public function __construct()
    {
        foreach(['inscripcions','curs','preu','descomptes','usoc_affiliate_enrollment_price_snapshot'] as $t)
            $this->engines[] = [$t,'InnoDB'];
    }
    public function prepare(string $sql): Uc019FakeStatement|false
    {
        $this->sql[]=$sql;
        if(str_contains($sql,'information_schema.TABLES'))$rows=$this->engines;
        elseif(str_contains($sql,'FROM curs'))$rows=$this->courseRows;
        elseif(str_contains($sql,'FROM preu p'))$rows=$this->tariffRows;
        elseif(str_contains($sql,'INSERT INTO usoc_affiliate_enrollment_price_snapshot'))$rows=[];
        else throw new RuntimeException('Unexpected SQL from freeze');
        return new Uc019FakeStatement($this,$sql,$rows);
    }
}
final class Uc019FakeStatement
{
    public int $num_rows;
    public int $affected_rows=0;
    private array $params=[];
    private array $resultRefs=[];
    private int $index=0;
    public function __construct(private Uc019FakeMysqli $db,private string $sql,private array $rows)
    { $this->num_rows=count($rows); }
    public function bind_param(string $format,mixed &...$values): bool
    {
        $this->params=[$format,...$values];return true;
    }
    public function execute(): bool
    {
        $this->db->binds[]=$this->params;
        if(str_contains($this->sql,'INSERT INTO')){
            if(!$this->db->insertSuccess)return false;
            $this->affected_rows=1;
        }
        return true;
    }
    public function store_result(): bool{return true;}
    public function bind_result(mixed &...$values): bool
    {
        foreach($values as $k => &$v) $this->resultRefs[$k]=&$v;
        return true;
    }
    public function fetch(): bool
    {
        if(!isset($this->rows[$this->index]))return false;
        foreach($this->rows[$this->index++] as $k=>$val){$this->resultRefs[$k]=$val;}
        return true;
    }
    public function close(): void {}
}

$valid=['discount_type'=>4,'promotion'=>null,'base'=>'100.00','net'=>'80.00'];
$pass=0;
$ok=static function(bool $x,string $label) use (&$pass):void{if(!$x)throw new RuntimeException($label);++$pass;};
$reject=static function(callable $fn,string $label) use (&$pass):void{
    try{$fn();}catch(RuntimeException){++$pass;return;}
    throw new RuntimeException('No rejection: '.$label);
};
$amounts=Uc019AffiliateEnrollmentPriceFreeze::amounts($valid,101,201,42,2026,'10','EX','20');
$ok($amounts['discount_amount']==='20.00','20 euro affiliate discount');
$ok($amounts['base_cents']===10000 && $amounts['net_cents']===8000,'all cents exact');
foreach([
 ['discount_type',0],['discount_type','4'],['promotion',['kind'=>'UNIQUE']],
 ['base',100.0],['net',80.0],['base','1e2'],['net','80.001'],
 ['base','80.00'],['net','0.00'],['base','1000000000.00']
]as[$k,$v]){
    $bad=$valid;$bad[$k]=$v;
    $reject(static fn()=>Uc019AffiliateEnrollmentPriceFreeze::amounts($bad,101,201,42,2026,'10','EX','20'),"invalid trusted $k");
}
foreach([[0,201,42,2026,'10','EX','20'],[101,0,42,2026,'10','EX','20'],
         [101,201,0,2026,'10','EX','20'],[101,201,42,0,'10','EX','20'],
         [101,201,42,2026,'','EX','20'],[101,201,42,2026,'10','','20'],
         [101,201,42,2026,'10','EX','20bad']]as$ctx){
    $reject(static fn()=>Uc019AffiliateEnrollmentPriceFreeze::amounts($valid,...$ctx),'invalid identity');
}
$run=static function(Uc019FakeMysqli $db,?array $trust=null)use($valid):void{
    Uc019AffiliateEnrollmentPriceFreeze::freeze($db,101,201,42,2026,'10','EX','20',$trust??$valid);
};
$db=new Uc019FakeMysqli();$run($db);
$ok(count($db->sql)===4,'preflight then course, tariff and INSERT');
$ok(str_contains($db->sql[1],'FOR UPDATE'),'lock exact course');
$ok(str_contains($db->sql[2],'LIMIT 2 FOR UPDATE'),'lock scoped 2-price window');
$ok(str_contains($db->sql[3],'INSERT INTO usoc_affiliate_enrollment_price_snapshot'),'write own snapshot only');
$ok($db->binds[3]===['iiiisssisss',101,201,42,2026,'10','EX','20',77,'100.00','20.00','80.00'],
    'frozen data exact binding');
foreach([
 ['changed base unchanged net',[['120.00','80.00',77]]],
 ['changed net',[['100.00','70.00',77]]],
 ['duplicated active tariff',[['100.00','80.00',77],['100.00','80.00',78]]],
 ['missing active tariff',[]],
 ['invalid discount row id',[['100.00','80.00',0]]],
] as [$label,$rows]){
    $db=new Uc019FakeMysqli();$db->tariffRows=$rows;
    $reject(static fn()=>$run($db),$label);
    $ok(count($db->sql)===3,'failure before snapshot INSERT');
}
foreach([[],[[42,20],[42,20]],[[42,21]],[[43,20]]] as $rows){
    $db=new Uc019FakeMysqli();$db->courseRows=$rows;
    $reject(static fn()=>$run($db),'course missing, ambiguous or changed');
    $ok(count($db->sql)===2,'course failure before tariff read');
}
$db=new Uc019FakeMysqli();$db->engines[1][1]='MyISAM';
$reject(static fn()=>$run($db),'nontransactional course catalog rejected');
$ok(count($db->sql)===1,'engine failure before price read');
$db=new Uc019FakeMysqli();$db->insertSuccess=false;
$reject(static fn()=>$run($db),'insert rejected');
$ok(count($db->sql)===4,'failed INSERT does not go unnoticed');

echo "UC019 affiliate freeze: {$pass} PASS / 0 FAIL (real WEB helper, mysqli spy)\n";
