<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/IntranetAccessManagerPolicy.php';

function check(bool $condition, string $test): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL $test\n");
        exit(1);
    }
}
check(!IntranetAccessManagerPolicy::allowed('meriem_developer', ['1'], 7), 'not the required role ID');
check(IntranetAccessManagerPolicy::allowed('meriem_developer', ['7'], 7), 'developer ID match');
check(IntranetAccessManagerPolicy::allowed('77922662', ['7'], 7), 'second owner ID match');
check(!IntranetAccessManagerPolicy::allowed('another', ['7'], 7), 'other user cannot use role');
check(!IntranetAccessManagerPolicy::allowed('77922662l', ['7'], 7), 'unregistered account is not an owner');
check(!IntranetAccessManagerPolicy::allowed('meriem_developerX', ['7'], 7), 'actor ID must be exact');
check(!IntranetAccessManagerPolicy::allowed('meriem_developer', ['SUPERADMIN'], 7), 'name not accepted in numeric ACL');
check(!IntranetAccessManagerPolicy::allowed('meriem_developer', [], 7), 'empty roles rejected');
check(!IntranetAccessManagerPolicy::allowed('meriem_developer', ['7'], 0), 'invalid ID rejected');
check(IntranetAccessManagerPolicy::protectedAccount('MERIEM_DEVELOPER'), 'owner protected');
check(IntranetAccessManagerPolicy::protectedAccount('77922662'), 'second owner protected');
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
check(IntranetAccessManagerPolicy::setAclRole('0|6|7', '8', true) === '0|6|7|8',
    'existing zero-role ACL remains untouched');
check(IntranetAccessManagerPolicy::setAclRole('1|2|3|4|5|6|7|8|9', '10', true)
    === '1|2|3|4|5|6|7|8|9|10', 'VARCHAR(20) boundary inclusive');
try {
    IntranetAccessManagerPolicy::setAclRole('1|2|3|4|5|6|7|8|9|10', '11', true);
    check(false, 'must reject ACL that would truncate VARCHAR(20)');
} catch (InvalidArgumentException) {}
check(IntranetAccessManagerPolicy::setAclRole('2|7', '7', false) === '2',
    'other role IDs preserved');
foreach (['foo','1||2','|3','1|'] as $invalidAcl) {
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
