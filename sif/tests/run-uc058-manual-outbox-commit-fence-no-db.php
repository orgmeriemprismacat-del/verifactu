<?php
declare(strict_types=1);

// UC-058 source-level release fence only. Never opens MySQL or attempts SMTP.
if (PHP_SAPI !== 'cli' || count($argv) !== 1) exit(2);
$source = dirname(__DIR__) . '/src/Service/ManualCourseReceiptNoticeService.php';
if (!is_file($source) || is_link($source)) {
    fwrite(STDERR,"Missing or unsafe manual receipt notice service\n");
    exit(2);
}
$service=(string)file_get_contents($source);
$begin=strpos($service,'if (!$sif->beginTransaction())');
$enqueue=strpos($service,'$result = $this->outbox->enqueue($sif, $plan);');
$attempt=strpos($service,'$commitAttempted = true;');
$commit=strpos($service,'if (!$sif->commit())');
$ret=strpos($service,'return $result;');
$checks=[
    'Begin transaction must acknowledge or fail'=>
        $begin!==false && $begin<$enqueue,
    'Outbox enqueue happens before COMMIT attempt'=>
        $enqueue!==false && $attempt!==false && $commit!==false
        && $enqueue<$attempt && $attempt<$commit,
    'No outbox success returned on COMMIT false'=>
        $ret!==false && $commit<$ret
        && str_contains($service,'Manual receipt outbox COMMIT did not acknowledge'),
    'COMMIT ambiguous requires original-outbox reconciliation'=>
        str_contains($service,"if ($commitAttempted)")
        && str_contains($service,'Manual receipt notice COMMIT acknowledgement ambiguous')
        && str_contains($service,'inspect the original outbox key'),
    'Uncertain rollback requires original payment reconciliation'=>
        str_contains($service,'if ($sif->inTransaction() && !$sif->rollBack())')
        && str_contains($service,'reconcile the original UUID_PAYMENT'),
    'Explicitly no retry of fiscal original'=>
        str_contains($service,'never')
        && str_contains($service,'second payment'),
];
$failed=0;
foreach($checks as $label=>$ok){
    if(!$ok){fwrite(STDERR,"FAIL ".$label.PHP_EOL);$failed++;}
    else echo "PASS ".$label.PHP_EOL;
}
echo "UC058 manual outbox COMMIT release fence: ".(count($checks)-$failed)
    ."/".count($checks)." structural checks, no real DB/SMTP\n";
exit($failed===0?0:1);
