<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(404);exit(2);}
// No DB, API, session or writes. Test the real classification and HTML renderer.
require_once dirname(__DIR__).'/app/IntranetPayerEnrollmentScope.php';
require_once dirname(__DIR__).'/app/IntranetEnrollmentPaymentReader.php';

function check(bool $condition,string $message):void {
    if (!$condition) throw new LogicException($message);
}
foreach ([
    [42,[42],'ELIGIBLE'], ['42',[42],'ELIGIBLE'], [42,['42'],'ELIGIBLE'],
    [42,[],'INELIGIBLE'], [42,[42,42],'INELIGIBLE'], [42,[43],'UNAVAILABLE'],
    [0,[0],'INELIGIBLE'], ['0',[42],'INELIGIBLE'], [null,[42],'INELIGIBLE'],
    ['42abc',[42],'INELIGIBLE'], [42,['0'],'INELIGIBLE'], [42,[null],'INELIGIBLE'],
] as [$order,$orders,$expected]) {
    check(IntranetPayerEnrollmentScope::classify($order,$orders)===$expected,'exact scope classification');
}
putenv('SIF_ENV=development');
putenv('INTRA_PAYER_V2_DEV=1');
putenv('SIF_PAYMENT_ACCESS_OTP_ENABLED=1');
putenv('INTRA_COURSE_TERMS_DEV=1');
$row=['A_PAGAR'=>'100.00','PAGAMENT'=>'20.00','DATA_PAG'=>'','IDPAG'=>'42',
    'PAG_OBSERVACIONS'=>'','FRACCIONAT'=>'0','FRACCIO'=>'','FACTURA_RELACIONADA'=>'0',
    'DATA_RECLAMACIO'=>'','RECLAMAT'=>'0','TIPUS_INSC'=>'I','PAYER_V2_SCOPE'=>'ELIGIBLE'];
$complete=['matched'=>['TPV'],'review'=>[]];
$render=static fn(array $r,array $e,bool $acl=true):string=>IntranetEnrollmentPaymentReader::render($r,$e,1,false,$acl);
$opens=static fn(string $html):bool=>str_contains($html,'payer-v2-open');
$preview=static fn(string $html):bool=>str_contains($html,'v3-preview-source');
$html=$render($row,$complete);
check($opens($html)&&!$preview($html),'no optional tariff: payer only');
$html=$render(['PREVIEW'=>null]+$row,$complete);
check($opens($html)&&!$preview($html),'ambiguous tariff: payer only');
$html=$render(['PREVIEW'=>['active'=>true,'course'=>'TEST','tariff'=>'100.00']]+$row,$complete);
check($opens($html)&&$preview($html),'both existing entries available');
$html=$render(['PAYER_V2_SCOPE'=>'INELIGIBLE','PREVIEW'=>['active'=>true,'course'=>'TEST','tariff'=>'100.00']]+$row,$complete);
check(!$opens($html)&&$preview($html)&&str_contains($html,'ordre de pagament única'),'shared/inactive/unproven scope not eligible, terms preserved');
check(!$opens($render(['PAYER_V2_SCOPE'=>'UNAVAILABLE']+$row,$complete)),'scope error fail closed');
$missing=$row; unset($missing['PAYER_V2_SCOPE']);
check(!$opens($render($missing,$complete)),'missing scope fail closed');
check(!$opens($render(['TIPUS_INSC'=>'G']+$row,$complete)),'non individual denied');
check(!$opens($render($row,['matched'=>[],'review'=>['Manual']])),'economic review denied');
check(!$opens($render($row,['matched'=>['TPV'],'review'=>[],'unavailable'=>['Manual']])),'incomplete economic evidence denied');
check(!$opens($render($row,$complete,false)),'ACL denied');
putenv('INTRA_PAYER_V2_DEV=0');
check(!$opens($render($row,$complete)),'V2 gate OFF');
putenv('INTRA_PAYER_V2_DEV=1');
putenv('SIF_ENV=production');
check(!$opens($render($row,$complete)),'outside DEV denied');
echo "PASS payer entry scope classifications and real payment HTML rendering\n";
