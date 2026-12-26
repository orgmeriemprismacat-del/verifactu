<?php
declare(strict_types=1);

require_once __DIR__.'/../src/autoload.php';

use Prisma\Sif\Service\TransitionalEnrollmentFundSnapshot as Snapshot;

function check(bool $ok, string $message):void {
    if (!$ok) throw new RuntimeException($message);
}
$line=['SOURCE_TYPE'=>'CURS','SOURCE_ID'=>null];
$members=[
    11=>['ID'=>551,'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>null,'SHARED_UC004'=>true,'TOTAL'=>'50.00'],
    12=>['ID'=>551,'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>null,'SHARED_UC004'=>true,'TOTAL'=>'80.00'],
];
check(Snapshot::receiptLineBelongs($line,551,11,$members),'first member');
check(Snapshot::receiptLineBelongs($line,551,12,$members),'second member');
check(!Snapshot::receiptLineBelongs($line,551,13,$members),'foreign enrollment');
check(!Snapshot::receiptLineBelongs($line,552,11,$members),'foreign fiscal line');
check(!Snapshot::receiptLineBelongs($line,551,11),'no frozen proof');
$invalid=$members;$invalid[11]['SHARED_UC004']=false;
check(!Snapshot::receiptLineBelongs($line,551,11,$invalid),'no shared proof');
$invalid=$members;$invalid[11]['SOURCE_ID']='11';
check(!Snapshot::receiptLineBelongs($line,551,11,$invalid),'changed frozen line shape');
check(!Snapshot::receiptLineBelongs(['SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'11'],551,11,$members),'unapproved shared line');
check(Snapshot::receiptLineBelongs(['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'11'],551,11),'ordinary receipt');
check(!Snapshot::receiptLineBelongs(['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'12'],551,11,$members),'ordinary unrelated receipt');
check(!Snapshot::receiptLineBelongs($line,0,11,$members),'invalid line id');
echo "UC004 grouped receipt scope: 11 checks passed\n";

use Prisma\Sif\Service\InvoicePaymentLinkService as Link;
$scope=['uuid_factura'=>'example','pending_cents'=>5000,'members'=>[
    ['id_insc'=>11,'idpag'=>21,'line_id'=>551,'pending_cents'=>5000],
]];
$full=Link::canonical($scope);
check($full===$scope,'full scope remains byte-compatible');
$scope['members'][0]['original_pending_cents']=7000;
$partial=Link::canonical($scope);
check($partial['members'][0]['original_pending_cents']===7000,'residual preserved in scope');
$scope['members'][0]['original_pending_cents']=8000;
check(Link::canonical($scope)!==$partial,'changed residual changes frozen scope');
echo "UC004 residual scope: 3 checks passed\n";
