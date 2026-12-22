<?php
declare(strict_types=1);
require __DIR__.'/../src/Exception/SifException.php';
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
