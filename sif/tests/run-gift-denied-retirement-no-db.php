<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';

use Prisma\Sif\Service\SignedDeniedGiftIntentRetirement as Retirement;
use Prisma\Sif\Service\SignedDeniedCourseIntentProof as Proof;
use Prisma\Sif\Service\GiftBillingConfirmationPolicy;
use Prisma\Sif\Exception\SifException;

function expectRetirement(bool $ok,string $label): void {
    if(!$ok) throw new RuntimeException($label);
    echo "PASS: $label\n";
}
function rejectsRetirement(callable $fn,string $label): void {
    $rejected=false;
    try{$fn();}catch(SifException){$rejected=true;}
    expectRetirement($rejected,$label);
}

final class GiftProofDb extends PDO {
    public function __construct(public array $fixtures,public bool $active=true){}
    public function inTransaction():bool {return $this->active;}
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        foreach($this->fixtures as $table=>$rows){
            if(str_contains($query,'FROM '.$table.' ')||str_contains($query,'FROM '.$table."\n"))return new GiftProofStatement($rows);
        }
        throw new RuntimeException('Unexpected SQL in proof double');
    }
}
final class GiftProofStatement extends PDOStatement {
    public function __construct(private array $rows){}
    public function execute(?array $params=null):bool{return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function errorCode():?string{return '00000';}
}
$env=['SIF_ENV'=>'development','SIF_GIFT_DENIED_RETRY_ENABLED'=>'1','SIF_REDSYS_GIFT_CUTOVER_ENABLED'=>'1',
    'SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED'=>'1','SIF_PAYMENT_ACCESS_OTP_ENABLED'=>'1',
    'SIF_PAYMENT_GIFT_ACCESS_CODE_ENABLED'=>'1'];
$prod=['SIF_PAYMENT_GIFT_ACCESS_PROD_ENABLED'=>'1','SIF_NOTIFICATION_ALLOW_PRODUCTION'=>'1',
    'SIF_NOTIFICATION_SMTP_ENABLED'=>'1','SIF_PAYMENT_ACCESS_OTP_SECRET'=>str_repeat('o',40),
    'SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET'=>str_repeat('g',40)];
$old=[];
foreach($prod as $k=>$v){$old[$k]=getenv($k);putenv($k.'=0');}
foreach($env as $k=>$v){$old[$k]=getenv($k);putenv($k.'='.$v);}
try{
    expectRetirement(Retirement::enabled(),'explicit DEV gate');
    foreach(array_keys($env) as $k){
        putenv($k.'=0');expectRetirement(!Retirement::enabled(),$k.' OFF blocks');putenv($k.'='.$env[$k]);
    }
    putenv('SIF_ENV=preproduction');expectRetirement(Retirement::enabled(),'PRE gates');
    putenv('SIF_PAYMENT_GIFT_ACCESS_CODE_ENABLED=0');
    expectRetirement(!Retirement::enabled(),'PRE without REGAL OTP blocks despite general OTP ON');
    putenv('SIF_PAYMENT_GIFT_ACCESS_CODE_ENABLED=1');
    putenv('SIF_ENV=production');expectRetirement(!Retirement::enabled(),'PROD blocked by default');
    foreach($prod as $k=>$v)putenv($k.'='.$v);
    putenv('SIF_PAYMENT_ACCESS_OTP_ENABLED=0');
    expectRetirement(Retirement::enabled(),'explicit REGAL PROD retry without global OTP');
    expectRetirement(!\Prisma\Sif\Service\PaymentAccessOtpService::enabled(),'ordinary CURS OTP remains blocked');
    $payload='77.'.(time()+600);
    $token=$payload.'.'.rtrim(strtr(base64_encode(hash_hmac('sha256',$payload,str_repeat('g',40),true)),'+/','-_'),'=');
    expectRetirement(\Prisma\Sif\Service\PaymentAccessOtpService::claims($token)['source']==='REGAL','signed gift OTP only');
    foreach($prod as $k=>$v){
        putenv($k.'=0');
        expectRetirement(!Retirement::enabled(),'PROD missing '.$k.' blocks');
        putenv($k.'='.$v);
    }
    putenv('SIF_ENV=development');
    putenv('SIF_PAYMENT_ACCESS_OTP_ENABLED=1');
    $gift=['ID'=>77,'CCURS'=>'COM','NOM_CURS'=>'Comunicació','CODI'=>'SYNTHETIC_GIFT','IMPORT'=>'120.00',
        'MAILC'=>'buyer@example.test','DESTI'=>'Destinatari','ORIGEN'=>'Origen','ESTIL'=>2,'DEDICATORIA'=>'Felicitats'];
    $operation='12345678-1234-4234-8234-123456789abc';
    $confirmation=['billing'=>['name'=>'Empresa','nif'=>'B12345678'],'payer'=>['name'=>'Pagador','document'=>'12345678Z'],
        'gift_scope'=>['gift_id'=>77,'amount'=>'120.00','code_sha256'=>hash('sha256',$gift['CODI'])]];
    $snapshot=['gift'=>$gift,'operation'=>['uuid'=>$operation,'line_uuid'=>'12345678-1234-4234-8234-123456789abd'],
        'confirmed_billing'=>$confirmation['billing'],'declared_payer'=>$confirmation['payer'],
        'confirmed_gift_scope'=>array_reverse($confirmation['gift_scope'],true)];
    $intent=['UUID_INTENT'=>'12345678-1234-4234-8234-123456789abe','DS_ORDER'=>'1234GIFT','SOURCE_TYPE'=>'REGAL',
        'SOURCE_ID'=>'77','IDPAG'=>null,'STATUS'=>'PENDING','EXPECTED_AMOUNT'=>'120.00','CURRENCY'=>'EUR','TERMINAL'=>'1',
        'SNAPSHOT_JSON'=>json_encode($snapshot,JSON_THROW_ON_ERROR)];
    expectRetirement(Retirement::frozenGift($intent,77,$operation)===$snapshot,'frozen gift with NULL IDPAG');
    Retirement::assertSameGift($snapshot,$gift,$confirmation);
    expectRetirement(true,'same purchase and reordered MySQL JSON keys');
    foreach(['CODI'=>'CHANGED','ESTIL'=>3,'DEDICATORIA'=>'Changed','MAILC'=>'other@example.test','IMPORT'=>'121.00'] as $k=>$v){
        $changed=$gift;$changed[$k]=$v;
        rejectsRetirement(fn()=>Retirement::assertSameGift($snapshot,$changed,$confirmation),$k.' change blocked');
    }
    $changed=$confirmation;$changed['payer']['name']='Different';
    rejectsRetirement(fn()=>Retirement::assertSameGift($snapshot,$gift,$changed),'payer immutable');
    $changed=$confirmation;$changed['billing']['name']='Different';
    rejectsRetirement(fn()=>Retirement::assertSameGift($snapshot,$gift,$changed),'fiscal recipient immutable');
    $changed=$intent;$changed['IDPAG']=77;
    rejectsRetirement(fn()=>Retirement::frozenGift($changed,77,$operation),'synthetic IDPAG blocked');
    $hash=str_repeat('a',64);
    $fixtures=[
        'redsys_notifications'=>[['ID'=>1,'DS_ORDER'=>'1234GIFT','STATUS'=>'ERROR','SIGNATURE_VALID'=>1,
            'RESPONSE_CODE'=>'0101','IMPORT'=>'120.00','CURRENCY_CODE'=>'978','TERMINAL'=>'1','PAYLOAD_HASH'=>$hash]],
        'redsys_signed_callback_evidence'=>[['DS_ORDER'=>'1234GIFT','PAYLOAD_HASH'=>$hash,'STATUS'=>'CAPTURED',
            'RESPONSE_CODE'=>'0101','IMPORT'=>'120.00']],
        'payment_transaction'=>[],'payment_external_receipt_claim'=>[],
        'redsys_callback_queue'=>[],'course_payment_fiscal_link'=>[],
    ];
    $proof=new Proof();
    $result=$proof->verifyGift(new GiftProofDb($fixtures),$intent);
    expectRetirement($result['bank_hash']===$hash && $result['bank_reference']==='SIGNED_REDSYS_DENIAL:1234GIFT','shared exact signed refusal proof');
    rejectsRetirement(fn()=>$proof->verify(new GiftProofDb($fixtures),$intent),'CURS proof does not accept REGAL');
    rejectsRetirement(fn()=>$proof->verifyGift(new GiftProofDb($fixtures,false),$intent),'transaction required');
    $changed=$intent;$changed['STATUS']='CANCELLED';
    expectRetirement($proof->verifyGift(new GiftProofDb($fixtures),$changed)===$result,'retired proof revalidation');
    foreach(['SIGNATURE_VALID'=>0,'STATUS'=>'REVIEW','RESPONSE_CODE'=>'0000','TERMINAL'=>'2','IMPORT'=>'119.00','CURRENCY_CODE'=>'840'] as $k=>$v){
        $bad=$fixtures;$bad['redsys_notifications'][0][$k]=$v;
        rejectsRetirement(fn()=>$proof->verifyGift(new GiftProofDb($bad),$intent),$k.' mismatched bank result blocked');
    }
    $bad=$fixtures;$bad['redsys_signed_callback_evidence'][]=['PAYLOAD_HASH'=>str_repeat('b',64),'STATUS'=>'REVIEW_REQUIRED'];
    rejectsRetirement(fn()=>$proof->verifyGift(new GiftProofDb($bad),$intent),'late contradictory evidence blocked');
    $bad=$fixtures;$bad['redsys_signed_callback_evidence']=[];
    rejectsRetirement(fn()=>$proof->verifyGift(new GiftProofDb($bad),$intent),'missing signed journal blocked');
    foreach(['payment_transaction','payment_external_receipt_claim','redsys_callback_queue','course_payment_fiscal_link'] as $table){
        $bad=$fixtures;$bad[$table]=[['present'=>1]];
        rejectsRetirement(fn()=>$proof->verifyGift(new GiftProofDb($bad),$intent),$table.' blocks retirement');
    }
}finally{foreach($old as $k=>$v)putenv($v===false?$k:$k.'='.$v);}
