<?php
declare(strict_types=1);
require_once __DIR__.'/../uc130/CommercialPaymentSnapshot.php';
use Prisma\Intranet\Uc130\{CommercialPaymentSnapshot,CommercialValue};
$checks=0;
$check=static function(bool $ok,string $name)use(&$checks):void {if(!$ok)throw new RuntimeException('FAIL '.$name);++$checks;};
$reject=static function(callable $f,int $status,string $name)use($check):void {try{$f();}catch(Throwable $e){$check($e->getCode()===$status,$name);return;}throw new RuntimeException('Expected rejection '.$name);};
$billing=['name'=>'Empresa Exemple','nif'=>'B00000001','address'=>'Carrer Exemple 1','cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES','email'=>'fixture@example.test'];
$identity=hash('sha256','B00000001');$binding=['recipient_reference'=>'SIF:NIF-SHA256:'.$identity,'recipient_version'=>CommercialValue::hash($billing),'identity_hash'=>$identity];
$group=['group_id'=>'00000000-0000-4000-a000-000000000001','commercial_version'=>2,'company_reference'=>'1','members'=>[]];
foreach([1,2] as $id)$group['members'][]=['id_insc'=>$id,'current_cents'=>8000,'course_edition'=>'2026/10/C'.$id.' · edition-'.$id,'source_reference'=>'WEB:inscripcions:'.$id.'|curs:edition-'.$id,'tariff_version'=>'tariff-1','price_basis'=>'tariff','origin_idpag_reference'=>(string)(10+$id)];
$built=CommercialPaymentSnapshot::build($group,[2,1],[1=>$binding,2=>$binding]);
$check($built['snapshot']['enrollment_ids']===[1,2]&&$built['total_cents']===16000,'exact immutable selected effective scope');
$check($built['snapshot']['lines'][0]['origin_idpag_reference']==='11'&&$built['snapshot']['lines'][1]['origin_idpag_reference']==='12','historical identifiers preserved');
$check($built===CommercialPaymentSnapshot::build($group,[1,2],[2=>$binding,1=>$binding]),'canonical idempotent snapshot');
$check($built['payload_hash']===CommercialValue::hash($built['snapshot']),'canonical payload digest');

CommercialPaymentSnapshot::assertFreshRecipient($built['snapshot'],[2=>$binding,1=>$binding]);
$check(true,'fresh persisted recipient matches all selected members');
$changedRecipient=$binding;$changedRecipient['identity_hash']=str_repeat('a',64);
$reject(fn()=>CommercialPaymentSnapshot::assertFreshRecipient($built['snapshot'],[1=>$binding,2=>$changedRecipient]),409,
    'changed recipient identity blocks export even if only one member changed');
$changedVersion=$binding;$changedVersion['recipient_version']=str_repeat('b',64);
$reject(fn()=>CommercialPaymentSnapshot::assertFreshRecipient($built['snapshot'],[1=>$changedVersion,2=>$binding]),409,
    'changed confirmed fiscal profile version blocks stale export');
$reject(fn()=>CommercialPaymentSnapshot::assertFreshRecipient($built['snapshot'],[1=>$binding]),503,
    'partial recipient reread cannot release snapshot');
$reject(fn()=>CommercialPaymentSnapshot::assertFreshRecipient($built['snapshot'],[1=>$binding,3=>$binding]),503,
    'wrong enrollment binding cannot substitute recipient proof');

$check(CommercialPaymentSnapshot::build($group,[1],[1=>$binding])['total_cents']===8000,'subset for single recipient');
$unconfirmed=$group;$unconfirmed['commercial_version']=0;$reject(fn()=>CommercialPaymentSnapshot::build($unconfirmed,[1],[1=>$binding]),422,'unconfirmed composition rejected');
$reject(fn()=>CommercialPaymentSnapshot::build($group,[3],[3=>$binding]),409,'nonmember rejected');
$reject(fn()=>CommercialPaymentSnapshot::build($group,[1,1],[1=>$binding]),409,'duplicate member rejected');
$reject(fn()=>CommercialPaymentSnapshot::build($group,[1],[]),503,'receiver cannot be guessed from company');
$other=$binding;$other['identity_hash']=str_repeat('a',64);$reject(fn()=>CommercialPaymentSnapshot::build($group,[1,2],[1=>$binding,2=>$other]),422,'one fiscal recipient per handoff');
$float=$group;$float['members'][0]['current_cents']=80.0;$reject(fn()=>CommercialPaymentSnapshot::build($float,[1],[1=>$binding]),422,'floating commercial money rejected');
$agreement=$group;$agreement['members'][0]['price_basis']='agreed';$agreement['members'][0]['agreement']=['cents'=>8000,'reason'=>'Acord comercial','actor'=>'secretaria','valid_from'=>'2026-01-01','valid_until'=>'2030-01-01'];
$check(CommercialPaymentSnapshot::build($agreement,[1],[1=>$binding])['snapshot']['lines'][0]['agreement']['actor']==='secretaria','agreement provenance frozen');
$agreement['members'][0]['agreement']['cents']=7500;$reject(fn()=>CommercialPaymentSnapshot::build($agreement,[1],[1=>$binding]),422,'agreement effective price must match');
$owner=['confirmed_billing'=>$billing,'billing_confirmed_at'=>'2026-10-24T12:00:00Z','declared_payer'=>['source'=>'PAY_CHECKOUT_DECLARED','name'=>'Pagador','document'=>'B00000001'],'items'=>[['inscription'=>['ID'=>'1','IDPAG'=>11,'A_PAGAR'=>'80.00']],['inscription'=>['ID'=>'2','IDPAG'=>12,'TOTAL'=>'80.00']]],'payment'=>['amount'=>'50.00','total'=>'160.00','idpag'=>11], 'uc130_commercial_snapshot'=>$built['snapshot']];
$owner['confirmed_group_scope']=['idpag'=>11,'amount'=>'50.00','inscription_ids'=>[1,2]];
foreach($owner['items']as$index=>&$item)$item['course']=['ID_CURS'=>'edition-'.($index+1)];unset($item);
$intent=['UUID_INTENT'=>'00000000-0000-4000-a000-000000000010','DS_ORDER'=>'001000','IDPAG'=>11,'SOURCE_TYPE'=>'GRUP','SOURCE_ID'=>'group-fixture','EXPECTED_AMOUNT'=>'50.00','CURRENCY'=>'EUR','STATUS'=>'PENDING','SNAPSHOT_JSON'=>json_encode($owner,JSON_THROW_ON_ERROR)];
$receipt=CommercialPaymentSnapshot::verifyOwnerIntent($built['snapshot'],$intent);
$check($receipt['owner_snapshot_verified']===true&&$receipt['payment_authorized']===false,'actual matching frozen owner snapshot acknowledged without payment permission');
$check($receipt['owner_contract_cents']===16000&&$receipt['owner_requested_cents']===5000,'fractional requested amount separate from commercial total');
$check($receipt['edition_proof']==='UC130_FROZEN_METADATA'&&$receipt['commercial_snapshot_consumed'],'mixed historical payment IDs require full frozen commercial metadata');
$homogeneous=$built['snapshot'];$homogeneous['lines'][1]['origin_idpag_reference']='11';
$plain=$owner;unset($plain['uc130_commercial_snapshot']);$plain['items'][1]['inscription']['IDPAG']=11;
$plainIntent=$intent;$plainIntent['SNAPSHOT_JSON']=json_encode($plain);
$plainReceipt=CommercialPaymentSnapshot::verifyOwnerIntent($homogeneous,$plainIntent);
$check($plainReceipt['edition_proof']==='EXPLICIT_OWNER_COURSE_IDS'&&!$plainReceipt['commercial_snapshot_consumed'],'homogeneous legacy payment IDs retain explicit owner edition proof');
$check(!isset($receipt['DS_ORDER'])&&!isset($built['snapshot']['recipient']['nif']),'no bank order or raw fiscal identity in handoff DTO');
$bad=$intent;$bad['EXPECTED_AMOUNT']='50.001';$reject(fn()=>CommercialPaymentSnapshot::verifyOwnerIntent($built['snapshot'],$bad),409,'owner fractional precision rejected');
$bad=$intent;$bad['CURRENCY']='USD';$reject(fn()=>CommercialPaymentSnapshot::verifyOwnerIntent($built['snapshot'],$bad),409,'owner currency mismatch');
$different=$owner;$different['confirmed_billing']['nif']='B00000002';$bad=$intent;$bad['SNAPSHOT_JSON']=json_encode($different);$reject(fn()=>CommercialPaymentSnapshot::verifyOwnerIntent($built['snapshot'],$bad),409,'different fiscal recipient rejected');
$different=$owner;unset($different['confirmed_billing']);$bad=$intent;$bad['SNAPSHOT_JSON']=json_encode($different);$reject(fn()=>CommercialPaymentSnapshot::verifyOwnerIntent($built['snapshot'],$bad),503,'unconfirmed billing cannot acknowledge');
$different=$owner;$different['items'][0]['inscription']['A_PAGAR']='75.00';$bad=$intent;$bad['SNAPSHOT_JSON']=json_encode($different);$reject(fn()=>CommercialPaymentSnapshot::verifyOwnerIntent($built['snapshot'],$bad),409,'old WEB amount cannot acknowledge commercial price');
$different=$owner;$different['items'][]=['inscription'=>['ID'=>3,'A_PAGAR'=>'1.00']];$bad=$intent;$bad['SNAPSHOT_JSON']=json_encode($different);$reject(fn()=>CommercialPaymentSnapshot::verifyOwnerIntent($built['snapshot'],$bad),409,'extra owner member rejected');
$different=$owner;$different['items'][0]['inscription']['TOTAL']='79.00';$bad=$intent;$bad['SNAPSHOT_JSON']=json_encode($different);$reject(fn()=>CommercialPaymentSnapshot::verifyOwnerIntent($built['snapshot'],$bad),409,'conflicting owner amount aliases rejected');
$legacy=$owner;unset($legacy['uc130_commercial_snapshot']);foreach($legacy['items']as&$item)unset($item['course']);unset($item);$bad=$intent;$bad['SNAPSHOT_JSON']=json_encode($legacy);$reject(fn()=>CommercialPaymentSnapshot::verifyOwnerIntent($built['snapshot'],$bad),409,'legacy price equality without exact edition and payment lineage proof rejected');
$legacy['uc130_commercial_snapshot']=$built['snapshot'];$bad['SNAPSHOT_JSON']=json_encode($legacy);$meta=CommercialPaymentSnapshot::verifyOwnerIntent($built['snapshot'],$bad);$check($meta['commercial_snapshot_consumed']&&$meta['edition_proof']==='UC130_FROZEN_METADATA','persisted full UC130 metadata proves exact confirmed version and sources');
$legacy['uc130_commercial_snapshot']['commercial_version']++;$bad['SNAPSHOT_JSON']=json_encode($legacy);$reject(fn()=>CommercialPaymentSnapshot::verifyOwnerIntent($built['snapshot'],$bad),409,'different owner commercial metadata version rejected');
$different=$owner;unset($different['uc130_commercial_snapshot']);$bad=$intent;$bad['SNAPSHOT_JSON']=json_encode($different);$reject(fn()=>CommercialPaymentSnapshot::verifyOwnerIntent($built['snapshot'],$bad),409,'mixed original payment IDs cannot be acknowledged from course IDs alone');
$different=$owner;$different['items'][1]['inscription']['IDPAG']=11;$bad=$intent;$bad['SNAPSHOT_JSON']=json_encode($different);$reject(fn()=>CommercialPaymentSnapshot::verifyOwnerIntent($built['snapshot'],$bad),409,'frozen metadata cannot disguise rewritten historical payment identity');
foreach ([['items',0,'inscription','id',2],['items',0,'inscription','idpag',12]] as $path) {
    $different=$owner;$different[$path[0]][$path[1]][$path[2]][$path[3]]=$path[4];$bad=$intent;$bad['SNAPSHOT_JSON']=json_encode($different);
    $reject(fn()=>CommercialPaymentSnapshot::verifyOwnerIntent($built['snapshot'],$bad),409,'conflicting enrollment/payment identity aliases rejected');
}
foreach (['IDPAG'=>12,'IMPORT'=>'49.99','contract_total'=>'159.99'] as $key=>$value) {
    $different=$owner;$different['payment'][$key]=$value;$bad=$intent;$bad['SNAPSHOT_JSON']=json_encode($different);
    $reject(fn()=>CommercialPaymentSnapshot::verifyOwnerIntent($built['snapshot'],$bad),409,'conflicting payment identity or monetary aliases rejected');
}
$single=CommercialPaymentSnapshot::build($group,[1],[1=>$binding])['snapshot'];
$singleOwner=$owner;unset($singleOwner['items'],$singleOwner['confirmed_group_scope']);
$singleOwner['inscription']=$owner['items'][0]['inscription'];$singleOwner['course']=$owner['items'][0]['course'];
$singleOwner['payment']=['amount'=>'50.00','contract_total'=>'80.00','idpag'=>11];$singleOwner['uc130_commercial_snapshot']=$single;
$singleIntent=$intent;$singleIntent['SOURCE_TYPE']='CURS';$singleIntent['SOURCE_ID']='1';$singleIntent['SNAPSHOT_JSON']=json_encode($singleOwner);
$check(CommercialPaymentSnapshot::verifyOwnerIntent($single,$singleIntent)['owner_snapshot_verified'],'single course owner preserves historical lineage');
foreach (['intent','inscription','payment','origin'] as $field) {
    $bad=$singleIntent;$different=$singleOwner;$proposal=$single;
    if($field==='intent')$bad['IDPAG']=12;
    elseif($field==='origin')$proposal['lines'][0]['origin_idpag_reference']='12';
    else $different[$field][$field==='inscription'?'IDPAG':'idpag']=12;
    $bad['SNAPSHOT_JSON']=json_encode($different);
    $reject(fn()=>CommercialPaymentSnapshot::verifyOwnerIntent($proposal,$bad),409,'single course original IDPAG must match all persisted layers');
}
$bad=$singleIntent;$bad['IDPAG']=0;$reject(fn()=>CommercialPaymentSnapshot::verifyOwnerIntent($single,$bad),409,'zero original IDPAG cannot create acknowledgement');
$different=$singleOwner;unset($different['inscription']['IDPAG']);$bad=$singleIntent;$bad['SNAPSHOT_JSON']=json_encode($different);$reject(fn()=>CommercialPaymentSnapshot::verifyOwnerIntent($single,$bad),409,'missing original owner IDPAG fails closed');
$bad=$singleIntent;$bad['SOURCE_TYPE']='CURS_PAYMENT';$bad['SOURCE_ID']='ID_INSC:1|IDPAG:12|PAID_BEFORE:0';$reject(fn()=>CommercialPaymentSnapshot::verifyOwnerIntent($single,$bad),409,'commercial source key cannot hide a different IDPAG');
$different=$singleOwner;$different['items']=[['inscription'=>$different['inscription'],'course'=>$different['course']]];$different['inscription']['ID']=2;$bad=$singleIntent;$bad['SNAPSHOT_JSON']=json_encode($different);$reject(fn()=>CommercialPaymentSnapshot::verifyOwnerIntent($single,$bad),409,'single owner cannot acknowledge items while callback reads a different inscription');
$different=$singleOwner;$different['course']['id_curs']='edition-2';$bad=$singleIntent;$bad['SNAPSHOT_JSON']=json_encode($different);$reject(fn()=>CommercialPaymentSnapshot::verifyOwnerIntent($single,$bad),409,'conflicting exact course aliases fail even with frozen metadata');
$check(CommercialValue::hash($built['snapshot'])===$built['payload_hash'],'verification never mutates commercial snapshot');
echo "UC130 payment snapshot: $checks PASS\n";
