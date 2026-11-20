<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/ManualInvoiceDraftPreview.php';
require dirname(__DIR__) . '/app/ManualInvoiceWorkspaceAccess.php';

function check(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException('FAILED ' . $label);
}
function invalid(callable $cb, string $label): void {
    try { $cb(); } catch (InvalidArgumentException $error) {
        check($error->getCode() === 422, $label . ' status');
        return;
    }
    throw new RuntimeException('FAILED missing rejection ' . $label);
}
$draft = [
    'billing' => [
        'name'=>'Escola de Prova','nif'=>'B12345678','address'=>'Carrer de prova, 1',
        'cp'=>'08005','city'=>'Barcelona','province'=>'Barcelona',
        'country'=>'ES','id_type'=>'NIF','id_country'=>'',
    ],
    'contact'=>['name'=>'Prova','surname'=>'Contacte','email'=>'proves@example.org'],
    'entity_id'=>1,
    'operation'=>['kind'=>'INDEPENDENT','reference'=>'Formació de centre docent',
        'date'=>'2026-11-15','completed'=>true],
    'lines'=>[['concept'=>'Formació','detail'=>'',
        'quantity'=>'1.00','unit_price'=>'80.00','tax'=>'EXEMPT_E1']],
    'receipt'=>['mode'=>'NONE','bank'=>'','reference'=>'','date'=>'','amount'=>''],
    'send_preference'=>'ASK_AFTER_READY',
];
$payload = ['action'=>'PREVIEW','draft'=>$draft];
$p = ManualInvoiceDraftPreview::build($payload);
check($p['totals']['total']==='80.00','total E1');
check($p['totals']['iva_amount']==='0.00','iva E1');
check($p['lines'][0]['tax']==='EXEMPT_E1','exemption');
check($p['can_issue_invoice']===false && $p['invoice_number']===null
    && $p['fiscal_document_created']===false,'no fiscal effects');
check($p['contact']['email']==='proves@example.org','contact separate');
check(!ManualInvoiceWorkspaceAccess::hasRole(['3','5'],'1|2'),'denied ACL');
check(ManualInvoiceWorkspaceAccess::hasRole(['3','5'],'2|5'),'granted ACL');

$noService=$payload;
$noService['draft']['operation']['completed']=false;
invalid(static fn()=>ManualInvoiceDraftPreview::build($noService),'unpaid service not completed');
$noDate=$payload;
$noDate['draft']['operation']['date']='';
invalid(static fn()=>ManualInvoiceDraftPreview::build($noDate),'unpaid operation date mandatory');
$futureDate=$payload;
$futureDate['draft']['operation']['date']='2099-01-01';
invalid(static fn()=>ManualInvoiceDraftPreview::build($futureDate),'future fiscal operation date');
$badDate=$payload;
$badDate['draft']['operation']['date']='2026-02-30';
invalid(static fn()=>ManualInvoiceDraftPreview::build($badDate),'invalid calendar date');
$longAddress=$payload;
$longAddress['draft']['billing']['address']=str_repeat('A',151);
invalid(static fn()=>ManualInvoiceDraftPreview::build($longAddress),
    'manual entity address limit before fiscal issuance');
$maxAddress=$payload;
$maxAddress['draft']['billing']['address']=str_repeat('A',150);
check(ManualInvoiceDraftPreview::build($maxAddress)['billing']['address']===
    str_repeat('A',150),'billing address 150 accepted');
$longConcept=$payload;
$longConcept['draft']['lines'][0]['concept']=str_repeat('C',181);
invalid(static fn()=>ManualInvoiceDraftPreview::build($longConcept),
    'SIF CONCEPTE maximum 180 characters');
$maxConcept=$payload;
$maxConcept['draft']['lines'][0]['concept']=str_repeat('C',180);
check(ManualInvoiceDraftPreview::build($maxConcept)['lines'][0]['concept']===
    str_repeat('C',180),'CONCEPTE 180 accepted');
$detailSeparate=$payload;
$detailSeparate['draft']['lines'][0]['detail']=str_repeat('D',500);
$p=ManualInvoiceDraftPreview::build($detailSeparate);
check($p['lines'][0]['concept']==='Formació'
    && $p['lines'][0]['detail']===str_repeat('D',500),
    'DETALL persists separately, not joined into short concept');
$unperformedWithDate=$payload;
$unperformedWithDate['draft']['operation']['completed']=false;
invalid(static fn()=>ManualInvoiceDraftPreview::build($unperformedWithDate),
    'unperformed service cannot claim service operation date');
$advancePreview=$payload;
$advancePreview['draft']['operation']['completed']=false;
$advancePreview['draft']['operation']['date']='';
$advancePreview['draft']['receipt']=[
    'mode'=>'BANK_DECLARED','bank'=>'BBVA',
    'reference'=>'ADVANCE-2026-001','date'=>'2026-11-15',
    'amount'=>'80.00',
];
check(ManualInvoiceDraftPreview::build($advancePreview)['receipt']['verified_by_sif']===false,
    'advance declared bank date is not yet bank attestation');
$missingReason=$payload;
$missingReason['draft']['operation']['reference']='';
invalid(static fn()=>ManualInvoiceDraftPreview::build($missingReason),'mandatory manual invoice reason');

$withVat=$payload;
$withVat['draft']['lines'][]=[
    'concept'=>'Material','detail'=>'','quantity'=>'1.00',
    'unit_price'=>'100.00','tax'=>'IVA_21',
];
$p=ManualInvoiceDraftPreview::build($withVat);
check($p['totals']['total']==='201.00','mixed total');
check($p['totals']['iva_amount']==='21.00','mixed IVA');
check(count($p['totals']['breakdown'])===2,'tax breakdown');
check($p['can_issue_invoice']===false,'mixed not issued');

$fraction=$payload;
$fraction['draft']['lines'][0]['unit_price']='1.01';
$fraction['draft']['lines'][0]['quantity']='1.10';
invalid(static fn()=>ManualInvoiceDraftPreview::build($fraction),'subcent');
$wrongNif=$payload;
$wrongNif['draft']['billing']['nif']='short';
invalid(static fn()=>ManualInvoiceDraftPreview::build($wrongNif),'invalid NIF');
$extra=$payload;
$extra['draft']['payment_registered']=true;
invalid(static fn()=>ManualInvoiceDraftPreview::build($extra),'forbidden field');
$wrongAction=$payload;
$wrongAction['action']='ISSUE';
invalid(static fn()=>ManualInvoiceDraftPreview::build($wrongAction),'no issue from preview');
$transfer=$payload;
$transfer['draft']['receipt']=[
    'mode'=>'BANK_DECLARED','bank'=>'BBVA',
    'reference'=>'REF-BANC-2026-123','date'=>'2026-11-15','amount'=>'80.00',
];
$p=ManualInvoiceDraftPreview::build($transfer);
check($p['receipt']['verified_by_sif']===false
    && $p['money_registered']===false,'bank declaration not charge');

echo "manual invoice preview: policy checks PASS\n";
