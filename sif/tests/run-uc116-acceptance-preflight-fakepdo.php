<?php
declare(strict_types=1);
namespace Prisma\Sif\Exception {final class SifException extends \RuntimeException {
    public static function validation(string $s):self{return new self($s,422);}
    public static function conflict(string $s):self{return new self($s,409);}
}}
namespace Prisma\Sif\Tests {
require dirname(__DIR__).'/src/Service/DiscountEvidenceAcceptancePreflight.php';
use Prisma\Sif\Service\DiscountEvidenceAcceptancePreflight;
final class FakeSifPdo extends \PDO {
    public bool $tx=false;
    public array $state;
    public int $commits=0,$rollbacks=0;
    public function __construct() {
        $key='legacy-dni-sha256:'.hash('sha256','AB123456');
        $this->state=['rows'=>[ ['VALIDATION_STATUS'=>'REJECTED','SUBJECT_PARTY_KEY'=>$key,
            'DISCOUNT_TYPE'=>'5','RULE_SNAPSHOT_JSON'=>json_encode(['idpag'=>710,'document_only'=>true]),
            'VALIDATED_AT'=>'2026-10-16 15:00:00','VALIDATED_BY'=>'secretary',
            'UUID_EVIDENCE'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'STORAGE_STATUS'=>'READY','CONTENT_HASH'=>str_repeat('a',64),
            'DELETED_AT'=>null,'DELETION_PROOF_HASH'=>null,'SOURCE_TYPE'=>'UC116_DOC','SOURCE_ID'=>'42','CLASSIFICATION'=>'NON_BILLABLE',
            'UUID_INTENT'=>null,'UUID_FACTURA'=>null,'WORK_STATUS'=>'AWAITING_RECONFIRMATION',
            'WORK_REQUEST'=>'UC116:review:abcdef','PARTY_KEY'=>$key] ], 'effects'=>false,'active_evidence'=>1,'erasure'=>null];
    }
    public function inTransaction():bool{return $this->tx;}
    public function beginTransaction():bool{$this->tx=true;return true;}
    public function commit():bool{$this->tx=false;$this->commits++;return true;}
    public function rollBack():bool{$this->tx=false;$this->rollbacks++;return true;}
    public function prepare(string $sql,array $options=[]):\PDOStatement|false{return new FakeSifStmt($this,$sql);}
}
final class FakeSifStmt extends \PDOStatement {
    private array $data=[];
    public function __construct(private FakeSifPdo $db,private string $sql){}
    public function execute(?array $params=null):bool{
        $this->data=[];
        if(str_contains($this->sql,'FROM discount_validation v'))$this->data=$this->db->state['rows'];
        elseif(str_contains($this->sql,"WORK_KIND='ERASURE'")) {
            $this->data=$this->db->state['erasure']===null?[]:$this->db->state['erasure'];
        }
        elseif(str_contains($this->sql,'SELECT COUNT(*) FROM discount_evidence')) {
            $this->data=[['COUNT(*)'=>$this->db->state['active_evidence']]];
        }
        elseif(str_contains($this->sql,'FROM redsys_payment_intent')||str_contains($this->sql,'FROM commercial_operation WHERE')||str_contains($this->sql,'FROM factura_linia')) {
            $this->data=$this->db->state['effects']?[['UUID'=>'exists']]:[];
        }else throw new \RuntimeException('Unexpected SQL');return true;
    }
    public function fetchAll(int $mode=\PDO::FETCH_DEFAULT,...$args):array{return $this->data;}
    public function fetchColumn(int $column=0):mixed {
        $row=array_shift($this->data);return is_array($row)?array_values($row)[$column]??false:false;
    }
    public function fetch(int $mode=\PDO::FETCH_DEFAULT,int $cursorOrientation=\PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed {
        return array_shift($this->data)?:false;
    }
}
$pass=0;
function ok(bool $v,string $label):void{global $pass;if(!$v)throw new \RuntimeException('FAIL '.$label);$pass++;}
function deny(callable $fn,string $label):void{
    try{$fn();}catch(\Throwable){ok(true,$label);return;}throw new \RuntimeException('Unexpected pass '.$label);
}
function erased(FakeSifPdo $db):void {
    $evidence=$db->state['rows'][0]['UUID_EVIDENCE'];
    $at='2027-01-16 15:01:00';
    $request='uc116-erase:'.$evidence;
    $binding=str_repeat('c',64);
    $db->state['rows'][0]['STORAGE_STATUS']='DELETED';
    $db->state['rows'][0]['DELETED_AT']=$at;
    $db->state['rows'][0]['DELETION_PROOF_HASH']=hash('sha256',json_encode([
        'request'=>$request,'binding_hash'=>$binding,'absent_at'=>$at
    ],JSON_THROW_ON_ERROR));
    $db->state['active_evidence']=0;
    $db->state['erasure']=[[
        'REQUEST_ID'=>$request,'STATUS'=>'DONE','PAYLOAD_HASH'=>$binding,
        'COMPLETED_AT'=>$at
    ]];
}
$id='12345678-1234-4234-8234-123456789012';$request='UC116:review:abcdef';
$party='legacy-dni-sha256:'.hash('sha256','AB123456');
$srv=new DiscountEvidenceAcceptancePreflight();$db=new FakeSifPdo();
$ok=$srv->check($db,42,710,$id,$request,$party);
ok($ok['eligible']===true,'denial allowed');ok($db->commits===1&&!$db->tx,'read transaction committed');
foreach([
    ['VALIDATION_STATUS','APPROVED'],['WORK_STATUS','PENDING_PROJECTION'],['SOURCE_TYPE','CURS'],
    ['SOURCE_ID','43'],['CLASSIFICATION','BILLABLE'],['UUID_INTENT','intent'],['UUID_FACTURA','invoice'],
    ['DISCOUNT_TYPE','4'],['VALIDATED_BY',null],['STORAGE_STATUS','PREPARED'],['RULE_SNAPSHOT_JSON','{}'],['PARTY_KEY','wrong'],['SUBJECT_PARTY_KEY','wrong'],['WORK_REQUEST','different'],
] as [$key,$value]){
    $d=new FakeSifPdo();$d->state['rows'][0][$key]=$value;
    deny(fn()=>$srv->check($d,42,710,$id,$request,$party),'reject '.$key);
    ok($d->rollbacks===1,'rollback '.$key);
}
// Ready and physically erased evidence have different integrity requirements.
foreach ([
    ['STORAGE_STATUS','DELETED'], // Deleted without tombstone is not valid.
    ['CONTENT_HASH','tampered'],
    ['DELETED_AT','2026-10-16 15:01:00'], // READY cannot be already deleted.
    ['DELETION_PROOF_HASH',str_repeat('b',64)], // READY cannot carry deletion proof.
] as [$field,$value]) {
    $d=new FakeSifPdo();$d->state['rows'][0][$field]=$value;
    deny(fn()=>$srv->check($d,42,710,$id,$request,$party),'custody inconsistency '.$field);
    ok($d->rollbacks===1,'custody rollback '.$field);
}
$d=new FakeSifPdo();erased($d);
ok($srv->check($d,42,710,$id,$request,$party)['eligible']===true,
    'deleted evidence with verified tombstone retains reviewed denial');
$d=new FakeSifPdo();erased($d);$d->state['rows'][0]['DELETION_PROOF_HASH']='invalid';
deny(fn()=>$srv->check($d,42,710,$id,$request,$party),'invalid deletion proof hash');
$d=new FakeSifPdo();erased($d);$d->state['rows'][0]['DELETED_AT']=null;
deny(fn()=>$srv->check($d,42,710,$id,$request,$party),'missing deletion timestamp');
$d=new FakeSifPdo();$d->state['active_evidence']=2;
deny(fn()=>$srv->check($d,42,710,$id,$request,$party),'two active evidence versions');
$d=new FakeSifPdo();$d->state['active_evidence']=0;
deny(fn()=>$srv->check($d,42,710,$id,$request,$party),'READY evidence absent');
$d=new FakeSifPdo();$d->state['active_evidence']='invalid';
deny(fn()=>$srv->check($d,42,710,$id,$request,$party),'invalid evidence count');
$d=new FakeSifPdo();erased($d);$d->state['active_evidence']=1;
deny(fn()=>$srv->check($d,42,710,$id,$request,$party),'deleted reviewed proof with another live version');
foreach ([
    ['missing erasure work',static function(FakeSifPdo $d):void{$d->state['erasure']=null;}],
    ['unfinished erasure work',static function(FakeSifPdo $d):void{$d->state['erasure'][0]['STATUS']='PREPARED';}],
    ['different erased evidence',static function(FakeSifPdo $d):void{$d->state['erasure'][0]['REQUEST_ID']='uc116-erase:other';}],
    ['erasure finished at different instant',static function(FakeSifPdo $d):void{$d->state['erasure'][0]['COMPLETED_AT']='2027-01-16 15:02:00';}],
    ['different stored binding',static function(FakeSifPdo $d):void{$d->state['erasure'][0]['PAYLOAD_HASH']=str_repeat('d',64);}],
] as [$label,$mutate]) {
    $d=new FakeSifPdo();erased($d);$mutate($d);
    deny(fn()=>$srv->check($d,42,710,$id,$request,$party),$label);
}
$d=new FakeSifPdo();$d->state['effects']=true;
deny(fn()=>$srv->check($d,42,710,$id,$request,$party),'refuse economic effects');
foreach(['bad','00000000-0000-0000-0000-000000000000'] as $invalid){
    deny(fn()=>$srv->check(new FakeSifPdo(),42,710,$invalid,$request,$party),'invalid uuid');
}
$d=new FakeSifPdo();$d->state['rows'][]=$d->state['rows'][0];
deny(fn()=>$srv->check($d,42,710,$id,$request,$party),'ambiguous review');
$d=new FakeSifPdo();$d->state['rows']=[];
deny(fn()=>$srv->check($d,42,710,$id,$request,$party),'missing review');
echo "UC116 SIF acceptance checkpoint: $pass PASS / 0 FAIL\n";
}
