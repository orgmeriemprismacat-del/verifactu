<?php

declare(strict_types=1);
/** PHP -n: exercise the real source-inspector PHP with fake SQL, no database. */
if (class_exists('mysqli', false)) {
    fwrite(STDERR, "Fake mysqli test requires php -n\n");
    exit(2);
}
class Uc111JasomStageOutbox {
    const SOURCE_KIND='INSCRIPCIO';
    const EVENT_KIND='NOVICE_JASOM_STAGE_REQUESTED';
    public static function idempotencyKey(int $id): string {
        if ($id<=0) throw new RuntimeException('UC111_STAGE_OUTBOX_ID_INVALID');
        return 'UC111|JASOM|INSCRIPCIO:'.$id;
    }
}
final class MockStageStmt {
    public int $num_rows;
    public bool $closed=false;
    public array $inputs=[];
    private array $outputRefs=[];
    private int $cursor=0;
    public function __construct(private array $plan) { $this->num_rows=count($plan['rows']??[]); }
    public function bind_param(string $types, &...$params): bool {
        $this->inputs=['types'=>$types,'args'=>$params];
        return $this->plan['bind_ok']??true;
    }
    public function execute(): bool { return $this->plan['execute_ok']??true; }
    public function store_result(): bool { return $this->plan['store_ok']??true; }
    public function bind_result(&...$variables): bool {
        foreach($variables as &$v) $this->outputRefs[]=&$v;
        return $this->plan['bind_result_ok']??true;
    }
    public function fetch(): ?bool {
        if(($this->plan['fetch_error']??false)===true)return false;
        if(!isset($this->plan['rows'][$this->cursor]))return null;
        foreach($this->plan['rows'][$this->cursor++] as $i=>$value) $this->outputRefs[$i]=$value;
        return true;
    }
    public function close(): void { $this->closed=true; }
}
if (!class_exists('mysqli', false)) {
class mysqli {
    public array $statements=[];
    public array $sql=[];
    public function __construct(private array $plans) {}
    public function prepare(string $sql): MockStageStmt|false {
        $plan=array_shift($this->plans);
        if(!is_array($plan))throw new LogicException('Unexpected SQL');
        $this->sql[]=$sql;
        if(($plan['prepare_ok']??true)===false)return false;
        $stmt=new MockStageStmt($plan);
        $this->statements[]=$stmt;
        return $stmt;
    }
}
}
require dirname(__DIR__).'/app/inc/Uc111JasomStageSourceInspector.php';
$passed=0;
function yes(bool $ok): void {global $passed; if(!$ok)throw new RuntimeException('Unexpected inspector result'); ++$passed;}
function nope(callable $f): void {global $passed;try{$f();}catch(RuntimeException $e){if($e->getMessage()!=='UC111_STAGE_SOURCE_REVIEW_REQUIRED')throw $e;$passed++;return;}throw new RuntimeException('Inspector accepted corrupt state');}
$uuid='a981d09c-f820-4f54-93aa-e33a17ab2012';
$digest=hash('sha256','uc111:stage-intent:v1|77|90');
$valid=[
 'kind'=>'INSCRIPCIO','source_id'=>'77','event'=>'NOVICE_JASOM_STAGE_REQUESTED',
 'digest'=>$digest,'status'=>'PENDING','claim'=>null,'ack'=>null,'attempts'=>0,
 'course'=>'JASOM','idpag'=>90,'enrollment_status'=>'0','novice_status'=>'0',
 'receipt_channel'=>'CURS','receipt_status'=>'COMMITTED','receipt_idpag'=>'90',
];
$observed=Uc111JasomStageSourceInspector::verify($valid,77,'PENDING',null);
yes($observed===['fingerprint'=>$digest,'idpag'=>90]);
$processing=array_replace($valid,['status'=>'PROCESSING','claim'=>$uuid,'attempts'=>1]);
yes(Uc111JasomStageSourceInspector::verify($processing,77,'PROCESSING',$uuid)['fingerprint']===$digest);
foreach ([0,1,4] as $attempts)yes(Uc111JasomStageSourceInspector::verify(array_replace($valid,['attempts'=>$attempts]),77,'PENDING',null)['idpag']===90);
foreach ([1,3,5] as $attempts)yes(Uc111JasomStageSourceInspector::verify(array_replace($processing,['attempts'=>(string)$attempts]),77,'PROCESSING',$uuid)['idpag']===90);
$invalid=[
 ['kind'=>'OTHER'],['source_id'=>77],['source_id'=>'076'],['event'=>'OTHER'],
 ['digest'=>str_repeat('a',64)],['digest'=>strtoupper($digest)],['digest'=>null],
 ['course'=>'USOC'],['course'=>'jasom'],['idpag'=>91],['idpag'=>0],['idpag'=>'090'],['idpag'=>1.1],
 ['enrollment_status'=>'M'],['enrollment_status'=>null],['novice_status'=>1],['novice_status'=>null],['novice_status'=>'00'],['novice_status'=>false],
 ['receipt_channel'=>'TALLER'],['receipt_status'=>'STARTED'],['receipt_idpag'=>91],['receipt_idpag'=>null],
 ['status'=>'ACKNOWLEDGED'],['status'=>'REVIEW_REQUIRED'],['claim'=>$uuid],['ack'=>$uuid],
 ['attempts'=>5],['attempts'=>'0e0'],['attempts'=>-1],
];
foreach($invalid as $m)nope(static fn()=>Uc111JasomStageSourceInspector::verify(array_replace($valid,$m),77,'PENDING',null));
foreach ([['claim'=>null],['claim'=>'bad'],['claim'=>strtoupper($uuid)],['ack'=>$uuid],['attempts'=>0],['attempts'=>6],['status'=>'PENDING']] as $m)
    nope(static fn()=>Uc111JasomStageSourceInspector::verify(array_replace($processing,$m),77,'PROCESSING',$uuid));
nope(static fn()=>Uc111JasomStageSourceInspector::verify($valid,77,'PENDING',$uuid));
nope(static fn()=>Uc111JasomStageSourceInspector::verify($processing,77,'PROCESSING',null));
nope(static fn()=>Uc111JasomStageSourceInspector::verify($processing,77,'PROCESSING','invalid'));
nope(static fn()=>Uc111JasomStageSourceInspector::verify($valid,0,'PENDING',null));
nope(static fn()=>Uc111JasomStageSourceInspector::verify($valid,77,'REVIEW_REQUIRED',null));
// Exercise actual mysqli-bound code, including incomplete/double joins and all DB errors.
$cols=array_values($valid);
$db=new mysqli([['rows'=>[$cols]]]);
yes(Uc111JasomStageSourceInspector::inspect($db,77)['fingerprint']===$digest);
yes(count($db->sql)===1&&str_contains($db->sql[0],'LIMIT 2')&&str_contains($db->sql[0],'uc107_enrollment_receipt'));
yes(str_contains($db->sql[0], 'information_schema.TABLES') && str_contains($db->sql[0], "UPPER(t.ENGINE)='INNODB'") && str_contains($db->sql[0], "('inscripcions','recent_titulat','uc107_enrollment_receipt','web_sif_integration_outbox')"));
yes(!str_contains(strtoupper($db->sql[0]),'DNI')&&!str_contains(strtoupper($db->sql[0]),'CORREU'));
yes($db->statements[0]->inputs===['types'=>'is','args'=>[77,'UC111|JASOM|INSCRIPCIO:77']]);
yes($db->statements[0]->closed);
$db=new mysqli([['rows'=>[array_values($processing)]]]);
yes(Uc111JasomStageSourceInspector::inspect($db,77,'PROCESSING',$uuid)['idpag']===90);
foreach ([[], [$cols,$cols], [array_replace($cols,[3=>'bad'])]] as $rows){
 $x=new mysqli([['rows'=>$rows]]);nope(static fn()=>Uc111JasomStageSourceInspector::inspect($x,77));yes($x->statements[0]->closed);
}
foreach ([['prepare_ok'=>false],['bind_ok'=>false],['execute_ok'=>false],['store_ok'=>false],['bind_result_ok'=>false],['fetch_error'=>true]] as $err){
 $x=new mysqli([$err+['rows'=>[$cols]]]);nope(static fn()=>Uc111JasomStageSourceInspector::inspect($x,77));
 if($x->statements!==[])yes($x->statements[0]->closed);
}
nope(static fn()=>Uc111JasomStageSourceInspector::inspect(new mysqli([]),0));
nope(static fn()=>Uc111JasomStageSourceInspector::inspect(new mysqli([]),77,'PROCESSING',null));
echo "UC111 source inspector: $passed PASS / 0 FAIL (PHP fake mysqli, no real DB).\n";
