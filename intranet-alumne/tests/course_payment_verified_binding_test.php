<?php
declare(strict_types=1);

/**
 * UC106: native CLI regression, real verified reader and token issuer, fake
 * mysqli. Does not read Moodle, WEB data, personal documents or external HTTP.
 * php -n intranet-alumne/tests/course_payment_verified_binding_test.php
 */
if (extension_loaded('mysqli')) throw new RuntimeException('Run with php -n');
require __DIR__ . '/Support/PortalDatabaseFixture.php';
require dirname(__DIR__, 2) . '/web/inc/Uc106VerifiedCampusAccess.php';

putenv('SIF_ENV=development');
putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET=' . str_repeat('fixture-only-', 4));
$db = new mysqli();
$academic = [
    'ID'=>'101','IDPAG'=>'201','USUARI'=>12345678,'CURS'=>'COURSE',
    'A_PAGAR'=>'90.10','PAGAMENT'=>'10.10','INSC CURS'=>'0',
    'TIPUS_INSC'=>'I','TIPUS_DESC'=>'0','VALID_DESC'=>'1',
    'ANY'=>'2026','MES'=>'10'
];
$binding = [
    'enrollment_id'=>'101','idpag_snapshot'=>'201',
    'web_owner_snapshot'=>'12345678',
    'moodle_origin'=>'https://campus-dev.example.test',
    'moodle_user_id'=>'19','status'=>'VERIFIED',
    'verified_at'=>'2026-10-17 00:00:00','revoked_at'=>null,
    'verified_by'=>'staff-fixture','verification_ref_sha256'=>str_repeat('a',64)
];
$principal = [
    'origin'=>'https://campus-dev.example.test',
    'user_id'=>'19',
    // Intentionally unrelated to WEB.USUARI: there is no automatic inference.
    'username'=>'student.account'
];
mysqli::$data = [$academic];
mysqli::$bindings = [$binding];
$pass=0;
$assert = static function(bool $ok,string $label)use(&$pass):void{
    if(!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$pass;
};
$reject = static function(callable $fn,string $label)use($assert):void{
    try { $fn(); } catch(RuntimeException $error) {
        $assert(in_array($error->getCode(),[401,409,503],true),$label);return;
    }
    throw new RuntimeException('FAIL: accepted '.$label);
};
$list=Uc106VerifiedCampusAccess::courses($db,$principal);
$assert(count($list)===1 && $list[0]['CURS']==='COURSE','verified enrollment visible');
$assert(!array_key_exists('_MOODLE_ORIGIN',$list[0])
    && !array_key_exists('_WEB_OWNER_SNAPSHOT',$list[0]), 'no private mapping metadata');
$assert((string)$list[0]['IDPAG_UNIQUE']==='1','IDPAG globally unique');
$token=Uc106VerifiedCampusAccess::link($db,$principal,'201');
$claims=CourseCheckoutToken::verify(parse_url($token,PHP_URL_FRAGMENT));
$assert($claims['idpag']===201 && $claims['enrollment_id']===101,
    'verified link preserves original academic identity');
$assert(str_starts_with($token,'https://pay-dev.prisma.cat/pagament/#v1.'),
    'same environment PAY');
Uc106VerifiedCampusAccess::assertBoundEnrollment($db,$principal,'101');
$assert(true,'confirmed original enrollment');
$assert(array_filter(mysqli::$queries,static fn($sql)=>!str_starts_with($sql,'SELECT '))===[],
    'verified reader is SELECT-only');
foreach ([
    'pending'=>['status'=>'PENDING'],
    'revoked'=>['status'=>'REVOKED','revoked_at'=>'2026-10-17 00:00:10'],
    'unverified_date'=>['verified_at'=>null],
    'missing_proof'=>['verification_ref_sha256'=>null],
    'invalid_proof'=>['verification_ref_sha256'=>'not-a-sha256'],
    'missing_verifier'=>['verified_by'=>null],
    'wrong_origin'=>['moodle_origin'=>'https://campus-pre.example.test'],
    'other_moodle_account'=>['moodle_user_id'=>'20'],
    'other_academic_owner'=>['web_owner_snapshot'=>'87654321'],
    'other_idpag'=>['idpag_snapshot'=>'202'],
    'other_academic_id'=>['enrollment_id'=>'102']
] as $name=>$delta) {
    mysqli::$bindings=[array_replace($binding,$delta)];
    $assert(Uc106VerifiedCampusAccess::courses($db,$principal)===[],
        $name.' hides course completely');
    $reject(fn()=>Uc106VerifiedCampusAccess::link($db,$principal,'201'),
        $name.' cannot mint payment token');
    $reject(fn()=>Uc106VerifiedCampusAccess::assertBoundEnrollment($db,$principal,'101'),
        $name.' cannot unlock confirmation');
}
mysqli::$bindings=[];
$assert(Uc106VerifiedCampusAccess::courses($db,$principal)===[],'unmapped means no listing');
$reject(fn()=>Uc106VerifiedCampusAccess::link($db,$principal,'201'),
    'unmapped token denied');
mysqli::$bindings=[$binding];
foreach([
    ['origin'=>'https://campus-pre.example.test'],
    ['origin'=>'HTTPS://campus-dev.example.test'],
    ['user_id'=>'20'],
    ['user_id'=>'019'],
    ['user_id'=>'0'],
    ['user_id'=>'19 OR 1=1'],
    ['username'=>''],
    ['username'=>"student\n.account"]
] as $delta) {
    $untrusted=array_replace($principal,$delta);
    $reject(fn()=>Uc106VerifiedCampusAccess::link($db,$untrusted,'201'),
        'unverified principal denied');
}
foreach(['0','0201','201x','-201','2e2',201] as $badId) {
    $reject(fn()=>Uc106VerifiedCampusAccess::link($db,$principal,$badId),
        'no coercion from input IDPAG');
}
mysqli::$data = [$academic,array_replace($academic,[
    'ID'=>'102','USUARI'=>87654321,'INSC CURS'=>'D'
])];
$visible=Uc106VerifiedCampusAccess::courses($db,$principal);
$assert(count($visible)===1 && (string)$visible[0]['IDPAG_UNIQUE']==='0',
    'shared IDPAG still visible for staff review');
$reject(fn()=>ExistingCoursePaymentAccess::assertPayable($visible[0]),
    'shared IDPAG cannot be paid');
$reject(fn()=>Uc106VerifiedCampusAccess::link($db,$principal,'201'),
    'shared IDPAG cannot issue a token');
$reject(fn()=>Uc106VerifiedCampusAccess::assertBoundEnrollment($db,$principal,'101'),
    'shared IDPAG cannot recover a confirmation');
mysqli::$data=[$academic];
mysqli::$bindingTablePresent=false;
$reject(fn()=>Uc106VerifiedCampusAccess::courses($db,$principal),
    'absent migration fails closed');
$reject(fn()=>Uc106VerifiedCampusAccess::link($db,$principal,'201'),
    'absent table cannot issue payment');
mysqli::$bindingTablePresent=true;
mysqli::$data=[$academic,array_replace($academic,[
    'ID'=>'102','IDPAG'=>'202','USUARI'=>87654321,'CURS'=>'SECOND'
])];
mysqli::$bindings=[
    $binding,
    array_replace($binding,[
        'enrollment_id'=>'102','idpag_snapshot'=>'202',
        'web_owner_snapshot'=>'87654321'
    ])
];
$list=Uc106VerifiedCampusAccess::courses($db,$principal);
$assert(count($list)===2,
    'two independently verified enrollments, even with different WEB numeric owners');
$claims=CourseCheckoutToken::verify(parse_url(
    Uc106VerifiedCampusAccess::link($db,$principal,'202'),PHP_URL_FRAGMENT));
$assert($claims['enrollment_id']===102 && $claims['idpag']===202,
    'second attested course uses its own original ID/IDPAG');
$other=array_replace($principal,['user_id'=>'20','username'=>'student.account']);
$assert(Uc106VerifiedCampusAccess::courses($db,$other)===[],
    'same username in another Moodle account is not authorization');
$reject(fn()=>Uc106VerifiedCampusAccess::link($db,$other,'201'),
    'same username never borrows another Moodle ID');
echo "UC106 explicit verified Moodle account binding: $pass PASS / 0 FAIL (mysqli fixture; no live accounts)\n";
