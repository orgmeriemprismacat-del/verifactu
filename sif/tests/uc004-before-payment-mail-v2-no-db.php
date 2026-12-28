<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\ManualWorkspaceInvoiceMail as Mail;
function check(bool $ok):void{if(!$ok)throw new RuntimeException('check failed');}
$p=['billing'=>['email'=>'contact@example.test'],'lines'=>[['concept'=>'Curs & formació','detail'=>"Realitzat per: Anna, Pol i Marta.\nNota interna que no s’envia",'total'=>'150.00']],'totals'=>['total'=>'150.00']];
$prepared=['payload'=>$p,'fingerprint'=>str_repeat('a',64)];
$d=Mail::directDrafts($prepared);
check(str_contains($d['CONTACT']['text'],'Anna, Pol i Marta')&&str_contains($d['CONTACT']['html'],'Factura de formació'));
check(!str_contains($d['CONTACT']['text'],'Nota interna'));
check(str_contains($d['CONTACT']['html'],'Curs &amp; formació'));
check(str_contains($d['CONTACT']['text'],'ES30 2100 4279 21 2200080678'));
check(str_contains($d['CONTACT']['text'],'ES04 0182 5117 00 0201534816'));
check(str_contains($d['CONTACT']['text'],'Departament de Formació'));
check(str_contains($d['CONTACT']['text'],'Enllaç segur si està autoritzat')&&!str_contains($d['CONTACT']['html'],'href="https://pay'));
check(!str_contains($d['CONTACT']['html'],'sis.redsys'));
$f=['invoice'=>['uuid_factura'=>'12345678-1234-4234-8234-123456789abc','num_visible'=>'A/2026/001','invoice_status'=>'ISSUED','type'=>'F1'],'record'=>['hash'=>str_repeat('a',64)],'payload'=>$p];
$v2=Mail::render($f,'CONTACT','v2');$v1=Mail::render($f,'CONTACT');
check(str_contains($v2['text'],'Realitzat per: Anna, Pol i Marta.')&&str_contains($v2['text'],'encara no està disponible'));
check(str_contains($v2['text'],'Factura A/2026/001')&&!str_contains($v2['text'],'Pendent d’emissió'));
check(!str_contains($v1['text'],'CaixaBank'));
check(Mail::render($f,'COPY','v2')['text']===$v2['text']);
$pv=['billing'=>$p['billing'],'lines'=>$p['lines'],'total'=>'150.00'];
foreach(['v1','v2','v3','v4','v5'] as $version){
  $draft=Mail::draftPreviews($p['billing'],$p['lines'],'150.00','Factura',$version);
  $choice=['destination'=>'CONTACT','fingerprint'=>$draft['CONTACT']['fingerprint']];
  check(Mail::confirmSelection($pv,$choice,'Factura',$version)['recipient_hash']===hash('sha256','contact@example.test'));
}
check(Mail::directDrafts($prepared)===$d);
echo "UC004 v1–v5 mail: PASS\n";
