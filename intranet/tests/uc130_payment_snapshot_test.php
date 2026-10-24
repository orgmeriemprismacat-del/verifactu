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
$owner=['confirmed_billing'=>$billing,'billing_confirmed_at'=>'2026-10-24T12:00:00Z','declared_payer'=>['source'=>'PAY_CHECKOUT_DECLARED','name'=>'Pagador','document'=>'B00000001'],'items'=>[['inscription'=>['ID'=>'1','A_PAGAR'=>'80.00']],['inscription'=>['ID'=>'2','TOTAL'=>'80.00']]],'payment'=>['amount'=>'50.00','total'=>'160.00','idpag'=>11]];
$owner['confirmed_group_scope']=['idpag'=>11,'amount'=>'50.00','inscription_ids'=>[1,2]];
foreach($owner['items']as$index=>&$item)$item['course']=['ID_CURS'=>'edition-'.($index+1)];unset($item);
$intent=['UUID_INTENT'=>'00000000-0000-4000-a000-000000000010','DS_ORDER'=>'001000','IDPAG'=>11,'SOURCE_TYPE'=>'GRUP','SOURCE_ID'=>'group-fixture','EXPECTED_AMOUNT'=>'50.00','CURRENCY'=>'EUR','STATUS'=>'PENDING','SNAPSHOT_JSON'=>json_encode($owner,JSON_THROW_ON_ERROR)];
$receipt=CommercialPaymentSnapshot::verifyOwnerIntent($built['snapshot'],$intent);
$check($receipt['owner_snapshot_verified']===true&&$receipt['payment_authorized']===false,'actual matching frozen owner snapshot acknowledged without payment permission');
$check($receipt['owner_contract_cents']===16000&&$receipt['owner_requested_cents']===5000,'fractional requested amount separate from commercial total');
$check($receipt['edition_proof']==='EXPLICIT_OWNER_COURSE_IDS'&&!$receipt['commercial_snapshot_consumed'],'exact owner edition evidence distinguished from full snapshot metadata');
$check(!isset($receipt['DS_ORDER'])&&!isset($built['snapshot']['recipient']['nif']),'no bank order or raw fiscal identity in handoff DTO');
$bad=$intent;$bad['EXPECTED_AMOUNT']='50.001';$reject(fn()=>CommercialPaymentSnapshot::verifyOwnerIntent($built['snapshot'],$bad),409,'owner fractional precision rejected');
$bad=$intent;$bad['CURRENCY']='USD';$reject(fn()=>CommercialPaymentSnapshot::verifyOwnerIntent($built['snapshot'],$bad),409,'owner currency mismatch');
$different=$owner;$different['confirmed_billing']['nif']='B00000002';$bad=$intent;$bad['SNAPSHOT_JSON']=json_encode($different);$reject(fn()=>CommercialPaymentSnapshot::verifyOwnerIntent($built['snapshot'],$bad),409,'different fiscal recipient rejected');
$different=$owner;unset($different['confirmed_billing']);$bad=$intent;$bad['SNAPSHOT_JSON']=json_encode($different);$reject(fn()=>CommercialPaymentSnapshot::verifyOwnerIntent($built['snapshot'],$bad),503,'unconfirmed billing cannot acknowledge');
$different=$owner;$different['items'][0]['inscription']['A_PAGAR']='75.00';$bad=$intent;$bad['SNAPSHOT_JSON']=json_encode($different);$reject(fn()=>CommercialPaymentSnapshot::verifyOwnerIntent($built['snapshot'],$bad),409,'old WEB amount cannot acknowledge commercial price');
$different=$owner;$different['items'][]=['inscription'=>['ID'=>3,'A_PAGAR'=>'1.00']];$bad=$intent;$bad['SNAPSHOT_JSON']=json_encode($different);$reject(fn()=>CommercialPaymentSnapshot::verifyOwnerIntent($built['snapshot'],$bad),409,'extra owner member rejected');
$different=$owner;$different['items'][0]['inscription']['TOTAL']='79.00';$bad=$intent;$bad['SNAPSHOT_JSON']=json_encode($different);$reject(fn()=>CommercialPaymentSnapshot::verifyOwnerIntent($built['snapshot'],$bad),409,'conflicting owner amount aliases rejected');
$legacy=$owner;foreach($legacy['items']as&$item)unset($item['course']);unset($item);$bad=$intent;$bad['SNAPSHOT_JSON']=json_encode($legacy);$reject(fn()=>CommercialPaymentSnapshot::verifyOwnerIntent($built['snapshot'],$bad),409,'legacy price equality without exact edition proof rejected');
$legacy['uc130_commercial_snapshot']=$built['snapshot'];$bad['SNAPSHOT_JSON']=json_encode($legacy);$meta=CommercialPaymentSnapshot::verifyOwnerIntent($built['snapshot'],$bad);$check($meta['commercial_snapshot_consumed']&&$meta['edition_proof']==='UC130_FROZEN_METADATA','persisted full UC130 metadata proves exact confirmed version and sources');
$legacy['uc130_commercial_snapshot']['commercial_version']++;$bad['SNAPSHOT_JSON']=json_encode($legacy);$reject(fn()=>CommercialPaymentSnapshot::verifyOwnerIntent($built['snapshot'],$bad),409,'different owner commercial metadata version rejected');
$check(CommercialValue::hash($built['snapshot'])===$built['payload_hash'],'verification never mutates commercial snapshot');
echo "UC130 payment snapshot: $checks PASS\n";
