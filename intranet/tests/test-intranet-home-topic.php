<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/IntranetHomeTopic.php';
$expected = [1=>'academic',2=>'academic',3=>'academic',5=>'campus',
6=>'campus',7=>'reports',8=>'reports',9=>'enrollment',10=>'images',
11=>'images',13=>'data',14=>'data',15=>'discounts',16=>'campus',
17=>'payments',18=>'withdrawals',19=>'payments',20=>'payments',
21=>'payments',23=>'developer',24=>'marketing',25=>'marketing',
26=>'marketing',999=>'general'];
foreach ($expected as $id=>$topic) {
    if (IntranetHomeTopic::forFunctionId($id) !== $topic) {
        throw new RuntimeException("Topic mismatch for ID_FUNCIO {$id}");
    }
}
echo count($expected) . " categories verified\n";
