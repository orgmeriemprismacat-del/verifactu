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
$noService['draft']['operation']['date']='';
$draftOnly=ManualInvoiceDraftPreview::build($noService);
if($draftOnly['operation']['completed']!==false||$draftOnly['operation']['date']!==''||$draftOnly['status']!=='DRAFT_PREVIEW_ONLY')throw new RuntimeException('Unperformed service must remain draft-only');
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

// A pack-style line layout is also available for independent invoices;
// the linked pack itself must still use its authoritative issuer.
$discounted=$payload;
$discounted['draft']['lines']=[
    ['concept'=>'Formació A','detail'=>"Primera línia\r\nSegona línia",'quantity'=>'1.00','unit_price'=>'120.00','tax'=>'EXEMPT_E1','kind'=>'CONCEPT'],
    ['concept'=>'Formació B','detail'=>'','quantity'=>'1.00','unit_price'=>'100.00','tax'=>'EXEMPT_E1','kind'=>'CONCEPT'],
    ['concept'=>'Descompte','detail'=>'','quantity'=>'1.00','unit_price'=>'20.00','tax'=>'EXEMPT_E1','kind'=>'DISCOUNT'],
];
$p=ManualInvoiceDraftPreview::build($discounted);
check($p['totals']['gross']==='220.00' && $p['totals']['discount']==='20.00'
    && $p['totals']['total']==='200.00','signed discount and gross');
check($p['lines'][0]['detail']==="Primera línia\nSegona línia",'normalize multiline detail');
foreach (['unit_price'=>'220.00','quantity'=>'2.00','tax'=>'IVA_21','kind'=>null] as $key=>$value) {
    $bad=$discounted;$bad['draft']['lines'][2][$key]=$value;
    invalid(static fn()=>ManualInvoiceDraftPreview::build($bad),'reject discount '.$key);
}
$bad=$discounted;$bad['draft']['lines'][0]['detail']="Malformed\x00detail";
invalid(static fn()=>ManualInvoiceDraftPreview::build($bad),'reject control characters');
$bad=$discounted;$bad['draft']['operation']['kind']='PACK';
invalid(static fn()=>ManualInvoiceDraftPreview::build($bad),'linked discount not manually invented');
$bad=$discounted;$bad['draft']['lines'][2]['unit_price']='-20.00';
invalid(static fn()=>ManualInvoiceDraftPreview::build($bad),'reject negative entered amount');

foreach (['CONTACT','GESTIO'] as $destination) {
    $selected=$payload;
    $selected['draft']['send_preference']=$destination;
    check(ManualInvoiceDraftPreview::build($selected)['send_preference']===$destination,
        'primary destination '.$destination);
}
$selected=$payload;
$selected['draft']['send_preference']='arbitrary@example.org';
invalid(static fn()=>ManualInvoiceDraftPreview::build($selected),'reject arbitrary mail address');

$withNotes=$transfer;
$withNotes['draft']['receipt']['notes']="Avís intern\r\nSegona línia";
check(ManualInvoiceDraftPreview::build($withNotes)['receipt']['notes']==="Avís intern\nSegona línia",'internal payment notes normalized');
$badNotes=$withNotes;$badNotes['draft']['receipt']['notes']=str_repeat('x',501);
invalid(static fn()=>ManualInvoiceDraftPreview::build($badNotes),'note length');
$badNotes=$withNotes;$badNotes['draft']['receipt']['notes']="No\x00";
invalid(static fn()=>ManualInvoiceDraftPreview::build($badNotes),'note control');
$badNotes=$payload;$badNotes['draft']['receipt']['notes']='No movement';
invalid(static fn()=>ManualInvoiceDraftPreview::build($badNotes),'no notes without movement');
echo "manual invoice preview: policy checks PASS\n";
