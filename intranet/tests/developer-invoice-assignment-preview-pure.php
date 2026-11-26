<?php
declare(strict_types=1);
require __DIR__.'/../app/DeveloperInvoiceAssignmentPreview.php';
require __DIR__.'/../app/DeveloperInvoiceAssignmentAccess.php';
function check(bool $ok): void { if (!$ok) throw new RuntimeException('Assertion failed'); }
function rejected(callable $f): void { try {$f();} catch (InvalidArgumentException) {return;} throw new RuntimeException('Expected rejection'); }
check(DeveloperInvoiceAssignmentPreview::cents('123,45')===12345);
check(DeveloperInvoiceAssignmentPreview::cents('0.01')===1);
foreach (['1.999','-1','1e2','999999999','0,000'] as $x) rejected(fn()=>DeveloperInvoiceAssignmentPreview::cents($x));
$r=DeveloperInvoiceAssignmentPreview::rows(['10','20',''],['1.01','2.02','']);
check($r===[10=>101,20=>202]);
check(DeveloperInvoiceAssignmentPreview::totals($r,400)===['proposed'=>303,'difference'=>97,'eligible'=>false,'state'=>'REVIEW_ONLY']);
rejected(fn()=>DeveloperInvoiceAssignmentPreview::totals($r,302));
rejected(fn()=>DeveloperInvoiceAssignmentPreview::rows(['10','10'],['1','2']));
rejected(fn()=>DeveloperInvoiceAssignmentPreview::rows(['10'],['0']));
rejected(fn()=>DeveloperInvoiceAssignmentPreview::rows(['2147483648'],['1']));
check(DeveloperInvoiceAssignmentAccess::permitted('meriem_developer',['42'],'42','42','42'));
check(!DeveloperInvoiceAssignmentAccess::permitted('other',['42'],'42','42','42'));
check(!DeveloperInvoiceAssignmentAccess::permitted('meriem_developer',['1'],'42','42','42'));
check(!DeveloperInvoiceAssignmentAccess::permitted('meriem_developer',['42'],'42','42|1','42'));
check(!DeveloperInvoiceAssignmentAccess::permitted('meriem_developer',['42'],'42','42','1'));
echo "Developer assignment pure: PASS\n";
