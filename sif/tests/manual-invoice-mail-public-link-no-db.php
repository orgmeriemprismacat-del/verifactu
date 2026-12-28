<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\ManualWorkspaceIndependentInvoiceBuilder as Builder;
use Prisma\Sif\Service\ManualIndependentTpvService as Tpv;
use Prisma\Sif\Service\BeforePaymentInvoiceMailTemplate as Mail;
use Prisma\Sif\Service\ManualWorkspaceInvoiceMail as WorkspaceMail;
use Prisma\Sif\Service\ManualIndependentInvoiceNotice as Notice;
use Prisma\Sif\Exception\SifException;
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
function reject(callable $f,string $label):void{try{$f();}catch(SifException|InvalidArgumentException){return;}throw new RuntimeException($label);}
$saved=['name'=>' Entitat de prova ','nif'=>'12345678Z','address'=>'Carrera 1 ','cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES','id_type'=>'NIF','id_country'=>'ES'];
$submitted=array_map('trim',$saved);$submitted['id_country']='';
check(Builder::confirmedBilling($saved,array_reverse($submitted,true))===$submitted,'legacy trim, order, ES NIF');
foreach(['name'=>'Other','nif'=>'12345678A','province'=>'Girona','cp'=>'17001','address'=>'Different','id_country'=>'FR'] as $k=>$v)
    reject(fn()=>Builder::confirmedBilling($saved,array_replace($submitted,[$k=>$v])),'changed '.$k);
$legacy=$saved;$legacy['province']='';
check(Builder::confirmedBilling($legacy,$submitted)['province']==='Barcelona','operator declared legacy province');
reject(fn()=>Builder::confirmedBilling($legacy,array_replace($submitted,['province'=>'<wrong>'])),'invalid province');
$key=str_repeat('t',32);$now=1800000000;$id='12345678123442348234123456789abc';
foreach(['mi1','mi2'] as $kind){
    $body=$kind.'.'.$id.'.'.($now+300);$token=$body.'.'.hash_hmac('sha256',$body,$key);
    check(Tpv::verifyPublicToken($token,$key,$now)===['kind'=>$kind,'uuid'=>'12345678-1234-4234-8234-123456789abc','expires'=>$now+300],'exact signed token');
    reject(fn()=>Tpv::verifyPublicToken($token,$key,$now+300),'expired');
    reject(fn()=>Tpv::verifyPublicToken($token,str_repeat('x',32),$now),'wrong signing key');
    reject(fn()=>Tpv::verifyPublicToken(str_replace($kind,$kind==='mi1'?'mi2':'mi1',$token),$key,$now),'cross-domain substitution');
}
$p=['billing'=>['email'=>'contact@example.test'],'lines'=>[['concept'=>'Curs <prova>','detail'=>'Realitzat per: Maria Exemple; Anna Exemple. Període del curs: 2027-01-12 a 2027-03-12.','total'=>'450.00']],'totals'=>['total'=>'450.00']];
$draft=Mail::formation($p,'Pendent d’emissió','450.00',null,true);
check(str_contains($draft['html'],'Factura de formació')&&str_contains($draft['html'],'Curs &lt;prova&gt;')&&str_contains($draft['html'],'12/01/2027')&&str_contains($draft['html'],'Participants'),'branded actual mail');
check(str_contains($draft['html'],'Pagar amb targeta')&&!str_contains($draft['html'],'href="https://pay'),'no live preview link');
$paid=Mail::formation($p,'A2026/125',null);
check(!str_contains($paid['html'],'Opcions de pagament'),'paid invoice not invited to pay again');
$body='mi2.'.$id.'.'.($now+300);$url='https://pay-dev.prisma.cat/factura/#'.$body.'.'.hash_hmac('sha256',$body,$key);
$issued=Mail::formation($p,'A2026/125','450.00',$url);
check(str_contains($issued['html'],'href="'.$url.'"')&&str_contains($issued['text'],$url),'exact secure URL');
reject(fn()=>Mail::formation($p,'A2026/125','450.00','https://other.invalid/factura/#'.$body),'no arbitrary pay destinations');
$old=WorkspaceMail::draftPreviews($p['billing'],$p['lines'],'450.00','Factura','v2');
$new=WorkspaceMail::draftPreviews($p['billing'],$p['lines'],'450.00','Factura','v4');
check($old['CONTACT']['fingerprint']!==$new['CONTACT']['fingerprint'],'versioned preview digest');
foreach(['v2'=>$old,'v4'=>$new] as $v=>$d)check(WorkspaceMail::confirmSelection(['billing'=>$p['billing'],'lines'=>$p['lines'],'total'=>'450.00'],['destination'=>'CONTACT','fingerprint'=>$d['CONTACT']['fingerprint']],'Factura',$v)['recipient_hash']===hash('sha256','contact@example.test'),'version '.$v);
$invoice=['uuid_factura'=>'12345678-1234-4234-8234-123456789abc','uuid_payment'=>null];
$oldNotice=Notice::optionalMessage($invoice,'12345678-1234-4234-8234-123456789abd','Concepte','CONTACT','contact@example.test','v1');
$newNotice=Notice::optionalMessage($invoice,'12345678-1234-4234-8234-123456789abd','Concepte','CONTACT','contact@example.test');
check($oldNotice['template_version']==='v1'&&$newNotice['template_version']==='v2'&&$oldNotice['idempotency_key']===$newNotice['idempotency_key'],'old notice recovery version retained');
echo "PASS manual fiscal identity, branded mail, secure invitation tokens, durable version compatibility\n";
