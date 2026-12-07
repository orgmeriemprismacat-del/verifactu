<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\NovicePromotionUsocResolvedContract as Contract;

require __DIR__.'/Support/NoviceUsocContractFixture.php';

$checks=0;
function uc111uOk(bool $ok,string $what):void{global $checks;if(!$ok)throw new RuntimeException('FAIL '.$what);++$checks;}
function uc111uBlocked(NoviceUsocContractDb $db,string $what,int $code=409):void
{try{Contract::read($db,$db->novice);}catch(SifException $e){uc111uOk($e->getCode()===$code,$what.' status');uc111uOk($db->writes===0,$what.' no writes');return;}throw new RuntimeException('ALLOWED '.$what);}

foreach(['ORDINARY'=>10000,'AP'=>9000,'AFFILIATE'=>8000,'FUNDED'=>1000] as $route=>$amount){
    $db=new NoviceUsocContractDb($route);$original=$db->novice;
    $result=Contract::read($db,$db->novice);
    uc111uOk($result['amount_cents']===$amount,$route.' real frozen amount');
    uc111uOk($result['request_id']===$db->decisions[0]['REQUEST_ID']&&$result['idpag']===500,$route.' exact decision/payer');
    uc111uOk($db->novice===$original&&$db->writes===0&&$db->inTransaction(),$route.' immutable original and no transaction side effect');
    if($route==='AP')uc111uOk(!isset(json_decode($db->receipts[0]['SNAPSHOT_JSON'],true)['inscription']['VALID_DESC']), 'historical AP shape tested without invented fields');
    if($route==='FUNDED')uc111uOk($result['payment_model']==='ENTITY_FINANCING'&&$result['total_amount_cents']===8000
        &&$result['financing']['ready']===true&&$amount===1000,'full course80, only student10 eligible, never entity70');
    foreach([
        'pending decision'=>static function($d){$d->decisions[0]['STATE']='REQUESTED';},
        'ambiguous decisions'=>static function($d){$d->decisions[]=$d->decisions[0];},
        'unknown actor'=>static function($d){$d->decisions[0]['ACTOR_ID']='';},
        'changed decision hash'=>static function($d){$d->decisions[0]['LEGACY_STATE_HASH']=str_repeat('f',64);},
        'no confirmed receipt'=>static function($d){$d->receipts=[];},
        'unbound manual receipt'=>static function($d){$d->receipts[0]['UUID_INTENT']=null;},
        'different enrollment'=>static function($d){$d->receipts[0]['SOURCE_ID']='713';},
        'different payment payer'=>static function($d){$d->receipts[0]['PAYMENT_IDPAG']=501;},
        'different currency'=>static function($d){$d->receipts[0]['CURRENCY']='USD';},
        'another participant'=>static function($d){$d->snapshot(static function(&$s){$s['inscription']['DNI']='87654321X';});},
        'another edition'=>static function($d){$d->snapshot(static function(&$s){$s['inscription']['MES']='DEC';});},
        'changed posted amount'=>static function($d){$d->receipts[0]['IMPORT']='999.00';},
        'changed frozen request amount'=>static function($d){$d->snapshot(static function(&$s){$s['payment']['amount']='999.00';});},
        'changed frozen enrollment net'=>static function($d){$d->snapshot(static function(&$s){$s['inscription']['A_PAGAR']='999.00';});},
        'duplicate receipt join'=>static function($d){$d->receipts[]=$d->receipts[0];},
        'over-allocation'=>static function($d){$d->receipts[0]['IMPORT_ASSIGNAT']='999.00';},
    ] as $name=>$change){$db=new NoviceUsocContractDb($route);$change($db);uc111uBlocked($db,$route.' '.$name);}
    $db=new NoviceUsocContractDb($route);$db->sqlstate='HY000';uc111uBlocked($db,$route.' query failed',503);
}

$db=new NoviceUsocContractDb('ORDINARY');$db->decisions=[];
uc111uOk(Contract::read($db,$db->novice)===null&&$db->reads===1&&$db->writes===0,'no USOC returns no authority');
$db=new NoviceUsocContractDb('ORDINARY');$db->tx=false;uc111uBlocked($db,'transaction required');
$db=new NoviceUsocContractDb('ORDINARY');$db->snapshot(static function(&$s){$s['uc019_denied_ordinary_price']['request_id']='99999999-9999-4999-8999-999999999999';});uc111uBlocked($db,'ordinary offer from other decision');
$db=new NoviceUsocContractDb('ORDINARY');$db->snapshot(static function(&$s){$s['uc019_denied_ordinary_price']['entity_amount']='70.00';});uc111uBlocked($db,'denial cannot bill entity');
$db=new NoviceUsocContractDb('AFFILIATE');$db->snapshot(static function(&$s){unset($s['inscription']['USOC_PAYMENT_MODEL']);});uc111uBlocked($db,'type4 alone never model');
$db=new NoviceUsocContractDb('FUNDED');$db->snapshot(static function(&$s){unset($s['usoc_approved_terms']);});uc111uBlocked($db,'financing without approved quote');
$db=new NoviceUsocContractDb('FUNDED');$db->snapshot(static function(&$s){$s['usoc']['entity_amount']='80.00';});uc111uBlocked($db,'incorrect financed distribution');
$db=new NoviceUsocContractDb('FUNDED');$db->snapshot(static function(&$s){$s['usoc_approved_terms']['approval_ref']='different';});uc111uBlocked($db,'different funded authority');
$db=new NoviceUsocContractDb('FUNDED');$db->financing[0]['ENTITY_AMOUNT']='80.00';uc111uBlocked($db,'financing amount changed');
$db=new NoviceUsocContractDb('FUNDED');$db->financing[0]['UUID_STUDENT_INVOICE']='dddddddd-dddd-4ddd-8ddd-dddddddddddd';uc111uBlocked($db,'another student invoice');
$db=new NoviceUsocContractDb('FUNDED');$db->financing[0]['STATUS']='REVIEW_REQUIRED';uc111uBlocked($db,'financing requires review');
$db=new NoviceUsocContractDb('FUNDED');$db->financing[0]['ENTITY_PAYMENT_STATUS']='PARTIAL';uc111uBlocked($db,'false financing reconciled marker');
$db=new NoviceUsocContractDb('FUNDED');$db->financing[0]['STATUS']='PENDING_ENTITY_INVOICE';$db->financing[0]['ENTITY_PAYMENT_STATUS']='PENDING';$db->financing[0]['UUID_ENTITY_INVOICE']=null;
$waiting=Contract::read($db,$db->novice);uc111uOk($waiting['amount_cents']===1000&&$waiting['total_amount_cents']===8000
    &&$waiting['financing']['ready']===false,'student paid10 alone cannot authorize grant before entity70');
foreach([
    'different AP source request'=>static function($d){$p=json_decode($d->apOperations[0]['PRICE_SNAPSHOT_JSON'],true);$p['price_source']['request_id']='99999999-9999-4999-8999-999999999999';$d->apOperations[0]['PRICE_SNAPSHOT_JSON']=json_encode($p);},
    'different AP review request'=>static function($d){$p=json_decode($d->apValidations[0]['RULE_SNAPSHOT_JSON'],true);$p['evidence']['request_id']='99999999-9999-4999-8999-999999999999';$d->apValidations[0]['RULE_SNAPSHOT_JSON']=json_encode($p);},
    'generic AP rule'=>static function($d){$d->apValidations[0]['RULE_VERSION']='GENERIC_AP';},
    'AP not validated'=>static function($d){$d->apValidations[0]['STATUS']='PENDING';},
    'AP other enrollment'=>static function($d){$d->apOperations[0]['SOURCE_ID']='713';},
    'AP other person'=>static function($d){$d->apPeople[0]['NIF_CIF']='87654321X';},
    'AP different line'=>static function($d){$d->apLines[0]['NET_AMOUNT']='99.00';},
    'AP missing line'=>static function($d){$d->apLines=[];},
    'ambiguous AP participant'=>static function($d){$d->apPeople[]=$d->apPeople[0];},
] as $name=>$change){$db=new NoviceUsocContractDb('AP');$change($db);uc111uBlocked($db,$name);}

// Partial and later fractions preserve the full frozen price; only the
// canonical grant service can decide whether aggregate reconciled cash is full.
$db=new NoviceUsocContractDb('ORDINARY');
$db->receipts[0]['IMPORT']=$db->receipts[0]['EXPECTED_AMOUNT']=$db->receipts[0]['IMPORT_ASSIGNAT']='50.00';
$db->snapshot(static function(&$s){$s['payment']['amount']='50.00';});
uc111uOk(Contract::read($db,$db->novice)['amount_cents']===10000,'partial50 preserves full contract100, no inferred grant');
$second=$db->receipts[0];$second['UUID_PAYMENT']='99999999-9999-4999-8999-999999999999';
$second['UUID_INTENT']='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';$second['DS_ORDER']='123400000002';$db->receipts[]=$second;
uc111uOk(Contract::read($db,$db->novice)['amount_cents']===10000&&$db->writes===0,'two distinct fractions bind same immutable contract');
$db->receipts[1]['IDPAG']=$db->receipts[1]['PAYMENT_IDPAG']=501;
$db->snapshot(static function(&$s){$s['inscription']['IDPAG']=$s['payment']['idpag']=$s['uc019_denied_ordinary_price']['idpag']=501;},1);
uc111uBlocked($db,'fractions cannot change payer');
echo "UC111 USOC paid contract: $checks PASS / 0 FAIL (real reader/validator, synthetic IO, no grants or SMTP).\n";
