<?php
declare(strict_types=1);
require dirname(__DIR__,3).'/src/autoload.php';
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\InvoicePaymentLinkRuntime;
use Prisma\Sif\Service\InvoicePaymentLinkService;
use Prisma\Sif\Service\ManualIndependentTpvService;
use Prisma\Sif\Service\TransitionalBusinessRuntime;
header('Cache-Control: private, no-store, max-age=0');
// A native same-origin form POST needs its true Origin; never send a
// referrer to Redsys or any other origin. Match the PAY Apache override.
header('Referrer-Policy: same-origin');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
$esc=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$mode='LANDING';$result=[];$merchant=[];$bank=[];$error='';
try{
    $cfg=require dirname(__DIR__,3).'/config/sif.php';
    if((!InvoicePaymentLinkRuntime::enabled()&&!ManualIndependentTpvService::publicAvailable())||!TransitionalBusinessRuntime::payRequest($_SERVER))throw new RuntimeException('Terminal disabled');
    // Validate all bank dependencies BEFORE an authorization is persisted.
    $merchant=InvoicePaymentLinkRuntime::merchant();
    require_once dirname(__DIR__,3).'/private/checkout-release/inc/apiRedsys.php';
    if(!class_exists('RedsysAPI')||!method_exists('RedsysAPI','createMerchantSignatureV2'))throw new RuntimeException('Terminal library unavailable');
    $checkoutPath=in_array(parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH),['/factura','/factura/'],true)?InvoicePaymentLinkService::PUBLIC_PATH:InvoicePaymentLinkService::PATH;
    // Canonical slash ensures the path-scoped cookie also works on POST.
    if(parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH)==='/factura'){header('Location: '.InvoicePaymentLinkService::PUBLIC_PATH,true,308);exit;}
    session_name('PRISMA_INVOICE_PAY');
    session_start(['cookie_secure'=>true,'cookie_httponly'=>true,'cookie_samesite'=>'Strict','cookie_path'=>$checkoutPath,'use_strict_mode'=>true]);
    if(!isset($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));
    if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
        if(($_SERVER['HTTP_ORIGIN']??'')!=='https://pay-dev.prisma.cat'){
            error_log('SIF_UC004_LINK_REQUEST_REJECT reason=ORIGIN');
            throw new RuntimeException('Invalid checkout origin');
        }
        if(!is_string($_SESSION['csrf']??null)||!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf'],$_POST['csrf'])){
            error_log('SIF_UC004_LINK_REQUEST_REJECT reason=CSRF');
            throw new RuntimeException('Invalid checkout CSRF');
        }
        $action=$_POST['action']??null;
        if($action==='preview'){
            $token=$_POST['token']??null;
            if(!is_string($token)||strlen($token)>120)throw new RuntimeException('Invalid link');
            // No bearer token in query, logs, referrer or persistent URL.
            $_SESSION['invoice_token']=$token;unset($_SESSION['invoice_reviewed_amount']);
        }elseif($action!=='start'||($_POST['confirm']??null)!=='1')throw new RuntimeException('Explicit confirmation required');
        $token=$_SESSION['invoice_token']??null;if(!is_string($token))throw new RuntimeException('Link session unavailable');
        $db=ConnectionFactory::make($cfg);
        $native=str_starts_with($token,'mi1.')||str_starts_with($token,'mi2.');
        foreach(['gift_amount','invoice_amount'] as $field)if(array_key_exists($field,$_POST)&&(!is_string($_POST[$field])||$native||$action!=='start'))throw new RuntimeException('Invalid installment field');
        if($native){
            $result=ManualIndependentTpvService::publicCheckout($db,$token,$action==='start',$_SESSION['invoice_reviewed_amount']??null);
            if($action==='preview')$_SESSION['invoice_reviewed_amount']=$result['amount'];
        }else{
            $directPair=ConnectionFactory::directUc004CheckoutSessions($cfg,$db,$token);
            if($directPair!==null)[$db,$web]=$directPair;
            else $web=ConnectionFactory::makeLegacy($cfg);
            $result=(new InvoicePaymentLinkService())->checkout($db,$web,$token,$action==='start',is_string($_POST['payer_document']??null)?$_POST['payer_document']:null,is_string($_POST['gift_amount']??null)?$_POST['gift_amount']:null,is_string($_POST['invoice_amount']??null)?$_POST['invoice_amount']:null);
        }
        $mode=$action==='start'?'BANK':'PREVIEW';
        if($mode==='BANK'&&$native){
            $bank=$result['checkout'];unset($_SESSION['invoice_token'],$_SESSION['invoice_reviewed_amount']);
        }elseif($mode==='BANK'){
            $api=new RedsysAPI();
            [$euros,$decimals]=explode('.',$result['amount'],2);$minor=(int)$euros*100+(int)$decimals;
            foreach(['DS_MERCHANT_AMOUNT'=>$minor,'DS_MERCHANT_ORDER'=>$result['ds_order'],'DS_MERCHANT_MERCHANTCODE'=>$merchant['merchant'],
                'DS_MERCHANT_CURRENCY'=>'978','DS_MERCHANT_TRANSACTIONTYPE'=>'0','DS_MERCHANT_TERMINAL'=>$result['terminal'],'DS_MERCHANT_MERCHANTURL'=>$merchant['callback'],
                'DS_MERCHANT_URLOK'=>'https://pay-dev.prisma.cat'.$checkoutPath,'DS_MERCHANT_URLKO'=>'https://pay-dev.prisma.cat'.$checkoutPath,
                'DS_MERCHANT_PRODUCTDESCRIPTION'=>'Pagament factura PrisMa','DS_MERCHANT_MERCHANTDATA'=>'UC004INVOICE'] as $name=>$value)$api->setParameter($name,$value);
            $bank=['params'=>$api->createMerchantParametersV2(),'signature'=>$api->createMerchantSignatureV2($merchant['key'])];
            unset($_SESSION['invoice_token'],$_SESSION['invoice_reviewed_amount']);
        }
    }elseif(($_SERVER['REQUEST_METHOD']??'')!=='GET')throw new RuntimeException('Method not allowed');
}catch(Throwable $e){$mode='ERROR';http_response_code(409);$error='Aquest enllaç no està disponible o hi ha un pagament pendent de confirmar. Si tens algun dubte, contacta amb Secretaria.';InvoicePaymentLinkService::logFailure('CHECKOUT',$e);}
$csrf=$_SESSION['csrf']??'';if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
?>
<!doctype html><html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Pagament de factura · PrisMa</title>
<style>body{margin:0;background:#edf2f5;color:#293747;font:16px/1.6 system-ui,sans-serif}main{max-width:620px;margin:6vh auto;padding:32px;background:white;border:1px solid #dfe5ec;border-radius:12px;box-shadow:0 6px 24px #496baa12}h1{font-size:25px;color:#496baa;margin-top:0}button{background:#496baa;color:white;border:0;border-radius:6px;padding:12px 20px;font:inherit;font-weight:600;cursor:pointer}strong.amount{display:block;color:#186293;font-size:30px;margin:8px 0}.notice{padding:14px;background:#edf3fa;border-left:3px solid #496baa}label{display:block;margin:20px 0}input[type=number]{font:inherit;color:inherit;border:1px solid #c2cfdf;border-radius:6px;padding:8px;width:10em}@media(max-width:680px){main{margin:12px;padding:22px}}</style></head><body><main><h1>Pagament de factura</h1>
<?php if($mode==='ERROR'): ?><p role="alert"><?=$esc($error)?></p>
<?php elseif($mode==='LANDING'): ?><p>Si has efectuat un pagament, espera la confirmació de PrisMa. El retorn de Redsys no confirma per si sol el cobrament.</p><form id="open" method="post"><input type="hidden" name="action" value="preview"><input type="hidden" name="csrf" value="<?=$esc($csrf)?>"><input type="hidden" name="token" id="token"></form><script>(function(){var t=location.hash.slice(1);if(/^(?:ip1|mi1|mi2)\.[a-f0-9]{32}\.[1-9][0-9]{0,9}\.[a-f0-9]{64}$/.test(t)){history.replaceState(null,'',location.pathname);document.getElementById('token').value=t;document.getElementById('open').submit();}})();</script><noscript>Activa JavaScript per obrir l’enllaç.</noscript>
<?php elseif($mode==='PREVIEW'): ?><p><?=count($result['invoice_numbers']??[])>1?'Factures':'Factura'?> <strong><?=$esc($result['invoice_number'])?></strong></p><?php if(!empty($result['billing_name'])): ?><div class="notice"><strong>Destinatari fiscal</strong><br><?=$esc($result['billing_name'])?><?php foreach($result['formation_lines']??[] as $line): ?><p><?=$esc($line['concept'])?><?php if($line['detail']!==''): ?><br><?=$esc($line['detail'])?><?php endif; ?></p><?php endforeach; ?></div><?php endif; ?><p>Import pendent <strong class="amount"><?=$esc(str_replace('.',',',$result['amount']))?> €</strong></p><p class="notice"><?php if(($result['independent_issue']??false)===true): ?>La factura només s’emetrà després que PrisMa rebi la confirmació bancària signada.<?php elseif(($result['resumed']??false)===true): ?>Ja hi ha una comanda oberta. Si continues, recuperaràs la mateixa comanda, sense generar-ne una altra.<?php else: ?><?=$esc(count($result['invoice_numbers']??[])>1?'El cobrament s’assignarà a les factures existents. No s’emetrà una nova factura.':'El cobrament s’assignarà a la factura existent. No s’emetrà una nova factura.')?><?php endif; ?></p><form method="post"><input type="hidden" name="csrf" value="<?=$esc($csrf)?>"><input type="hidden" name="action" value="start"><?php if(($result['gift_installments']??false)===true): ?><label>Import que vols pagar ara (€)<br><input type="number" inputmode="decimal" name="gift_amount" min="0.01" max="<?=$esc($result['amount'])?>" step="0.01" value="<?=$esc($result['amount'])?>" required></label><p>El dret del regal i la seva caducitat només s’activen quan s’ha confirmat tot el pagament. Si queda saldo pendent, Secretaria podrà generar un altre enllaç.</p><?php endif; ?><?php if(($result['invoice_installments']??false)===true): ?><label>Import que vols pagar ara (€)<br><input type="number" inputmode="decimal" name="invoice_amount" min="0.01" max="<?=$esc($result['amount'])?>" step="0.01" value="<?=$esc($result['amount'])?>" required></label><p>Si pagues una part, la resta quedarà pendent a la mateixa factura. Secretaria podrà renovar l’enllaç un cop confirmat el cobrament.</p><?php endif; ?><?php if(($result['payer_required']??false)===true): ?><label>DNI, NIE o CIF de la persona o entitat que paga<br><input name="payer_document" required maxlength="20" autocomplete="off"></label><p>Aquesta identificació és declarada i no acredita la titularitat bancària.</p><?php endif; ?><label><input type="checkbox" required name="confirm" value="1"> Confirmo l’import i vull pagar amb targeta.</label><button>Continuar al pagament segur</button></form>
<?php else: ?><p>Import confirmat <strong class="amount"><?=$esc(str_replace('.',',',$result['amount']))?> €</strong></p><p>Continua a Redsys. No obris una altra comanda si aquesta està pendent.</p><form action="<?=$esc($merchant['gateway'])?>" method="post"><input type="hidden" name="Ds_SignatureVersion" value="HMAC_SHA512_V2"><input type="hidden" name="Ds_MerchantParameters" value="<?=$esc($bank['params'])?>"><input type="hidden" name="Ds_Signature" value="<?=$esc($bank['signature'])?>"><button>Accedir a Redsys</button></form><?php endif; ?>
</main></body></html>

