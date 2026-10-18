<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
if(($_SERVER['REQUEST_METHOD']??null)!=='POST'){
    header('Allow: POST');http_response_code(405);echo '{"ok":false}';return;
}
if(getenv('UC111_PORTAL_BALANCE_ENABLED')!=='1'){
    http_response_code(503);echo '{"ok":false}';return;
}
try{
    require_once dirname(__DIR__,2).'/inc/CampusPaymentSession.php';
    $principal=CampusPaymentSession::principal();
    if(isset($_SERVER['HTTP_SEC_FETCH_SITE']) && $_SERVER['HTTP_SEC_FETCH_SITE']!=='same-origin'){
        throw new RuntimeException('UC111_BALANCE_UNAVAILABLE',403);
    }
    if(isset($_SERVER['HTTP_ORIGIN'])&&$_SERVER['HTTP_ORIGIN']!==$principal['origin']){
        throw new RuntimeException('UC111_BALANCE_UNAVAILABLE',403);
    }
    if(!is_string($_POST['sesskey']??null)||!function_exists('confirm_sesskey')
        ||!confirm_sesskey($_POST['sesskey']))throw new RuntimeException('UC111_BALANCE_UNAVAILABLE',403);
    $id=$_POST['idInsc']??null;
    if(!is_string($id)||preg_match('/^[1-9][0-9]*$/D',$id)!==1
        ||filter_var($id,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false){
        throw new RuntimeException('UC111_BALANCE_UNAVAILABLE',422);
    }
    $root=getenv('PRISMA_COURSE_ACCESS_CODE_ROOT');
    $codeRoot=is_string($root)?realpath($root):false;
    if($codeRoot===false||!str_starts_with($codeRoot,'/'))throw new RuntimeException('UC111_BALANCE_UNAVAILABLE',503);
    foreach(['inc/Uc106VerifiedCampusAccess.php','inc/Uc111PortalBalanceSignedProtocol.php',
        'inc/Uc111PortalBalancePrivateClient.php','inc/ExistingCoursePaymentAccess.php',
        'inc/WebDatabaseConfig.php','inc/PrismaPayUrls.php','CourseCheckoutToken.php'] as $file){
        if(!is_file($codeRoot.'/'.$file)||!is_readable($codeRoot.'/'.$file)){
            throw new RuntimeException('UC111_BALANCE_UNAVAILABLE',503);
        }
    }
    require_once $codeRoot.'/inc/Uc106VerifiedCampusAccess.php';
    require_once $codeRoot.'/inc/Uc111PortalBalancePrivateClient.php';
    $db=ExistingCoursePaymentAccess::connect();
    try{Uc106VerifiedCampusAccess::assertBoundEnrollment($db,$principal,$id);}
    finally{$db->close();}
    $result=(new Uc111PortalBalancePrivateClient())->request($principal,$id);
    echo json_encode(['ok'=>true,'balance'=>$result],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
}catch(Throwable $ignored){
    http_response_code(503);
    echo '{"ok":false,"message":"No es pot consultar el saldo promocional. Contacta amb secretaria."}';
}
