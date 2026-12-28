<?php
declare(strict_types=1);

require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\DebtClaimTransitionalInvitation as Invitation;

function check(bool $valid,string $label): void {
    if (!$valid) throw new RuntimeException($label);
}
function denied(callable $run): bool {
    try { $run(); return false; } catch (DomainException $e) { return true; }
}
$variables=['SIF_PAYMENT_ACCESS_OTP_ENABLED','SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED','SIF_PAYMENT_LINK_REVOCATION_ENABLED',
    'SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED','SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV',
    'SIF_REDSYS_COURSE_CUTOVER_ENABLED','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED','SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED',
    'SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED','SIF_REDSYS_PACK_FRACTION_CHECKOUT_ENABLED',
    'SIF_SHARED_RECEIPT_ATOMIC_ENABLED','SIF_REDSYS_GROUP_CUTOVER_ENABLED','SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED',
    'SIF_ENV','SIF_AEAT_ENABLED','SIF_FISCAL_QR_ENABLED','UC014_COURSE_CHECKOUT_HMAC_SECRET',
    'SIF_UC015_PACK_CHECKOUT_HMAC_SECRET','SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET'];
$original=[];
foreach ($variables as $name) { $original[$name]=getenv($name); putenv($name.'=0'); }
try {
    putenv('SIF_ENV=development');
    putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET='.str_repeat('t',40));
    foreach (['CURS','PACK','GRUP'] as $source) check(Invitation::legacyMode($source),'original checkout admission '.$source);
    foreach (array_slice($variables,0,5) as $flag) {
        putenv($flag.'=1'); foreach (['CURS','PACK','GRUP'] as $source) check(!Invitation::legacyMode($source),'common flag '.$flag);
        putenv($flag.'=0');
    }
    foreach (['CURS'=>'SIF_REDSYS_COURSE_CUTOVER_ENABLED','PACK'=>'SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED','GRUP'=>'SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED'] as $source=>$flag) {
        putenv($flag.'=1'); check(!Invitation::legacyMode($source),'partial cutover '.$flag); putenv($flag.'=0');
    }
    putenv('SIF_AEAT_ENABLED=1'); check(!Invitation::legacyMode('CURS'),'fiscal pause'); putenv('SIF_AEAT_ENABLED=0');
    $mandate=['CIF'=>'A123','ID_RESP'=>'12','DATAI'=>'2020-01-01','DATAF'=>null,'NOM'=>'','COGNOMS'=>'',
        'RAO'=>'Companyia de prova','CORREU'=>' RESPONSABLE@example.invalid '];
    $contact=Invitation::entityContact($mandate,'a123');
    check($contact['name']==='Companyia de prova'&&$contact['email']==='responsable@example.invalid','historical legal name');
    $new=$mandate;$new['ID_RESP']='13';check(Invitation::entityContact($new,'A123')['authority']!==$contact['authority'],'changed mandate');
    check(denied(fn()=>Invitation::entityContact($mandate,'B123')),'mismatched CIF');
    $new=$mandate;$new['CORREU']='invalid';check(denied(fn()=>Invitation::entityContact($new,'A123')),'invalid address');
    $id='01234567-89ab-4def-8123-456789abcdef';
    $url=Invitation::url($id);check($url===Invitation::url($id),'stable archive digest');
    $token=substr($url,strlen(Invitation::URL));check(Invitation::event($token)===$id,'signed locator');
    check(denied(fn()=>Invitation::event(substr($token,0,-1).($token[-1]==='0'?'1':'0'))),'modified signature');
    check(denied(fn()=>Invitation::event(str_replace('01234567','11234567',$token))),'modified event');
    require dirname(__DIR__).'/private/checkout-release/CourseCheckoutToken.php';
    require dirname(__DIR__).'/private/checkout-release/GroupCheckoutToken.php';
    require dirname(__DIR__).'/private/checkout-release/PackCheckoutToken.php';
    $course=CourseCheckoutToken::verify(CourseCheckoutToken::issue(1234,56));
    check($course['idpag']===1234 && $course['enrollment_id']===56,'actual CURS v1 codec');
    putenv('SIF_UC015_PACK_CHECKOUT_HMAC_SECRET='.str_repeat('p',40));
    putenv('SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET='.str_repeat('g',40));
    check(GroupCheckoutToken::verify(GroupCheckoutToken::issue(1234,0))['idpag']===1234,'actual group g1 codec');
    check(PackCheckoutToken::verify(PackCheckoutToken::issue(1234,0))['idpag']===1234,'actual pack p1 codec');
    putenv('SIF_ENV=preproduction');check(!Invitation::legacyMode('CURS'),'PRE closed');
    check(denied(fn()=>Invitation::event($token)),'PRE token denied');
    putenv('SIF_ENV=production');check(!Invitation::legacyMode('PACK'),'PROD closed');
    echo "FAC028 DEV invitation/mandate tests PASS (no DB or SMTP)\n";
} finally {
    foreach ($original as $name=>$value) putenv($value===false?$name:$name.'='.$value);
}
