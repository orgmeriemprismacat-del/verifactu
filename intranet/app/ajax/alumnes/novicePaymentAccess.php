<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
try {
    require_once dirname(__DIR__,3).'/app/IntranetRuntimeEnvironment.php';
    IntranetRuntimeEnvironment::load();
    require_once dirname(__DIR__,3).'/app/NoviceSecretaryRuntimeGate.php';
    if(!NoviceSecretaryRuntimeGate::fromEnvironment())throw new RuntimeException('Unavailable',503);
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){
        header('Allow: POST');throw new RuntimeException('Method not allowed',405);
    }
    if((int)($_SERVER['CONTENT_LENGTH']??0)>4096)throw new RuntimeException('Request too large',422);
    require dirname(__DIR__,3).'/app/inc/comprovarSessio.php';
    require_once dirname(__DIR__,3).'/app/IntranetDiscountSectionAccess.php';
    require_once dirname(__DIR__,3).'/app/LegacyInvoiceMutationAuthorization.php';
    require_once dirname(__DIR__,3).'/app/UC020bSecretaryEvidenceGate.php';
    require_once dirname(__DIR__,3).'/app/SifInternalNovicePromotionClient.php';
    [$actor,$roles]=IntranetDiscountSectionAccess::actor((bool)($configOk??false),'WRITE');
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    UC020bSecretaryEvidenceGate::csrf($_SESSION['csrf_validar_docent_novell']??null,$_POST['csrfToken']??null);
    $keys=array_keys($_POST);sort($keys);
    if($keys!==['csrfToken','idInsc']||!is_string($_POST['idInsc'])
        ||preg_match('/^[1-9][0-9]{0,9}$/D',$_POST['idInsc'])!==1||(int)$_POST['idInsc']>2147483647){
        throw new RuntimeException('Invalid enrollment',422);
    }
    $id=(int)$_POST['idInsc'];
    $reply=(new SifInternalNovicePromotionClient())->paymentAccess($actor,$roles,$id);
    if(($reply['_http_status']??null)!==200||($reply['ok']??null)!==true||!is_array($reply['payment_access']??null)){
        $code=(int)($reply['_http_status']??503);
        throw new RuntimeException('Payment access unavailable',in_array($code,[401,403,409,422],true)?$code:503);
    }
    echo json_encode(UC020bSecretaryEvidenceGate::enrollmentResult('payment-access',$reply['payment_access'],$id),JSON_THROW_ON_ERROR);
}catch(Throwable $error){
    $code=(int)$error->getCode();http_response_code(in_array($code,[401,403,405,409,422,503],true)?$code:503);
    echo '{"ok":false,"code":"NOVICE_PAYMENT_ACCESS_UNAVAILABLE"}';
}
