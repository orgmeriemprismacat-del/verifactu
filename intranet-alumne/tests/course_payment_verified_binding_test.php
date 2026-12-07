<?php
declare(strict_types=1);
/** UC106 automatic legacy owner, actual WEB reader/token with synthetic mysqli. */
if (extension_loaded('mysqli')) throw new RuntimeException('Run with php -n');
require __DIR__ . '/Support/PortalDatabaseFixture.php';
require dirname(__DIR__, 2) . '/web/inc/Uc106VerifiedCampusAccess.php';
putenv('SIF_ENV=development');
putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET=' . str_repeat('fixture-only-',4));
$db=new mysqli();
$row=[
    'ID'=>'101','IDPAG'=>'201','USUARI'=>12345678,'CURS'=>'COURSE',
    'A_PAGAR'=>'90.10','PAGAMENT'=>'10.10','INSC CURS'=>'0',
    'TIPUS_INSC'=>'I','TIPUS_DESC'=>'0','VALID_DESC'=>'1','ANY'=>'2026','MES'=>'10'
];
$principal=['origin'=>'https://campus-dev.example.test','user_id'=>'19','username'=>'12345678'];
mysqli::$data=[$row];
$pass=0;
$check=static function(bool $valid,string $name)use(&$pass):void {
    if (!$valid) throw new RuntimeException('UC106 FAIL: '.$name);
    ++$pass;
};
$refuse=static function(callable $fn,int $code,string $name)use($check):void {
    try { $fn(); } catch (RuntimeException $e) {
        $check($e->getCode()===$code,$name);return;
    }
    throw new RuntimeException('UC106 accepted: '.$name);
};

mysqli::$bindings=[]; mysqli::$bindingTablePresent=false;
$list=Uc106VerifiedCampusAccess::courses($db,$principal);
$check(count($list)===1 && $list[0]['CURS']==='COURSE',
    'auto shows existing enrollment without VERIFIED row/migration');
$check((string)$list[0]['IDPAG_UNIQUE']==='1','existing IDPAG unique');
$check(!array_key_exists('_MOODLE_USER_ID',$list[0]),'no invented mapping metadata');
$url=Uc106VerifiedCampusAccess::link($db,$principal,'201');
$claims=CourseCheckoutToken::verify((string)parse_url($url,PHP_URL_FRAGMENT));
$check($claims['idpag']===201 && $claims['enrollment_id']===101,'original ID/IDPAG token');
$check(str_starts_with($url,'https://pay-dev.prisma.cat/pagament/#v1.'),
    'no cross-environment PAY origin');
Uc106VerifiedCampusAccess::assertBoundEnrollment($db,$principal,'101');
$check(true,'UC107 original enrollment confirmed with WEB owner');
Uc106VerifiedCampusAccess::assertBoundEnrollment($db,$principal,'101',true);
$check(in_array(Uc106VerifiedCampusAccess::CONFIRMATION_SQL . "\nFOR UPDATE",mysqli::$queries,true),
    'UC107 transactional owner read still locks the existing enrollment');
$check(count(mysqli::$queries)===4,'one SQL operation per authorized call');
$check(array_filter(mysqli::$queries,static fn($sql)=>!str_starts_with($sql,'SELECT '))===[],
    'no enrollment or manual-linking database writes');
$check(!str_contains(implode("\n",mysqli::$queries),'uc106_campus_enrollment_binding'),
    'no legacy VERIFIED table query');

foreach ([
    ['username'=>'87654321'],
    ['username'=>'2345678'],
    ['username'=>''],
    ['username'=>'0'],
    ['username'=>'012345678'],
    ['username'=>'1e2'],
    ['username'=>'12345678 '],
    ['username'=>'12345678.0'],
    ['username'=>'-12345678'],
    ['username'=>'12345678x'],
    ['username'=>12345678],
    ['username'=>'999999999999999999999999999'],
    ['origin'=>'HTTP://campus-dev.example.test'],
    ['origin'=>'https://campus-dev.example.test:443'],
    ['origin'=>'https://campus-dev.example.test/'],
    ['origin'=>'https://user@campus-dev.example.test'],
    ['user_id'=>'0'],
    ['user_id'=>'019'],
    ['user_id'=>'19 OR 1=1'],
] as $change) {
    $identity=array_replace($principal,$change);
    $code=in_array('username',array_keys($change),true)
        && is_string($identity['username'])
        && preg_match('/^[1-9][0-9]*$/D',$identity['username'])===1
        && (string)(int)$identity['username']===$identity['username']
        ? 409 : 401;
    if ($code===409) {
        $check(Uc106VerifiedCampusAccess::courses($db,$identity)===[],
            'distinct canonical Moodle username has no foreign courses');
    } else {
        $refuse(fn()=>Uc106VerifiedCampusAccess::courses($db,$identity),401,
            'reject ambiguous or invalid canonical principal');
    }
    $refuse(fn()=>Uc106VerifiedCampusAccess::link($db,$identity,'201'),$code,
        'no leaked payment link to another/invalid Moodle username');
}
foreach (['0','0201','201x','-201','2e2',201] as $bad) {
    $refuse(fn()=>Uc106VerifiedCampusAccess::link($db,$principal,$bad),409,
        'malformed IDPAG never coerces');
}
$reissued=array_replace($principal,['user_id'=>'20']);
$check(count(Uc106VerifiedCampusAccess::courses($db,$reissued))===1,
    'Moodle stable internal ID is not WEB.USUARI (original mapping)');
$check((string) CourseCheckoutToken::verify((string)parse_url(
    Uc106VerifiedCampusAccess::link($db,$reissued,'201'),PHP_URL_FRAGMENT))['idpag']==='201',
    'same authenticated username resolves despite unrelated Moodle user.id');

// SQL collations may coerce an owner match; postfilter literal bytes remains mandatory.
mysqli::$caseInsensitiveUsernames=true;
mysqli::$data=[array_replace($row,['USUARI'=>'00012345678'])];
$check(Uc106VerifiedCampusAccess::courses($db,$principal)===[],
    'SQL equality cannot bypass exact stored owner check');
$refuse(fn()=>Uc106VerifiedCampusAccess::link($db,$principal,'201'),409,
    'case/coercion SQL match without literal owner is not payable');
mysqli::$caseInsensitiveUsernames=false;
mysqli::$data=[$row];

mysqli::$data=[$row,array_replace($row,[
    'ID'=>'102','USUARI'=>87654321,'INSC CURS'=>'D'
])];
$list=Uc106VerifiedCampusAccess::courses($db,$principal);
$check(count($list)===1 && (string)$list[0]['IDPAG_UNIQUE']==='0',
    'shared IDPAG can be listed but never paid');
$refuse(fn()=>Uc106VerifiedCampusAccess::link($db,$principal,'201'),409,
    'shared IDPAG cannot mint payment token');
$refuse(fn()=>Uc106VerifiedCampusAccess::assertBoundEnrollment($db,$principal,'101'),409,
    'shared IDPAG cannot issue confirmation');

mysqli::$data=[$row,array_replace($row,[
    'ID'=>'102','IDPAG'=>'202','USUARI'=>12345678,'CURS'=>'SECOND'
])];
$list=Uc106VerifiedCampusAccess::courses($db,$principal);
$check(count($list)===2,'multiple original enrollments of same USUARI auto-visible');
$check(CourseCheckoutToken::verify((string)parse_url(
    Uc106VerifiedCampusAccess::link($db,$principal,'202'),PHP_URL_FRAGMENT))['enrollment_id']===102,
    'second same-owner enrollment retains its own ID and IDPAG');

mysqli::$data=[array_replace($row,['PAGAMENT'=>'90.10'])];
$refuse(fn()=>Uc106VerifiedCampusAccess::link($db,$principal,'201'),409,
    'already paid course cannot be charged twice');
Uc106VerifiedCampusAccess::assertBoundEnrollment($db,$principal,'101');
$check(true,'already paid course remains eligible for UC107 confirmation');

mysqli::$data=[array_replace($row,['INSC CURS'=>'D'])];
$check(Uc106VerifiedCampusAccess::courses($db,$principal)===[],
    'academically inactive enrollment omitted');
$refuse(fn()=>Uc106VerifiedCampusAccess::assertBoundEnrollment($db,$principal,'101'),409,
    'academically inactive enrollment cannot reissue UC107');

mysqli::$data=[$row];
mysqli::$bindingTablePresent=false; mysqli::$bindings=[];
$check(count(Uc106VerifiedCampusAccess::courses($db,$principal))===1,
    'migration never required after restoring original owner path');
echo "UC106 automatic Moodle username to WEB.USUARI: $pass PASS / 0 FAIL (synthetic DB)\n";
