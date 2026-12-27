<?php
declare(strict_types=1);

use Prisma\Sif\Service\HistoricalPaymentAccess;
use Prisma\Sif\Service\TransitionalCourseChangeDestinationLink as Link;

require_once __DIR__.'/../src/Service/HistoricalPaymentAccess.php';
require_once __DIR__.'/../src/Service/TransitionalCourseChangeDestinationLink.php';

$n=0;
$check=static function(bool $ok)use(&$n):void {
    if (!$ok) throw new RuntimeException('Invitation assertion '.($n+1));
    ++$n;
};
$prefix='https://pay-dev.prisma.cat/pagament/#';
$legacy=base64_encode(str_repeat('x',64));
$native='ci2.102.'.str_repeat('a',64);
$current=$prefix.'cp2.fixture';
$scope=['source'=>'CURS','id_insc'=>12,'idpag'=>102];
$seen=[];
$resolve=static function(string $token,bool $isNative)use(&$seen,$scope):array {
    $seen[]=[$token,$isNative];return $scope;
};
$check(Link::verifyInvitation($prefix.rawurlencode($legacy),null,12,102,$resolve));
$check($seen===[[$legacy,false]]);
// The old base has only CBC. After integration with main #2214 these cases
// exercise the native canonical shape without a local token decoder.
if (method_exists(HistoricalPaymentAccess::class,'nativeShape')) {
    $check(Link::verifyInvitation($prefix.$native,null,12,102,$resolve));
    $check(end($seen)===[$native,true]);
} else {
    $check(!Link::verifyInvitation($prefix.$native,null,12,102,$resolve));
}
$check(Link::verifyInvitation($current,$current,12,102,$resolve));
$previous=count($seen);
foreach ([$prefix.$native,$prefix.$legacy,$prefix.'cp2.other'] as $url)
    $check(!Link::verifyInvitation($url,$current,12,102,$resolve));
foreach (['https://evil.invalid/pagament/#'.$legacy,
    'https://pay-dev.prisma.cat@evil.invalid/pagament/#'.$legacy,
    'https://pay-dev.prisma.cat/pagament/#','https://pay-dev.prisma.cat/pagaments/#'.$legacy,
    $prefix.'ci2.102.invalid',$prefix.'cp2.no-owner',$prefix.'invalid%0A'] as $url)
    $check(!Link::verifyInvitation($url,null,12,102,$resolve));
$check(count($seen)===$previous);
foreach ([['source'=>'PACK'],['id_insc'=>99],['idpag'=>101],['idpag'=>'102']] as $override)
    $check(!Link::verifyInvitation($prefix.$legacy,null,12,102,
        static fn()=>array_replace($scope,$override)));
try {
    Link::verifyInvitation($prefix.$legacy,null,12,102,static function():array {
        throw new RuntimeException('Canonical invitation superseded');
    });
    throw new LogicException('Revocation failure swallowed');
} catch (RuntimeException $e) {
    $check($e->getMessage()==='Canonical invitation superseded');
}
echo "PASS $n course-change invitation checks\n";
