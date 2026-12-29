<?php
declare(strict_types=1);
// Synthetic fixtures exercise only the validators; never operational proof.
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Service\Fac044WriterAccreditation as Writers;
use Prisma\Sif\Service\NativeStudentWalletEvidence as Wallet;
use Prisma\Sif\Service\TransitionalEnrollmentCommercialEvidence as Evidence;
function check(bool $ok,string $label):void {if (!$ok) throw new RuntimeException($label);echo "PASS $label\n";}
$groups=['ALUMNE'=>['ALUMNE'],'CRONS'=>['CRONS'],'CUR010'=>['PAY','INTRANET'],'EXTERNAL_SQL'=>['EXTERNAL_SQL'],
    'FAC044_REFUND'=>['PAY','INTRANET'],'FAC044_TRANSFER'=>['PAY','INTRANET'],'INTRANET_MONEY'=>['INTRANET'],
    'PAY_CALLBACKS'=>['PAY'],'TUTOR'=>['TUTOR'],'UC071'=>['INTRANET','PAY'],'WEB_PAYMENTS'=>['WEB','PAY']];
$proof=['server_uuid'=>'fixture','pay_release_sha256'=>str_repeat('a',64),'reviewed_at'=>1000000,'channels'=>[]];
$inventories=[];$cases=[];
foreach ($groups as $group=>$channels) foreach ($channels as $channel) {
    $excluded=in_array($group,['ALUMNE','TUTOR','EXTERNAL_SQL'],true);
    $hash=hash('sha256',$channel);
    $proof['channels'][$channel]=['status'=>$excluded?'DISABLED':'CENTRALIZED','inventory_sha256'=>$hash];
    $entry=['group'=>$group,'entrypoint'=>'fixture/'.$group];
    $inventories[$channel]['fac044_writers'][]=$entry;
    $cases[]=$entry+['scope'=>'FAC044','channel'=>$channel,'inventory_sha256'=>$hash,
        'server_uuid'=>'fixture','pay_release_sha256'=>$proof['pay_release_sha256'],'observed_at'=>999900,
        'evidence_sha256'=>hash('sha256',$group),'evidence_ref'=>'fixture/'.$group.'-observed',
        'result'=>$excluded?'EXCLUDED':'CONTENTION_VERIFIED','exclusion'=>'DISABLED',
        'first_session'=>1,'second_session'=>2,'contender_blocked'=>true,'contender_after_release'=>true,
        'business_effects'=>false,'lock_family'=>'CURS','contender_request_ref'=>'fixture/request'];
}
$ndjson=static fn(array $rows):string=>implode("\n",array_map(static fn($r)=>json_encode($r,JSON_THROW_ON_ERROR),$rows));
check(Writers::valid($proof,$inventories,$ndjson($cases)),'complete reviewed case contract accepted');
check(!Writers::valid($proof,$inventories,'{"arbitrary":"hash-only"}'),'hash-only evidence rejected');
$bad=$cases;array_pop($bad);check(!Writers::valid($proof,$inventories,$ndjson($bad)),'missing writer rejected');
$bad=$cases;$bad[]=$bad[0];check(!Writers::valid($proof,$inventories,$ndjson($bad)),'duplicate writer rejected');
$bad=$cases;$bad[1]['second_session']=1;check(!Writers::valid($proof,$inventories,$ndjson($bad)),'same session cannot prove contention');
$bad=$cases;$bad[1]['contender_blocked']=false;check(!Writers::valid($proof,$inventories,$ndjson($bad)),'unblocked writer rejected');
$bad=$cases;$bad[1]['business_effects']=true;check(!Writers::valid($proof,$inventories,$ndjson($bad)),'uncontrolled operational effect rejected');
$bad=$cases;$bad[1]['pay_release_sha256']=str_repeat('b',64);check(!Writers::valid($proof,$inventories,$ndjson($bad)),'wrong release rejected');
$bad=$cases;$bad[1]['inventory_sha256']=str_repeat('b',64);check(!Writers::valid($proof,$inventories,$ndjson($bad)),'wrong inventory rejected');
$bad=$cases;$bad[1]['observed_at']=1;check(!Writers::valid($proof,$inventories,$ndjson($bad)),'stale test rejected');
$bad=$cases;foreach ($bad as &$case) if ($case['group']==='CUR010') $case['result']='EXCLUDED';unset($case);check(!Writers::valid($proof,$inventories,$ndjson($bad)),'required live path cannot all be excluded');
$bad=$cases;foreach ($bad as &$case) if ($case['group']==='EXTERNAL_SQL') $case['exclusion']='READ_ONLY';unset($case);check(!Writers::valid($proof,$inventories,$ndjson($bad)),'direct SQL must be actually excluded');
// Even when a group is represented and every declared entry has an
// observation, an entirely omitted independent channel/group is unsafe.
foreach (['CUR010','FAC044_REFUND','FAC044_TRANSFER','UC071','WEB_PAYMENTS'] as $group) {
    $channel=$groups[$group][1];
    $omitted=$inventories;
    $omitted[$channel]['fac044_writers']=array_values(array_filter($omitted[$channel]['fac044_writers'],
        static fn($e)=>$e['group']!==$group));
    $remaining=array_values(array_filter($cases,static fn($e)=>$e['group']!==$group||$e['channel']!==$channel));
    check(!Writers::valid($proof,$omitted,$ndjson($remaining)), 'omitted '.$group.'/'.$channel.' requires explicit observation or exclusion');
}
$more=$inventories;$more['PAY']['fac044_writers'][]=['group'=>'PAY_CALLBACKS','entrypoint'=>'fixture/another'];
check(!Writers::valid($proof,$more,$ndjson($cases)),'second independently deployed writer also requires an observation');
$source=['enrollment_id'=>42,'idpag'=>73,'state'=>'1','payment_cents'=>3000,'price_cents'=>9000];
$edition=['CURS'=>'TEST','ANY'=>'2027','MES'=>'03'];
$row=['UUID_OPERATION'=>'11111111-1111-4111-8111-111111111111','UUID_PAYMENT'=>'22222222-2222-4222-8222-222222222222',
    'OPERATION_TYPE'=>'COURSE_PAYMENT','SOURCE_CHANNEL'=>'WEB','PRODUCT_TYPE'=>'CURS','PRODUCT_CODE'=>'TEST','PRODUCT_EDITION'=>'2027/03',
    'CHARGE_IDPAG'=>73,'CHARGE_AMOUNT'=>'30.00','SOURCE_TYPE'=>'CURS_PAYMENT','SOURCE_ID'=>'ID_INSC:42|IDPAG:73|PAID_BEFORE:0',
    'CURRENCY'=>'EUR','NET_AMOUNT'=>'30.00','PRICE_SNAPSHOT_JSON'=>'{"source":"legacy_pending_balance","contract_total":"90.00","paid_before":"0.00","requested_amount":"30.00"}'];
$quote=Wallet::verifiedActiveQuote($source,$edition,[$row]);
check(Evidence::protectedAmount($source,$quote)===9000,'full frozen contract protects 90, not just paid 30');
check(Wallet::verifiedActiveQuote($source,$edition,[])===[],'WEB price alone cannot accredit');
$bad=$row;$bad['CHARGE_IDPAG']=74;check(Wallet::verifiedActiveQuote($source,$edition,[$bad])===[],'different payment identity rejected');
$bad=$row;$bad['PRODUCT_EDITION']='2027/04';check(Wallet::verifiedActiveQuote($source,$edition,[$bad])===[],'different edition rejected');
$bad=$row;$bad['CHARGE_AMOUNT']='31.00';check(Wallet::verifiedActiveQuote($source,$edition,[$bad])===[],'receipt differs from frozen event');
$bad=$row;$bad['PRICE_SNAPSHOT_JSON']='{"source":"legacy_pending_balance","contract_total":"80.00","paid_before":"0.00","requested_amount":"30.00"}';
check(Wallet::verifiedActiveQuote($source,$edition,[$row,$bad])===[],'conflicting frozen quote rejected');
$closed=$source;$closed['state']='X';check(Wallet::verifiedActiveQuote($closed,$edition,[$row])===[],'withdrawal needs actual retention decision');
check(!isset(Wallet::providers()['destination_consent_service']),'wallet fallback cannot provide destination consent');
