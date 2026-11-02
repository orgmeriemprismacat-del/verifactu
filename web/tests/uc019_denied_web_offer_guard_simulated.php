<?php
declare(strict_types=1);
if(!class_exists('mysqli')){class mysqli {}}
require_once dirname(__DIR__).'/app/inc/Uc019DeniedWebOfferGuard.php';

final class DeniedFakeDb extends mysqli {
 public array $queries=[];public array $arguments=[];
 public function __construct(public array $rows,public bool $available=true){}
 public function prepare(string $sql): DeniedFakeStmt|false {
  if(!$this->available)return false;
  if(!str_starts_with($sql,'SELECT ') || !str_contains($sql,'usoc_secretary_denial_offer')
     || !str_contains($sql,'LIMIT 2') || preg_match('/\b(INSERT|UPDATE|DELETE)\b/i',$sql))
    throw new RuntimeException('Unsafe WEB denial SQL');
  $this->queries[]=$sql;return new DeniedFakeStmt($this,$this->rows);
 }
}
final class DeniedFakeStmt {
 public int $num_rows;public int $affected_rows=0;
 private array $references=[];private array $params=[];private int $cursor=0;
 public function __construct(private DeniedFakeDb $db,private array $rows){$this->num_rows=count($rows);}
 public function bind_param(string $types,mixed &...$values): bool{$this->params=[$types,...$values];return true;}
 public function execute(): bool{$this->db->arguments[]=$this->params;return true;}
 public function store_result(): bool{return true;}
 public function bind_result(mixed &...$vars): bool{foreach($vars as $i=>&$v){$this->references[$i]=&$v;}return true;}
 public function fetch(): bool{if(!isset($this->rows[$this->cursor]))return false;
  foreach($this->rows[$this->cursor++] as $i=>$value){$this->references[$i]=$value;}return true;}
 public function close(): void{}
}
$pass=0;
$eq=static function(mixed $want,mixed $got,string $label)use(&$pass):void{
 if($want!==$got)throw new RuntimeException($label.': '.var_export($got,true));$pass++;
};
$reject=static function(callable $check,string $label)use(&$pass):void{
 try{$check();}catch(RuntimeException){$pass++;return;}
 throw new RuntimeException('Accepted invalid '.$label);
};
putenv('SIF_ENV=development');putenv('SIF_UC019_SECRETARIA_DEV_ENABLED=0');
putenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED=1');putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1');
$eq(false,Uc019DeniedWebOfferGuard::mayDisplay(1,2),'disabled secretary gate');
$reject(static fn()=>Uc019DeniedWebOfferGuard::assertFrozenWebOffer(new DeniedFakeDb([]),101,201,1,'80.00'),'legacy denied gate off');
putenv('SIF_UC019_SECRETARIA_DEV_ENABLED=1');
$eq(true,Uc019DeniedWebOfferGuard::mayDisplay(1,2),'denied AP on DEV SIF');
$eq(true,Uc019DeniedWebOfferGuard::mayDisplay(0,2),'denied ordinary on DEV SIF');
foreach([[4,2],[1,1],[1,0],[0,1]] as[$type,$state])
 $eq(false,Uc019DeniedWebOfferGuard::mayDisplay($type,$state),'unrelated discount not shown');
$request='12345678-1234-4234-8234-1234567890ab';
$ap=[101,201,1,2,'80.00',null,null,1,'100.00','20.00','80.00',$request,'AFFILIATE_DISCOUNT'];
$db=new DeniedFakeDb([$ap]);
$preview=Uc019DeniedWebOfferGuard::assertFrozenWebOffer($db,101,201,1,'80.00');
$eq(['target_type'=>1,'request_id'=>$request,'amount'=>'80.00','source'=>'WEB_DENIAL_PREVIEW_ONLY'],$preview,'AP frozen preview');
$eq([['ii',101,201]],$db->arguments,'bound authoritative IDs');
$eq(1,count($db->queries),'only one SELECT');
$eq(true,str_contains($db->queries[0],'i.`ANY`'),'quoted WEB year column');
$ordinary=$ap;$ordinary[2]=$ordinary[7]=0;$ordinary[4]=$ordinary[10]='100.00';$ordinary[9]='0.00';
$eq('100.00',Uc019DeniedWebOfferGuard::assertFrozenWebOffer(new DeniedFakeDb([$ordinary]),101,201,0,'100.00')['amount'],'ordinary full price');
foreach([[],[$ap,$ap]]as $rows)
 $reject(static fn()=>Uc019DeniedWebOfferGuard::assertFrozenWebOffer(new DeniedFakeDb($rows),101,201,1,'80.00'),'missing or duplicate quote');
$reject(static fn()=>Uc019DeniedWebOfferGuard::assertFrozenWebOffer(new DeniedFakeDb([$ap],false),101,201,1,'80.00'),'missing schema');
foreach([
 [0,102],[1,202],[2,0],[3,0],[4,'90.00'],[5,'ENTITY_FINANCING'],[6,'USOC'],
 [7,0],[8,'120.00'],[9,'40.00'],[10,'70.00'],[11,'not-a-request'],
 [12,'UNKNOWN'],[8,100.0],[10,'80.001'],[0,'101spoof']
]as[$column,$value]){
 $row=$ap;$row[$column]=$value;
 $reject(static fn()=>Uc019DeniedWebOfferGuard::assertFrozenWebOffer(new DeniedFakeDb([$row]),101,201,1,'80.00'),'tampered quote '.$column);
}
$reject(static fn()=>Uc019DeniedWebOfferGuard::assertFrozenWebOffer(new DeniedFakeDb([$ap]),101,201,1,'81.00'),'browser/WEB amount conflict');
$reject(static fn()=>Uc019DeniedWebOfferGuard::assertFrozenWebOffer(new DeniedFakeDb([$ap]),101,201,0,'80.00'),'wrong target');
putenv('SIF_ENV=production');
$reject(static fn()=>Uc019DeniedWebOfferGuard::assertFrozenWebOffer(new DeniedFakeDb([$ap]),101,201,1,'80.00'),'production never enabled');
putenv('SIF_ENV=development');putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=0');
$eq(false,Uc019DeniedWebOfferGuard::mayDisplay(1,2),'no legacy-drain confirmation');
echo "UC019 denied WEB offer: {$pass} PASS / 0 FAIL (simulated mysqli, no real payments)\n";
