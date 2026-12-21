<?php
declare(strict_types=1);
use Prisma\Sif\Service\TransitionalCourseChangeStableInvitation as Invitation;
require_once __DIR__.'/../src/Service/TransitionalCourseChangeStableInvitation.php';
$key=random_bytes(32);$scope='original fixture scope';
$url='https://pay-dev.prisma.cat/pagament/#test-fixture';
$sealed=Invitation::seal($scope,$url,$key);
if (str_contains($sealed,$url)||Invitation::unseal($scope,$sealed,$key)!==$url) throw new RuntimeException('Cache roundtrip');
foreach ([
    fn()=>Invitation::unseal('different scope',$sealed,$key),
    fn()=>Invitation::unseal($scope,$sealed,random_bytes(32)),
    fn()=>Invitation::unseal($scope,base64_encode(str_repeat('a',64)),$key),
    fn()=>Invitation::seal($scope,'https://other.invalid/pagament/#fixture',$key),
] as $reject) {
    $ok=false;try{$reject();}catch(DomainException){$ok=true;}
    if(!$ok)throw new RuntimeException('Unsafe cached capability accepted');
}
echo "PASS stable invitation cryptographic scope\n";
