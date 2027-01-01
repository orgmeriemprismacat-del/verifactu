<?php
declare(strict_types=1);

require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\ExpiredRedsysRecoveryProof as Proof;
use Prisma\Sif\Service\ExpiredRedsysRecoveryPolicy as Policy;
use Prisma\Sif\Service\ExpiredRedsysRecoveryInbox as Inbox;
use Prisma\Sif\Service\ExpiredRedsysRecoveryJob as Job;
use Prisma\Sif\Service\VerifiedCourseIntentRetirementService;
use Prisma\Sif\Service\VerifiedSharedIntentRetirementService;
use Prisma\Sif\Service\SignedDeniedGiftIntentRetirement;

// Synthetic offline data exclusively. No actual bank, MySQL, callback or payment.
$n=0;
function ok(bool $yes,string $name):void{global $n;if(!$yes)throw new RuntimeException('FAIL '.$name);$n++;}
function refused(callable $fn,string $name):void{try{$fn();}catch(Throwable){ok(true,$name);return;}throw new RuntimeException('FAIL accepted '.$name);}
$key=str_repeat('b',64);$merchant='999999999';$now=time();$evidence='offline-only test evidence';$hash=hash('sha256',$evidence);
$row=['ds_order'=>'9999test001','uuid_intent'=>'00000000-0000-4000-8000-000000000001','source_type'=>'CURS',
    'terminal'=>'001','currency'=>'EUR','amount'=>'10.00','verified_at'=>gmdate('Y-m-d H:i:s',$now-10),'bank_reference'=>'OFFLINE-TEST',
    'evidence_sha256'=>$hash,'outcome'=>'FINAL_UNPAID','bank_final_closed'=>true,'bank_verified_unpaid'=>true,'bank_non_payable'=>true];
$batch=['version'=>1,'environment'=>'development','merchant_code'=>$merchant,'generated_at'=>gmdate('Y-m-d H:i:s',$now-5),'orders'=>[$row]];
function envelope(array $batch,string $key):string{$payload=json_encode($batch,JSON_THROW_ON_ERROR);return json_encode(['payload_b64'=>base64_encode($payload),'hmac_sha256'=>hash_hmac('sha256',Proof::DOMAIN.$payload,hex2bin($key))],JSON_THROW_ON_ERROR);}
$read=static fn($digest)=>$digest===$hash?$hash:null;
$auth=static fn($data)=>Proof::authenticate(envelope($data,$key),$key,$merchant,$read,$now);
$proof=$auth($batch)[0];
// Compatibility is literal, not a merchant alias or numeric coercion.
$merchant8='12345678';$padded9='012345678';
foreach([$merchant8,$padded9,$merchant] as $validMerchant){
    ok(Proof::merchantCode($validMerchant),'valid merchant format');
    foreach(['development','production'] as $env){
        $b=$batch;$b['merchant_code']=$validMerchant;$b['environment']=$env;
        ok(count(Proof::authenticate(envelope($b,$key),$key,$validMerchant,$read,$now,$env))===1,'exact merchant manifest '.$env);
    }
}
foreach(['','1234567','1234567890','1234567a',' 12345678','12345678 ','12345678'."\n",12345678,null] as $invalidMerchant){
    ok(!Proof::merchantCode($invalidMerchant),'invalid merchant format');
    if(is_string($invalidMerchant))refused(fn()=>Proof::authenticate(envelope($batch,$key),$key,$invalidMerchant,$read,$now),'invalid configured merchant');
}
$b8=$batch;$b8['merchant_code']=$merchant8;
refused(fn()=>Proof::authenticate(envelope($b8,$key),$key,$padded9,$read,$now),'eight digits cannot alias padded nine');
$b9=$batch;$b9['merchant_code']=$padded9;
refused(fn()=>Proof::authenticate(envelope($b9,$key),$key,$merchant8,$read,$now),'padded nine cannot alias eight');
$b8numeric=$b8;$b8numeric['merchant_code']=12345678;
refused(fn()=>Proof::authenticate(envelope($b8numeric,$key),$key,$merchant8,$read,$now),'numeric manifest cannot alias literal merchant');
refused(fn()=>Proof::authenticate(envelope($b8,$key),str_repeat('a',64),$merchant8,$read,$now),'eight digits still require HMAC');
$b8unpaid=$b8;$b8unpaid['orders'][0]['bank_non_payable']=false;
refused(fn()=>Proof::authenticate(envelope($b8unpaid,$key),$key,$merchant8,$read,$now),'eight digits still require final closure');
$b8duplicate=$b8;$b8duplicate['orders'][]=$row;
refused(fn()=>Proof::authenticate(envelope($b8duplicate,$key),$key,$merchant8,$read,$now),'eight digits still reject duplicate evidence');
$productionBatch=$batch;$productionBatch['environment']='production';
$productionProof=Proof::authenticate(envelope($productionBatch,$key),$key,$merchant,$read,$now,'production')[0];
$productionProof->assertEnvironment('production');ok(true,'scoped PROD proof');
refused(fn()=>Proof::authenticate(envelope($batch,$key),$key,$merchant,$read,$now,'production'),'DEV proof cannot enter PROD');
refused(fn()=>Proof::authenticate(envelope($productionBatch,$key),$key,$merchant,$read,$now,'preproduction'),'unsupported environment');
refused(fn()=>$proof->assertEnvironment('production'),'DEV proof object cannot enter PROD owner');
refused(fn()=>$productionProof->assertEnvironment('development'),'PROD proof object cannot enter DEV owner');
$intent=['DS_ORDER'=>$row['ds_order'],'UUID_INTENT'=>$row['uuid_intent'],'SOURCE_TYPE'=>'CURS','STATUS'=>'PENDING','TERMINAL'=>'001','CURRENCY'=>'EUR','EXPECTED_AMOUNT'=>'10.00','EXPIRES_AT'=>gmdate('Y-m-d H:i:s',$now-1800)];
$proof->assertMatches($intent,$now);ok(count($proof->canonical())===6,'canonical proof and exact intent');
foreach(['CURS'=>VerifiedCourseIntentRetirementService::class,'USOC_ALUMNE'=>VerifiedCourseIntentRetirementService::class,
'PACK'=>VerifiedSharedIntentRetirementService::class,'GRUP'=>VerifiedSharedIntentRetirementService::class,'REGAL'=>SignedDeniedGiftIntentRetirement::class] as $channel=>$owner){
    $b=$batch;$b['orders'][0]['source_type']=$channel;$p=$auth($b)[0];$i=$intent;$i['SOURCE_TYPE']=$channel;$p->assertMatches($i,$now);
    ok(Policy::owner($channel)===$owner,'owner '.$channel);
}
refused(fn()=>Policy::owner('INVOICE_COLLECTION'),'out of scope');
foreach(['DS_ORDER'=>'9999TEST001','UUID_INTENT'=>'00000000-0000-4000-8000-000000000002','SOURCE_TYPE'=>'PACK','STATUS'=>'CANCELLED',
    'TERMINAL'=>'1','CURRENCY'=>'USD','EXPECTED_AMOUNT'=>'10.01','EXPIRES_AT'=>gmdate('Y-m-d H:i:s',$now-1)] as $field=>$bad){
    $i=$intent;$i[$field]=$bad;refused(fn()=>$proof->assertMatches($i,$now),'mismatch '.$field);
}
foreach([null,'2026-02-31 00:00:00','not-utc','2026-12-30T00:00:00Z'] as $bad){$i=$intent;$i['EXPIRES_AT']=$bad;refused(fn()=>$proof->assertMatches($i,$now),'bad expiry');}
foreach(['Europe/Madrid','Asia/Tokyo','America/New_York'] as $timezone){date_default_timezone_set($timezone);$proof->assertMatches($intent,$now);ok(true,'UTC '.$timezone);}
refused(fn()=>$proof->assertMatches($intent,$now+Proof::MAX_AGE+1),'stale proof before commit');
foreach(['bank_final_closed'=>false,'bank_verified_unpaid'=>false,'bank_non_payable'=>false,'outcome'=>'UNKNOWN','bank_reference'=>'SIGNED_REDSYS_DENIAL:test',
    'verified_at'=>gmdate('Y-m-d H:i:s',$now+10),'amount'=>10,'currency'=>'USD','source_type'=>'INVOICE_COLLECTION','evidence_sha256'=>str_repeat('c',64),'terminal'=>'0001'] as $field=>$bad){$b=$batch;$b['orders'][0][$field]=$bad;refused(fn()=>$auth($b),'invalid attestation '.$field);}
foreach(['environment'=>'production','merchant_code'=>'000000000','generated_at'=>gmdate('Y-m-d H:i:s',$now-90000),'version'=>2] as $field=>$bad){$b=$batch;$b[$field]=$bad;refused(fn()=>$auth($b),'bad batch '.$field);}
$b=$batch;$b['orders'][]=$row;refused(fn()=>$auth($b),'duplicate');$b['orders'][1]['ds_order']='9999TEST001';refused(fn()=>$auth($b),'case duplicate');
$b=$batch;$b['orders']=array_fill(0,21,$row);refused(fn()=>$auth($b),'batch bound');
$b=$batch;$b['orders']=[];ok($auth($b)===[],'empty authenticated batch means no proof');
refused(fn()=>Proof::authenticate(envelope($batch,$key),str_repeat('a',64),$merchant,$read,$now),'wrong HMAC');
refused(fn()=>Proof::authenticate(envelope($batch,$key),'',$merchant,$read,$now),'no trust key');
refused(fn()=>Proof::authenticate(envelope($batch,$key),$key,$merchant,fn()=>null,$now),'missing custody');
refused(fn()=>Proof::authenticate(envelope($batch,$key),$key,$merchant,fn()=>str_repeat('a',64),$now),'wrong custody digest');
$outer=json_decode(envelope($batch,$key),true);$outer['payload_b64']=base64_encode('{}');refused(fn()=>Proof::authenticate(json_encode($outer),$key,$merchant,$read,$now),'tampered bytes');

// Driver-free PDO doubles assert that the discovery path is read-only and no
// canonical owner is called without a matching, authenticated final proof.
final class DiscoveryStatement extends PDOStatement {
    public function __construct(private array $rows,private mixed $value=false){}
    public function execute(?array $params=null):bool{return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function fetchColumn(int $column=0):mixed{return $this->value;}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->rows[0]??false;}
    public function errorCode():?string{return '00000';}
}
final class DiscoveryDb extends PDO {
    public array $queries=[];
    public function __construct(private string $schema='sif_dev'){}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false{
        $this->queries[]=$query;
        if($query==='SELECT DATABASE()')return new DiscoveryStatement([],$this->schema);
        if(str_starts_with($query,'SELECT i.SOURCE_TYPE,COUNT(1)'))return new DiscoveryStatement([['SOURCE_TYPE'=>'CURS','N'=>1]]);
        throw new RuntimeException('unexpected query');
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        $this->queries[]=$query;
        if(str_starts_with($query,'SELECT i.UUID_INTENT,i.DS_ORDER'))return new DiscoveryStatement([]);
        if(str_starts_with($query,'SELECT * FROM redsys_payment_intent WHERE DS_ORDER = ?'))return new DiscoveryStatement([]);
        throw new RuntimeException('unexpected prepare');
    }
    public function beginTransaction():bool{throw new RuntimeException('no transaction may start without matching proof');}
}
putenv('SIF_ENV=development');putenv('SIF_RECONCILIATION_ACTOR=offline-test');putenv('SIF_REDSYS_EXPIRED_RECOVERY_MODE');
$db=new DiscoveryDb();ok(Policy::mode()==='PREFLIGHT','default preflight');
if(PHP_SAPI==='cli'){
    Policy::assertCli($db,Policy::actor(),false);ok(true,'CLI preview gate');
    refused(fn()=>Policy::assertCli($db,Policy::actor(),true),'apply off');
    refused(fn()=>Policy::assertCli(new DiscoveryDb('factures'),Policy::actor(),false),'wrong schema');
    refused(fn()=>Policy::assertCli($db,'human-panel',false),'actor impersonation');
    putenv('SIF_ENV=production');putenv('SIF_AEAT_ENABLED=1');putenv('SIF_FISCAL_QR_ENABLED=0');
    refused(fn()=>Policy::assertCli(new DiscoveryDb('factures'),Policy::actor(),false),'non-transitional production refused');
    putenv('SIF_AEAT_ENABLED=0');
    $prodConfig=['env'=>'production','aeat'=>['send_enabled'=>false],'documents'=>['fiscal_qr_enabled'=>false]];
    ok(Policy::assertConfig($prodConfig)==='production','transitional PROD config');
    $badConfig=$prodConfig;$badConfig['aeat']['send_enabled']=true;
    refused(fn()=>Policy::assertConfig($badConfig),'PROD fiscal config mismatch');
    refused(fn()=>Policy::assertCli($db,Policy::actor(),false),'PROD refuses DEV schema');
    $prodDb=new DiscoveryDb('factures');
    Policy::assertCli($prodDb,Policy::actor(),false);ok(true,'PROD preflight with pinned schema');
    foreach([$merchant8,$padded9] as $compatibleMerchant){
        $compatibleJob=new Job($prodDb,$compatibleMerchant,Policy::actor());
        $compatibleReport=$compatibleJob->run(null,'',false);
        ok($compatibleReport['status']==='WAITING_PRIVATE_INBOX'&&$compatibleReport['retired']===0,'PROD compatible merchant discovery only');
    }
    foreach(['1234567','1234567890','1234567a',' 12345678'] as $badMerchant){
        refused(fn()=>new Job($prodDb,$badMerchant,Policy::actor()),'invalid merchant job');
    }
    $prodJob=new Job($prodDb,$merchant,Policy::actor());
    $prodReport=$prodJob->run(null,'',false);
    ok($prodReport['status']==='WAITING_PRIVATE_INBOX'&&$prodReport['retired']===0,'PROD discovery only');
    refused(fn()=>Policy::assertCli($prodDb,Policy::actor(),true),'PROD apply off');
    putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_PROD_ENABLED=0');
    putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PROD_ENABLED=0');
    putenv('SIF_REDSYS_EXPIRED_RECOVERY_MODE=APPLY');
    refused(fn()=>Policy::assertCli($prodDb,Policy::actor(),true),'PROD apply requires qualified fence');
    refused(fn()=>Policy::assertProof($productionProof),'PROD source not qualified');
    refused(fn()=>Policy::assertProof($proof),'PROD rejects DEV proof at owner');
    // Isolated fixture only: verify already-qualified PROD is admitted without
    // touching any actual runtime configuration, DB or bank.
    putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_PROD_ENABLED=1');
    putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PROD_ENABLED=1');
    Policy::assertCli($prodDb,Policy::actor(),true);ok(true,'qualified PROD CLI apply admission (no execution)');
    foreach(['SIF_PAYMENT_ACCESS_OTP_ENABLED','SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED','SIF_PAYMENT_LINK_REVOCATION_ENABLED','SIF_NOTIFICATION_ALLOW_PRODUCTION','SIF_NOTIFICATION_SMTP_ENABLED','SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED','SIF_REDSYS_GROUP_CUTOVER_ENABLED','SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED'] as $name)putenv($name.'=1');
    foreach(['SIF_PAYMENT_ACCESS_OTP_SECRET','SIF_UC015_PACK_CHECKOUT_HMAC_SECRET','SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET'] as $name)putenv($name.'='.str_repeat('x',40));
    foreach(['PACK','GRUP'] as $source){
        $qualified=$productionBatch;$qualified['orders'][0]['source_type']=$source;
        $candidate=Proof::authenticate(envelope($qualified,$key),$key,$merchant,$read,$now,'production')[0];
        Policy::assertProof($candidate);ok(true,'qualified PROD '.$source.' proof');
    }
    putenv('SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED=0');ok(!Policy::sourceEnabled('GRUP'),'GRUP legacy drain preserved');
    putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_PROD_ENABLED=0');
    putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PROD_ENABLED=0');
    putenv('SIF_REDSYS_EXPIRED_RECOVERY_MODE');putenv('SIF_ENV=preproduction');
    refused(fn()=>Policy::assertCli(new DiscoveryDb('sif_pre'),Policy::actor(),false),'PRE remains excluded');
    putenv('SIF_ENV=development');
    $job=new Job($db,$merchant,Policy::actor());$report=$job->run(null,'',false);ok($report['status']==='WAITING_PRIVATE_INBOX'&&$report['retired']===0&&$report['candidates']['CURS']===1,'missing inbox discovery no writes');
}else{
    refused(fn()=>Policy::assertCli($db,Policy::actor(),false),'not CLI');
}
$root=sys_get_temp_dir().'/uc112-'.bin2hex(random_bytes(6));mkdir($root);mkdir($root.'/public');mkdir($root.'/private');
try{
    ok(Inbox::open($root)===null,'directory absent');$dir=$root.'/private/redsys-expired-recovery';mkdir($dir);mkdir($dir.'/evidence');
    $inbox=Inbox::open($root);ok($inbox!==null&&$inbox->proofs($key,$merchant)===null,'manifest absent');
    file_put_contents($dir.'/verified-orders.json',envelope($batch,$key));refused(fn()=>$inbox->proofs($key,$merchant),'manifest without evidence');
    file_put_contents($dir.'/evidence/'.$hash.'.bin',$evidence);ok(count($inbox->proofs($key,$merchant))===1,'actual custody read');
    file_put_contents($dir.'/evidence/'.$hash.'.bin','changed');refused(fn()=>$inbox->proofs($key,$merchant),'changed evidence');
    file_put_contents($dir.'/evidence/'.$hash.'.bin',$evidence);
    if(PHP_SAPI==='cli'){
        $report=$job->run($inbox,$key,false);ok($report['proofs']===1&&$report['retired']===0&&$report['skipped']===1&&$report['errors']===0,'no exact intent cannot retire');
        ok(is_file($dir.'/requests.json')&&$inbox->cursor($merchant)==='','private request');
        unlink($dir.'/verified-orders.json');$report=$job->run($inbox,$key,false);ok($report['status']==='WAITING_BANK_EVIDENCE'&&$report['retired']===0,'no proof no retirement');
        foreach($db->queries as $sql)ok(str_starts_with($sql,'SELECT'),'read only discovery SQL');
        putenv('SIF_ENV=production');
        refused(fn()=>$prodJob->run($inbox,$key,false),'PROD refuses DEV inbox object');
        $prodInbox=Inbox::open($root,'production');
        refused(fn()=>$prodInbox->cursor($merchant),'PROD refuses DEV request cursor');
        unlink($dir.'/requests.json');
        file_put_contents($dir.'/verified-orders.json',envelope($batch,$key));
        refused(fn()=>$prodJob->run($prodInbox,$key,false),'PROD rejects signed DEV manifest');
        file_put_contents($dir.'/verified-orders.json',envelope($productionBatch,$key));
        $prodReport=$prodJob->run($prodInbox,$key,false);
        ok($prodReport['proofs']===1&&$prodReport['skipped']===1&&$prodReport['retired']===0,'PROD valid proof but no matching order');
        ok(json_decode(file_get_contents($dir.'/requests.json'),true)['environment']==='production','PROD request environment');
        refused(fn()=>$inbox->cursor($merchant),'DEV refuses PROD request cursor');
        foreach($prodDb->queries as $sql)ok(str_starts_with($sql,'SELECT'),'PROD read only discovery SQL');
        // Full private PROD job, literal eight-digit scope, no matching intent.
        unlink($dir.'/requests.json');
        $prod8=$productionBatch;$prod8['merchant_code']=$merchant8;
        file_put_contents($dir.'/verified-orders.json',envelope($prod8,$key));
        $prod8Job=new Job($prodDb,$merchant8,Policy::actor());
        $prod8Report=$prod8Job->run($prodInbox,$key,false);
        ok($prod8Report['proofs']===1&&$prod8Report['skipped']===1&&$prod8Report['retired']===0,'PROD eight-digit proof no retirement');
        ok(json_decode(file_get_contents($dir.'/requests.json'),true)['merchant_code']===$merchant8,'request preserves exact eight digits');
        ok($prodInbox->cursor($merchant8)==='','exact eight-digit cursor');
        refused(fn()=>$prodInbox->cursor($padded9),'padded merchant cursor refused');
        refused(fn()=>$prodInbox->proofs($key,$padded9),'padded merchant manifest refused');
        refused(fn()=>$prodInbox->publish('1234567',[],''),'invalid merchant publication refused');
        refused(fn()=>$prodInbox->cursor('1234567'),'invalid cursor merchant refused');
        refused(fn()=>$prodInbox->proofs($key,'1234567'),'invalid proof merchant refused');
        foreach($prodDb->queries as $sql)ok(str_starts_with($sql,'SELECT'),'eight-digit PROD read only SQL');
        putenv('SIF_ENV=development');
    }
}finally{
    foreach(glob($root.'/private/redsys-expired-recovery/evidence/*')?:[] as $f)unlink($f);
    foreach(glob($root.'/private/redsys-expired-recovery/*')?:[] as $f){if(is_dir($f))rmdir($f);else unlink($f);}
    if(is_dir($root.'/private/redsys-expired-recovery'))rmdir($root.'/private/redsys-expired-recovery');rmdir($root.'/private');rmdir($root.'/public');rmdir($root);
}
putenv('SIF_REDSYS_EXPIRED_RECOVERY_MODE=invalid');refused(fn()=>Policy::mode(),'invalid mode');putenv('SIF_RECONCILIATION_ACTOR');refused(fn()=>Policy::actor(),'missing actor');
// Source checks supplement the driver-free logic; they are not MySQL tests.
$service=file_get_contents(__DIR__.'/../src/Service/VerifiedIntentRetirementService.php');$gift=file_get_contents(__DIR__.'/../src/Service/SignedDeniedGiftIntentRetirement.php');
ok(strpos($service,'$automated->assertMatches($intent)')>strpos($service,'$intents->findByDsOrder($db, $order, true)'),'matching proof under order lock');
ok(str_contains($gift,'$automated->assertMatches($rows[0])')&&str_contains($gift,'PrivatePaymentRecoveryAccess::assertAllowed($actor)'),'gift separate authority and locked proof');
echo 'PASS '.$n.' offline checks ('.PHP_SAPI.')'.PHP_EOL;
