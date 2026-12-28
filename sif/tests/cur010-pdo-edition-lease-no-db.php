<?php
declare(strict_types=1);
// Pure contract only: no database, no mail and no DEV runtime operation.
$root=dirname(__DIR__,2);
require $root.'/web/app/inc/Cur010PdoEditionLease.php';
require $root.'/intranet/app/Cur010WebEditionAdmission.php';
function need(bool $ok,string $why): void { if (!$ok) throw new RuntimeException($why); }
foreach (['2027:01:LING','2027:12:LOGO','2026:03:A_B-1'] as $edition) {
    [$year,$month,$course]=explode(':',$edition);
    need(Cur010PdoEditionLease::edition(['ANY'=>$year,'MES'=>(int)$month,'CURS'=>$course])===$edition,'normalize');
    need(Cur010PdoEditionLease::leaseName($edition)===Cur010WebEditionAdmission::leaseName($edition),'common lease');
}
foreach (['2027:99:LOGO','2027:01:../x','2027:1:LOGO'] as $bad) {
    try { Cur010PdoEditionLease::leaseName($bad); throw new LogicException('invalid lease accepted'); }
    catch (DomainException $ok) {}
}
$source=file_get_contents($root.'/web/app/inc/Cur010PdoEditionLease.php');
foreach (['sif/private/checkout-release/inc/Cur010PdoEditionLease.php','sif/src/Service/Cur010PdoEditionLease.php'] as $mirror)
    need($source===file_get_contents($root.'/'.$mirror),'mirror mismatch');
echo "CUR010 PDO lease contract PASS\n";
