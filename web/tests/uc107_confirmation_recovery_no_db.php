<?php
declare(strict_types=1);
// PENDENT FINAL DEL DESENVOLUPAMENT. Pure synthetic model; NO MySQL / HTTP.
// Use: php -n web/tests/uc107_confirmation_recovery_no_db.php
if (extension_loaded('mysqli')) { echo "UC107 confirmation recovery model SKIP: native mysqli enabled\n"; exit(0); }
require __DIR__ . '/fixtures/uc107_confirmation_recovery_mysqli_model.php';
require __DIR__ . '/../inc/Uc107ConfirmationRecovery.php';

putenv('SIF_ENV=development');
putenv('UC107_CONFIRMATION_RECOVERY_ENABLED=1');
putenv('UC107_CONFIRMATION_RECOVERY_MASTER_KEY=synthetic-key-used-only-for-offline-fixtures-123');
putenv('UC107_CONFIRMATION_RECOVERY_STAFF_ROLES=SECRETARIA');

$db = new mysqli();
$db->enrollments = [
    ['id'=>'101','idpag'=>'901','owner'=>'student.one','state'=>'0','type'=>'I'],
    ['id'=>'102','idpag'=>'902','owner'=>'student.two','state'=>'1','type'=>'T'],
    ['id'=>'103','idpag'=>'903','owner'=>'0','state'=>'0','type'=>'I'],
];
$key = 'synthetic-key-used-only-for-offline-fixtures-123';
$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    ++$checks;
    if (!$ok) throw new RuntimeException($label);
};
$refuse = static function (callable $action, string $message) use ($check): void {
    try { $action(); } catch (RuntimeException $e) {
        $check($e->getMessage() === $message, 'denied: ' . $message);
        return;
    }
    throw new LogicException('Expected refusal ' . $message);
};

$url = Uc107ConfirmationRecovery::forStudent($db, 'student.one', '101');
$check(str_starts_with($url, 'https://pay-dev.prisma.cat/confirmacio/#uc107v2.'), 'student gets V2 fragment');
$check(Uc107ConfirmationTokenV2::decode((string)parse_url($url,PHP_URL_FRAGMENT),$key,'COURSE') === 101,
    'V2 reissued for original ID only');
$check($db->audits === [], 'portal performs only SELECT, no secretary audit');
$refuse(fn() => Uc107ConfirmationRecovery::forStudent($db,'student.two','101'),
    'UC107_RECOVERY_NOT_AVAILABLE');
$refuse(fn() => Uc107ConfirmationRecovery::forStudent($db,'0','101'),
    'UC107_RECOVERY_NOT_AUTHORIZED');
$refuse(fn() => Uc107ConfirmationRecovery::forStudent($db,'student.one','103'),
    'UC107_RECOVERY_NOT_AVAILABLE');
$refuse(fn() => Uc107ConfirmationRecovery::forStudent($db,'student.one','01'),
    'UC107_RECOVERY_NOT_AVAILABLE');

$taller = Uc107ConfirmationRecovery::forStudent($db,'student.two','102');
$check(str_starts_with($taller,'https://pay-dev.prisma.cat/tallers/confirmacio/#uc107v2.'),
    'TALLER routed independently');
$check(Uc107ConfirmationTokenV2::decode((string)parse_url($taller,PHP_URL_FRAGMENT),$key,'TALLER') === 102,
    'TALLER AEAD scope');
$refuse(fn() => Uc107ConfirmationTokenV2::decode((string)parse_url($taller,PHP_URL_FRAGMENT),$key,'COURSE'),
    'UC107_CONFIRMATION_INVALID');

$db->enrollments[0]['type'] = 'P';
$refuse(fn()=>Uc107ConfirmationRecovery::forStudent($db,'student.one','101'),
    'UC107_RECOVERY_NOT_AVAILABLE');
$db->enrollments[0]['type'] = 'I';
$db->enrollments[] = ['id'=>'104','idpag'=>'901','owner'=>'other','state'=>'D','type'=>'I'];
$refuse(fn()=>Uc107ConfirmationRecovery::forStudent($db,'student.one','101'),
    'UC107_RECOVERY_NOT_AVAILABLE');
array_pop($db->enrollments);
$db->enrollments[0]['state'] = 'D';
$refuse(fn()=>Uc107ConfirmationRecovery::forStudent($db,'student.one','101'),
    'UC107_RECOVERY_NOT_AVAILABLE');
$db->enrollments[0]['state'] = '0';

$refuse(fn()=>Uc107ConfirmationRecovery::forSecretary($db,'103','staff.one',['LECTURA'],'CASE-01',true),
    'UC107_RECOVERY_NOT_AUTHORIZED');
$refuse(fn()=>Uc107ConfirmationRecovery::forSecretary($db,'103','staff.one',['SECRETARIA'],'CASE-01',false),
    'UC107_RECOVERY_NOT_AUTHORIZED');
$refuse(fn()=>Uc107ConfirmationRecovery::forSecretary($db,'103','staff.one',['SECRETARIA'],'Name With Spaces',true),
    'UC107_RECOVERY_NOT_AUTHORIZED');
$db->auditEngine = null;
$refuse(fn()=>Uc107ConfirmationRecovery::forSecretary($db,'103','staff.one',['SECRETARIA'],'CASE-01',true),
    'UC107_RECOVERY_AUDIT_UNAVAILABLE');
$db->auditEngine = 'MyISAM';
$refuse(fn()=>Uc107ConfirmationRecovery::forSecretary($db,'103','staff.one',['SECRETARIA'],'CASE-01',true),
    'UC107_RECOVERY_AUDIT_UNAVAILABLE');
$db->auditEngine = 'InnoDB';
$db->failAuditInsert = true;
$refuse(fn()=>Uc107ConfirmationRecovery::forSecretary($db,'103','staff.one',['SECRETARIA'],'CASE-01',true),
    'UC107_RECOVERY_AUDIT_UNAVAILABLE');
$check($db->audits === [], 'denied attempts leave no audit token');
$db->failAuditInsert = false;

$staffLink = Uc107ConfirmationRecovery::forSecretary($db,'103','staff.one',
    ['SECRETARIA'],'CASE-01',true);
$fragment = (string)parse_url($staffLink, PHP_URL_FRAGMENT);
$check(Uc107ConfirmationTokenV2::decode($fragment,$key,'COURSE') === 103,
    'secretary can handle enrollment without portal username');
$check(count($db->audits) === 1 && $db->audits[0]['id'] === '103'
    && $db->audits[0]['actor'] === 'staff.one' && $db->audits[0]['reference'] === 'CASE-01'
    && $db->audits[0]['token_sha256'] === hash('sha256',$fragment),
    'secretary audit stores reference and bearer hash only');
$check(!str_contains(json_encode($db->audits,JSON_THROW_ON_ERROR),$fragment),
    'secret is not retained in audit');

putenv('UC107_CONFIRMATION_RECOVERY_ENABLED=0');
$refuse(fn()=>Uc107ConfirmationRecovery::forStudent($db,'student.two','102'),
    'UC107_RECOVERY_UNAVAILABLE');
$check(count(array_filter($db->queries, static fn($q)=>!str_starts_with($q,'SELECT ')
    && !str_starts_with($q,'INSERT INTO uc107_confirmation_reissue_audit')))===0,
    'no legacy enrollment, payment or fiscal writes');
echo "UC107 portal/secretary confirmation model: $checks PASS, synthetic only\n";
