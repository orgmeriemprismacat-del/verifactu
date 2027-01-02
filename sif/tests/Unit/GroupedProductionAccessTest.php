<?php
declare(strict_types=1);
// Synthetic settings and in-memory PDO doubles only. No transport or bank.
use Prisma\Sif\Service\GroupedPaymentAccessOtpService as Grouped;
use Prisma\Sif\Service\FreshConfirmationSession as Fresh;
use Prisma\Sif\Service\HistoricalPaymentAccess as History;
use Prisma\Sif\Service\CoursePaymentLegacySmtpProfile as Smtp;
$root = dirname(__DIR__,2);
require $root.'/src/autoload.php';
require dirname($root).'/web/app/inc/FreshConfirmationTicket.php';
require $root.'/private/checkout-release/inc/GroupedPaymentAccessToken.php';
require $root.'/private/checkout-release/PackCheckoutToken.php';
require $root.'/private/checkout-release/GroupCheckoutToken.php';
$n=0;
function expectProd(bool $ok):void {global $n; ++$n; if (!$ok) throw new LogicException("check $n");}
function denyProd(callable $fn):void {
    try {$fn();} catch (RuntimeException $e) {expectProd(true);return;}
    throw new LogicException('Expected refusal');
}
putenv('SIF_ENV=production');
putenv('SIF_LEGACY_DB_DSN=mysql:host=invalid;dbname=web');
putenv('SIF_PAY_WEB_ROOT='.$root.'/private/checkout-release');
putenv('SIF_AEAT_ENABLED=0'); putenv('SIF_FISCAL_QR_ENABLED=0');
putenv('SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED=0');
putenv('SIF_FRESH_CONFIRMATION_SESSION_SOURCES=CURS,PACK,GRUP');
foreach (['SIF_FRESH_CONFIRMATION_SESSION_SECRET','SIF_PAYMENT_ACCESS_OTP_SECRET',
          'UC014_COURSE_CHECKOUT_HMAC_SECRET','SIF_UC015_PACK_CHECKOUT_HMAC_SECRET',
          'SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET'] as $name) putenv($name.'=fixture-only-'.str_repeat($name,2));
$common=['SIF_PAYMENT_ACCESS_OTP_ENABLED','SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED',
    'SIF_PAYMENT_LINK_REVOCATION_ENABLED','SIF_NOTIFICATION_ALLOW_PRODUCTION','SIF_NOTIFICATION_SMTP_ENABLED'];
foreach (array_merge($common,['SIF_REDSYS_GROUP_CUTOVER_ENABLED','SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED',
    'SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED','SIF_FRESH_CONFIRMATION_SESSION_ENABLED',
    'SIF_PAYMENT_COURSE_ACCESS_PROD_ENABLED','SIF_REDSYS_COURSE_CUTOVER_ENABLED',
    'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED','SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED']) as $key) putenv($key.'=1');
expectProd(Grouped::enabled() && Fresh::groupFreshEnabled());
expectProd(Fresh::trustedPair('pay.prisma.cat','https://www.prisma.cat'));
expectProd(!Fresh::trustedPair('pay.prisma.cat','https://web-dev.prisma.cat'));
expectProd(!Fresh::trustedPair('pay-dev.prisma.cat','https://www.prisma.cat'));
expectProd(Smtp::deliveryDestination('production','payer@example.invalid',groupedOtpProduction:true)==='payer@example.invalid');
denyProd(fn()=>Smtp::deliveryDestination('production','payer@example.invalid'));
foreach($common as $flag){
    putenv($flag.'=0');expectProd(!Grouped::enabled());
    denyProd(fn()=>Smtp::deliveryDestination('production','payer@example.invalid',groupedOtpProduction:true));
    putenv($flag.'=1');
}
putenv('SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED=0');
expectProd(!Grouped::productionSource('GRUP') && Grouped::productionSource('PACK'));
denyProd(fn()=>Grouped::claims(GroupCheckoutToken::issue(42)));
expectProd(Grouped::claims(PackCheckoutToken::issue(42))['source']==='PACK');
putenv('SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED=1');
foreach(['CURS'=>'uc107v2.','PACK'=>'v2.','GRUP'=>'gc2.'] as $source=>$prefix){
    $receipt=$prefix.str_repeat('a',64);
    $ticket=FreshConfirmationTicket::issue($source,42,7,$receipt);
    expectProd(is_string($ticket) && str_contains(Fresh::ordinaryConfirmationLocation($ticket,$receipt),$receipt));
    denyProd(fn()=>Fresh::ordinaryConfirmationLocation($ticket,$receipt.'x'));
    putenv('SIF_ENV=development');
    denyProd(fn()=>Fresh::ordinaryConfirmationLocation($ticket,$receipt));
    $dev=FreshConfirmationTicket::issue($source,42,7,$receipt);
    putenv('SIF_ENV=production');
    denyProd(fn()=>Fresh::ordinaryConfirmationLocation($dev,$receipt));
}
expectProd(FreshConfirmationTicket::issue('TALLER',42,7,'uc107v2.x')===null);
expectProd(FreshConfirmationTicket::issue('REGAL',42,7,'v2.x')===null);
$now=new DateTimeImmutable();
foreach(['PACK'=>PackCheckoutToken::issue(42),'GRUP'=>GroupCheckoutToken::issue(42)] as $source=>$short){
    expectProd(Grouped::claims($short)['source']===$source);
    History::assertCanonicalGates($source);
    $cookie=GroupedPaymentAccessToken::encodeCanonical(42,$source,$now->modify('+30 minutes'),$now);
    expectProd(GroupedPaymentAccessToken::decodeNative($cookie)['idpag']===42);
    expectProd(!History::candidateEnabled('pagaments',$cookie));
    denyProd(fn()=>GroupedPaymentAccessToken::encodeNative(42,$source,$now->modify('+30 minutes'),$now));
    denyProd(fn()=>GroupedPaymentAccessToken::decodeNative($cookie,$now->modify('+31 minutes')));
}
expectProd(History::candidateEnabled('pagaments',base64_encode(str_repeat('b',64))));
putenv('SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED=0');
denyProd(fn()=>History::assertCanonicalGates('GRUP'));
putenv('SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED=1');
class PayFixtureStatement extends PDOStatement {
    public function __construct(private PayFixtureDb $db,private string $sql){}
    public function execute(?array $params=null):bool{
        if(str_contains($this->sql,'INSERT INTO payment_confirmation_session_redeem')){
            if(isset($this->db->used[$params[0]])) throw new PDOException('duplicate');
            $this->db->used[$params[0]]=true;
        }
        return true;
    }
    public function fetchColumn(int $column=0):mixed{
        if(str_contains($this->sql,'DATABASE()'))return $this->db->schema;
        if(str_contains($this->sql,'COUNT(*)'))return $this->db->changed?1:0;
        return false;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return false;}
    public function closeCursor():bool{return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{
        if(str_contains($this->sql,'payment_access_contact'))return [];
        if(str_contains($this->sql,'FROM params') && $mode===PDO::FETCH_COLUMN)return [str_repeat('fixture-',5)];
        if(str_contains($this->sql,'FROM params'))return [['VALOR'=>'fixture@prisma.cat||Synthetic']];
        if(str_contains($this->sql,'FROM group_enrollment_attempts'))return [42];
        if(str_contains($this->sql,'FROM respGrups'))return [['NOM'=>'Group','COGNOMS'=>'Fixture','CORREU'=>'group@example.invalid','DNI'=>'TEST']];
        if(!str_contains($this->sql,'FROM inscripcions'))throw new LogicException('Unexpected query');
        $row=['ID'=>7,'IDPAG'=>42,'TIPUS_INSC'=>($this->db->group?'G':'P'),'INSC CURS'=>$this->db->status,'A_PAGAR'=>'40.00','PAGAMENT'=>'0.00',
              'NOM'=>'Example','COGNOMS'=>'Fixture','CORREU'=>'payer@example.invalid','DNI'=>'TEST'];
        return str_contains($this->sql,'WHERE ID=?')?[$row]:[$row,['ID'=>8]+$row];
    }
    public function errorCode():?string{return '00000';}
}
class PayFixtureDb extends PDO {
    public array $used=[];
    public bool $changed=false;
    public bool $forbidLegacyKey=false;
    public bool $group=false;
    public string $status='1';
    public function __construct(public string $schema){}
    public function inTransaction():bool{return false;}
    public function getAttribute(int $attribute):mixed{return PDO::ERRMODE_EXCEPTION;}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false{return $this->prepare($query);}
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        if ($this->forbidLegacyKey && str_contains($query,'FROM params')) throw new LogicException('CBC key lookup forbidden');
        return new PayFixtureStatement($this,$query);
    }
}
$sif=new PayFixtureDb('factures');$web=new PayFixtureDb('web');
denyProd(fn()=>new Fresh($sif,new PayFixtureDb('web_dev')));
denyProd(fn()=>new Grouped(new PayFixtureDb('sif_dev'),$web,[]));
expectProd((new Smtp())->resolve($web,'production',groupedOtpProduction:true)['from_email']==='fixture@prisma.cat');
$history=new History($web,$sif,['env'=>'production']);
$gp2=GroupedPaymentAccessToken::encode(42,str_repeat('fixture-',5),$now->modify('+30 minutes'),$now);
$resolved=$history->resolve('pagaments',$gp2);
expectProd($resolved['source']==='PACK' && $resolved['idpag']===42);
denyProd(fn()=>$history->canonical($resolved));
// gl1 is authenticated with the old WEB key but uses the already-enabled
// recovery circuit even when the native grouped cutover is OFF.
foreach (['PACK','GRUP'] as $source) {
    $web->group = $source === 'GRUP';
    $gt3 = GroupedPaymentAccessToken::enrollmentSigner($source,'web','short-legacy')(42);
    expectProd(str_starts_with($gt3,'gt3.'.$source.'.'));
    expectProd(History::candidateEnabled('pagaments',$gt3));
    expectProd(!GroupedPaymentAccessToken::productionDirectAllowed());
    $web->forbidLegacyKey=true;
    $new = $history->resolve('pagaments',$gt3);
    expectProd($new['source']===$source && $new['idpag']===42 && $new['authenticated_locator']===true);
    $web->status='D';
    denyProd(fn()=>$history->resolve('pagaments',$gt3));
    $web->status='1';
    $web->group=!$web->group;
    denyProd(fn()=>$history->resolve('pagaments',$gt3));
    $web->group=!$web->group;
    $web->forbidLegacyKey=false;
    $gl1 = GroupedPaymentAccessToken::issuePermanentLegacy(42,$source,str_repeat('fixture-',5));
    expectProd(History::candidateEnabled('pagaments',$gl1));
    $scope = $history->resolve('pagaments',$gl1);
    expectProd($scope['source']===$source && $scope['idpag']===42 && $scope['authenticated_locator']===true);
    $web->status='D';
    denyProd(fn()=>$history->resolve('pagaments',$gl1));
    $web->status='1';
    putenv('SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED=0');
    expectProd(!History::candidateEnabled('pagaments',$gl1));
    expectProd(!History::candidateEnabled('pagaments',$gt3));
    denyProd(fn()=>$history->resolve('pagaments',$gt3));
    putenv('SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED=1');
    expectProd(History::candidateEnabled('pagaments',$gt3));
    expectProd($history->resolve('pagaments',$gt3)['idpag']===42);
    putenv('SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED=0');
    denyProd(fn()=>$history->resolve('pagaments',$gl1));
    putenv('SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED=1');
}
$web->group=false;
$service=new Fresh($sif,$web);
$receipt='v2.'.str_repeat('b',64);
$ticket=FreshConfirmationTicket::issue('PACK',42,7,$receipt);
expectProd($service->redeem($ticket,$receipt)==='/packs/confirmacio/'.$receipt);
denyProd(fn()=>$service->redeem($ticket,$receipt));
$proof=Fresh::confirmationProof('PACK',42,7,$receipt);
expectProd(is_string($proof));
expectProd(Fresh::confirmationProof('PACK',43,7,$receipt)===null);
expectProd($service->authorizeCheckout(PackCheckoutToken::issue(42),$proof,'PACK')['idpag']===42);
denyProd(fn()=>$service->authorizeCheckout(PackCheckoutToken::issue(43),$proof,'PACK'));
$sif->changed=true;
denyProd(fn()=>$service->authorizeCheckout(PackCheckoutToken::issue(42),$proof,'PACK'));
$sif->changed=false;
$web->group=true;
$receipt='gc2.'.str_repeat('c',64);
$ticket=FreshConfirmationTicket::issue('GRUP',42,7,$receipt);
expectProd($service->redeem($ticket,$receipt)==='/descompte-curs-grup/confirmacio/'.$receipt);
$state=Fresh::confirmationState('GRUP',42,7,$receipt);
expectProd($state['status']==='ready' && $state['valid_until']<=time()+1800);
$grant=$service->authorizeCheckout(GroupCheckoutToken::issue(42),$state['proof'],'GRUP');
expectProd($grant['email']==='group@example.invalid' && $grant['grouped_payment_access']['source']==='GRUP');
denyProd(fn()=>$service->authorizeCheckout(PackCheckoutToken::issue(42),$state['proof'],'PACK'));
putenv('SIF_FRESH_CONFIRMATION_SESSION_SOURCES=CURS');
expectProd(FreshConfirmationTicket::issue('GRUP',42,7,$receipt)===null);
denyProd(fn()=>$service->authorizeCheckout(GroupCheckoutToken::issue(42),$state['proof'],'GRUP'));

require $root.'/private/checkout-release/inc/SifRecipientPaymentIntentClient.php';
$policy = new Prisma\Sif\Service\RecipientScopedPaymentRuntimePolicy();
foreach (['SIF_UC088_RECIPIENT_PAYMENTS_ENABLED','SIF_SHARED_RECEIPT_ATOMIC_ENABLED'] as $name) putenv($name.'=1');
expectProd(RecipientScopedCheckout::enabled() && $policy->enabled());
$policy->assertDatabase($sif);
denyProd(fn()=>$policy->assertDatabase(new PayFixtureDb('sif_dev')));
denyProd(fn()=>$policy->assertDatabase($web));
foreach (['SIF_UC088_RECIPIENT_PAYMENTS_ENABLED'=>'1','SIF_SHARED_RECEIPT_ATOMIC_ENABLED'=>'1',
          'SIF_AEAT_ENABLED'=>'0','SIF_FISCAL_QR_ENABLED'=>'0','SIF_ENV'=>'production'] as $name=>$value) {
    putenv($name.'='.($value==='0'?'1':'0'));
    expectProd(!RecipientScopedCheckout::enabled() && !$policy->enabled());
    putenv($name.'='.$value);
}
putenv('SIF_INTERNAL_API_BASE_URL=https://pay.prisma.cat');
putenv('SIF_REDSYS_EXPECTED_PAY_HOST=pay.prisma.cat');
putenv('SIF_INTERNAL_API_KEY_ID=fixture');
putenv('SIF_INTERNAL_API_SECRET='.str_repeat('fixture-',5));
$seen=null;
$client=new SifRecipientPaymentIntentClient(static function($url,$body) use (&$seen) {
    $seen=json_decode($body,true,32,JSON_THROW_ON_ERROR);
    $uuid='12345678-1234-4123-8123-123456789abc';
    return ['status'=>200,'body'=>json_encode(['ok'=>true,'scope'=>[
        'source_type'=>'GRUP','idpag'=>42,'uuid_operation'=>$uuid,'scope_sha256'=>str_repeat('a',64),
        'lines'=>[['id_insc'=>7,'uuid_line'=>$uuid,'net_amount'=>'20.00','pending_amount'=>'12.50']],
    ]],JSON_THROW_ON_ERROR)];
});
$balance=$client->scope('GRUP',42,$grant['grouped_payment_access']);
expectProd($seen===['source_type'=>'GRUP','idpag'=>42,'payment_access'=>$grant['grouped_payment_access']]);
expectProd($balance['pending_before']==='12.50' && $balance['paid_before']==='7.50');
putenv('SIF_INTERNAL_API_BASE_URL=http://localhost');
putenv('SIF_INTERNAL_API_ALLOW_HTTP=1');
denyProd(fn()=>$client->scope('GRUP',42));
// Both product locators also have a strict direct transitional lane.
foreach (['SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED','SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED',
    'SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED'] as $name) putenv($name.'=0');
expectProd(GroupedPaymentAccessToken::productionDirectAllowed());
$pack = GroupedPaymentAccessToken::enrollmentSigner('PACK','gestio','short')(42);
$group = GroupedPaymentAccessToken::enrollmentSigner('GRUP','gestio','short')(42);
expectProd($pack!==$group && GroupedPaymentAccessToken::decodeProductionPermanent($pack)['idpag']===42);
expectProd(GroupedPaymentAccessToken::decodeProductionPermanent($group)['source']==='GRUP');
denyProd(fn()=>GroupedPaymentAccessToken::decodeProductionPermanent(str_replace('PACK','GRUP',$pack)));
denyProd(fn()=>GroupedPaymentAccessToken::decodeProductionPermanent(substr($pack,0,14).($pack[14]==='a'?'b':'a').substr($pack,15)));
denyProd(fn()=>GroupedPaymentAccessToken::enrollmentSigner('GRUP','web_dev','short'));
putenv('SIF_ENV=development');
denyProd(fn()=>GroupedPaymentAccessToken::decodeProductionPermanent($pack));
putenv('SIF_ENV=production');
putenv('SIF_UC015_PACK_CHECKOUT_HMAC_SECRET=');
expectProd(!GroupedPaymentAccessToken::productionPermanentAvailable('PACK'));
denyProd(fn()=>GroupedPaymentAccessToken::decodeProductionPermanent($pack));
echo "PASS $n grouped production / fresh checks\n";
