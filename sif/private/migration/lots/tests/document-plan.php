<?php
declare(strict_types=1);
// Pure local contract: no DB, no production service, no business data.
require_once dirname(__DIR__).'/document-plan.php';
require_once dirname(__DIR__,2).'/incremental-dev/panell/base.php';
require_once dirname(__DIR__,2).'/produccio/jobs.php';
require_once dirname(__DIR__).'/model.php';
require_once dirname(__DIR__).'/adapters.php';
// Only the prodEvidence file read for the inventory contract below. The real
// function is tested by the production suite; load the actual core.
require_once dirname(__DIR__,2).'/produccio/core.php';
$C=MigrationDocumentPlan::class;$n=0;
function expect(bool $ok):void{global $n;if(!$ok)throw new RuntimeException('contract');$n++;}
function rejects(callable $f,string $reason):void{try{$f();}catch(DomainException $e){expect($e->getMessage()===$reason);return;}throw new RuntimeException('accepted '.$reason);}
$h=fn($s)=>hash('sha256',$s);$snapshot=$h('cut');$server='12345678-0000-0000-0000-000000000001';
$invoice=fn(int $id)=>['kind'=>'INVOICE','invoice'=>$id,'source_digest'=>$h('source'.$id),'decision'=>['approved'=>true,'proof'=>$h('proof'.$id),'type'=>'F1','students'=>[7,8],'amount'=>'10.00']];
$direct=$invoice(42);$dev=$direct;$dev['member_digests']=[7=>$h('7'),8=>$h('8')];$dev['dev_transfer']=['key'=>'INVOICE:42','dev_digest'=>$h('graph'),'source_digest'=>$direct['source_digest']];
$bridge=['kind'=>'BRIDGE','invoice'=>42,'source_digest'=>$direct['source_digest'],'decision'=>['approved'=>true,'proof'=>$h('bridge')]];
$price=['kind'=>'PRICE','decision'=>['idpag'=>7,'approved'=>true,'proof'=>$h('price')]];
$event=fn($kind,$ref,$proof)=>['kind'=>'EVENT','decision'=>['kind'=>$kind,'ref'=>$ref,'idpag'=>7,'approved'=>true,'proof'=>$h($proof)]];
$charge=$event('CHARGE','a','bank');$refund=$event('REFUND','a','refund');$charge2=$event('CHARGE','b','bank-b');
expect($C::key($direct)==='INVOICE:42'&&$C::key($dev)===$C::key($direct));
expect($C::key($bridge)!==$C::key($direct)&&$C::key($invoice(43))!==$C::key($direct));
expect($C::key($charge)!==$C::key($charge2)&&$C::key($charge)!==$C::key($refund));
expect($C::key($price)==='PRICE:7'&&$C::stage($charge)===4&&$C::stage($refund)===5);
$selected=[];$stats=['overlap_identical'=>0];$proofs=[];
$C::add($selected,$stats,$proofs,$direct,0,0,false);$C::add($selected,$stats,$proofs,$dev,1,1,true);
expect(count($selected)===1&&$stats['overlap_identical']===1&&$C::chosen($selected,$dev,1,1,0)&&!$C::chosen($selected,$direct,0,0,0));
$C::add($selected,$stats,$proofs,$bridge,0,1,false);$C::add($selected,$stats,$proofs,$invoice(43),0,2,false);
expect(count($selected)===3);
rejects(function()use($C,$selected,$stats,$proofs,$dev){$C::add($selected,$stats,$proofs,$dev,1,2,true);},'COORDINATED_DUPLICATE_SOURCE');
foreach(['proof','amount','students'] as $field){
    $altered=$dev;$altered['decision'][$field]='different';
    rejects(function()use($C,$direct,$altered){$s=[];$a=['overlap_identical'=>0];$p=[];$C::add($s,$a,$p,$direct,0,0,false);$C::add($s,$a,$p,$altered,1,0,true);},'COORDINATED_CONTENT_CONFLICT');
}
$altered=$dev;$altered['source_digest']=$h('changed');
rejects(function()use($C,$direct,$altered){$s=[];$a=['overlap_identical'=>0];$p=[];$C::add($s,$a,$p,$direct,0,0,false);$C::add($s,$a,$p,$altered,1,0,true);},'COORDINATED_CONTENT_CONFLICT');
$reordered=$direct;$reordered['decision']=array_reverse($reordered['decision'],true);
expect($C::comparable($reordered)===$C::comparable($direct));
$reordered['decision']['students']=[8,7];expect($C::comparable($reordered)!==$C::comparable($direct));
$C::add($selected,$stats,$proofs,$charge,2,0,false);$C::add($selected,$stats,$proofs,$charge2,2,1,false);$C::add($selected,$stats,$proofs,$refund,2,2,false);
expect(count($selected)===6);
$sameProof=$event('CHARGE','c','bank');rejects(function()use($C,$selected,$stats,$proofs,$sameProof){$C::add($selected,$stats,$proofs,$sameProof,2,3,true);},'COORDINATED_EVENT_PROOF_REUSED');
$fp=$C::fingerprints($selected);$next=$fp;unset($next['INVOICE:43']);$next['INVOICE:42']=$h('changed');$next['INVOICE:44']=$h('new');
expect($C::delta($fp,$next)===['new'=>1,'unchanged'=>4,'changed_review'=>1,'not_selected_review'=>1]);
// Compare actual job construction, not only the selection key. A cached
// source fixture and an empty original family need no DB calls or writes.
final class NoDocumentDb extends PDO{public function __construct(){}}
$src=['id'=>'42','factura_relacionada'=>'0','generada'=>'2024-12-01','entitat'=>'ASSOC','any'=>'2024','ordre'=>'4','num'=>'A2024/4','tipus'=>'A',
    'data'=>'2024-12-01 00:00:00','E_FACT'=>'0','import'=>'10.00','cif'=>'FIXTURE','rao'=>'Fixture','adreca'=>'Fixture','poblacio'=>'Fixture','cp'=>'00000'];
$de=['kind'=>'INVOICE','invoice'=>42,'source_digest'=>MigrationInitialSource::invoice($src),'decision'=>['approved'=>true,'proof'=>$h('real-fixture'),
    'type'=>'F1','entity'=>'ASSOC','before'=>0,'issuer'=>['name'=>'Fixture','nif'=>'FIXTURE'],'country'=>'ES','students'=>[],'family_members'=>[],
    'totals'=>['total'=>'10.00'],'lines'=>[['total'=>'10.00','concept'=>'Fixture']]]];
$ve=$de;$ve['decision']=array_reverse($ve['decision'],true);$ve['decision']['issuer']=array_reverse($ve['decision']['issuer'],true);
$ve['decision']['rectifies']=[];$ve['member_digests']=[];$ve['dev_transfer']=['key'=>'INVOICE:42','dev_digest'=>$h('dev-original'),'source_digest'=>$de['source_digest']];
$fake=new NoDocumentDb();$db=['gestio'=>$fake];$cache=['factures'=>[42=>$src],'inscripcions'=>[]];
$j1=prodJob($db,$de,$cache,true);$j2=prodJob($db,$ve,$cache,true);
expect($C::comparable($de)===$C::comparable($ve)&&serialize($j1)===serialize($j2)&&$j1['payload']['idempotency_key']==='HISTORIC_WEB_FACTURES:42');
$fixture=sys_get_temp_dir().'/coordinate-contract-'.bin2hex(random_bytes(6));mkdir($fixture,0700);
$save=function(array $p)use($fixture){$bytes=json_encode($p,JSON_THROW_ON_ERROR);$sha=hash('sha256',$bytes);file_put_contents($fixture.'/'.$sha,$bytes);return $sha;};
try{
    $manifest=['format'=>'GESTIO_INITIAL_DOCUMENTS_V1','source'=>'gestio','environment'=>'production','source_server'=>$server,'snapshot'=>$snapshot,'approved'=>true,'entries'=>[$direct]];
    $conf=['private'=>$fixture,'snapshot'=>$snapshot,'pins'=>['gestio'=>['server'=>$server]]];
    $one=$save($manifest);$other=$save(array_replace($manifest,['entries'=>[$bridge]]));
    $plan=['format'=>$C::FORMAT,'status'=>'COMPILED_REQUIRES_PROD_PREFLIGHT','go'=>'NO_GO','environment'=>'production','source'=>'gestio','snapshot'=>$snapshot,'source_server'=>$server,
        'dev_final_manifest'=>$h('final'),'gestio_index'=>$h('g-index'),'sif_dev_index'=>$h('d-index'),'fingerprint_index'=>$h('fingerprints'),'manifests'=>[$one,$other]];
    $planSha=$save($plan);$c=['scope'=>'INITIAL_DOCUMENTS','config'=>$conf,'manifests'=>[$one,$other],'document_plan'=>$planSha];
    expect(prodCoordinatedDocumentPlan($conf,$planSha)===$plan);expect(count(lotInventory($c))===2);
    rejects(fn()=>lotInventory(array_replace($c,['manifests'=>[$other,$one]])),'COORDINATED_MANIFEST_ORDER');
    rejects(fn()=>lotInventory(array_replace($c,['manifests'=>[$one]])),'COORDINATED_MANIFEST_ORDER');
    rejects(fn()=>lotInventory(array_replace($c,['scope'=>'DOCUMENTS'])),'INITIAL_DOCUMENT_SCOPE');
    rejects(fn()=>lotInventory(array_replace($c,['document_plan'=>''])),'PROOF_FORMAT');
    rejects(fn()=>prodInitialDocumentManifest(array_replace($manifest,['entries'=>[$direct,$direct]]),$conf),'INITIAL_DOCUMENT_DUPLICATE');
    $dup=$save(array_replace($manifest,['entries'=>[$direct,$invoice(43)]]));$plan['manifests']=[$one,$dup];
    rejects(fn()=>lotInventory(array_replace($c,['manifests'=>[$one,$dup],'document_plan'=>$save($plan)])),'INITIAL_DOCUMENT_DUPLICATE');
    rejects(fn()=>$C::validate($plan,$h('wrong'),$server),'COORDINATED_PLAN_REQUIRED');
    file_put_contents($fixture.'/'.$one,'modified');rejects(fn()=>lotInventory($c),'PROOF_CHANGED');
}finally{foreach(glob($fixture.'/*') as $f)unlink($f);rmdir($fixture);}
$C::supplementDisjoint(['INVOICE:42'=>$h('old')],['BRIDGE:42'=>$h('new')]);expect(true);
rejects(fn()=>$C::supplementDisjoint(['INVOICE:42'=>$h('old')],['INVOICE:42'=>$h('new')]),'SUPPLEMENT_BASELINE_OVERLAP');
rejects(fn()=>$C::supplementDisjoint(['BRIDGE:42'=>$h('old')],['BRIDGE:42'=>$h('old')]),'SUPPLEMENT_BASELINE_OVERLAP');
echo "COORDINATED DOCUMENT PLAN $n checks PASS\n";
