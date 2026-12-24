<?php
declare(strict_types=1);
// Reuse the same source fixture and canonical draft tests.
require __DIR__.'/uc023-manual-commercial-snapshot-no-db.php';
require __DIR__.'/../src/Service/Uc023HistoricalCommercialReconciliation.php';
use Prisma\Sif\Service\Uc023HistoricalCommercialReconciliation as H;
use Prisma\Sif\Service\Uc023ManualCommercialSnapshotProducer as P;
$op=P::build($c,$s,$r,$uuid);
$original=$op;$original['SOURCE_CHANNEL']='WEB';
$original['PRICE_SNAPSHOT_JSON']=json_encode([
    'source'=>'legacy_pending_balance','contract_total'=>'95.00','paid_before'=>'0.00',
    'requested_amount'=>'95.00','fractional'=>false],JSON_THROW_ON_ERROR);
$original['TAX_SNAPSHOT_JSON']=json_encode(['regime'=>'EXEMPT','rate'=>'0.00','tax_amount'=>'0.00','exemption_reason'=>'E1']);
$originalDigest=P::immutableDigest($original);
$effective=H::supplement($original,$op,[]);
check(P::immutableDigest($original)===$originalDigest&&$effective['SOURCE_CHANNEL']==='WEB','retain original WEB row and ID');
check($effective['UUID_OPERATION']===$original['UUID_OPERATION']&&$draft($effective,$r)['totals']['total']==='95.00','same operation, fiscal draft');
$journal=['historical_base_sha256'=>$originalDigest,'commercial_snapshot_sha256'=>P::immutableDigest($effective),
    'historical_addendum'=>['base_sha256'=>$originalDigest,
        'price'=>json_decode($effective['PRICE_SNAPSHOT_JSON'],true),
        'tax'=>json_decode($effective['TAX_SNAPSHOT_JSON'],true)]];
check(P::immutableDigest(P::restoreHistorical($original,$journal))===P::immutableDigest($effective),'recovery binds immutable original and addition');
$changed=$original;$changed['STATUS']='INVOICED';$changed['UUID_FACTURA']=$uuid;
check(P::immutableDigest(P::restoreHistorical($changed,$journal))===P::immutableDigest($effective),'postcommit links not in digest');
$bad=$journal;$bad['historical_addendum']['price']['contract_gross']='96.00';denied(fn()=>P::restoreHistorical($original,$bad));
$bad=$original;$bad['PRODUCT_CODE']='OTHER';denied(fn()=>P::restoreHistorical($bad,$journal));
denied(fn()=>H::supplement($bad,$op,[]));
$bad=$original;$bad['UUID_INTENT']=$uuid;denied(fn()=>H::supplement($bad,$op,[]));
$bad=$original;$price=json_decode($original['PRICE_SNAPSHOT_JSON'],true);$price['additional']=true;$bad['PRICE_SNAPSHOT_JSON']=json_encode($price);
denied(fn()=>H::supplement($bad,$op,[]));
$snapshot=['operation'=>['uuid'=>$uuid],'inscription'=>$c['inscription'],'course'=>$c['course'],
    'payment'=>['idpag'=>12,'amount'=>'95.00','contract_total'=>'95.00','paid_before'=>'0.00','fractional'=>false,'before_payment_invoice_uuid'=>null]];
$int=['UUID_INTENT'=>'2abff108-26bf-45d0-8389-2b8a2cc9c5e1','DS_ORDER'=>'0001test','SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'31',
    'IDPAG'=>'12','STATUS'=>'CANCELLED','CURRENCY'=>'EUR','EXPECTED_AMOUNT'=>'95.00','SNAPSHOT_JSON'=>json_encode($snapshot,JSON_THROW_ON_ERROR)];
$proof=['UUID_INTENT'=>$int['UUID_INTENT'],'DS_ORDER'=>$int['DS_ORDER'],'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'31','IDPAG'=>'12',
    'UUID_OPERATION'=>$uuid,'SNAPSHOT_SHA256'=>hash('sha256',$int['SNAPSHOT_JSON']),'VERIFIED_BY'=>'REDSYS_SIGNED_DENIAL'];
check(H::validateRetirementSet($op,31,12,[],[])===[],'no historic TPV');
$manifest=H::validateRetirementSet($op,31,12,[$int],[$proof]);
check(count($manifest)===1&&array_key_exists($int['UUID_INTENT'],$manifest),'exact proof identity shape');
check(P::immutableDigest(H::supplement($original,$op,$manifest))!==P::immutableDigest($effective),'retirement proof bound');
denied(fn()=>H::validateRetirementSet($op,31,12,[$int],[]));
denied(fn()=>H::validateRetirementSet($op,31,12,[],[$proof]));
denied(fn()=>H::validateRetirementSet($op,31,12,[$int,$int],[$proof,$proof]));
foreach(['STATUS'=>'PENDING','IDPAG'=>'13','SOURCE_TYPE'=>'USOC_ALUMNE','EXPECTED_AMOUNT'=>'94.00'] as $k=>$v)
    denied(fn()=>H::validateRetirementSet($op,31,12,[array_replace($int,[$k=>$v])],[$proof]));
$badSnapshot=$snapshot;$badSnapshot['payment']['contract_total']='96.00';
$bad=$int;$bad['SNAPSHOT_JSON']=json_encode($badSnapshot);$badProof=$proof;$badProof['SNAPSHOT_SHA256']=hash('sha256',$bad['SNAPSHOT_JSON']);
denied(fn()=>H::validateRetirementSet($op,31,12,[$bad],[$badProof]));
$badSnapshot=$snapshot;$badSnapshot['discount']=['origin'=>'CODI_PROMO','base'=>'100.00','amount'=>'5.00'];
$bad['SNAPSHOT_JSON']=json_encode($badSnapshot);$badProof['SNAPSHOT_SHA256']=hash('sha256',$bad['SNAPSHOT_JSON']);
denied(fn()=>H::validateRetirementSet($op,31,12,[$bad],[$badProof]));
echo "PASS UC023 append-only legacy supplement and retired order identity checks (no bank DB verification)\n";
$historic=$op;$historicPrice=json_decode($historic['PRICE_SNAPSHOT_JSON'],true);
$historicPrice['historical_payment_uuid']='10000000-0000-4000-8000-000000000001';
$historic['PRICE_SNAPSHOT_JSON']=json_encode($historicPrice);
$reused=H::supplement($original,$historic,$manifest);
$add=['historical_base_sha256'=>$originalDigest,'commercial_snapshot_sha256'=>P::immutableDigest($reused),
    'historical_addendum'=>['base_sha256'=>$originalDigest,'price'=>json_decode($reused['PRICE_SNAPSHOT_JSON'],true),'tax'=>json_decode($reused['TAX_SNAPSHOT_JSON'],true)]];
check(P::immutableDigest($original)===$originalDigest&&json_decode(P::restoreHistorical($original,$add)['PRICE_SNAPSHOT_JSON'],true)['historical_payment_uuid']===$historicPrice['historical_payment_uuid'],'existing commercial graph historically issued through immutable addendum');
echo "PASS already registered original payment bound to old graph without changing stored commercial JSON\n";
