<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
require_once __DIR__.'/../src/Exception/SifException.php';
require __DIR__.'/../src/Service/ManualWorkspaceInvoiceMail.php';
require __DIR__.'/../src/Service/Uc023FiscalApprovalProposal.php';
use Prisma\Sif\Service\ManualWorkspaceInvoiceMail as Mail;
function check(bool $ok):void{if(!$ok)throw new RuntimeException('check failed');}
function reject(callable $f):void{try{$f();}catch(\Prisma\Sif\Exception\SifException){return;}throw new RuntimeException('expected rejection');}
$f=['invoice'=>['uuid_factura'=>'12345678-1234-4234-8234-123456789abc','num_visible'=>'A/2026/001','invoice_status'=>'ISSUED','type'=>'F1'],
    'record'=>['hash'=>str_repeat('a',64)],'payload'=>['billing'=>['email'=>'responsable@example.org'],
    'totals'=>['total'=>'95.00'],'lines'=>[['concept'=>'Curs','total'=>'120.00'],['concept'=>'Descompte','total'=>'-25.00']]]];
$g=Mail::render($f,'GESTIO');$c=Mail::render($f,'CONTACT');$a=Mail::render($f,'COPY');
check($g['to']===Mail::GESTIO&&$c['to']==='responsable@example.org'&&$a['to']===Mail::ARCHIVE);
check($g['subject']===$a['subject']&&$c['text']===$a['text']&&str_contains($a['text'],'Descompte · -25.00'));
check(!str_contains($g['text'],'cobrament registrat'));
$f['invoice']['type']='R4';check(str_contains(Mail::render($f,'GESTIO')['subject'],'rectificativa'));
$f['payload']['billing']['email']="invalid@example.org\r\n";
reject(fn()=>Mail::render($f,'CONTACT'));
$f['payload']['lines'][0]['total']='120.001';reject(fn()=>Mail::render($f,'GESTIO'));
check(Mail::TERMINAL_RELEASED===false);
echo "manual linked mail preview and recipient policies: PASS\n";

$draft=\Prisma\Sif\Service\ManualWorkspaceInvoiceMail::draftPreviews(['email'=>'contact@example.test'],
    [['concept'=>'Curs','total'=>'95.00']],'95.00');
if($draft['copy']!=='resguard.gestio@formacio.prisma.cat'||$draft['CONTACT']['to']!=='contact@example.test'
    ||!str_contains($draft['GESTIO']['subject'],'Pendent d’emissió'))throw new RuntimeException('Draft mail mismatch');
$unknown=\Prisma\Sif\Service\ManualWorkspaceInvoiceMail::draftPreviews(['email'=>"contact@example.test\nBcc: other@example.test"],
    [['concept'=>'Curs','total'=>'95.00']],'95.00');
if(isset($unknown['CONTACT']))throw new RuntimeException('Unsafe draft mail recipient');
if(\Prisma\Sif\Service\Uc023FiscalApprovalProposal::verifiedContact('  RESPONSABLE@EXAMPLE.TEST ')!=='responsable@example.test'
    ||\Prisma\Sif\Service\Uc023FiscalApprovalProposal::verifiedContact("responsable@example.test\n")!==null
    ||\Prisma\Sif\Service\Uc023FiscalApprovalProposal::verifiedContact('gestio@prisma.cat')!==null)
    throw new RuntimeException('Verified contact validation');
echo "PASS invoice mail draft and contact\n";

$detail=Mail::withCoursePeriod('Curs de prova','2026-12-01 08:00:00','2027-01-02');
check(str_ends_with($detail,'2026-12-01 a 2027-01-02.'));
check(Mail::withCoursePeriod('Original','2026-02-30','2026-03-01')==='Original');
$lines=Mail::previewLines([['source_type'=>'INSCRIPCIO','total'=>'110.00'],['source_type'=>'DESCOMPTE','discount_text'=>'Promoció','total'=>'-15.00']],['concept'=>'Curs','detail'=>$detail]);
$pv=['billing'=>['email'=>'contact@example.test'],'lines'=>$lines,'total'=>'95.00'];
$d=Mail::draftPreviews($pv['billing'],$lines,'95.00');
check(str_contains($d['CONTACT']['text'],'Del 01/12/2026 al 02/01/2027'));
check(str_contains($d['CONTACT']['text'],'Concepte: Promoció')&&str_contains($d['CONTACT']['text'],'Import de la línia: -15,00 €'));
$choice=['destination'=>'CONTACT','fingerprint'=>$d['CONTACT']['fingerprint']];
check(Mail::confirmSelection($pv,$choice)['recipient_hash']===hash('sha256','contact@example.test'));
$bad=$choice;$bad['fingerprint']=str_repeat('0',64);reject(fn()=>Mail::confirmSelection($pv,$bad));
$pv['billing']['email']='other@example.test';reject(fn()=>Mail::confirmSelection($pv,$choice));
echo "PASS bound invoice mail preference and frozen dates\n";

$bound=Mail::confirmSelection(['billing'=>['email'=>'contact@example.test'],'lines'=>[['concept'=>'Curs','total'=>'95.00']],'total'=>'95.00'],['destination'=>'CONTACT','fingerprint'=>$draft['CONTACT']['fingerprint']]);
check(Mail::sameSelection(array_reverse($bound,true),$bound));
check(!Mail::sameSelection(array_replace($bound,['recipient_hash'=>str_repeat('f',64)]),$bound));
echo "PASS durable mail JSON normalization\n";

$rect=['billing'=>['email'=>'old-recipient@example.test'],'lines'=>[['concept'=>'Rectificació','total'=>'-95.00']],'totals'=>['total'=>'-95.00']];
$rv=Mail::rectificationMailPreview($rect,['billing'=>['nif'=>'OTHER']]);
$rd=Mail::draftPreviews($rv['billing'],$rv['lines'],$rv['total'],'Factura rectificativa');
check(!isset($rd['CONTACT'])&&str_contains($rd['GESTIO']['subject'],'Factura rectificativa'));
$selection=['destination'=>'GESTIO','fingerprint'=>$rd['GESTIO']['fingerprint']];
check(Mail::confirmSelection($rv,$selection,'Factura rectificativa')['recipient_hash']===hash('sha256',Mail::GESTIO));
reject(fn()=>Mail::confirmSelection($rv,$selection));
$rv=Mail::rectificationMailPreview($rect,['billing'=>['email'=>'different@example.test']]);
check(!isset($rv['billing']['email']));
$rv=Mail::rectificationMailPreview($rect,['billing'=>['email'=>'old-recipient@example.test']]);
check(isset($rv['billing']['email']));
$rv=Mail::rectificationMailPreview($rect,['amount'=>'-95.00']);
check(isset($rv['billing']['email']));
echo "PASS rectification-specific preview and non-inherited corrected recipient\n";
