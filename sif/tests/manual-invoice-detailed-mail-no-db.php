<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Service/OriginalPaymentMailTemplate.php';
require_once __DIR__.'/../src/Service/BeforePaymentInvoiceMailTemplate.php';
use Prisma\Sif\Service\BeforePaymentInvoiceMailTemplate as Mail;
function check(bool $ok,string $what):void {if(!$ok)throw new RuntimeException($what);}
$p=['billing'=>['name'=>'Exemple'], 'lines'=>[
    ['concept'=>'Formació <exemple>','total'=>'100.00','detail'=>'Realitzat per: Anna; Joan. Període del curs: 2027-01-11 a 2027-02-02.'],
    ['concept'=>'Descompte','total'=>'-10.00']
],'totals'=>['total'=>'90.00']];
$draft=Mail::formation($p,'Pendent d’emissió','90.00',null,true,'Factura.pdf','Factura de formació','Factura',true,[],false,false,true);
check(str_contains($draft['html'],'Dades de la factura')&&!str_contains($draft['html'],'>Factura de formació</td>')&&!str_contains($draft['html'],'>PrisMa</td>'),'No double header');
check(str_contains($draft['html'],'Formació &lt;exemple&gt;')&&str_contains($draft['html'],'-10,00 €'),'Escaped concept and discount');
check(str_contains($draft['html'],'11/01/2027')&&str_contains($draft['html'],'Participants'),'Dates and participants');
check(str_contains($draft['html'],'Import total de la factura')&&str_contains($draft['html'],'Import pendent de pagament'),'Total and pending distinct');
check(str_contains($draft['html'],'Departament de Gestió')&&str_contains($draft['html'],'PDF definitiu després de l’emissió'),'Signature and draft attachment');
check(!str_contains($draft['html'],'href="https://pay'),'No live draft link');
$paid=Mail::formation($p,'A2026/1',null,null,false,'Factura_A2026_1.pdf','Factura de formació','Factura',true,[],false,false,true,true);
check(str_contains($paid['html'],'Factura cobrada')&&str_contains($paid['html'],'Document adjunt')&&!str_contains($paid['html'],'Opcions de pagament'),'Paid and no duplicate payment');
$partial=Mail::formation($p,'A2026/1','30.00',null,false,'Factura_A2026_1.pdf','Factura de formació','Factura',true,[],false,false,true);
check(str_contains($partial['html'],'90,00 €')&&str_contains($partial['html'],'30,00 €'),'Partial balance distinct from fiscal total');
try{Mail::formation($p,'A2026/1','30.00','https://invalid.example/',false,'Factura.pdf','Factura','Factura',true,[],false,false,true);throw new RuntimeException('Invalid payment URL accepted');}catch(InvalidArgumentException){}
$rect=Mail::formation($p,'R2026/1',null,null,false,'Factura.pdf','Factura rectificativa','Factura rectificativa',true,[],false,false,true);
check(str_contains($rect['subject'],'Factura rectificativa')&&!str_contains($rect['html'],'Opcions de pagament'),'Rectification');
echo "PASS manual invoice detailed mail: layout, escaping, dates, attachments, paid/partial, safe URL and rectification\n";
require_once __DIR__.'/../src/Exception/SifException.php';
require_once __DIR__.'/../src/Service/ManualWorkspaceInvoiceMail.php';
$p['billing']['email']='participant@example.test';
$preview=['billing'=>$p['billing'],'lines'=>$p['lines'],'total'=>'90.00'];
foreach(['linked'=>['v9','v6'],'before'=>['v10','v5']] as $mode=>$versions){
    foreach($versions as $version){
        $m=\Prisma\Sif\Service\ManualWorkspaceInvoiceMail::draftPreviews($p['billing'],$p['lines'],'90.00','Factura',$version);
        $choice=['destination'=>'CONTACT','fingerprint'=>$m['CONTACT']['fingerprint']];
        $confirmed=\Prisma\Sif\Service\ManualWorkspaceInvoiceMail::confirmSelection($preview,$choice,'Factura',$mode);
        check($confirmed['recipient_hash']===hash('sha256','participant@example.test'),'Versioned confirmed mail identity');
    }
}
echo "PASS v9/v10 and existing v5/v6 confirmed draft fingerprints\n";

$external=\Prisma\Sif\Service\ManualWorkspaceInvoiceMail::class;
check($external::EXTERNAL_TPV_TEMPLATE==='v9','New external receipts use detailed template');
check($external::externalTpvTemplateVersion([])==='v6','Legacy receipt replay preserves v6 outbox identity');
check($external::externalTpvTemplateVersion(['template_version'=>'v9'])==='v9','Pinned new receipt identity');
try{$external::externalTpvTemplateVersion(['template_version'=>null]);throw new RuntimeException('Invalid version accepted');}catch(\Prisma\Sif\Exception\SifException){}
$externalDraft=$external::draftPreviews($p['billing'],$p['lines'],'90.00','Factura',$external::EXTERNAL_TPV_TEMPLATE);
check(str_contains($externalDraft['CONTACT']['html'],'Dades de la factura')&&!str_contains($externalDraft['CONTACT']['html'],'>Factura de formació</td>'),'External TPV mail uses the agreed detailed layout');
echo "PASS external TPV version pin, legacy replay and new mail template\n";

require_once __DIR__.'/../src/Service/ManualIndependentInvoiceNotice.php';
require_once __DIR__.'/../src/Service/ManualIndependentInvoiceResguardMailComposer.php';
$independent=\Prisma\Sif\Service\ManualIndependentInvoiceResguardMailComposer::class;
$p['lines'][0]['detail']='Detall lliure acreditat <exemple>';
$sample=$independent::draftPreviews($p,'Formació',true);
check($sample['template_version']==='v4','Independent current template marker');
check(\Prisma\Sif\Service\ManualIndependentInvoiceNotice::LEGACY_DETAILED_OPTIONAL_VERSION==='v3','Existing independent v3 retained');
check(str_contains($sample['CONTACT']['html'],'data-prisma-section="invoice-data"')&&str_contains($sample['CONTACT']['html'],'Detall lliure acreditat &lt;exemple&gt;'),'Independent detailed card and escaped detail');
check(str_contains($sample['CONTACT']['html'],'Departament de Gestió')&&str_contains($sample['CONTACT']['html'],'PDF definitiu després de l’emissió'),'Independent draft signature and attachment');
$independentSent=Mail::formation($p,'A2026/1',null,null,false,'Factura_A2026_1.pdf','Factura','Factura',false,[],false,false,true,true,true);
check(str_contains($independentSent['html'],'data-prisma-section="invoice-data"')&&str_contains($independentSent['html'],'Factura cobrada')&&str_contains($independentSent['html'],'Document adjunt')&&!str_contains($independentSent['html'],'Opcions de pagament'),'Independent v4 delivered paid template');
$legacyIndependent=Mail::formation($p,'A2026/1',null,null,false,'Factura_A2026_1.pdf','Factura','Factura',false,[],false,false,true,true);
check(!str_contains($legacyIndependent['html'],'data-prisma-section')&&!str_contains($legacyIndependent['html'],'Detall lliure acreditat'),'Independent v3 preserved');
echo "PASS independent v4 sample and delivered layout, legacy v3 preserved\n";
