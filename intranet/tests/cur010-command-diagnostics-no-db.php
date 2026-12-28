<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/Cur010CommandDiagnostics.php';
function cur010DiagnosticCheck(bool $ok):void {if (!$ok) throw new RuntimeException('CUR010 diagnostic assertion');}
foreach ([1054=>'CUR010_WEB_SCHEMA_UNAVAILABLE',1146=>'CUR010_WEB_SCHEMA_UNAVAILABLE',1305=>'CUR010_WEB_SCHEMA_UNAVAILABLE',1142=>'CUR010_DB_PERMISSION_DENIED',1213=>'CUR010_DB_LOCKED',9999=>'CUR010_DATABASE_ERROR'] as $errno=>$expected) {
    $error=new PDOException('sensitive raw data');
    $error->errorInfo=['HY000',$errno,'sensitive raw data'];
    cur010DiagnosticCheck(Cur010CommandDiagnostics::classify($error)===$expected);
}
cur010DiagnosticCheck(Cur010CommandDiagnostics::classify(new Error('private data'))==='CUR010_RUNTIME_ERROR');
cur010DiagnosticCheck(Cur010CommandDiagnostics::classify(new RuntimeException('CUR010_ADMISSION_COLUMN_REQUIRED',503))==='CUR010_ADMISSION_COLUMN_REQUIRED');
Cur010CommandDiagnostics::stage('WEB_SCHEMA');
cur010DiagnosticCheck(Cur010CommandDiagnostics::beforeEffects());
Cur010CommandDiagnostics::stage('CANCELLATION_EXECUTION');
cur010DiagnosticCheck(!Cur010CommandDiagnostics::beforeEffects());
$ref=Cur010CommandDiagnostics::log(new RuntimeException('sensitive raw data'),str_repeat('a',32));
cur010DiagnosticCheck(preg_match('/^[a-f0-9]{16}$/D',$ref)===1);
$missing=Cur010CommandDiagnostics::log(new Error('Class "Example\\MissingClass" not found'),str_repeat('b',32));
cur010DiagnosticCheck(preg_match('/^[a-f0-9]{16}$/D',$missing)===1);
echo "CUR010 diagnostics PASS\n";
