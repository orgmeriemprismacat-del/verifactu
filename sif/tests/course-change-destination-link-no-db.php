<?php
declare(strict_types=1);
use Prisma\Sif\Service\TransitionalCourseChangeDestinationLink as Link;
require_once __DIR__.'/../src/Service/TransitionalCourseChangeDestinationLink.php';

$c=['schema'=>'UC071_TRANSITIONAL_NOTICE_CONTEXT_V1','event'=>'11111111-1111-4111-8111-111111111111',
    'origin'=>11,'destination'=>12,'origin_idpag'=>101,'destination_idpag'=>102,
    'price_cents'=>5000,'fee_cents'=>0,'destination_paid_cents'=>3000];
$r=['event'=>$c['event'],'destination'=>12,'idpag'=>102,'due_cents'=>2000,'recipient_sha256'=>str_repeat('a',64)];
$n=0;
Link::assertScope($c,$r);++$n;
$reject=static function(array $c,array $r)use(&$n):void {
    try { Link::assertScope($c,$r); }
    catch (DomainException) { ++$n;return; }
    throw new RuntimeException('Unsafe payment invitation scope');
};
foreach (['event'=>'other','destination'=>11,'idpag'=>101,'due_cents'=>1999,
    'recipient_sha256'=>'abc'] as $k=>$v) $reject($c,array_replace($r,[$k=>$v]));
foreach (['schema'=>'PREVIEW','destination'=>11,'destination_idpag'=>101,
    'destination_paid_cents'=>5000,'price_cents'=>3000] as $k=>$v) $reject(array_replace($c,[$k=>$v]),$r);
$reject($c,$r+['url'=>'https://example.invalid/']);
$v=$r;unset($v['event']);$reject($c,$v);
echo "PASS $n destination PAY scope assertions\n";
