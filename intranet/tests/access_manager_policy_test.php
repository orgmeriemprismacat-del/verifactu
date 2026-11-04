<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/IntranetAccessManagerPolicy.php';

function check(bool $condition, string $test): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL $test\n");
        exit(1);
    }
}
putenv('INTRANET_ACCESS_MANAGER_ALLOWED_ROLES=SECRETARIA,CONSULTA,ADMIN,SUPERADMIN');
check(!IntranetAccessManagerPolicy::allowed('meriem_developer', ['1'], 7), 'not the required role ID');
check(IntranetAccessManagerPolicy::allowed('meriem_developer', ['7'], 7), 'developer ID match');
check(IntranetAccessManagerPolicy::allowed('77922662L', ['7'], 7), 'second owner ID match');
check(!IntranetAccessManagerPolicy::allowed('another', ['7'], 7), 'other user cannot use role');
check(!IntranetAccessManagerPolicy::allowed('meriem_developerX', ['7'], 7), 'actor ID must be exact');
check(!IntranetAccessManagerPolicy::allowed('meriem_developer', ['SUPERADMIN'], 7), 'name not accepted in numeric ACL');
check(!IntranetAccessManagerPolicy::allowed('meriem_developer', [], 7), 'empty roles rejected');
check(!IntranetAccessManagerPolicy::allowed('meriem_developer', ['7'], 0), 'invalid ID rejected');
check(IntranetAccessManagerPolicy::protectedAccount('MERIEM_DEVELOPER'), 'owner protected');
check(IntranetAccessManagerPolicy::protectedAccount('77922662l'), 'second owner protected');
check(IntranetAccessManagerPolicy::availableRoleNames() === ['SECRETARIA','CONSULTA','ADMIN'], 'functional ADMIN allowed, SUPERADMIN unassignable');
check(IntranetAccessManagerPolicy::checkedRoles(['1','2'], ['1','2']) === ['1','2'], 'IDs checked against allowlist');
foreach (['SUPERADMIN','0','03','-1','999'] as $invalid) {
    try {
        IntranetAccessManagerPolicy::checkedRoles([$invalid], ['1','2']);
        check(false, 'invalid role ID must throw');
    } catch (InvalidArgumentException) {}
}

check(IntranetAccessManagerPolicy::setAclRole('1|3', '7', true) === '1|3|7',
    'add role ID to apartats ACL');
check(IntranetAccessManagerPolicy::setAclRole('1|3|7', '7', true) === '1|3|7',
    'repeat granting does not duplicate role');
check(IntranetAccessManagerPolicy::setAclRole('1|3|7', '3', false) === '1|7',
    'revoke only selected role');
check(IntranetAccessManagerPolicy::setAclRole('', '7', true) === '7',
    'empty ACL can be populated');
check(IntranetAccessManagerPolicy::setAclRole('2|7', '7', false) === '2',
    'other role IDs preserved');
foreach (['foo','1||2','|3','1|','0'] as $invalidAcl) {
    try {
        IntranetAccessManagerPolicy::setAclRole($invalidAcl, '7', true);
        check(false, 'invalid legacy ACL must fail closed');
    } catch (InvalidArgumentException) {}
}
try {
    IntranetAccessManagerPolicy::setAclRole('1|2', 'ADMIN', true);
    check(false, 'non-numeric identifier rejected');
} catch (InvalidArgumentException) {}

echo "PASS numeric SUPERADMIN access policy\n";
