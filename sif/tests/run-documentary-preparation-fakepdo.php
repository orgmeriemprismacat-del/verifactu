<?php
declare(strict_types=1);
require __DIR__.'/run-uc020b-canonical-backend-fakepdo.php';
require __DIR__.'/../../intranet/app/UC020bSecretaryEvidenceGate.php';
use Prisma\Sif\Service\SensitiveDiscountSecretaryPreparationService as Preparation;
use Prisma\Sif\Service\DiscountEvidenceGrantAdminService as Grants;
final class PreparationPdo extends Uc020bProjectionFlowPdo {
 public function prepare(string $sql,array $options=[]):PDOStatement|false {
  $s=preg_replace('/\s+/',' ',trim($sql));
  if(str_starts_with($s,'SELECT DATABASE()')||($this->side==='SIF'&&(
   str_contains($s,'FROM commercial_operation ')||str_contains($s,'FROM commercial_operation_party ')||str_contains($s,'FROM discount_validation ')
   ||str_contains($s,'FROM discount_evidence_access_grant')||str_contains($s,'FROM information_schema.COLUMNS')
   ||str_starts_with($s,'INSERT INTO commercial_operation')||str_starts_with($s,'INSERT INTO discount_validation')
   ||str_starts_with($s,'INSERT INTO discount_evidence_access_grant')||str_starts_with($s,'UPDATE discount_evidence_access_grant')))){
   $this->queries[]=$s;return new PreparationStatement($this,$s);
  }
  return parent::prepare($sql,$options);
 }
}
final class PreparationStatement extends PDOStatement {
 private array $rows=[];private int $affected=0;
 public function __construct(private PreparationPdo $db,private string $sql){}
 public function execute(?array $parameters=null):bool{
  $p=$parameters??[];$d=&$this->db->data;$s=$this->sql;$this->rows=[];$this->affected=0;
  if(str_starts_with($s,'SELECT DATABASE()'))$this->rows=[['schema_name'=>$this->db->side==='SIF'?'sif_dev':'web_dev']];
  elseif(str_contains($s,'FROM information_schema.COLUMNS'))$this->rows=[['DATA_TYPE'=>'varchar','CHARACTER_MAXIMUM_LENGTH'=>30,'IS_NULLABLE'=>'YES','EXTRA'=>'']];
  elseif(str_contains($s,'FROM commercial_operation_party '))$this->rows=is_array($d['party'])?[$d['party']]:[];
  elseif(str_contains($s,'FROM discount_evidence_access_grant')){
   $actor=str_contains($s,' g ')?$p[0]:$p[1];$code=$p[2];$grant=$d['case_grants'][$actor.'|'.$code]??null;
   if($grant!==null&&(!str_contains($s,' g ')||($grant['REVOKED_AT']===null&&$grant['EXPIRES_AT']>gmdate('Y-m-d H:i:s'))))
    $this->rows=[['UUID_VALIDATION'=>$d['case']['UUID_VALIDATION']]+$grant];
  }elseif(str_contains($s,'FROM discount_validation ')){
   if(is_array($d['case'])){
    if(str_contains($s,'JOIN commercial_operation'))$this->rows=[$d['case']+$d['operation']];
    elseif(str_contains($s,'IDEMPOTENCY_KEY='))$this->rows=$d['case']['IDEMPOTENCY_KEY']===$p[0]?[$d['case']]:[];
    else $this->rows=[$d['case']];
   }
  }elseif(str_contains($s,'FROM commercial_operation ')){
   if(is_array($d['operation'])){
    if(str_contains($s,'IDEMPOTENCY_KEY ='))$this->rows=$d['operation']['IDEMPOTENCY_KEY']===$p[0]?[$d['operation']]:[];
    else $this->rows=[$d['operation']];
   }
  }elseif(str_starts_with($s,'INSERT INTO commercial_operation_party')){
   $keys=['UUID_OPERATION','PARTY_KEY','PARTY_ROLE','LEGACY_PERSON_ID','NIF_CIF','NOM_RAO','EMAIL','PRODUCT_CODE','PRODUCT_EDITION','LINE_AMOUNT','SNAPSHOT_JSON'];
   $d['party']=array_combine($keys,$p);$this->changed();
  }elseif(str_starts_with($s,'INSERT INTO commercial_operation ')){
   preg_match('/\(([^)]+)\) VALUES/',$s,$m);$d['operation']=array_combine(array_map('trim',explode(',',$m[1])),$p);$this->changed();
  }elseif(str_starts_with($s,'INSERT INTO discount_validation ')){
   $keys=['UUID_VALIDATION','UUID_OPERATION','DISCOUNT_TYPE','SUBJECT_PARTY_KEY','RULE_VERSION','RULE_SNAPSHOT_JSON','REQUESTED_AT','IDEMPOTENCY_KEY'];
   $d['case']=array_combine($keys,$p)+['STATUS'=>'PENDING'];$this->changed();
  }elseif(str_starts_with($s,'INSERT INTO discount_evidence_access_grant ')){
   $d['case_grants'][$p[1].'|'.$p[2]]=['ACTOR_ID'=>$p[1],'REVOKED_AT'=>null,'GRANTED_BY'=>$p[3],'EXPIRES_AT'=>$p[4]];$this->changed();
  }elseif(str_starts_with($s,'UPDATE discount_evidence_access_grant ')){
   $d['case_grants'][$p[1].'|'.$p[2]]['REVOKED_AT']=gmdate('Y-m-d H:i:s');$this->changed();
  }else throw new LogicException('Unmodeled preparation query: '.$s);
  return true;
 }
 private function changed():void{if(!$this->db->inTransaction())throw new LogicException('Write outside transaction');++$this->db->writes;$this->affected=1;}
 public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
 public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):mixed{return $this->rows[0]??false;}
 public function fetchColumn(int $column=0):mixed{return isset($this->rows[0])?array_values($this->rows[0])[$column]:false;}
 public function errorCode():?string{return '00000';}public function errorInfo():array{return ['00000',null,null];}
 public function rowCount():int{return $this->affected;}public function closeCursor():bool{return true;}
}
putenv('SIF_ENV=development');
function prepFixture(string $type,bool $canonical=false):array{
 $sif=new PreparationPdo('SIF');$web=new PreparationPdo('WEB');
 $sif->data['case']=null;$sif->data['case_grants']=[];
 if(!$canonical){$sif->data['operation']=null;$sif->data['party']=null;}
 else{$sif->data['operation']+=['SOURCE_CHANNEL'=>'WEB','PRODUCT_TYPE'=>'CURS','IDEMPOTENCY_KEY'=>'UC020B|WEB_PENDING|ID_INSC:712'];
  $sif->data['party']+=['PARTY_KEY'=>'INSCRIPCIO:712','PARTY_ROLE'=>'PARTICIPANT'];}
 $web->data['web']['TIPUS_DESC']=(int)$type;$web->data['web']+=['NOM'=>'Synthetic','COGNOMS'=>'Person'];
 $web->data['pending']['QUOTE_FINGERPRINT']=hash('sha256',json_encode(['academic_lock'=>$web->data['pending']['ACADEMIC_KEY'],'request_hash'=>str_repeat('b',64),'course'=>'CF01','year'=>2026,'edition'=>'O1','type'=>(int)$type,'gross'=>'100.00','net'=>'80.00','idpag'=>901],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
 $intake=['pending_states'=>['PENDING_VALIDATION'],'beneficiary_roles'=>['PARTICIPANT'],'rules'=>[$type=>['product_codes'=>['CF01'],'rule_code'=>'DOCUMENTARY_TEST','rule_version'=>'synthetic-v1']]];
 $codes=[];foreach(['inspect','bind-approved-amount','prepare','complete','reconcile','reconcile-notification'] as $i=>$a)$codes[$a]='UC020B_PREP_'.$i;
 $projection=['roles_by_action'=>array_fill_keys(array_keys($codes),['SECRETARY']),'grant_codes_by_action'=>$codes];
 return [$sif,$web,$intake,['READ_EVIDENCE'=>['SECRETARY'],'DECIDE_DISCOUNT'=>['SECRETARY']],$projection];
}
function prepareCase(array $f,bool $authorized=true):array{
 [$sif,$web,$intake,$roles,$projection]=$f;
 return (new Preparation($intake,static fn()=>$authorized))->prepare($sif,$web,['actor_id'=>'owner','roles'=>['SECRETARY']],712,$roles,$projection);
}
foreach(['5','6','7','8'] as $type)foreach([false,true] as $canonical){
 $f=prepFixture($type,$canonical);[$sif,$web]=$f;$webBefore=$web->data;
 $out=prepareCase($f);
 $public=UC020bSecretaryEvidenceGate::enrollmentResult('prepare-enrollment',$out,712);
 ok($public['ok']===true&&$public['uuid_validation']===$out['uuid_validation'],"$type real prepared case passes real INTRA response gate");
 ok($out['status']==='PENDING'&&$out['needs_case_access']===true&&$out['allowed_actions']===[],"$type preparation exposes missing case access");
 ok($web->writes===0&&$web->data===$webBefore&&$sif->data['case_grants']===[],"$type preparation never changes WEB or silently grants access");
 ok($sif->writes===($canonical?1:3),"$type preparation appends only required SIF metadata");
 $writes=$sif->writes;$repeat=prepareCase($f);
 ok($out===$repeat&&$sif->writes===$writes&&!$sif->inTransaction()&&!$web->inTransaction(),"$type preparation retry reuses exact case");
 $case=$sif->data['case']['UUID_VALIDATION'];$admin=new Grants();$policy=$f[3];
 foreach($f[4]['grant_codes_by_action'] as $a=>$code)$policy[$code]=$f[4]['roles_by_action'][$a];
 $grant=$admin->change($sif,$policy,'owner',$case,'owner','SECRETARY','DECIDE_DISCOUNT',24,true);
 ok($grant['applied']===true,"$type owner can explicitly grant DECIDE before proof exists");
 $sif->data['evidence']=null;
 blocked(409,fn()=>$admin->change($sif,$policy,'owner',$case,'owner','SECRETARY','READ_EVIDENCE',24,true),"$type no READ grant without ready bytes metadata");
 foreach($f[4]['grant_codes_by_action'] as $code)$admin->change($sif,$policy,'owner',$case,'owner','SECRETARY',$code,24,true);
 $out=prepareCase($f);
 ok($out['needs_case_access']===false&&in_array('resolve-without-evidence',$out['allowed_actions'],true),"$type owner explicit case grants make denial and projection actionable");
 $writes=$sif->writes;$again=$admin->change($sif,$policy,'owner',$case,'owner','SECRETARY','DECIDE_DISCOUNT',24,true);
 ok($again['already_granted']===true&&$sif->writes===$writes,"$type grant replay does not extend validity");
 $admin->change($sif,$policy,'owner',$case,'owner','SECRETARY','DECIDE_DISCOUNT',24,true,true);
 blocked(403,fn()=>$admin->change($sif,$policy,'owner',$case,'owner','SECRETARY','DECIDE_DISCOUNT',24,true),"$type revoked grant cannot be revived");
 ok(prepareCase($f)['needs_case_access']===true,"$type live revocation becomes actionable missing access");
}
foreach(['paid','invoice','drift','bademail','boolean-tariff','no-authority'] as $bad){
 $f=prepFixture('5');
 if($bad==='paid')$f[1]->data['web']['PAGAMENT']='0.01';
 if($bad==='invoice')$f[1]->data['web']['FACTURA_RELACIONADA']=99;
 if($bad==='drift')$f[1]->data['catalogue']['documentary']=[['PREU'=>'79.00']];
 if($bad==='bademail')$f[1]->data['web']['CORREU']='';
 if($bad==='boolean-tariff')$f[1]->data['catalogue']['courses'][0]['ID_PREU']=true;
 blocked($bad==='no-authority'?403:409,fn()=>prepareCase($f,$bad!=='no-authority'),"preparation refuses $bad");
 ok($f[0]->writes===0&&$f[1]->writes===0&&$f[0]->data['case']===null,"$bad preparation does not fabricate case authority");
}
echo "Documentary preparation and explicit grants: $pass PASS / 0 FAIL (synthetic PDO, no real grants).\n";
