<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/inc/Uc111EvidencePortalHandoff.php';
$saved=[];
foreach (['SIF_ENV','UC111_PORTAL_EVIDENCE_ENABLED','PRISMA_CAMPUS_EXPECTED_ORIGIN'] as $name) $saved[$name]=getenv($name);
$passed=0;
$check=static function(bool $condition,string $message)use(&$passed):void {
    if (!$condition) throw new RuntimeException($message);
    ++$passed;
};
try {
    foreach (['development','preproduction','production'] as $environment) {
        putenv('SIF_ENV='.$environment);
        $origin=$environment==='production' ? 'https://campus.prisma.cat' : 'https://campus-fixture.example.test';
        putenv('PRISMA_CAMPUS_EXPECTED_ORIGIN='.$origin);
        foreach (['','0','true'] as $flag) {
            putenv('UC111_PORTAL_EVIDENCE_ENABLED='.$flag);
            $check(Uc111EvidencePortalHandoff::url()===null,'Absent/false gate must not offer navigation.');
        }
        putenv('UC111_PORTAL_EVIDENCE_ENABLED=1');
        $check(Uc111EvidencePortalHandoff::url()===$origin.'/intranet-alumnes/titulacio-docent-novell.php',
            'Only the configured campus origin and canonical installed path may be emitted.');
        putenv('PRISMA_CAMPUS_EXPECTED_ORIGIN='.($environment==='production'
            ? 'https://campus-fixture.example.test' : 'https://campus.prisma.cat'));
        $check(Uc111EvidencePortalHandoff::url()===null,'Cross-environment campus must not be offered.');
    }
    putenv('SIF_ENV=development');
    foreach (['http://campus.example.test','https://user@campus.example.test','https://campus.example.test:443',
        'https://campus.example.test/','https://campus.example.test/path','https://campus.example.test?receipt=secret',
        'https://campus.example.test#secret','https://campus..example.test','HTTPS://campus.example.test',
        'https://campus.example.test ','','javascript:alert(1)'] as $origin) {
        putenv('PRISMA_CAMPUS_EXPECTED_ORIGIN='.$origin);
        $check(Uc111EvidencePortalHandoff::url()===null,'Malformed/untrusted campus origin must not be emitted.');
    }
    putenv('PRISMA_CAMPUS_EXPECTED_ORIGIN=https://campus-fixture.example.test');
    foreach (['test','local','development ','','unknown'] as $environment) {
        putenv('SIF_ENV='.$environment);
        $check(Uc111EvidencePortalHandoff::url()===null,'Unapproved WEB environment must not imply a campus.');
    }
    $course=file_get_contents(dirname(__DIR__).'/app/InscripcioCurs.php');
    $check(is_string($course)&&str_contains($course,"data-uc111-evidence-portal-url"), 'Actual form contains the configured navigation handoff.');
    $check(!str_contains($course,"type='file' name='resguard'")&&!str_contains($course,"id='resguard'"),
        'The WEB form must not collect an upload it cannot privately submit.');
    $check(str_contains($course,'La documentació quedarà pendent'), 'The form must state documentary review remains pending.');
} finally {
    foreach ($saved as $name=>$value) $value===false ? putenv($name) : putenv($name.'='.$value);
}
echo json_encode(['scope'=>'UC111_CONFIGURED_PORTAL_NAVIGATION_NO_DB','php'=>PHP_VERSION,'passed'=>$passed,
    'failed'=>0,'sqlOrNetworkOrMailExecuted'=>false],JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT).PHP_EOL;
