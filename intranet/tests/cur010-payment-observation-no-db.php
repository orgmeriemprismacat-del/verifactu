<?php
declare(strict_types=1);
// No DEV connections or effects. Contracts for amount intake and exact original receipt identity.
require_once __DIR__.'/../app/Cur010IntranetBatchOwner.php';
require_once __DIR__.'/../../sif/src/autoload.php';
use Prisma\Sif\Service\Cur010HmacEconomics;
function ok(bool $v,string $label):void {if(!$v)throw new RuntimeException($label);echo "PASS $label\n";}
function reject(Closure $f,string $label):void {try{$f();}catch(IntranetCancellationValidation $e){ok(true,$label);return;}throw new RuntimeException($label);}
$row=['ID'=>101,'PAGAMENT'=>'160.00','A_PAGAR'=>'160.00','FACTURA_RELACIONADA'=>'64118'];
$x=IntranetCancellationCommand::batchPaymentObservation($row,$row,null);
ok($x['PAGAMENT']==='160.00'&&$x['direct_evidence']===null,'Paid WEB observation does not fabricate a verified method');
$intent=IntranetCancellationCommand::normalize(['reason'=>'CURS ANUL·LAT','notes'=>'','choice'=>'REVIEW','partial'=>'','skip'=>true],16000);
ok($intent['hold']===16000&&$intent['keep']===0&&$intent['refund']===0,'Paid original prepares REVIEW only');
ok(!IntranetCancellationCommand::automatic($row,[],$intent),'No automatic paid cancellation');
reject(fn()=>IntranetCancellationCommand::batchPaymentObservation($row,array_replace($row,['PAGAMENT'=>'172.00']),null),'Changed payment rejected');
reject(fn()=>IntranetCancellationCommand::batchPaymentObservation($row,null,null),'Missing source rejected');
$zero=array_replace($row,['PAGAMENT'=>'0.00','FACTURA_RELACIONADA'=>'0']);
reject(fn()=>IntranetCancellationCommand::batchPaymentObservation($zero,$zero,null),'Zero does not infer absence from an unavailable lookup');
reject(fn()=>IntranetCancellationCommand::batchPaymentObservation($zero,$zero,['matched'=>['TPV'],'review'=>[]]),'Zero with actual payment method rejected');
reject(fn()=>IntranetCancellationCommand::batchPaymentObservation($zero,$zero,['matched'=>[],'review'=>['HISTORY']]),'Zero with unresolved history rejected');
ok(IntranetCancellationCommand::batchPaymentObservation($zero,$zero,['matched'=>[],'review'=>[]])['direct_evidence']===false,'Explicit negative method proof accepted');
$a='01234567-0123-4123-8123-0123456789ab';$b='01234567-0123-4123-8123-0123456789ac';
$parts=[$a=>16000,$b=>1200];$d=['paid'=>17200,'parts_hash'=>hash('sha256',json_encode($parts,JSON_THROW_ON_ERROR))];$roots=[$a=>[],$b=>[]];
ok(Cur010HmacEconomics::originalReceiptParts($d,$parts,$roots),'Exact original monetary lot hash');
ok(!Cur010HmacEconomics::originalReceiptParts($d,[$a=>17200],[$a=>[]]),'Same total on different lot is not original evidence');
ok(!Cur010HmacEconomics::originalReceiptParts($d,$parts,[$a=>[]]),'Missing root rejected');
ok(!Cur010HmacEconomics::originalReceiptParts($d,[$a=>16000,$b=>-1200],$roots),'Negative lot rejected');
$client=file_get_contents(__DIR__.'/../app/SifInternalApiClient.php');
$owner=file_get_contents(__DIR__.'/../app/Cur010IntranetBatchOwner.php');
$pay=file_get_contents(__DIR__.'/../../sif/src/Service/Cur010HmacEconomics.php');
ok(str_contains($client,"'ordinary_batch','ordinary_payment_methods'")&&str_contains($owner,"->call('ordinary_payment_methods'")&&str_contains($pay,"'ordinary_payment_methods'=>"),'Exact existing HMAC root transport, owner and receiver composed');
ok(Cur010CommandDiagnostics::classify(new DomainException('CUR010_ZERO_PAYMENT_METHOD_UNAVAILABLE',409))==='CUR010_ZERO_PAYMENT_METHOD_UNAVAILABLE','Zero availability diagnostic distinct');
ok(Cur010CommandDiagnostics::classify(new DomainException('CUR010_ZERO_PAYMENT_EVIDENCE_CONFLICT',409))==='CUR010_ZERO_PAYMENT_EVIDENCE_CONFLICT','Zero conflict diagnostic distinct');
