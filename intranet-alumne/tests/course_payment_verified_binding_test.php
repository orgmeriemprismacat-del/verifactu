<?php
declare(strict_types=1);
// UC-106: original Moodle.username -> inscripcions.USUARI automatically.
// No manual secretary verification, no new mapping table and no live DB.
if (extension_loaded('mysqli')) throw new RuntimeException('Run with php -n');
require __DIR__ . '/Support/PortalDatabaseFixture.php';
require dirname(__DIR__, 2) . '/web/inc/Uc106VerifiedCampusAccess.php';
putenv('SIF_ENV=development');
putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET=' . str_repeat('fixture-only-', 4));
$db = new mysqli();
$row = ['ID'=>'101','IDPAG'=>'201','USUARI'=>12345678,'CURS'=>'COURSE',
    'A_PAGAR'=>'90.10','PAGAMENT'=>'10.10','INSC CURS'=>'0',
    'TIPUS_INSC'=>'I','TIPUS_DESC'=>'0','VALID_DESC'=>'1','ANY'=>'2026','MES'=>'10'];
$principal=['origin'=>'https://campus-dev.example.test','user_id'=>'19','username'=>'12345678'];
mysqli::$data=[$row];
mysqli::$bindings=[]; mysqli::$bindingTablePresent=false;
$pass=0;
$ok=static function(bool $b,string $name)use(&$pass):void {
    if(!$b) throw new RuntimeException('UC106 AUTO FAIL '.$name);
    ++$pass;
};
$reject=static function(callable $fn,string $name)use($ok):void {
    try{$fn();}catch(RuntimeException $e){
        $ok(in_array($e->getCode(),[401,409,503],true),$name);return;
    }
    throw new RuntimeException('UC106 AUTO ACCEPTED '.$name);
};
$list=Uc106VerifiedCampusAccess::courses($db,$principal);
$ok(count($list)===1 && (string)$list[0]['IDPAG']==='201',
    'original academic course visible without VERIFIED table');
$url=Uc106VerifiedCampusAccess::link($db,$principal,'201');
$claims=CourseCheckoutToken::verify(parse_url($url, PHP_URL_FRAGMENT));
$ok($claims['idpag']===201 && $claims['enrollment_id']===101,
    'token uses original IDPAG and enrollment');
Uc106VerifiedCampusAccess::assertBoundEnrollment($db,$principal,'101');
$ok(true,'confirmation uses original WEB owner without additional binding');
foreach (['12345679','0012345678','student.account','0','1e7','12345678 ', '12345678abc'] as $name) {
    $other=array_replace($principal,['username'=>$name]);
    $reject(fn()=>Uc106VerifiedCampusAccess::link($db,$other,'201'), 'different/ambiguous username denied');
}
foreach (['0','0201','201x','-201','2e2',201] as $id) {
    $reject(fn()=>Uc106VerifiedCampusAccess::link($db,$principal,$id), 'invalid IDPAG denied');
}
mysqli::$data=[$row,array_replace($row,['ID'=>'102','USUARI'=>99999999,'INSC CURS'=>'D'])];
$list=Uc106VerifiedCampusAccess::courses($db,$principal);
$ok(count($list)===1 && (string)$list[0]['IDPAG_UNIQUE']==='0',
    'shared IDPAG still shown for review, no checkout');
$reject(fn()=>Uc106VerifiedCampusAccess::link($db,$principal,'201'),
    'duplicate IDPAG blocks token');
$reject(fn()=>Uc106VerifiedCampusAccess::assertBoundEnrollment($db,$principal,'101'),
    'duplicate IDPAG blocks confirmation');
mysqli::$data=[$row,array_replace($row,['ID'=>'102','IDPAG'=>'202','USUARI'=>12345678])];
$ok(count(Uc106VerifiedCampusAccess::courses($db,$principal))===2,
    'same authenticated account sees two enrolled courses automatically');
$ok(array_filter(mysqli::$queries,static fn($sql)=>!str_starts_with($sql,'SELECT '))===[],
    'all reads are SELECT only');
echo "UC106 original automatic Moodle username binding: {$pass} PASS / 0 FAIL (fake mysqli)\n";
