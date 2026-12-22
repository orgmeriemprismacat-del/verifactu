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
