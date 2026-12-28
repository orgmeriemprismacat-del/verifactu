<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\ManualWorkspaceInvoiceMail as Mail;
use Prisma\Sif\Service\BeforePaymentInvoiceMailTemplate as Template;
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
function reject(callable $f,string $label):void{try{$f();}catch(\Prisma\Sif\Exception\SifException){return;}throw new RuntimeException($label);}
$uuid='12345678-1234-4234-8234-123456789abc';
$p=['billing'=>['email'=>'fiscal@example.test'],'lines'=>[['concept'=>'Curs & aula','detail'=>'Realitzat per: Anna; Pere. Període del curs: 2027-01-12 a 2027-03-12.','total'=>'450.00']],'totals'=>['total'=>'450.00']];
$f=['invoice'=>['uuid_factura'=>$uuid,'num_visible'=>'A2026/125','type'=>'F1','invoice_status'=>'ISSUED','payment_status'=>'PENDING'],'record'=>['hash'=>str_repeat('a',64)],'payload'=>$p];
$pv=['billing'=>$p['billing'],'lines'=>$p['lines'],'total'=>'450.00'];
$d=Mail::draftPreviews($p['billing'],$p['lines'],'450.00','Factura','v5');
$paid=Mail::draftPreviews($p['billing'],$p['lines'],'450.00');
$old=Mail::draftPreviews($p['billing'],$p['lines'],'450.00','Factura','v1');
$choice=fn(array $draft)=>['destination'=>'CONTACT','fingerprint'=>$draft['CONTACT']['fingerprint']];
foreach([$d,$old] as $draft)check(Mail::confirmSelection($pv,$choice($draft),'Factura','before')['recipient_hash']===hash('sha256','fiscal@example.test'),'before selection + old recovery');
foreach([$paid,$old] as $draft)check(Mail::confirmSelection($pv,$choice($draft))['recipient_hash']===hash('sha256','fiscal@example.test'),'linked selection + old recovery');
reject(fn()=>Mail::confirmSelection($pv,$choice($d)),'paid owner cannot use before-payment fingerprint');
reject(fn()=>Mail::confirmSelection($pv,$choice($paid),'Factura','before'),'unpaid owner cannot use paid fingerprint');
check(str_contains($d['CONTACT']['html'],'Pagar amb targeta')&&!str_contains($d['CONTACT']['html'],'href="https://pay'),'draft is never a live invitation');
check(str_contains($paid['CONTACT']['html'],'Participants')&&!str_contains($paid['CONTACT']['html'],'Opcions de pagament'),'settled variants use the common template without payment request');
$base=Mail::render($f,'CONTACT','v5');
check(!str_contains($base['html'],'#ip1.'),'reserved identity has no bearer');
$url='https://pay-dev.prisma.cat/factura/#ip1.'.str_repeat('b',32).'.1.'.str_repeat('c',64);
$scope=['uuid_factura'=>$uuid,'fiscal_document'=>$uuid,'state'=>'ACTIVE','eligible'=>true,'shared_invoice_count'=>0,'pending_cents'=>20000,'url'=>$url];
check(Mail::verifiedLinkPresentation($scope,$uuid,45000)===['ready'=>true,'pending'=>'200.00','url'=>$url],'canonical scope determines exact pending amount');
foreach(['PACK','GRUP'] as $kind){
    $single=array_replace($scope,['shared_invoice_count'=>1,'kind'=>$kind]);
    check(Mail::verifiedLinkPresentation($single,$uuid,45000)===['ready'=>true,'pending'=>'200.00','url'=>$url],'single shared fiscal document may carry its own verified link');
    check(Mail::verifiedLinkPresentation(array_replace($single,['partial_coverage'=>true]),$uuid,45000)===null,'uncovered family cannot carry a single-document invitation');
}
foreach([['shared_invoice_count'=>1],['state'=>'PENDING'],['state'=>'REVOKED'],['eligible'=>false],['review_required'=>true],['fiscal_document'=>'different'],['shared_invoice_count'=>2],['pending_cents'=>0],['pending_cents'=>45001],['url'=>null]] as $bad)
    check(Mail::verifiedLinkPresentation(array_replace($scope,$bad),$uuid,45000)===null,'untrusted or mismatched scope cannot supply invitation');
$live=Mail::deliveryRender($f,$base,'200.00',$url);
check($live['subject']==='Factura A2026/125 · PrisMa'&&str_contains($live['html'],'href="'.$url.'"')&&str_contains($live['text'],'200,00 €'),'same invoice mail PDF and authorised link');
check(str_contains($live['html'],'Factura_A2026_125.pdf')&&!str_contains($live['html'],'Pendent d’emissió'),'real attachment identity');
check(str_contains($live['text'],'Transferència o ingrés bancari'),'bank fallback remains visible');
check(!str_contains(Mail::render($f,'COPY','v5')['html'],'Opcions de pagament'),'internal copy is fiscal-only');
$f['invoice']['payment_status']='PAID';
$settled=Mail::deliveryRender($f,$base,'200.00',$url);
check(!str_contains($settled['html'],'Opcions de pagament')&&!str_contains($settled['text'],$url),'settlement before SMTP suppresses payment invitation');
$f['invoice']['payment_status']='PARTIAL';
$transfer=Mail::deliveryRender($f,$base,'200.00',null);
check(str_contains($transfer['text'],'200,00 €')&&!str_contains($transfer['html'],'href="https://pay')&&str_contains($transfer['text'],'Transferència'),'only verified balance, no fabricated URL');
$neutral=Mail::deliveryRender($f,$base,null,null);
check(!str_contains($neutral['html'],'Opcions de pagament'),'uncertain payment custody is neutral');
$f['invoice']['type']='R1';$f['payload']['totals']['total']='-450.00';
$f['payload']['lines'][0]['total']='-450.00';
$rect=Mail::render($f,'CONTACT','v6');
check(str_contains($rect['subject'],'Factura rectificativa')&&str_contains($rect['html'],'Factura rectificativa')&&!str_contains($rect['html'],'Opcions de pagament'),'corrective invoice not a payment request');
$multi=Template::formation($p,'A2026/125, A2026/126','200.00',$url,false,'factura.pdf','Factures de formació','Factures',true,['Factura_A2026_125.pdf','Factura_A2026_126.pdf']);
check(str_contains($multi['html'],'Factura_A2026_125.pdf')&&str_contains($multi['html'],'Factura_A2026_126.pdf')&&str_contains($multi['html'],'href="'.$url.'"'),'shared invitation displays exact multiple PDF names');
echo "PASS UC004 integrated payment presentation, old choices, linked drafts, paid/partial/corrective/archive and shared attachment policies\n";

