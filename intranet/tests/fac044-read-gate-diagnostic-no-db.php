<?php
declare(strict_types=1);
// Byte-level diagnostic only; no environment flags, secrets, database or HTTP.
require_once __DIR__.'/../app/Uc001ReadChannelGate.php';
$n=0;
function check(bool $ok):void {global $n;if(!$ok)throw new RuntimeException('check '.($n+1));++$n;}
$method=new ReflectionMethod(Uc001ReadChannelGate::class,'mismatchKind');
$hash=static fn(string $bytes):string=>sha1('blob '.strlen($bytes)."\0".$bytes);
$canonical="<?php\n// unit-test text\n";
$approved=$hash($canonical);
check($method->invoke(null,$approved,str_replace("\n","\r\n",$canonical))==='FTP_TEXT_TRANSFORM');
check($method->invoke(null,$approved,"\xEF\xBB\xBF".$canonical)==='FTP_TEXT_TRANSFORM');
check($method->invoke(null,$approved,"\xEF\xBB\xBF".str_replace("\n","\r\n",$canonical))==='FTP_TEXT_TRANSFORM');
check($method->invoke(null,$hash(str_replace("\n","\r\n",$canonical)),$canonical)==='FTP_TEXT_TRANSFORM');
check($method->invoke(null,$approved,$canonical.'different')==='DIFFERENT_BYTES_OR_PIN');
check($method->invoke(null,str_repeat('0',40),$canonical)==='DIFFERENT_BYTES_OR_PIN');
$gate=file_get_contents(__DIR__.'/../app/Uc001ReadChannelGate.php');
check(str_contains($gate,'if (!hash_equals($approved, self::blobHash($bytes)))'));
check(str_contains($gate,"throw new Uc001ReadGateFailure('READ_GATE_'.\$scope.'_MISMATCH'"));
$loader=file_get_contents(__DIR__.'/../app/IntranetRuntimeEnvironment.php');
check(str_contains($loader,"INTRA_RUNTIME_READ_PIN_SHADOWED key="));
check(str_contains($loader,"if (\$values['SIF_ENV']==='development' && \$existing!==false"));
check(str_contains($loader,"\$existing!==false && \$existing!==\$value"));
check(str_contains($loader,"if (\$existing !== false && !(\$name==='SIF_DEV_SMTP_TEST_RECIPIENT' && trim(\$existing)==='')) continue;"));
echo "PASS $n exact pin and diagnostic checks\n";
