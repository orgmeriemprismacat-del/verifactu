<?php
declare(strict_types=1);
// Pure diagnostics: no live environment, DB connection, credentials or students.
require_once __DIR__.'/../app/IntranetStudentAuditJournal.php';
function check(bool $valid,string $label): void {
    if (!$valid) throw new RuntimeException($label);
    echo 'PASS '.$label.PHP_EOL;
}
function detect(array $settings): array {
    return IntranetStudentAuditConfiguration::duplicateProfiles(static fn(string $name): string|false=>$settings[$name]??false);
}
$base=['INTRA_STUDENT_AUDIT_DB_USER'=>'synthetic_audit_user','INTRA_STUDENT_AUDIT_DB_PASSWORD'=>'synthetic_audit_password'];
check(detect($base)===[],'independent credentials');
check(detect([])===[],'missing credentials are handled by CONFIG_MISSING, no false duplicate');
check(detect($base+['SIF_LEGACY_DB_USER'=>'SYNTHETIC_AUDIT_USER'])===['SIF_LEGACY_DB_USER'],'case-insensitive user collision');
check(detect($base+['SIF_DB_PASSWORD'=>'synthetic_audit_password'])===['SIF_DB_PASSWORD'],'exact password collision');
check(detect($base+['SIF_DB_PASSWORD'=>'SYNTHETIC_AUDIT_PASSWORD'])===[],'password comparison remains case-sensitive');
$collision=detect($base+[
 'SIF_LEGACY_INTRANET_DB_USER'=>'synthetic_audit_user','SIF_LEGACY_INTRANET_DB_PASSWORD'=>'synthetic_audit_password',
 'SIF_DB_PASSWORD'=>'synthetic_audit_password','INTRA_LEGACY_WEB_DB_USER'=>'synthetic_audit_user']);
check($collision===['SIF_LEGACY_INTRANET_DB_USER','SIF_LEGACY_INTRANET_DB_PASSWORD','SIF_DB_PASSWORD','INTRA_LEGACY_WEB_DB_USER'],'all collisions, fixed order, no values');
$err=new IntranetStudentAuditJournalUnavailable('CONFIG_NOT_INDEPENDENT',null,array_merge($collision,['synthetic_audit_password','untrusted',42,'SIF_DB_PASSWORD']));
check($err->stage==='CONFIG_NOT_INDEPENDENT' && $err->getCode()===503 && $err->duplicateProfiles===$collision,'constructor retains only deduplicated allowlisted setting names');
check($err->getMessage()==='Auditoria no disponible','generic exception message');
check((new IntranetStudentAuditJournalUnavailable('CONFIG_MISSING',null,$collision))->duplicateProfiles===[],'unrelated stages cannot disclose configuration keys');
check((new IntranetStudentAuditJournalUnavailable('untrusted',null,$collision))->stage==='CONNECTION','unknown stages normalized');
echo '10 pure audit configuration checks PASS'.PHP_EOL;
