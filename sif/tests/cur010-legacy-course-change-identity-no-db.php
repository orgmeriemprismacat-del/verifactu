<?php
declare(strict_types=1);
// Unit contract: classification only, no database, fiscal, PAY or academic effect.
require __DIR__.'/../src/autoload.php';
require __DIR__.'/../../intranet/app/CourseCancellationCommercialOwner.php';
use Prisma\Sif\Service\LegacyCourseChangeIdentity as Identity;
use Prisma\Sif\Service\TransitionalEnrollmentCommercialEvidence as Evidence;
function checkLegacyChange(bool $ok,string $label):void {
    if (!$ok) throw new RuntimeException($label);
    echo "PASS $label\n";
}
checkLegacyChange(hash_file('sha256',__DIR__.'/../src/Service/LegacyCourseChangeIdentity.php')===
    hash_file('sha256',__DIR__.'/../../intranet/app/LegacyCourseChangeIdentity.php'),'mirror byte identical');
$base=['DNI'=>'TEST-ONLY','IDPAG'=>42,'TIPUS_INSC'=>'I','TIPUS_DESC'=>2,'USOC_PAYMENT_MODEL'=>null,
    'GENERAT'=>0,'OBSERVACIONS'=>'','FACTURA_RELACIONADA'=>'123','gifts'=>0,'A_PAGAR'=>'172.00'];
$old=['ID'=>11,'state'=>'C','PAGAMENT'=>'0.00']+$base;
$new=['ID'=>12,'state'=>'0','PAGAMENT'=>'172.00']+$base;
checkLegacyChange(Identity::accepts([$old,$new],12,42),'original course change one survivor');
$multi=array_replace($old,['ID'=>10]);
checkLegacyChange(Identity::accepts([$multi,$old,$new],12,42),'complete chain of closed changes');
checkLegacyChange(Identity::accepts([$old,array_replace($new,['state'=>'X'])],12,42),'original recovery');
checkLegacyChange(Identity::accepts([$old,array_replace($new,['state'=>'X','PAGAMENT'=>'0.00'])],12,42),'completed return recovery identity only');
foreach (['state'=>'0','DNI'=>'OTHER','PAGAMENT'=>'1.00','TIPUS_INSC'=>'P','TIPUS_DESC'=>4,
    'USOC_PAYMENT_MODEL'=>'ENTITY_FINANCING','FACTURA_RELACIONADA'=>'124','GENERAT'=>1,'gifts'=>1,
    'OBSERVACIONS'=>'CURS REGAL','ID'=>13,'IDPAG'=>43] as $key=>$value) {
    checkLegacyChange(!Identity::accepts([array_replace($old,[$key=>$value]),$new],12,42),'reject sibling '.$key);
}
foreach (['DNI'=>'','FACTURA_RELACIONADA'=>'0','PAGAMENT'=>'0.00','state'=>'C','TIPUS_INSC'=>'G'] as $key=>$value) {
    checkLegacyChange(!Identity::accepts([$old,array_replace($new,[$key=>$value])],12,42),'reject target '.$key);
}
checkLegacyChange(!Identity::accepts([$old,$old,$new],12,42),'duplicate member rejected');
checkLegacyChange(!Identity::accepts([$old],12,42),'not a historical chain');
$row=$new+['members'=>2,'historical_change'=>true];
checkLegacyChange(CourseCancellationCommercialOwner::specialist($row)===null&&CourseCancellationCommercialOwner::supported($row),'ordinary classifier after real history proof');
$row['historical_change']=false;
checkLegacyChange(CourseCancellationCommercialOwner::specialist($row)==='SHARED_RECEIPT_REVIEW','unverified family still blocked');
$row['members']=1;
checkLegacyChange(CourseCancellationCommercialOwner::supported($row),'unique individual unchanged');
$row['TIPUS_INSC']='G';
checkLegacyChange(CourseCancellationCommercialOwner::specialist($row)==='GRUP','group specialist unchanged');
checkLegacyChange((new ReflectionMethod(Evidence::class,'lockedIndividual'))->getParameters()[2]->getDefaultValue()===false,'other flows remain strict by default');
