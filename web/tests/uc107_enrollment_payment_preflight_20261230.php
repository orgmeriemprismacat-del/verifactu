<?php
declare(strict_types=1);
// No DB/SMTP/HTTP. Use real crypto and fake PDO only for read-only mail-link lookup.
require_once __DIR__.'/../../sif/private/checkout-release/CourseCheckoutToken.php';
require_once __DIR__.'/../app/inc/GroupedPaymentAccessToken.php';
require_once __DIR__.'/../app/inc/GroupedPaymentTokenPolicy.php';
require_once __DIR__.'/../app/inc/Uc107CourseFailureDiagnostic.php';
require_once __DIR__.'/../../sif/src/Service/CoursePaymentContinuationLink.php';
use Prisma\Sif\Service\CoursePaymentContinuationLink;
function checkNew(bool $ok):void { if (!$ok) throw new LogicException('preflight assertion failed'); }
function refusedNew(Closure $operation):void {
    try {$operation();}catch(RuntimeException $e){return;}
    throw new LogicException('Expected refusal');
}
$flags=['SIF_AEAT_ENABLED','SIF_FISCAL_QR_ENABLED','SIF_PAYMENT_ACCESS_OTP_ENABLED',
    'SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED','SIF_PAYMENT_LINK_REVOCATION_ENABLED',
    'SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED','SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV','SIF_REDSYS_COURSE_CUTOVER_ENABLED',
    'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED','SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED',
    'SIF_REDSYS_GROUP_CUTOVER_ENABLED','SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED'];
foreach($flags as $flag) putenv($flag.'=0');
putenv('SIF_ENV=development');
putenv('SIF_GROUPED_PAYMENT_LINK_TTL_SECONDS=300');
$key=bin2hex(random_bytes(32));
foreach(['PACK','GRUP'] as $source) {
    $sign=GroupedPaymentAccessToken::enrollmentSigner($source,'web_dev',$key);
    $token=$sign(123);
    $claims=GroupedPaymentAccessToken::decodeTransitional($token,'web_dev',$key);
    checkNew($claims===['source'=>$source,'idpag'=>123]);
    refusedNew(fn()=>GroupedPaymentAccessToken::decodeTransitional($token,'web_pre',$key));
    refusedNew(fn()=>GroupedPaymentAccessToken::decodeTransitional($token,'web_dev',str_repeat('z',40)));
    refusedNew(fn()=>GroupedPaymentAccessToken::decodeTransitional(
        str_replace('gt2.'.$source.'.','gt2.'.($source==='PACK'?'GRUP':'PACK').'.',$token),'web_dev',$key));
    checkNew(GroupedPaymentAccessToken::decodeTransitional($token,'web_dev',$key,new DateTimeImmutable('+100 years'))===$claims);
    foreach(array_slice($flags,0,8) as $flag){
        putenv($flag.'=1');
        refusedNew(fn()=>GroupedPaymentAccessToken::enrollmentSigner($source,'web_dev',$key));
        refusedNew(fn()=>GroupedPaymentAccessToken::decodeTransitional($token,'web_dev',$key));
        putenv($flag.'=0');
    }
}
foreach(['SIF_PAYMENT_ACCESS_OTP_ENABLED','SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED',
 'SIF_PAYMENT_LINK_REVOCATION_ENABLED','SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED',
 'SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED','SIF_REDSYS_GROUP_CUTOVER_ENABLED','SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED'] as $flag)putenv($flag.'=1');
foreach(['SIF_UC015_PACK_CHECKOUT_HMAC_SECRET','SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET'] as $flag)putenv($flag.'='.$key);
foreach(['PACK','GRUP'] as $source){
    $sign=GroupedPaymentAccessToken::enrollmentSigner($source,'web_dev',$key);
    $native=GroupedPaymentAccessToken::decodeNative($sign(123));
    checkNew($native['source']===$source && $native['idpag']===123);
    refusedNew(fn()=>GroupedPaymentAccessToken::enrollmentSigner($source,'web_pre',$key));
}
foreach($flags as $flag)putenv($flag.'=0');
class LinkStatement extends PDOStatement {
    public function __construct(private array $rows){}
    public function execute(?array $params=null):bool{return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function fetchColumn(int $column=0):mixed{return $this->rows[0]??false;}
    public function closeCursor():bool{return true;}
    public function errorCode():?string{return '00000';}
}
class LinkWeb extends PDO {
    public function __construct(private string $schema, private array $keys){}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false {
        if($query!=='SELECT DATABASE()')throw new LogicException('unexpected query');
        return new LinkStatement([$this->schema]);
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        if(!str_contains($query,'keyEncriptar') && !str_contains($query,'params'))throw new LogicException('unexpected query');
        return new LinkStatement($this->keys);
    }
}
$service=new CoursePaymentContinuationLink();
$url=$service->bookmarkableInvitationUrl(new LinkWeb('web_dev',[['VALOR'=>$key]]),125,'development');
checkNew(str_starts_with($url,'https://pay-dev.prisma.cat/pagament/#ct2.'));
checkNew(CourseCheckoutToken::verifyTransitional(explode('#',$url)[1],'web_dev',$key)===125);
checkNew($service->bookmarkableInvitationUrl(new LinkWeb('web_dev',[]),125,'development')===null);
checkNew($service->bookmarkableInvitationUrl(new LinkWeb('web_dev',[['VALOR'=>$key],['VALOR'=>$key]]),125,'development')===null);
refusedNew(fn()=>$service->bookmarkableInvitationUrl(new LinkWeb('web_pre',[['VALOR'=>$key]]),125,'development'));
$d=Uc107CourseFailureDiagnostic::inspect(new RuntimeException('WEB_ENROLLMENT_SMTP_PARAMS_UNAVAILABLE'),'SMTP_PREFLIGHT',true,false);
checkNew($d['code']==='CURS_SMTP_CONFIG_UNAVAILABLE' && $d['status']===503);
$root=dirname(__DIR__,2);
foreach(['web/public/ajax/enviarInscripcio.php','web/public/ajax/enviarInscripcioAfiliat.php',
 'sif/private/checkout-release/ajax/enviarInscripcio.php','sif/private/checkout-release/ajax/enviarInscripcioAfiliat.php'] as $path){
    $s=file_get_contents($root.'/'.$path);
    checkNew(strpos($s,'$readEnrollmentMail =')<strpos($s,'$uc107Attempt->start()'));
    checkNew(strpos($s,'::enrollmentSigner(')<strpos($s,'->reserveIdPag('));
}
foreach(['web/public/ajax/enviarInscripcioPack.php','web/app/DescompteGrup.php',
 'sif/private/checkout-release/ajax/enviarInscripcioPack.php','sif/private/checkout-release/DescompteGrup.php'] as $path){
    $s=file_get_contents($root.'/'.$path);
    checkNew(strpos($s,'::enrollmentSigner(')!==false && strpos($s,'::enrollmentSigner(')<strpos($s,'->startReceipts('));
    checkNew(strpos($s,'::enrollmentSigner(')<strpos($s,'->reserveIdPag('));
}
echo "UC107 grouped locators, continuation mail and preflight ordering PASS\n";
