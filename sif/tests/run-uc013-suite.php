<?php

declare(strict_types=1);

// Complete named USOC Unit/Integration selection. Each file runs in a separate
// process so PDO doubles and test-local class names cannot collide.
require __DIR__ . '/bootstrap.php';
use Prisma\Sif\Tests\Support\TestDatabase;

if (PHP_SAPI !== 'cli' || array_diff(array_slice($argv,1),['--json']) !== []) {
    fwrite(STDERR,"Usage: php sif/tests/run-uc013-suite.php [--json]\n"); exit(2);
}
$json=in_array('--json',$argv,true);
try {
    foreach (['SIF_DB_DSN','SIF_LEGACY_DB_DSN'] as $variable) {
        TestDatabase::assertSafeTestConfig(['env'=>(string)getenv('SIF_ENV'),'db'=>['dsn'=>(string)getenv($variable)]]);
    }
    TestDatabase::connect(); // Verify actual database before any destructive fixture.
} catch (Throwable $error) {
    fwrite(STDERR,'UC013_SUITE_TEST_DATABASE_REQUIRED'.PHP_EOL); exit(2);
}
$files=array_values(array_filter(array_merge(glob(__DIR__.'/Integration/*Test.php'),glob(__DIR__.'/Unit/*Test.php')),
    static fn($file)=>stripos(basename($file),'usoc')!==false));
sort($files);
$passed=0; $failed=0; $results=[];
foreach ($files as $file) {
    $env=getenv();
    if (in_array(basename($file),['UsocCourseChangeExecutionServiceTest.php','UsocCourseChangeAuditTest.php'],true)) {
        // This historical integration fixture additionally enforces the exact
        // dedicated sibling schema name; it never receives a WEB deployment DSN.
        $env['SIF_LEGACY_DB_DSN']=preg_replace('/dbname=[^;]+/i','dbname=sif_legacy_test',(string)$env['SIF_LEGACY_DB_DSN']);
    }
    $process=proc_open([PHP_BINARY,__DIR__.'/run-uc013-test-file.php',$file], [1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);
    if (!is_resource($process)) { fwrite(STDERR,"UC013_SUITE_CHILD_UNAVAILABLE\n"); exit(2); }
    $stdout=stream_get_contents($pipes[1]); $stderr=stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); $exit=proc_close($process);
    $counts=null;
    if (preg_match('/SIF_TEST_FILE_RESULT=(\{[^\n]+\})/',$stdout,$match)===1) $counts=json_decode($match[1],true);
    $valid=is_array($counts) && is_int($counts['passed'] ?? null) && is_int($counts['failed'] ?? null)
        && $counts['passed']+$counts['failed']>0;
    $passed+=$valid ? $counts['passed'] : 0;
    $failed+=$valid ? $counts['failed'] : 1;
    if ($valid && $exit!==0 && $counts['failed']===0) ++$failed;
    $relative=substr($file,strlen(__DIR__)+1);
    $results[]=['file'=>$relative,'exit_code'=>$exit,'counts'=>$counts,'stdout'=>$stdout,'stderr'=>$stderr];
    if (!$json) { echo $stdout; if ($stderr!=='') fwrite(STDERR,$stderr); }
}
$report=['ok'=>$files!==[] && $failed===0,'scope'=>'All named USOC Unit/Integration test files; synthetic databases only. Not the global SIF suite, hosting validation or deployment.',
    'files'=>count($files),'passed'=>$passed,'failed'=>$failed,'results'=>$results];
if ($json) echo json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),PHP_EOL;
else echo 'UC013 complete USOC selection: ',count($files),' files, ',$passed,' PASS / ',$failed,' FAIL',PHP_EOL;
exit($report['ok'] ? 0 : 1);
