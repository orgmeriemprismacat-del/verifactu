<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';
require_once dirname(__DIR__, 3) . '/web/app/CourseCheckoutToken.php';
require_once dirname(__DIR__, 3) . '/web/app/inc/GroupedPaymentAccessToken.php';
require_once dirname(__DIR__, 3) . '/web/app/inc/LegacyPaymentToken.php';
require_once dirname(__DIR__, 3) . '/web/app/PackCheckoutToken.php';
require_once dirname(__DIR__, 3) . '/web/app/GroupCheckoutToken.php';

use Prisma\Sif\Service\GroupedPaymentInvitationPolicy as Invitation;
use Prisma\Sif\Service\GroupedPaymentAccessIdentity as GroupIdentity;

use Prisma\Sif\Service\HistoricalPaymentAccess as Access;
use Prisma\Sif\Http\HistoricalPaymentAccessController as Controller;

$tests = 0;
function check(bool $ok): void {
    global $tests;
    if (!$ok) throw new RuntimeException('Assertion failed #' . ($tests + 1));
    ++$tests;
}
function denied(callable $fn): void {
    try { $fn(); } catch (RuntimeException|InvalidArgumentException $expected) { check(true); return; }
    check(false);
}
foreach ([
    'SIF_ENV=development',
    'SIF_PAYMENT_ACCESS_OTP_ENABLED=1', 'SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED=1',
    'SIF_PAYMENT_LINK_REVOCATION_ENABLED=1', 'SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED=1',
    'SIF_REDSYS_COURSE_CUTOVER_ENABLED=1', 'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1',
    'SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED=1', 'SIF_REDSYS_GROUP_CUTOVER_ENABLED=1',
    'SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED=1',
    'UC014_COURSE_CHECKOUT_HMAC_SECRET=' . str_repeat('c', 32),
    'SIF_UC015_PACK_CHECKOUT_HMAC_SECRET=' . str_repeat('p', 32),
    'SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET=' . str_repeat('g', 32),
    'SIF_PAYMENT_ACCESS_OTP_SECRET=' . str_repeat('o', 32),
    Access::FLAG . '=0',
] as $setting) putenv($setting);

$id = 123456;
$course = CourseCheckoutToken::issueInvitation($id);
check(CourseCheckoutToken::verifyInvitation($course) === $id);
check(str_starts_with($course,'ci3.') && !str_contains($course,'.'.$id.'.'));
$oldPayload='ci2.'.$id;
$old=$oldPayload.'.'.hash_hmac('sha256','UC014|COURSE_INVITATION|development|'.$oldPayload,(string)getenv('UC014_COURSE_CHECKOUT_HMAC_SECRET'));
check(CourseCheckoutToken::verifyInvitation($old)===$id);
denied(fn() => CourseCheckoutToken::verifyInvitation(str_replace((string)$id, '123457', $old)));
denied(fn() => CourseCheckoutToken::verifyInvitation(substr($course, 0, -1) . ($course[-1] === 'a' ? 'b' : 'a')));
check(Access::candidateEnabled('pagament', $course));
denied(fn()=>CourseCheckoutToken::issueInvitation($id,'TALLER'));
check(!Access::nativeShape('pagament', str_replace('ci3.', 'ti2.', $course)));
check(!Access::candidateShape('pagaments', $course));
check(!Access::enabled());
$view = str_repeat('a', 16);
$cookie = Controller::seal($view, ['prefix'=>'pagament','token'=>$course], 1000);
check(Controller::parseCookie($view, $cookie, 1001)['token'] === $course);
denied(fn() => Controller::parseCookie($view, $cookie, 1900));
denied(fn() => Controller::parseCookie(str_repeat('b', 16), $cookie, 1001));

$now = new DateTimeImmutable('@1800000000');
$expiry = $now->modify('+30 minutes');
foreach (['PACK','GRUP'] as $source) {
    $gp = GroupedPaymentAccessToken::encodeNative($id, $source, $expiry, $now);
    check(GroupedPaymentAccessToken::decodeNative($gp, $now) === ['idpag'=>$id,'source'=>$source]);
    $gp4=GroupedPaymentAccessToken::encodeNative($id,$source,$expiry,$now,42);
    check(GroupedPaymentAccessToken::decodeNative($gp4,$now)===['idpag'=>$id,'source'=>$source,'version'=>42]);
    denied(fn()=>GroupedPaymentAccessToken::decodeNative(str_replace('.42.','.43.',$gp4),$now));
    denied(fn()=>GroupedPaymentAccessToken::decodeNative($gp4,$expiry));
    check(Access::nativeShape('pagaments',$gp4));
    $canonical=GroupedPaymentAccessToken::encodeCanonical($id,$source,$expiry,$now,42);
    check(str_starts_with($canonical,'gp3.'));
    check(Access::nativeShape('pagaments',$canonical));
    check(GroupedPaymentAccessToken::decodeNative($canonical,$now)['version']===42);
    $class=$source==='PACK'?PackCheckoutToken::class:GroupCheckoutToken::class;
    $handoff=$class::issue($id,42);
    check($class::verify($handoff)['version']===42);
    check(GroupIdentity::claims($handoff)['version']===42);
    check(GroupIdentity::claims($handoff)['source']===$source);
    denied(fn()=>GroupIdentity::claims(str_replace('.42.','.43.',$handoff)));
    check(!array_key_exists('version',GroupIdentity::claims($class::issue($id))));
    $GLOBALS['prisma_payment_verified_payer']=['grouped_payment_access'=>['source'=>$source,'idpag'=>$id,'version'=>42]];
    check($class::verify($class::issue($id))['version']===42);
    check(!array_key_exists('version',$class::verify($class::issue($id+1))));
    unset($GLOBALS['prisma_payment_verified_payer']);

    $other = $source === 'PACK' ? 'GRUP' : 'PACK';
    denied(fn() => GroupedPaymentAccessToken::decodeNative(str_replace('gp3.'.$source.'.','gp3.'.$other.'.',$gp), $now));
    denied(fn() => GroupedPaymentAccessToken::decodeNative($gp, $expiry));
    denied(fn() => GroupedPaymentAccessToken::decodeNative(substr($gp, 0, -5).'!', $now));
    putenv('SIF_ENV=preproduction');
    denied(fn() => GroupedPaymentAccessToken::decodeNative($gp, $now));
    putenv('SIF_ENV=development');
}
$legacyGroup = GroupedPaymentAccessToken::encode($id, str_repeat('k', 32), $expiry, $now);
check(GroupedPaymentAccessToken::decode($legacyGroup, str_repeat('k', 32), $now) === $id);
putenv('SIF_ENV=preproduction');
denied(fn() => CourseCheckoutToken::verifyInvitation($course));
denied(fn()=>CourseCheckoutToken::issueInvitation($id,'TALLER'));
putenv('SIF_ENV=production');
denied(fn() => CourseCheckoutToken::issueInvitation($id));
check(!Access::candidateEnabled('pagament', $course));
putenv('SIF_ENV=development');
putenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED=0');
denied(fn() => CourseCheckoutToken::issueInvitation($id));
denied(fn() => GroupedPaymentAccessToken::encodeNative($id, 'PACK', $expiry, $now));
putenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED=1');
$legacyKey = 'abcdef';
$iv = str_repeat("\x01", 16);
$cipher = openssl_encrypt((string)$id, 'AES-128-CBC', $legacyKey, OPENSSL_RAW_DATA, $iv);
check(is_string($cipher));
$legacy = base64_encode($iv . hash_hmac('sha256', $cipher, $legacyKey, true) . $cipher);
check(Access::legacyShape($legacy));
check(!Access::candidateEnabled('pagament', $legacy));
putenv(Access::FLAG . '=1');
check(Access::candidateEnabled('pagament', $legacy));
check(LegacyPaymentToken::decode($legacy, $legacyKey) === $id);
denied(fn() => LegacyPaymentToken::decode($legacy, 'rotated-key'));
$pending = ['ID'=>10, 'TIPUS_INSC'=>'I', 'INSC CURS'=>'1', 'A_PAGAR'=>'100.00', 'PAGAMENT'=>'99.99'];
check(Access::scope([$pending], 'pagament') === ['source'=>'CURS','id_insc'=>10]);
Access::assertPending([$pending]); check(true);
denied(fn() => Access::assertPending([array_replace($pending, ['PAGAMENT'=>'100.00'])]));
denied(fn() => Access::assertPending([array_replace($pending, ['PAGAMENT'=>'101.00'])]));
denied(fn() => Access::assertPending([array_replace($pending, ['A_PAGAR'=>'100.001'])]));
denied(fn() => Access::assertPending([array_replace($pending, ['INSC CURS'=>'B'])]));
$workshop = array_replace($pending, ['TIPUS_INSC'=>'T']);
denied(fn() => Access::scope([$workshop], 'pagament'));
denied(fn() => Access::scope([$pending, array_replace($pending,['ID'=>20,'TIPUS_INSC'=>'P'])], 'pagament'));
$contact=['uuid'=>'','id_insc'=>10,'email_hash'=>str_repeat('a',64)];
Invitation::assertGeneration(null,0,$contact); check(true);
denied(fn()=>Invitation::assertGeneration(null,0,array_replace($contact,['uuid'=>'changed'])));
$event=['ID'=>'42','EVENT_CODE'=>'PAY_INVITATION_ROTATED','ID_INSC'=>'10','UUID_AUTHORIZATION'=>null,
    'RECIPIENT_SHA256'=>$contact['email_hash']];
Invitation::assertGeneration($event,42,$contact); check(true);
denied(fn()=>Invitation::assertGeneration($event,0,$contact));
denied(fn()=>Invitation::assertGeneration($event,42,array_replace($contact,['email_hash'=>str_repeat('b',64)])));
denied(fn()=>Invitation::assertGeneration(array_replace($event,['EVENT_CODE'=>'PAY_INVITATION_REVOKED']),42,$contact));
$issued=time(); $expires=$issued+600;
$frozen=array_replace($event,['EVENT_CODE'=>Invitation::rotationCode($issued,$expires),'issued_epoch'=>$issued]);
check(Invitation::expiry($frozen)===$expires);
Invitation::assertNotExpired($frozen); check(true);
denied(fn()=>Invitation::assertNotExpired($event));
$expired=array_replace($event,['EVENT_CODE'=>Invitation::rotationCode($issued-900,$issued-300),'issued_epoch'=>$issued-900]);
denied(fn()=>Invitation::assertNotExpired($expired));
denied(fn()=>Invitation::rotationCode($issued,$issued+10));
denied(fn()=>Invitation::rotationCode($issued,$issued+31*86400));
check(Access::retiredKeyFingerprints('')===[]);
check(Access::retiredKeyFingerprints(str_repeat('a',64).','.str_repeat('a',64))===[str_repeat('a',64)]);
denied(fn()=>Access::retiredKeyFingerprints('not-a-fingerprint'));
check(Access::recoverLocator(['wrong',$legacyKey],fn($k)=>LegacyPaymentToken::decode($legacy,$k))===$id);
denied(fn()=>Access::recoverLocator(['wrong'],fn($k)=>LegacyPaymentToken::decode($legacy,$k)));
denied(fn()=>Access::recoverLocator([$legacyKey,$legacyKey],fn($k)=>LegacyPaymentToken::decode($legacy,$k)));
echo "PASS $tests assertions (synthetic tokens and scopes)\n";
