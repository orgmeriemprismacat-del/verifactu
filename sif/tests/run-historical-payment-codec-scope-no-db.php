<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Service\HistoricalPaymentAccess as A;
function same(array $want,array $actual):void {if($want!==$actual)throw new RuntimeException('Unexpected codec scope');}
function denied(callable $run):void{try{$run();}catch(RuntimeException){return;}throw new RuntimeException('Expected codec rejection');}
$legacy=base64_encode(str_repeat('A',64)); // syntax only; not a valid signature
same(['CourseCheckoutToken.php'],A::privateCheckoutCodecPaths('pagament','ci2.123.'.str_repeat('a',64)));
same(['inc/LegacyPaymentToken.php','CourseCheckoutToken.php'],A::privateCheckoutCodecPaths('pagament',$legacy));
$group=['inc/GroupedPaymentAccessToken.php','GroupCheckoutToken.php','PackCheckoutToken.php'];
same($group,A::privateCheckoutCodecPaths('pagaments','gp2.abc'));
same($group,A::privateCheckoutCodecPaths('pagaments','gp3.GRUP.abc'));
same($group,A::privateCheckoutCodecPaths('pagaments','gp4.PACK.1.abc'));
same(['inc/LegacyPaymentToken.php', ...$group],A::privateCheckoutCodecPaths('pagaments',$legacy));
same(['GiftLegacyLinkToken.php','GiftCheckoutToken.php'],A::privateCheckoutCodecPaths('regal/pagament',$legacy));
denied(fn()=>A::privateCheckoutCodecPaths('other',$legacy));
denied(fn()=>A::privateCheckoutCodecPaths('pagament','invalid'));
putenv('SIF_ENV=development');
putenv(A::FLAG.'=0');
if(A::candidateEnabled('pagament',$legacy))throw new RuntimeException('Old recovery gate changed');
if(!A::candidateEnabled('pagament','ci2.123.'.str_repeat('a',64)))throw new RuntimeException('Native route unexpectedly unavailable');
echo "PASS route-specific historical codec selection; legacy recovery gate unchanged\n";
