<?php
declare(strict_types=1);
use Prisma\Sif\Service\PendingRefundCases;
require dirname(__DIR__).'/src/autoload.php';

$case=['case_id'=>'11111111-1111-4111-8111-111111111111','reference'=>'DEV-1','state'=>'PARTIAL',
    'dni'=>'TEST','enrollment_ids'=>[7],'requested_cents'=>10000,'authorized_cents'=>10000,
    'confirmed_cents'=>3500,'reserved_cents'=>6500];
$view=PendingRefundCases::enrollmentSummary($case+['notes'=>'private','charges'=>[1],'payer'=>'private',
    'beneficiary'=>'private','history'=>[2],'manage'=>true,'invoices'=>[3],'student'=>'private']);
if ($case+['projection_status'=>'REVIEW']!==$view) throw new RuntimeException('Unexpected summary fields');
foreach ([[],['7'],[0]] as $ids) {
    try { PendingRefundCases::enrollmentSummary(['enrollment_ids'=>$ids]+$case); }
    catch (DomainException) { continue; }
    throw new RuntimeException('Invalid enrollment link accepted');
}
echo "PASS FAC044 summary\n";
$root=dirname(__DIR__,2).'/intranet/app/';
if (!is_file($root.'IntranetEnrollmentRefundSummary.php') || !is_file($root.'IntranetCourseChangeRefunds.php')) {
    echo "SKIP combined branches #2179 and #2112\n";
    return;
}
require_once $root.'IntranetEnrollmentRefundSummary.php';
require_once $root.'IntranetCourseChangeRefunds.php';
$project=static function(array $row,string $dni='TEST'): array {
    $items=IntranetEnrollmentRefundSummary::project([$row],[7=>true],$dni);
    return IntranetCourseChangeRefunds::project(['enabled'=>true,'items'=>$items],7);
};
$rows=$project($view);
if (count($rows)!==1 || $rows[0]['reserved']!==6500 || $rows[0]['confirmed']!==3500
    || !IntranetCourseChangeRefunds::needsReview($rows) || $project($view,'OTHER')!==[]
    || $project(['enrollment_ids'=>[8]]+$view)!==[]) throw new RuntimeException('Incorrect course change summary');
$multi=$project(['enrollment_ids'=>[7,8]]+$view);
if ($multi[0]['reserved']!==null || !IntranetCourseChangeRefunds::needsReview($multi)) throw new RuntimeException('Cross-enrollment attribution');
echo "PASS FAC044 -> #2179 -> #2112\n";
