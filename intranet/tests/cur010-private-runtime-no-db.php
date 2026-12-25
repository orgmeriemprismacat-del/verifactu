<?php
declare(strict_types=1);
require __DIR__.'/../app/CourseCancellationPayFacts.php';
$good=['IDPAG'=>'23','TIPUS_INSC'=>'I','TIPUS_DESC'=>'0','USOC_PAYMENT_MODEL'=>'','members'=>'1','gifts'=>'0','GENERAT'=>'0'];
if (!CourseCancellationPayFacts::supported($good)) throw new RuntimeException('ordinary enrollment held');
foreach (['IDPAG'=>'0','TIPUS_INSC'=>'G','TIPUS_DESC'=>'4','USOC_PAYMENT_MODEL'=>'ENTITY','members'=>'2','gifts'=>'1','GENERAT'=>'1'] as $k=>$v)
    if (CourseCancellationPayFacts::supported(array_replace($good,[$k=>$v]))) throw new RuntimeException('specialist enrollment accepted '.$k);
$runtime=file_get_contents(__DIR__.'/../app/CourseStatusRuntime.php');
foreach (['IntranetCourseStateCommand::authorize','CourseCancellationPayFacts::read','withSignedPaymentClient','CourseCancellationIngressFence::withEditions','CourseCancellationQaDelivery'] as $required)
    if (!str_contains($runtime,$required)) throw new RuntimeException('composition missing '.$required);
$bridge=file_get_contents(__DIR__.'/../app/CourseStatusPreviewBridge.php');
if (str_contains($bridge,'CourseStatusRuntime')) throw new RuntimeException('public gate activated');
echo "PASS ordinary PAY eligibility and private runtime composition (source contract, no MySQL or SMTP)\n";

foreach ([
 ['TIPUS_INSC'=>'P','members'=>'2','expected'=>'PACK'],
 ['TIPUS_INSC'=>'G','members'=>'4','expected'=>'GRUP'],
 ['TIPUS_DESC'=>'4','expected'=>'USOC'],
 ['TIPUS_INSC'=>'R','expected'=>'REGAL'],
 ['gifts'=>'1','expected'=>'REGAL'],
 ['TIPUS_INSC'=>'P','TIPUS_DESC'=>'4','expected'=>'AMBIGUOUS_COMMERCIAL_OWNER'],
 ['members'=>'2','expected'=>'SHARED_RECEIPT_REVIEW'],
 ['GENERAT'=>'1','expected'=>'CERTIFICATE_REVIEW']
] as $fixture) {
    $expected=$fixture['expected'];unset($fixture['expected']);
    if (CourseCancellationPayFacts::specialist(array_replace($good,$fixture))!==$expected)
        throw new RuntimeException('Incorrect specialist owner '.$expected);
}
if (CourseCancellationPayFacts::specialist($good)!==null) throw new RuntimeException('Ordinary case incorrectly held');
echo "PASS 9 specialist classification scenarios (no authorization, no writes)\n";
