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
$feeError=new ReflectionMethod(IntranetTransitionalCourseChangePricing::class,'feeError');
foreach ([null,''," \t\n",'15,001','15.001','15 €','1.200,00','-1','1e2',true] as $value) {
    try {
        $parse->invoke(null,$value);
    } catch (RuntimeException $error) {
        if ($error->getCode()===409) {
            $expected=$value===null||(is_string($value)&&trim($value)==='')?'EMPTY':'INVALID';
            if ($feeError->invoke(null,$error)!==$expected) throw new RuntimeException('Unexpected tariff status');
            continue;
        }
        throw $error;
    }
    throw new RuntimeException('Invalid tariff accepted');
}
$classify=new ReflectionMethod(IntranetTransitionalCourseChangePricing::class,'managementFeeIssue');
foreach ([[null,'EMPTY'],['','EMPTY'],[" \t",'EMPTY'],['15 €','CURRENCY_MARKER'],['15%','PERCENTAGE'],['1.200,00','AMBIGUOUS_SEPARATOR'],
    ['-1','NEGATIVE'],['15,001','SUBCENT'],['123456789','OUT_OF_RANGE'],['foo','NON_DECIMAL']] as [$input,$expected]) {
    if ($classify->invoke(null,$input)!==$expected) throw new RuntimeException('Unexpected tariff diagnosis');
}
echo "PASS exact management tariff formats and fail-closed invalid amounts (no DB)\n";

$key=new ReflectionMethod(IntranetTransitionalCourseChangePricing::class,'durationKey');
$select=new ReflectionMethod(IntranetTransitionalCourseChangePricing::class,'selectManagementFee');
foreach ([
    ['40','40'],['40.0000','40'],['040,00','40'],[' 40,0 ','40'],
    ['040.50000000','40.5'],['0,05000000','0.05'],['40.00000001','40.00000001'],
    ['0',null],['000,000',null],['40h',null],['40e0',null],['40.000000001',null],
    ['40,0.0',null],['-40',null],[null,null],
] as [$input,$expected]) {
    if ($key->invoke(null,$input)!==$expected) throw new RuntimeException('Unexpected exact duration key');
}
foreach ([
    ['40',[['40.00','15,00'],['40.00000001','99'],['35','12']],'15,00'],
    ['40.5',[['040,5000','12.50'],['40','15']],'12.50'],
    ['40',[['40.00',null]],null],
] as [$duration,$rows,$expected]) {
    if ($select->invoke(null,$duration,$rows)!==$expected) throw new RuntimeException('Unexpected active tariff match');
}
foreach ([
    [[['40','10'],['40,0000','10']],'Tarifa o paràmetre ambigu'],
    [[['40.00',null],['040','15']],'Tarifa o paràmetre ambigu'],
    [[['40.00000001','10'],['40h','15']],'Falta el paràmetre vigent de despeses'],
    [[], 'Falta el paràmetre vigent de despeses'],
] as [$rows,$expected]) {
    try {
        $select->invoke(null,'40',$rows);
    } catch (RuntimeException $error) {
        if ($error->getCode()===409&&$error->getMessage()===$expected) continue;
        throw $error;
    }
    throw new RuntimeException('Missing or ambiguous active duration accepted');
}
echo "PASS exact active management tariff keys and duplicate detection (no DB)\n";
