<?php

declare(strict_types=1);

/**
 * UC014: synthetic final signed bank refusal / repeated payment preparation.
 * PHP CLI-only, no DB/network/SMTP/TPV/DDL or automatic migration.
 */
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1
    || in_array(strtolower((string) getenv('SIF_ENV')), ['production','preproduction'], true)) {
    exit(2);
}
$root = dirname(__DIR__, 2);
$checks = [
    ['lint','sif/src/Service/CourseLegacyNoticePolicy.php'],
    ['lint','sif/src/Service/SignedDeniedCourseIntentProof.php'],
    ['lint','sif/src/Service/SignedDeniedCourseIntentRetirement.php'],
    ['lint','sif/src/Service/RedsysPaymentIntentService.php'],
    ['lint','sif/src/Service/RedsysCoursePaymentIntentService.php'],
    ['lint','sif/src/Service/CourseIntentDiagnosticReason.php'],
    ['lint','sif/tests/run-uc014-intent-409-reasons-no-db.php'],
    ['lint','sif/tests/run-uc014-signed-denial-retry-no-db.php'],
    ['lint','sif/tests/run-uc014-signed-denial-retirement-fakepdo.php'],
    ['lint','sif/tests/run-uc014-signed-denial-retry-wiring-no-db.php'],
    ['test','sif/tests/run-uc014-intent-409-reasons-no-db.php'],
    ['test','sif/tests/run-uc014-signed-denial-retry-no-db.php'],
    ['test','sif/tests/run-uc014-signed-denial-retirement-fakepdo.php'],
    ['test','sif/tests/run-uc014-signed-denial-retry-wiring-no-db.php'],
];
$results = [];
foreach ($checks as [$kind,$path]) {
    $full = $root . '/' . $path;
    if (!is_file($full) || is_link($full)) {
        $results[]=['path'=>$path,'status'=>'MISSING'];
        continue;
    }
    $argvChild = $kind === 'lint' ? [PHP_BINARY, '-l', $full] : [PHP_BINARY, $full];
    $p=proc_open($argvChild,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$io,$root);
    if (!is_resource($p)) {
        $results[]=['path'=>$path,'status'=>'CANNOT_START'];
        continue;
    }
    fclose($io[0]);
    $out=stream_get_contents($io[1]);
    $err=stream_get_contents($io[2]);
    fclose($io[1]);fclose($io[2]);
    $exit=proc_close($p);
    $results[]=[
        'path'=>$path,
        'status'=>$exit===0 && $err==='' ? 'PASS' : 'FAIL',
        'exit_code'=>$exit,
        'stdout_bytes'=>is_string($out)?strlen($out):0,
        'stderr_bytes'=>is_string($err)?strlen($err):0,
    ];
}
$pass=count(array_filter($results,static fn($x)=>$x['status']==='PASS'));
echo json_encode([
    'scope'=>'CURS_SIGNED_FINAL_DENIAL_RETRY',
    'status'=>$pass===count($checks)?'OFFLINE_PASS_ENVIRONMENT_PENDING':'NO_GO',
    'passed'=>$pass,'expected'=>count($checks),
    'mysql_tested'=>false,'redsys_tested'=>false,'http_tested'=>false,
    'deployment_approved'=>false,
    'checks'=>$results,
],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT),PHP_EOL;
exit($pass===count($checks)?0:1);
