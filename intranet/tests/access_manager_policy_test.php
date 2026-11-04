<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/IntranetAccessManagerPolicy.php';

function check(bool $condition, string $test): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL $test\n");
        exit(1);
    }
}
putenv('INTRANET_ACCESS_MANAGER_ALLOWED_ROLES=SECRETARIA,CONSULTA,ADMIN,GESTOR_ACCESSOS,ROOT');
check(!IntranetAccessManagerPolicy::allowed('meriem_developer', ['ADMIN']), 'ADMIN alone rejected');
check(IntranetAccessManagerPolicy::allowed('meriem_developer', ['GESTOR_ACCESSOS']), 'developer accepted');
check(IntranetAccessManagerPolicy::allowed('77922662L', ['GESTOR_ACCESSOS']), 'DNI account case insensitive');
check(!IntranetAccessManagerPolicy::allowed('another', ['GESTOR_ACCESSOS']), 'non owner rejected');
check(!IntranetAccessManagerPolicy::allowed('meriem_developerX', ['GESTOR_ACCESSOS']), 'identity must be exact');
check(IntranetAccessManagerPolicy::protectedAccount('MERIEM_DEVELOPER'), 'owner protected');
check(IntranetAccessManagerPolicy::protectedAccount('77922662l'), 'DNI protected');
check(IntranetAccessManagerPolicy::availableRoleNames() === ['SECRETARIA','CONSULTA'], 'privileged roles excluded');
check(IntranetAccessManagerPolicy::checkedRoles(['CONSULTA'], ['CONSULTA']) === ['CONSULTA'], 'valid role');
try {
    IntranetAccessManagerPolicy::checkedRoles(['ADMIN'], ['CONSULTA']);
    check(false, 'unauthorized role must throw');
} catch (InvalidArgumentException) {}
echo "PASS access-manager policy\n";
