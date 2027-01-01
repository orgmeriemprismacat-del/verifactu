<?php
declare(strict_types=1);
require __DIR__.'/contract.php';
require dirname(__DIR__,3).'/src/autoload.php';
use EconomicFinalReconstruction as R;
use Prisma\Sif\Service\HistoricalReceiptExactPartition as Partition;
use Prisma\Sif\Exception\SifException;
$n=0;
function rejects(callable $f,string $label):void{
    try{$f();}catch(DomainException|SifException $e){ok(true,$label);return;}
    throw new RuntimeException('Expected '.$label);
}
$h=str_repeat('a',64);
$p=['artifact_kind'=>'REDSYS_SETTLEMENT','decision'=>['kind'=>'FUND_PARTITION','payment'=>$pay,'method'=>'REDSYS','ref'=>'12345678','idpag'=>11,'amount'=>'60.00','date'=>'2025-01-01 10:00:00','bindings_sha256'=>$h]];
ok(R::proof($p)===$p['decision'],'fund scope');
ok(EconomicFinalOwners::type($p)==='factures','fund role');
rejects(fn()=>R::proof(array_replace($p,['artifact_kind'=>'COMMERCIAL_ORIGINAL_TERMS'])),'no unverified receipt type');
$bad=$p;$bad['decision']['amount']='-60.00';rejects(fn()=>R::proof($bad),'negative receipt');
$bad=$p;$bad['decision']['arbitrary_sql']='INSERT';rejects(fn()=>R::proof($bad),'no uncontrolled SQL');
$lots=[$root=>['id_insc'=>3,'amount'=>'60.00']];
$lines=[12=>['uuid_factura'=>$doc,'id_insc'=>3,'net_cents'=>4000],13=>['uuid_factura'=>$doc,'id_insc'=>3,'net_cents'=>2000]];
$b=Partition::solve($lots,$lines,[],[$doc=>6000]);
$expected=R::fundRows($b,R::command($h));
ok(count($expected)===2&&$expected[0]['IMPORT']==='40.00'&&$expected[1]['IMPORT']==='20.00','split exact');
ok($expected[0]['UUID_LOT']!==$expected[1]['UUID_LOT']&&$expected[0]['UUID_LOT']!==$root,'native logical identity');
ok(R::state($expected,$expected),'verified exact replay');
ok(!R::state([],$expected),'uncommitted');
rejects(fn()=>R::state([$expected[0]],$expected),'partial write cannot be repaired blindly');
$wrong=$expected;$wrong[0]['COMMAND_ID']=R::command(str_repeat('b',64));rejects(fn()=>R::state($wrong,$expected),'different command rejected');
$lines[12]['net_cents']=5000;$lines[13]['net_cents']=5000;rejects(fn()=>Partition::solve($lots,$lines,[],[$doc=>6000]),'ambiguous split');
$one=Partition::solve($lots,[12=>['uuid_factura'=>$doc,'id_insc'=>3,'net_cents'=>6000]],[],[$doc=>6000]);
ok(R::fundRows($one,R::command($h))[0]['UUID_LOT']===null,'one binding not slice');
$proof=['artifact_kind'=>'ORIGINAL_OPERATION_LINE_LINK','decision'=>['kind'=>'OPERATION_LINK','operation'=>$pay,'commercial_line'=>$root,'invoice'=>123,'line'=>1,'student'=>3,'amount'=>'60.00']];
ok(EconomicFinalOwners::type($proof)==='factures','operation link role');
$proof=['artifact_kind'=>'ORIGINAL_WEB_PROMOTION_SNAPSHOT','decision'=>['kind'=>'TEMPORAL_RESTORE','student'=>3,'stacked'=>false]];
ok(EconomicFinalOwners::type($proof)==='web','temporal role');
$member=['ID'=>'3','IDPAG'=>'11','TIPUS_DESC'=>'12','CURS'=>'ABC','MES'=>'1','A_PAGAR'=>'90.00'];
$row=['ID_INSC'=>3,'IDPAG'=>11,'ID_PREU'=>1,'TIPUS'=>12,'DESCOMPTE_ID'=>2,'CURS_SCOPE'=>'TOTS','MES_SCOPE'=>'TOTS','ENROLLMENT_COURSE_CODE'=>'ABC','ENROLLMENT_HOURS'=>'20','ENROLLMENT_EDITION'=>'1',
'RULE_VALID_FROM_EPOCH'=>100,'RULE_VALID_TO_EPOCH'=>200,'RULE_EVALUATED_AT_EPOCH'=>150,'PERCENTATGE'=>10,'BASE_AMOUNT'=>'100.00','DISCOUNT_AMOUNT'=>'10.00','NET_AMOUNT'=>'90.00',
'RULE_FINGERPRINT'=>hash('sha256',json_encode(['UC020C:ENROLLMENT:v2',2,1,12,'TOTS','TOTS','ABC','20','1',100,200,10,10000,9000],JSON_THROW_ON_ERROR)),
'CREATED_AT'=>'2025-01-01 10:00:00'];
$original=['format'=>'PRISMA_ORIGINAL_WEB_PROMOTION_SNAPSHOT_V1','environment'=>'production','temporal'=>$row,'stacked'=>null];
$r=R::snapshots($proof['decision'],$original,$member);
ok($r['temporal']['CREATED_AT']===$row['CREATED_AT']&&$r['temporal']['ID_INSC']==='3','original time and identity retained');
rejects(fn()=>R::snapshots($proof['decision'],array_replace($original,['environment'=>'development']),$member),'no DEV records');
rejects(fn()=>R::snapshots($proof['decision'],$original,array_replace($member,['A_PAGAR'=>'100.00'])),'no repricing');
$invalid=$original;$invalid['temporal']['RULE_FINGERPRINT']=$h;rejects(fn()=>R::snapshots($proof['decision'],$invalid,$member),'fingerprint invalid');
$invalid=$original;$invalid['temporal']['ID_INSC']=4;rejects(fn()=>R::snapshots($proof['decision'],$invalid,$member),'wrong enrollment');
$stack=['ID_INSC'=>3,'IDPAG'=>11,'TEMPORAL_RULE_FINGERPRINT'=>$row['RULE_FINGERPRINT'],'COUPON_ROW_FINGERPRINT'=>$h,
'QUOTE_FINGERPRINT'=>hash('sha256',json_encode(['UC020C:CODE:QUOTE:v1',8,'CODE',1,0,10,10000,9000,9000,1000,900,1900,8100],JSON_THROW_ON_ERROR)),
'COUPON_ID'=>8,'COUPON_CODE'=>'CODE','COUPON_ACUM'=>1,'COUPON_MODE'=>0,'COUPON_PERCENT'=>10,'BASE_AMOUNT'=>'100.00','TEMPORAL_NET_AMOUNT'=>'90.00','TEMPORAL_DISCOUNT_AMOUNT'=>'10.00','COUPON_BASIS_AMOUNT'=>'90.00','COUPON_DISCOUNT_AMOUNT'=>'9.00','TOTAL_DISCOUNT_AMOUNT'=>'19.00','FINAL_NET_AMOUNT'=>'81.00',
'COMPOSITE_FINGERPRINT'=>hash('sha256',json_encode(['UC020C:STACKED:ENROLLMENT:v1',3,11,$row['RULE_FINGERPRINT'],$h,hash('sha256',json_encode(['UC020C:CODE:QUOTE:v1',8,'CODE',1,0,10,10000,9000,9000,1000,900,1900,8100],JSON_THROW_ON_ERROR)),8,'CODE',1,0,10,10000,9000,1000,900,1900,8100],JSON_THROW_ON_ERROR)),'CREATED_AT'=>'2025-01-01 10:00:00'];
$original['stacked']=$stack;$decision=array_replace($proof['decision'],['stacked'=>true]);$member['A_PAGAR']='81.00';
ok(R::snapshots($decision,$original,$member)['stacked']['FINAL_NET_AMOUNT']==='81.00','paired original');
rejects(fn()=>R::snapshots($decision,array_replace($original,['stacked'=>null]),$member),'no half original');
$original['stacked']['COUPON_ACUM']=0;rejects(fn()=>R::snapshots($decision,$original,$member),'no fabricated coupon');
$candidate=['status'=>'FUND_PARTITION_OWNER_CANDIDATE','payment'=>$pay,'bindings'=>$one,'apply_authorized'=>false,'requires_fresh_recheck'=>true,'evidence_sha256'=>$h];
$c=R::candidateQueue([$candidate]);
ok($c[0]['bindings_sha256']===MigrationEconomic::hash($one)&&$c[0]['apply_authorized']===false&&$c[0]['requires_original_review']===true,'candidate not approval');
rejects(fn()=>R::candidateQueue([$candidate,$candidate]),'no duplicate candidate');
rejects(fn()=>R::candidateQueue([array_replace($candidate,['apply_authorized'=>true])]),'no unauthorized candidate');
// PDO double: record only statement intent; never open a database.
class RebuildStatement extends PDOStatement {
    public function __construct(private RebuildPdo $owner,private string $sql){}
    public function execute(?array $params=null):bool{$this->owner->writes[]=[$this->sql,$params];return true;}
    public function rowCount():int{return 1;}
}
class RebuildPdo extends PDO {
    public array $writes=[];public bool $active=true;
    public function __construct(){}
    public function inTransaction():bool{return $this->active;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{return new RebuildStatement($this,$query);}
}
$db=new RebuildPdo();$plan=['kind'=>'FUND_PARTITION','rows'=>$expected,'existing'=>true];
R::apply($db,$plan);ok($db->writes===[],'verified replay never writes');
$plan['existing']=false;R::apply($db,$plan);
ok(count($db->writes)===2&&str_starts_with($db->writes[0][0],'INSERT INTO historical_fund_fiscal_slice '),'only native slices planned');
$db->writes=[];R::apply($db,['kind'=>'FUND_PARTITION','rows'=>R::fundRows($one,R::command($h)),'existing'=>false]);
ok(count($db->writes)===1&&str_starts_with($db->writes[0][0],'INSERT INTO historical_fund_fiscal_link '),'only native link planned');
$db->writes=[];$db->active=false;rejects(fn()=>R::apply($db,$plan),'transaction required');ok(!$db->writes,'no writes outside transaction');
echo "OK $n reconstruction assertions\n";
