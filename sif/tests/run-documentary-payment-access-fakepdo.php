<?php
declare(strict_types=1);
require __DIR__.'/run-uc020b-canonical-backend-fakepdo.php';
require __DIR__.'/../../intranet/app/UC020bSecretaryEvidenceGate.php';
require __DIR__.'/../private/checkout-release/inc/Uc020bDeniedWebOfferGuard.php';
require __DIR__.'/../private/checkout-release/inc/JasomNovicePaymentGate.php';
use Prisma\Sif\Service\DiscountValidationPaymentAccess as Access;
use Prisma\Sif\Service\SensitiveDiscountWebReceipt as Receipt;
use Prisma\Sif\Service\SensitiveDiscountCheckoutProvenanceReader as Provenance;
putenv('SIF_ENV=development');
putenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED=1');
putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1');
putenv('SIF_PAY_WEB_ROOT='.realpath(__DIR__.'/../private/checkout-release'));
putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET='.str_repeat('synthetic-only-',4));
function browserBlocked(callable $fn,string $why):void{try{$fn();}catch(RuntimeException){ok(true,$why);return;}throw new RuntimeException('ALLOWED '.$why);}
foreach(['5','6','7','8'] as $type){
 foreach([['APPROVED',false],['REJECTED',false],['REJECTED',true]] as [$decision,$ap]){
  $f=fixture($decision,$ap);[$sif,$web]=$f;
  $sif->data['case']['DISCOUNT_TYPE']=$type;$web->data['web']['TIPUS_DESC']=(int)$type;
  $rule=json_decode($sif->data['case']['RULE_SNAPSHOT_JSON'],true);$rule['discount_type']=$type;
  $sif->data['case']['RULE_SNAPSHOT_JSON']=json_encode($rule);
  $source=['schema'=>\Prisma\Sif\Service\SensitiveDiscountLegacyPendingOrigin::SCHEMA,'source_id'=>712,'idpag'=>901,
    'discount_type'=>$type,'gross'=>'100.00','net'=>'80.00','payment_enabled'=>false,'fiscal_authorized'=>false,
    'legacy_binding_sha256'=>\Prisma\Sif\Service\SensitiveDiscountLegacyPendingOrigin::digest($web->data['web'],$type,'100.00','80.00')];
  $sif->data['operation']['PRICE_SNAPSHOT_JSON']=json_encode($source);
  $web->data['pending']=null;$service=new Access();
  $pending=$service->create($sif,$web,712);
  ok($pending['available']===false&&$pending['reason']==='VALIDATION_PENDING'&&$pending['url']===null,"type $type pending cannot obtain payment URL");
  if($decision==='APPROVED')action($f,'bind-approved-amount');
  action($f,'prepare');action($f,'complete');
  $web->data['web']+=['NOM'=>'Synthetic','COGNOMS'=>'Pupil','TELEFON'=>'600000000','ADRECA'=>'Synthetic address','Codi_Postal'=>'08000','Poblacio'=>'Synthetic town','PERFIL'=>'Teacher','Titulacio'=>'Education','FRACCIONAT'=>0,'INSC_MAILING'=>0];
  $web->data['catalogue']['courses'][0]+=['NOM_CURS'=>'Synthetic course','DATAI'=>'2026-12-01','DATAF'=>'2026-12-20','DATA_RESOL'=>null,'CURS_ESCOLAR'=>'2026/2027'];
  action($f,'reconcile-notification');
  $beforeSif=$sif->writes;$beforeWeb=$web->writes;
  $ready=$service->create($sif,$web,712);
  $public=UC020bSecretaryEvidenceGate::enrollmentResult('payment-access',$ready,712);
  ok($public['ok']===true&&$public['url']===$ready['url'],"type $type real payment access passes the actual INTRA response gate");
  $token=parse_url($ready['url'],PHP_URL_FRAGMENT);$verified=CourseCheckoutToken::verify($token);
  ok($ready['available']===true&&$ready['expires_in_seconds']===1800&&$verified['idpag']===901&&$verified['enrollment_id']===712,"type $type $decision canonical expiring token");
  ok($sif->writes===$beforeSif&&$web->writes===$beforeWeb&&!$sif->inTransaction()&&!$web->inTransaction(),"type $type access makes no payment or grant mutation");
  foreach($sif->data['outbox'] as $notice){
   $verifiedSource=(new \Prisma\Sif\Service\DiscountEvidenceNoticeDeliverySource())->load($sif,$web,$notice['UUID_NOTIFICATION']);
   // A documentary email uses the durable IDPAG invitation, not the
   // ephemeral Intranet token helper; keep its private root unavailable.
   $originalRoot=(string)getenv('SIF_PAY_WEB_ROOT');
   putenv('SIF_PAY_WEB_ROOT=/synthetic-missing-private-pay-helpers');
   try{
     $built=(new \Prisma\Sif\Service\DiscountEvidenceNoticeMessageFactory())->build($sif,$web,$verifiedSource,['from_email'=>'secretary@example.test']);
     blocked(503,fn()=>$service->create($sif,$web,712),
       "type $type direct Intranet payment access still requires private token helpers");
   }finally{
     putenv('SIF_PAY_WEB_ROOT='.$originalRoot);
   }
   ok($built['message']['to']===$verifiedSource['email']&&str_contains($built['message']['text'],'Synthetic course')
       &&str_contains($built['message']['html'],'https://pay-dev.prisma.cat/pagament/#')&&!str_contains($built['message']['html'],'/pagament/#v1.')&&$built['message']['attachments']===[],
       "type $type $decision complete real source/context/payment/composer for ".$notice['RECIPIENT_TYPE']);
  }
  putenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED=0');
  blocked(503,fn()=>$service->create($sif,$web,712),"type $type new handoff cannot fall back to legacy TPV");
  putenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED=1');
  $web->data['novice']=[['ID'=>9,'ID_INSC'=>712,'VALIDAT'=>0]];
  ok($service->create($sif,$web,712)['reason']==='VALIDATION_PENDING',"type $type second novice validation still blocks payment");
  $waiting=(new \Prisma\Sif\Service\DiscountEvidenceNoticeMessageFactory())->build($sif,$web,$verifiedSource,['from_email'=>'secretary@example.test']);
  ok(!str_contains($waiting['message']['html'],'/pagament/#'),"type $type pending second decision suppresses payment URL in actual mail factory");
  $web->data['novice'][0]['VALIDAT']=1;
  $web->data['novice_join']=[['CURS'=>'CF01','DNI'=>'12345678Z','VALIDAT'=>1]];
  blocked(409,fn()=>$service->create($sif,$web,712),"type $type WEB novice status without durable journal is insufficient");
  $sif->data['novice_journal']=[['SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'712','PRODUCT_TYPE'=>'CURS','PRODUCT_CODE'=>'CF01','STATUS'=>'REVIEW_COMPLETED',
     'OPERATION_TYPE'=>'VALIDATION','CLASSIFICATION'=>'NON_BILLABLE','PRICE_SNAPSHOT_JSON'=>json_encode(['schema'=>'UC111_NONPROMOTIONAL_REVIEW_V1','course_code'=>'CF01','enrollment_id'=>712,'promotion_eligible'=>false,'payment_enabled'=>false,'fiscal_authorized'=>false]),
     'JOURNAL_STATE'=>'OUTBOX_QUEUED','DESIRED_VALIDAT'=>1,'DECISION_STATUS'=>'VALIDATED','SUBJECT_PARTY_KEY'=>'PERSON:123','PARTY_KEY'=>'PERSON:123','NIF_CIF'=>'12345678Z']];
  ok($service->create($sif,$web,712)['available']===true,"type $type both durable decisions permit access");
  $web->data['novice']=[];$web->data['novice_join']=[];
  $web->data['payer_rows']=[['ID'=>712],['ID'=>713]];
  blocked(409,fn()=>$service->create($sif,$web,712),"type $type shared IDPAG blocked");unset($web->data['payer_rows']);
  $sif->data['projection']['STATUS']='READY_FOR_WEB';
  blocked(409,fn()=>$service->create($sif,$web,712),"type $type missing final checkpoint blocks access");$sif->data['projection']['STATUS']='DONE';
  if($decision==='REJECTED'){
   $raw=$web->data['receipt'];
   $fields=['request_id'=>$raw['REQUEST_ID'],'uuid_validation'=>$raw['UUID_VALIDATION'],'uuid_operation'=>$raw['UUID_OPERATION'],
    'id_insc'=>$raw['ID_INSC'],'decision'=>$raw['DECISION_CODE'],'proposal_sha256'=>$raw['PROPOSAL_SHA256'],'confirmation_sha256'=>$raw['CONFIRMATION_SHA256'],
    'quote_revision'=>$raw['QUOTE_REVISION'],'old_net'=>$raw['OLD_NET'],'net'=>$raw['NEW_NET'],'valid_desc'=>$raw['VALID_DESC'],'discount_type'=>$raw['TIPUS_DESC'],'recorded_at_utc'=>$raw['RECORDED_AT_UTC']];
   $canonical=Receipt::make($fields);$target=(int)$web->data['web']['TIPUS_DESC'];$net=$web->data['web']['A_PAGAR'];
   $offer=Uc020bDeniedWebOfferGuard::qualify($web->data['web'],$canonical['fields'],$canonical['receipt_sha256'],712,901,$target,$net);
   $browser=['enrollment_id'=>712,'course_code'=>'CF01','course_title'=>'Synthetic course','course_price'=>$net,'already_paid'=>'0.00','discount_type'=>$target,
    'discount_status'=>2,'fractional'=>0,'uc020b_denied_web_offer'=>$offer,'novice_row_present'=>false];
   $post=['idPag'=>'901','importPagare'=>$net,'codiCurs'=>'CF01'];
   $allowed=JasomNovicePaymentGate::authorizeEnrollment($browser,$post);
   ok($allowed['uc019_denied_offer']===null&&$allowed['uc020b_denied_offer']===$offer,"type $type denial enters documentary payment branch without USOC");
   $missing=$browser;unset($missing['uc020b_denied_web_offer']);
   browserBlocked(fn()=>JasomNovicePaymentGate::authorizeEnrollment($missing,$post),"type $type changed WEB status alone is no offer");
   $bad=$canonical['fields'];$bad['net']='1.00';
   browserBlocked(fn()=>Uc020bDeniedWebOfferGuard::qualify($web->data['web'],$bad,$canonical['receipt_sha256'],712,901,$target,$net),"type $type receipt corruption blocked");
   browserBlocked(fn()=>Uc020bDeniedWebOfferGuard::qualify($web->data['web'],$canonical['fields'],$canonical['receipt_sha256'],712,902,$target,$net),"type $type changed payer blocked");
   $browser['course_code']='JASOM';$browser['novice_row_present']=true;$browser['novice_decision']=0;$post['codiCurs']='JASOM';
   browserBlocked(fn()=>JasomNovicePaymentGate::authorizeEnrollment($browser,$post),"type $type documentary denial does not bypass novice review");
   if($ap){$sif->beginTransaction();try{$qualified=(new Provenance())->verifyIfPresent($sif,$web,$web->data['web']);}finally{$sif->rollBack();}
    $price=(new \Prisma\Sif\Service\LegacyPrismaStudentPriceSnapshotResolver())->resolve($web,['inscription'=>$web->data['web'],'course'=>['ID_PREU'=>1,'HORES'=>'30','NOM_CURS'=>'Synthetic course'],'documentary_price_projection'=>$qualified]);
    ok($price['net_amount']==='90.00',"type $type denied AP uses immutable documentary price without USOC offer");}
  }
  $web->data['web']['PAGAMENT']=$web->data['web']['A_PAGAR'];
  ok($service->create($sif,$web,712)['reason']==='NO_PENDING_AMOUNT',"type $type already paid does not create a new handoff");
  $web->data['web']['A_PAGAR']='0.00';$web->data['web']['PAGAMENT']='0.00';
  ok($service->create($sif,$web,712)['reason']==='NO_PENDING_AMOUNT',"type $type legitimate zero balance does not error");
 }
}
echo "Documentary payment access and denied WEB handoff: $pass PASS / 0 FAIL (no bank or real DB).\n";
