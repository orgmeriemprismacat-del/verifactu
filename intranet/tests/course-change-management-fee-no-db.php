<?php
declare(strict_types=1);

require_once __DIR__.'/../app/IntranetTransitionalCourseChangePricing.php';

$parse=new ReflectionMethod(IntranetTransitionalCourseChangePricing::class,'managementFeeCents');
foreach ([
    ['15',1500],['15.00',1500],['15,00',1500],[' 15,0000 ',1500],
    ['15.1200',1512],['15,1200',1512],['0,00',0],['0.5',50],['0,5',50],
] as [$value,$expected]) {
    if ($parse->invoke(null,$value)!==$expected) throw new RuntimeException('Unexpected exact tariff');
}
foreach ([null,'','15,001','15.001','15 €','1.200,00','-1','1e2',true] as $value) {
    try {
        $parse->invoke(null,$value);
    } catch (RuntimeException $error) {
        if ($error->getCode()===409) continue;
        throw $error;
    }
    throw new RuntimeException('Invalid tariff accepted');
}
echo "PASS exact management tariff formats and fail-closed invalid amounts (no DB)\n";
