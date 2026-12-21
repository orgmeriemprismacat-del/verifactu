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
$transfer=['state'=>'REVIEW','authorized_cents'=>3500,'confirmed_cents'=>3500,'reserved_cents'=>0,
    'resolution'=>'TRANSFER_PROJECTION_PENDING','projection_status'=>'ACKNOWLEDGED',
    'transfer_projection_status'=>'PENDING','transferred_cents'=>6500,'destination_enrollment_id'=>99,
    'uuid_operation'=>'private','history'=>['private']]+$case;
$transferSummary=PendingRefundCases::enrollmentSummary($transfer);
if ($transferSummary['transfer_resolution']!=='TRANSFER_PROJECTION_PENDING'
    || $transferSummary['transferred_cents']!==6500 || $transferSummary['transfer_projection_status']!=='PENDING'
    || (isset($transferSummary['destination_enrollment_id']) || isset($transferSummary['uuid_operation']))
    || str_contains(json_encode($transferSummary,JSON_THROW_ON_ERROR),'private'))
    throw new RuntimeException('Unexpected transfer contextual summary');
$damaged=PendingRefundCases::enrollmentSummary(array_replace($transfer,['transfer_projection_status'=>'UNKNOWN']));
if ($damaged['transfer_projection_status']!=='REVIEW' || $damaged['transferred_cents']!==null)
    throw new RuntimeException('Unverified transfer amount disclosed');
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
$transferRows=$project($transferSummary);
if (count($transferRows)!==1 || !$transferRows[0]['open'] || $transferRows[0]['confirmed']!==3500
    || $transferRows[0]['reserved']!==0 || !str_contains($transferRows[0]['label'],'65,00 €')
    || !IntranetCourseChangeRefunds::needsReview($transferRows))
    throw new RuntimeException('Pending transfer context lost');
$closed=$project(PendingRefundCases::enrollmentSummary(array_replace($transfer,[
    'state'=>'COMPLETED','resolution'=>'TRANSFERRED','transfer_projection_status'=>'ACKNOWLEDGED'])));
if ($closed[0]['open'] || $closed[0]['confirmed']!==3500
    || !str_contains($closed[0]['label'],'Retorn parcial conciliat'))
    throw new RuntimeException('Closed transfer masquerading as full bank refund');
echo "PASS FAC044 -> #2179 -> #2112\n";
