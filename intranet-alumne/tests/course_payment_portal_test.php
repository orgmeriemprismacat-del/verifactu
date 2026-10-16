<?php
declare(strict_types=1);
// php -n: real portal classes and tokens, SELECT-only mysqli fixture, no database.
if (extension_loaded('mysqli')) throw new RuntimeException('Run with php -n');
require __DIR__ . '/Support/PortalDatabaseFixture.php';
require dirname(__DIR__) . '/inc/CampusPaymentSession.php';
require dirname(__DIR__, 2) . '/web/inc/ExistingCoursePaymentAccess.php';
putenv('SIF_ENV=development');
putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET=' . str_repeat('fixture-only-', 4));
$base = ['ID'=>'101','IDPAG'=>'201','USUARI'=>'student.one','CURS'=>'COURSE',
    'A_PAGAR'=>'90.10','PAGAMENT'=>'10.10','INSC CURS'=>'0','TIPUS_INSC'=>'I',
    'TIPUS_DESC'=>'0','VALID_DESC'=>'1','ANY'=>'2026','MES'=>'10'];
$pass = 0;
$assert = function(bool $value, string $name) use (&$pass): void {
    if (!$value) throw new RuntimeException($name); ++$pass;
};
$reject = function(callable $call, string $name) use ($assert): void {
    try { $call(); } catch (RuntimeException $error) { $assert(true, $name); return; }
    throw new RuntimeException('Expected denial: ' . $name);
};
$student = (object)['id'=>19,'username'=>'student.one'];
$assert(CampusPaymentSession::identity(true,false,$student)==='student.one','Current campus user');
foreach ([[false,false,$student],[true,true,$student],[true,false,null],
    [true,false,(object)['id'=>true,'username'=>'student.one']],
    [true,false,(object)['id'=>0,'username'=>'student.one']],
    [true,false,(object)['id'=>19,'username'=>'guest']],
    [true,false,(object)['id'=>19,'username'=>'student.one','suspended'=>1]],
    [true,false,(object)['id'=>19,'username'=>'student.one','deleted'=>1]],
    [true,false,(object)['id'=>19,'username'=>"student\n"]]] as $args) {
    $reject(fn()=>CampusPaymentSession::identity(...$args),'Authentication rejected');
}
$db = new mysqli();
foreach(['development'=>'pay-dev.prisma.cat','preproduction'=>'pay-pre.prisma.cat','production'=>'pay.prisma.cat'] as $env=>$host) {
    putenv('SIF_ENV='.$env);
    foreach(['0','1','M'] as $state) {
        mysqli::$data=[array_replace($base,['INSC CURS'=>$state])];
        $url=ExistingCoursePaymentAccess::link($db,'student.one','201');
        $assert(parse_url($url,PHP_URL_HOST)===$host,'Environment host');
        $claims=CourseCheckoutToken::verify(parse_url($url,PHP_URL_FRAGMENT));
        $assert($claims['idpag']===201&&$claims['enrollment_id']===101,'Original enrollment binding');
    }
}
putenv('SIF_ENV=development');
foreach(['', '0', '-1','01','2e2','201.0','201 ',str_repeat('9',25),201,[],null] as $id) {
    $reject(fn()=>ExistingCoursePaymentAccess::link($db,'student.one',$id),'Invalid IDPAG');
}
foreach([
    ['USUARI'=>'someone.else'],['INSC CURS'=>'D'],['INSC CURS'=>'X'],
    ['TIPUS_INSC'=>'T'],['TIPUS_INSC'=>'G'],['TIPUS_INSC'=>'P'],
    ['A_PAGAR'=>'0.00'],['PAGAMENT'=>'90.10'],['PAGAMENT'=>'90.11'],
    ['PAGAMENT'=>'-1.00'],['PAGAMENT'=>null],['A_PAGAR'=>'NaN'],
    ['A_PAGAR'=>'1e2'],['TIPUS_DESC'=>'4','VALID_DESC'=>'0']
] as $delta) {
    mysqli::$data=[array_replace($base,$delta)];
    $reject(fn()=>ExistingCoursePaymentAccess::link($db,'student.one','201'),'Enrollment not payable');
}
mysqli::$data=[$base,array_replace($base,['ID'=>'102','USUARI'=>'someone.else','INSC CURS'=>'D'])];
$reject(fn()=>ExistingCoursePaymentAccess::link($db,'student.one','201'),'Inactive duplicate IDPAG');
$sharedListing = ExistingCoursePaymentAccess::courses($db, 'student.one');
$assert(count($sharedListing) === 1 && (string) $sharedListing[0]['IDPAG_UNIQUE'] === '0',
    'List retains the academic course, marks a shared IDPAG');
$reject(fn()=>ExistingCoursePaymentAccess::assertPayable($sharedListing[0], 'student.one'),
    'Shared IDPAG never advertises a payment action');
$assert(ExistingCoursePaymentAccess::balanceState($sharedListing[0]) === 'PENDING',
    'Shared enrollment remains pending academically, not settled');
mysqli::$data=[];
$reject(fn()=>ExistingCoursePaymentAccess::link($db,'student.one','201'),'Unknown IDPAG');
mysqli::$data=[$base,array_replace($base,['ID'=>'102','IDPAG'=>'202','USUARI'=>'other'])];
$courses=ExistingCoursePaymentAccess::courses($db,'student.one');
$assert(count($courses)===1&&$courses[0]['ID']==='101','Only own courses');
$assert((string) $courses[0]['IDPAG_UNIQUE'] === '1','Unique IDPAG permits portal action');
foreach ([['ID'=>'0'],['ID'=>'01'],['IDPAG'=>'0'],['IDPAG'=>'01'],
    ['ID'=>null],['IDPAG'=>null]] as $invalid) {
    $reject(fn()=>ExistingCoursePaymentAccess::assertPayable(array_replace($base,$invalid), 'student.one'),
        'Malformed persisted identity cannot render a payment action');
}
// A real MySQL *_ci collation may return multiple distinct Moodle usernames
// for one equality predicate. The listing must not leak their courses.
mysqli::$caseInsensitiveUsernames = true;
mysqli::$data = [$base, array_replace($base, [
    'ID'=>'103', 'IDPAG'=>'203', 'USUARI'=>'STUDENT.ONE', 'CURS'=>'PRIVATE_SECOND_ACCOUNT'
])];
$strictCourses = ExistingCoursePaymentAccess::courses($db, 'student.one');
$assert(count($strictCourses) === 1 && $strictCourses[0]['ID'] === '101'
    && $strictCourses[0]['CURS'] === 'COURSE', 'Collation insensitive SQL: literal account isolation');
$reject(fn()=>ExistingCoursePaymentAccess::link($db, 'student.one', '203'),
    'Case-variant account cannot obtain an access token');
mysqli::$caseInsensitiveUsernames = false;
// Real mysqli prepared statements may decode an INT column as PHP int.
// A typed int is not a different academic identity from its exact
// decimal representation in Moodle's authenticated username.
mysqli::$data = [array_replace($base, [
    'ID'=>'110', 'IDPAG'=>'310', 'USUARI'=>12345678, 'CURS'=>'NUMERIC_OWNER'
])];
$numericCourses = ExistingCoursePaymentAccess::courses($db, '12345678');
$assert(count($numericCourses) === 1 && $numericCourses[0]['CURS'] === 'NUMERIC_OWNER',
    'Integer WEB owner matches the exact Moodle username');
$numericUrl = ExistingCoursePaymentAccess::link($db, '12345678', '310');
$numericClaims = CourseCheckoutToken::verify(parse_url($numericUrl, PHP_URL_FRAGMENT));
$assert($numericClaims['idpag'] === 310 && $numericClaims['enrollment_id'] === 110,
    'Integer owner has a link to the original enrollment');
$assert(ExistingCoursePaymentAccess::courses($db, '012345678') === [],
    'Leading-zero variant never rebinds integer owner');
$reject(fn()=>ExistingCoursePaymentAccess::link($db, '012345678', '310'),
    'Leading-zero variant cannot issue a checkout token');
foreach ([12.34, true, null] as $unsupportedOwner) {
    mysqli::$data = [array_replace($base, ['ID'=>'110', 'IDPAG'=>'310',
        'USUARI'=>$unsupportedOwner])];
    $claimedUsername = $unsupportedOwner === null ? '12345678' : (string) $unsupportedOwner;
    $assert(ExistingCoursePaymentAccess::courses($db, $claimedUsername) === [],
        'Unexpected owner type cannot authorize the listing');
    $reject(fn()=>ExistingCoursePaymentAccess::link($db, $claimedUsername, '310'),
        'Unexpected owner type cannot issue a token');
}
mysqli::$data = [$base, array_replace($base, ['ID'=>'102','IDPAG'=>'202','USUARI'=>'other'])];
$assert($courses[0]['ANY']==='2026'&&$courses[0]['MES']==='10','Edition of the original enrollment');
$assert(ExistingCoursePaymentAccess::balanceState($base)==='PENDING','Positive debt shown');
$assert(ExistingCoursePaymentAccess::balanceState(array_replace($base,['PAGAMENT'=>'90.10']))==='NO_PENDING_AMOUNT','No outstanding amount');
$assert(ExistingCoursePaymentAccess::balanceState(array_replace($base,['A_PAGAR'=>'0.00','PAGAMENT'=>'0.00']))==='NO_PENDING_AMOUNT','Free course has no debt');
$assert(ExistingCoursePaymentAccess::balanceState(array_replace($base,['PAGAMENT'=>null]))==='REVIEW','Unknown payment not presented as settled');
$before=mysqli::$data;
$one=ExistingCoursePaymentAccess::link($db,'student.one','201');
$two=ExistingCoursePaymentAccess::link($db,'student.one','201');
$assert(mysqli::$data===$before,'Regeneration does not mutate enrollment');
$assert(CourseCheckoutToken::verify(parse_url($one,PHP_URL_FRAGMENT))['idpag']===CourseCheckoutToken::verify(parse_url($two,PHP_URL_FRAGMENT))['idpag'],'Regenerate same IDPAG');
foreach(['', '0', "student\0one"] as $name) $reject(fn()=>ExistingCoursePaymentAccess::link($db,$name,'201'),'No empty owner fallback');
$assert(count(array_filter(mysqli::$queries,fn($sql)=>!str_starts_with($sql,'SELECT ')))===0,'SELECT only');
mysqli::$data=[array_replace($base,['ID'=>'9007199254740995','IDPAG'=>'9007199254740993'])];
$precise=CourseCheckoutToken::verify(parse_url(ExistingCoursePaymentAccess::link($db,'student.one','9007199254740993'),PHP_URL_FRAGMENT));
$assert((string)$precise['idpag']==='9007199254740993','IDPAG above JS integer precision stays exact');
$assert((string)$precise['enrollment_id']==='9007199254740995','Enrollment identity stays exact');
mysqli::$data=[array_replace($base,['USUARI'=>'0'])];
$staff=ExistingCoursePaymentAccess::secretaryLink($db,'101');
$assert(CourseCheckoutToken::verify(parse_url($staff,PHP_URL_FRAGMENT))['idpag']===201,'Secretary uses existing enrollment without campus account');
$reject(fn()=>ExistingCoursePaymentAccess::link($db,'student.one','201'),'Student cannot borrow secretary scope');
$reject(fn()=>ExistingCoursePaymentAccess::secretaryLink($db,'999'),'Unknown enrollment');
mysqli::$data=[array_replace($base,['PAGAMENT'=>'90.10'])];
$reject(fn()=>ExistingCoursePaymentAccess::secretaryLink($db,'101'),'Secretary cannot issue paid enrollment access');
mysqli::$data=[$base,array_replace($base,['ID'=>'102','INSC CURS'=>'D'])];
$reject(fn()=>ExistingCoursePaymentAccess::secretaryLink($db,'101'),'Secretary rejects shared IDPAG');
echo "UC106 portal: $pass PASS / 0 FAIL (real classes, synthetic mysqli; no environment)\n";
