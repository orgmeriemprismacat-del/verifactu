<?php
declare(strict_types=1);
// No database connection or real credentials: exercise configuration and fail-closed boundaries.
require_once __DIR__.'/../app/IntranetStudentAuditJournal.php';
function check(bool $valid,string $label): void {
    if (!$valid) throw new RuntimeException($label);
    echo 'PASS '.$label.PHP_EOL;
}
function missing(array $settings): array {
    return IntranetStudentAuditConfiguration::missingProfileKeys(static fn(string $name): string|false=>$settings[$name]??false);
}
$dsn='SIF_LEGACY_INTRANET_DB_DSN';$user='SIF_LEGACY_INTRANET_DB_USER';$pw='SIF_LEGACY_INTRANET_DB_PASSWORD';
$base=[$dsn=>'mysql:host=localhost;dbname=intra_dev;charset=utf8mb4',$user=>'synthetic_intra',$pw=>'synthetic_password'];
check(missing($base)===[],'existing INTRA credentials suffice');
check(missing([])===[$dsn,$user,$pw],'missing profile reports fixed keys only');
check(missing(array_replace($base,[$dsn=>' ']))===[$dsn],'blank DSN denied');
check(missing(array_replace($base,[$user=>'']))===[$user],'missing user denied');
check(missing(array_replace($base,[$pw=>'']))===[$pw],'missing password denied');
$old=['INTRA_STUDENT_AUDIT_DB_DSN'=>$base[$dsn],'INTRA_STUDENT_AUDIT_DB_USER'=>$base[$user],'INTRA_STUDENT_AUDIT_DB_PASSWORD'=>$base[$pw]];
check(missing($base+$old)===[],'previous duplicate credentials cannot block existing INTRA');
check(missing($old)===[$dsn,$user,$pw],'obsolete audit-only profile cannot fall back');
check(missing($base+['SIF_LEGACY_DB_USER'=>'synthetic_intra','SIF_DB_PASSWORD'=>'synthetic_password'])===[],'separate database owner, not artificial string uniqueness');
$err=new IntranetStudentAuditJournalUnavailable('CONFIG_MISSING',null,[$pw,'synthetic_password',$dsn,42,$pw]);
check($err->stage==='CONFIG_MISSING' && $err->getCode()===503 && $err->missingSettings===[$dsn,$pw],'diagnostic filters credential values and unknown keys');
check($err->getMessage()==='Auditoria no disponible','generic exception message');
check((new IntranetStudentAuditJournalUnavailable('SESSION',null,[$pw]))->missingSettings===[],'unrelated stages cannot disclose configuration keys');
check((new IntranetStudentAuditJournalUnavailable('untrusted',null,[$pw]))->stage==='CONNECTION','unknown stage normalized');
$profile=new ReflectionMethod(IntranetStudentAuditJournal::class,'configurationPrefix');
check($profile->invoke(new IntranetStudentAuditJournal())==='SIF_LEGACY_INTRANET_DB','actual connector uses only existing INTRA prefix');
$db=new ReflectionMethod(IntranetStudentAuditJournal::class,'developmentDatabase');
check($db->invoke(new IntranetStudentAuditJournal())==='intra_dev','exact DEV owner pinned');
echo '14 pure audit configuration checks PASS'.PHP_EOL;
