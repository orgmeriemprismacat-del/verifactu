<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';

use Prisma\Sif\Service\ManualWorkspaceSpecialistCommand as Command;
function check(bool $value,string $message):void {
    if(!$value)throw new RuntimeException($message);
}
$case=['STUDENT_PAYMENT_STATUS'=>'PAID','ENTITY_PAYMENT_STATUS'=>'PARTIAL',
    'STUDENT_AMOUNT'=>'10.00','ENTITY_AMOUNT'=>'140.00','STATUS'=>'ENTITY_PARTIAL'];
$state=['STUDENT_STATUS'=>'PAID','ENTITY_STATUS'=>'PARTIAL',
    'STUDENT_TOTAL'=>'10.00','ENTITY_TOTAL'=>'140.00'];
check(Command::usocReconciliationMatches($case,$state),'partial entity confirmed');
check(Command::usocReconciliationMatches(array_replace($case,['ENTITY_PAYMENT_STATUS'=>'PAID','STATUS'=>'FINANCING_RECONCILED']),
    array_replace($state,['ENTITY_STATUS'=>'PAID'])),'complete entity confirmed');
foreach([
    ['STUDENT_STATUS'=>'PARTIAL'],['ENTITY_STATUS'=>'PAID'],['STUDENT_TOTAL'=>'9.99'],['ENTITY_TOTAL'=>'140.01'],
    ['ENTITY_TOTAL'=>null],['ENTITY_STATUS'=>'REFUNDED']
] as $change)check(!Command::usocReconciliationMatches($case,array_replace($state,$change)),'changed financial state');
check(!Command::usocReconciliationMatches($case,null),'unavailable fiscal state');
check(!Command::usocReconciliationMatches(array_replace($case,['STATUS'=>'REVIEW_REQUIRED']),$state),'review pending');
check(!Command::usocReconciliationMatches(array_replace($case,['ENTITY_AMOUNT'=>null]),array_replace($state,['ENTITY_TOTAL'=>null])),'missing quota');
echo "USOC specialist reconciliation state: 11 assertions PASS\n";
