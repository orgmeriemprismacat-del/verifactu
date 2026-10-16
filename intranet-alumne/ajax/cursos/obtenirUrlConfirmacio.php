<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Content-Type: application/json; charset=utf-8');
require_once dirname(__DIR__, 2) . '/inc/CampusPaymentSession.php';

try {
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {
        header('Allow: POST');
        throw new RuntimeException('UC107_RECOVERY_METHOD_NOT_ALLOWED',405);
    }
    if (($_SERVER['HTTP_SEC_FETCH_SITE']??'same-origin')!=='same-origin') {
        throw new RuntimeException('UC107_RECOVERY_NOT_AUTHORIZED',403);
    }
    $root=getenv('PRISMA_COURSE_ACCESS_CODE_ROOT');
    $codeRoot=is_string($root)?realpath($root):false;
    if ($codeRoot===false||!str_starts_with($codeRoot,'/')) {
        throw new RuntimeException('UC107_RECOVERY_UNAVAILABLE',503);
    }
    foreach (['inc/PrismaPayUrls.php','inc/Uc107RecoverySignedProtocol.php',
        'inc/Uc107RecoveryPrivateClient.php', 'inc/Uc106VerifiedCampusAccess.php',
        'inc/ExistingCoursePaymentAccess.php', 'inc/WebDatabaseConfig.php',
        'CourseCheckoutToken.php'] as $file) {
        if (!is_file($codeRoot.'/'.$file)||!is_readable($codeRoot.'/'.$file)) {
            throw new RuntimeException('UC107_RECOVERY_UNAVAILABLE',503);
        }
    }
    require_once $codeRoot.'/inc/Uc107RecoveryPrivateClient.php';
    require_once $codeRoot.'/inc/Uc106VerifiedCampusAccess.php';
    $principal=CampusPaymentSession::principal();
    $sesskey=$_POST['sesskey']??null;
    if (!is_string($sesskey) || !function_exists('confirm_sesskey')
        || !confirm_sesskey($sesskey)) {
        throw new RuntimeException('UC107_RECOVERY_NOT_AUTHORIZED',403);
    }
    $rawId=$_POST['idInsc']??null;
    if (!is_string($rawId)||preg_match('/^[1-9][0-9]*$/D',$rawId)!==1) {
        throw new RuntimeException('UC107_RECOVERY_NOT_AVAILABLE',409);
    }
    // UC107 is a separate, still gated circuit. Deny unless this exact
    // enrollment belongs to the current verified Moodle account in WEB.
    $db=ExistingCoursePaymentAccess::connect();
    try { Uc106VerifiedCampusAccess::assertBoundEnrollment($db,$principal,$rawId); }
    finally { $db->close(); }
    // The private HMAC carries the stable principal. WEB rechecks the VERIFIED
    // binding under lock; Moodle.username never substitutes WEB.USUARI.
    $url=Uc107RecoveryPrivateClient::portal($principal,$rawId);
    echo json_encode(['ok'=>true,'url'=>$url],JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $code=(int)$error->getCode();
    http_response_code(in_array($code,[401,403,405,409],true)?$code:503);
    echo '{"ok":false,"message":"No es pot recuperar aquest comprovant. Consulta secretaria."}';
}
