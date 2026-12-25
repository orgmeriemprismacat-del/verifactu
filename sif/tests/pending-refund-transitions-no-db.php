<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundCases;
require dirname(__DIR__).'/src/Service/PendingRefundCases.php';

foreach ([
    ['AUTHORIZED','start',0,'IN_PROGRESS'],
    ['AUTHORIZED','incident',0,'REVIEW'],
    ['AUTHORIZED','cancel_return',0,'DECISION_REQUIRED'],
    ['IN_PROGRESS','cancel_return',0,'DECISION_REQUIRED'],
    ['PARTIAL','cancel_return',3500,'DECISION_REQUIRED'],
    ['DECISION_REQUIRED','cancel_return',0,null],
    ['REVIEW','cancel_return',0,null],
    ['COMPLETED','cancel_return',10000,null],
    ['CANCELLED','cancel_return',0,null],
    ['IN_PROGRESS','incident',0,'REVIEW'],
    ['PARTIAL','incident',3500,'REVIEW'],
    ['REVIEW','resolve',3500,'PARTIAL'],
    ['REVIEW','resolve',0,'IN_PROGRESS'],
    ['DECISION_REQUIRED','retain',0,'CANCELLED'],
    ['DECISION_REQUIRED','authorize',0,'AUTHORIZED'],
    ['DECISION_REQUIRED','authorize_partial',0,'AUTHORIZED'],
    ['DECISION_REQUIRED','authorize_partial',3500,'PARTIAL'],
    ['DECISION_REQUIRED','authorize',3500,'PARTIAL'],
    ['DECISION_REQUIRED','retain',3500,null],
    ['DECISION_REQUIRED','change_pending',3500,null],
    ['DECISION_REQUIRED','split',3500,null],
    ['AUTHORIZED','authorize_partial',0,null],
    ['DECISION_REQUIRED','change_pending',0,'DECISION_REQUIRED'],
    ['FISCAL_REVIEW','authorize',0,null],
    ['FISCAL_REVIEW','retain',0,null],
    ['FISCAL_REVIEW','note',0,'FISCAL_REVIEW'],
    ['PARTIAL','retain',3500,null],
    ['COMPLETED','start',10000,null],
    ['REVIEW','authorize',0,null],
    ['AUTHORIZED','retain',0,null],
    ['CANCELLED','resolve',0,null],
    ['AUTHORIZED','confirm_refund',0,null],
] as [$state,$action,$confirmed,$expected]) {
    try { $actual=PendingRefundCases::next($state,$action,$confirmed); }
    catch (DomainException) { $actual=null; }
    if ($expected!==$actual) throw new RuntimeException("Unexpected transition $state / $action");
}
echo "PASS FAC-044 transitions\n";
if (PendingRefundCases::next('DECISION_REQUIRED','split',0)!=='AUTHORIZED'
    || PendingRefundCases::next('PARTIAL','note',3500)!=='PARTIAL'
    || PendingRefundCases::splitPlan([6000,4000],[3500,0])!==['authorized'=>3500,'retained'=>6500]) throw new RuntimeException('Partial authorization');
foreach ([[0,0],[6000,4000],[6100,0],[0,4001],[-1,10],[3500],['3500',0]] as $invalid) {
    try { PendingRefundCases::splitPlan([6000,4000],$invalid); }
    catch (DomainException) { continue; }
    throw new RuntimeException('Invalid allocation accepted');
}

require_once dirname(__DIR__).'/src/Domain/PendingRefundCasePolicy.php';
$policy=\Prisma\Sif\Domain\PendingRefundCasePolicy::class;
if ($policy::project('FISCAL_REVIEW',0,0,0,0)['unresolved']!==true) throw new RuntimeException('Fiscal review must stay open');
try { $policy::project('FISCAL_REVIEW',100,0,0,0); throw new RuntimeException('Money in fiscal-only case'); }
catch (DomainException) {}
$display=['cancellation_date'=>'2026-12-15','cancelled_edition'=>'E-1','reason'=>'Anul·lació','fiscal_status'=>'PENDING_REVIEW'];
if (!PendingRefundCases::validCourseCancellationDisplay($display)) throw new RuntimeException('Cancellation metadata');
if (PendingRefundCases::validCourseCancellationDisplay(['cancellation_date'=>'2026-02-31']+$display)) throw new RuntimeException('Invalid cancellation date');

if (!PendingRefundCases::hasAgreementReference('Acord acreditat: A-1 · Justificació: acceptació documentada')
    || PendingRefundCases::hasAgreementReference('Acord acreditat:  · Justificació: motiu')
    || PendingRefundCases::hasAgreementReference('Acord acreditat: A-1 · Justificació: ')) throw new RuntimeException('Agreement reference and reason required');

// Receipt ceiling must be the current authorization, not the held amount.
$row=['state'=>'AUTHORIZED','version'=>2,'authorized_cents'=>3500,'confirmed_cents'=>0,'reserved_cents'=>10000];
PendingRefundCases::assertOpenReceiptContext($row,['version'=>2,'cents'=>3500]);
foreach ([['version'=>2,'cents'=>3501],['version'=>2,'cents'=>10000],['version'=>1,'cents'=>3500]] as $cmd) {
    try { PendingRefundCases::assertOpenReceiptContext($row,$cmd); }
    catch (DomainException) { continue; }
    throw new RuntimeException('Invalid receipt admitted');
}
