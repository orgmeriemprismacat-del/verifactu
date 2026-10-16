<?php

declare(strict_types=1);

require __DIR__ . '/../inc/GroupEnrollmentPricingSnapshot.php';

$pass = 0;
$fail = 0;
$valid = [
    ['100.00','80.00','3','10',3,'100.00','20.00','80.00'],
    ['100','80',3,null,8,'100.00','20.00','80.00'],
    ['0.30','0.29',1,null,1,'0.30','0.01','0.29'],
    ['9999999999.99','9999999999.98',2,2,2,'9999999999.99','0.01','9999999999.98'],
    ['80.00','80.00','3',null,3,'80.00','0.00','80.00'],
    ['100.05','80.04','3','3',3,'100.05','20.01','80.04'],
    [100,80,3,10,5,'100.00','20.00','80.00'],
];
foreach ($valid as [$gross, $net, $min, $max, $count, $egross, $edisc, $enet]) {
    try {
        $q = GroupEnrollmentPricingSnapshot::quote($gross, $net, $min, $max, $count);
        if ($q['base'] !== $egross || $q['discount'] !== $edisc || $q['net'] !== $enet
            || $q['source'] !== 'GROUP_TIER' || $q['group_size'] !== $count
            || strlen(GroupEnrollmentPricingSnapshot::fingerprint(801, 950, $q)) !== 64
            || GroupEnrollmentPricingSnapshot::fingerprint(801, 950, $q)
                === GroupEnrollmentPricingSnapshot::fingerprint(802, 950, $q)) {
            throw new RuntimeException('Unexpected canonical snapshot');
        }
        $pass++;
    } catch (Throwable $e) {
        $fail++; fwrite(STDERR, "FAIL accepted: " . $e->getMessage() . "\n");
    }
}
$negative = [
    ['100.001','80.00',3,null,3],
    ['1e2','80.00',3,null,3],
    [100.0,'80.00',3,null,3],
    ['100.00',80.0,3,null,3],
    ['100,00','80.00',3,null,3],
    ['+100.00','80.00',3,null,3],
    ['-100.00','80.00',3,null,3],
    ['100.00','0.00',3,null,3],
    ['100.00','101.00',3,null,3],
    ['100.00','80.00',3,3,2],
    ['100.00','80.00',3,3,4],
    ['100.00','80.00',3,2,3],
    ['100.00','80.00','3.5',10,5],
    ['100.00','80.00',0,10,5],
    ['100.00','80.00',3,'1e2',5],
    ['100.00','80.00',3,null,1],
    ['', '80.00',3,null,3],
    ['000100.00','80.00',3,null,3],
    ['100.000','80.00',3,null,3],
    ['99999999999.99','80.00',3,null,3],
    ['100.00',null,3,null,3],
    ['100.00','80.00',3.0,null,3],
    ['100.00','80.00',3,null,0],
    ['100.00','80.00',3,null,-1],
    [[], '80.00',3,null,3],
];
foreach ($negative as [$gross,$net,$min,$max,$count]) {
    try {
        GroupEnrollmentPricingSnapshot::quote($gross,$net,$min,$max,$count);
        $fail++; fwrite(STDERR, "FAIL rejected: quote accepted invalid monetary or tier source\n");
    } catch (RuntimeException $e) {
        $pass++;
    }
}
// Contract wiring, not a substitute for actual mysqli transaction testing.
$writer = file_get_contents(__DIR__ . '/../DescompteGrup.php');
if (!is_string($writer)) {
    $fail++;
} else {
    $checks = [
        'GroupEnrollmentPricingSnapshot::quote(',
        'GroupEnrollmentPricingSnapshot::write(',
        "'group_enrollment_pricing_snapshot'",
        '$uc107GroupBatch->completeReceipt(',
        '$connexio->commitTransaction();',
    ];
    foreach ($checks as $needle) {
        if (str_contains($writer,$needle)) $pass++; else {
            $fail++; fwrite(STDERR, "FAIL missing wiring: {$needle}\n");
        }
    }
    $writePos=strpos($writer,'GroupEnrollmentPricingSnapshot::write(');
    $commitPos=strpos($writer,'$connexio->commitTransaction();');
    if($writePos!==false && $commitPos!==false && $writePos<$commitPos){$pass++;}else{$fail++;}
}
printf("UC-016 WEB frozen group pricing: %d PASS / %d FAIL\n",$pass,$fail);
exit($fail===0?0:1);
