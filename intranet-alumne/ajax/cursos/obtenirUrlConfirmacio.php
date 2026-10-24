<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Content-Type: application/json; charset=utf-8');

try {
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {
        header('Allow: POST');
        throw new RuntimeException('UC107_RECOVERY_METHOD_NOT_ALLOWED',405);
    }
    if (($_SERVER['HTTP_SEC_FETCH_SITE']??'same-origin')!=='same-origin') {
        throw new RuntimeException('UC107_RECOVERY_NOT_AUTHORIZED',403);
    }
    // Check method/origin first: never bootstrap Moodle for rejected POSTs.
    $sessionHelper=dirname(__DIR__, 2).'/inc/CampusPaymentSession.php';
    if (!is_file($sessionHelper)||!is_readable($sessionHelper)) {
        throw new RuntimeException('UC107_RECOVERY_UNAVAILABLE',503);
    }
    require_once $sessionHelper;
    $root=getenv('PRISMA_COURSE_ACCESS_CODE_ROOT');
    $codeRoot=is_string($root)?realpath($root):false;
    $portalRoot=realpath(dirname(__DIR__, 2));
    $configuredPublicRoot=$_SERVER['DOCUMENT_ROOT']??null;
    $publicRoot=is_string($configuredPublicRoot)&&$configuredPublicRoot!==''
        ?realpath($configuredPublicRoot):false;
    if (($configuredPublicRoot!==null&&$configuredPublicRoot!==''&&$publicRoot===false)
        ||$codeRoot===false||!str_starts_with($codeRoot,'/')
        ||$portalRoot===false||$codeRoot===$portalRoot
        ||str_starts_with($codeRoot,$portalRoot.'/')
        ||($publicRoot!==false&&($codeRoot===$publicRoot
            ||str_starts_with($codeRoot,rtrim($publicRoot,'/').'/')))) {
        throw new RuntimeException('UC107_RECOVERY_UNAVAILABLE',503);
    }
    // Private directories alone do not make individual PHP files private:
    // reject symlinks resolving inside the public Moodle portal before includes.
    // Include the resolved (checked) targets, not a second pathname lookup.
    $privateFiles=[];
    foreach (['inc/PrismaPayUrls.php','inc/Uc107RecoverySignedProtocol.php',
        'inc/Uc107RecoveryPrivateClient.php', 'inc/Uc106VerifiedCampusAccess.php',
        'inc/ExistingCoursePaymentAccess.php', 'inc/WebDatabaseConfig.php',
        'CourseCheckoutToken.php'] as $file) {
        $target=realpath($codeRoot.'/'.$file);
        if ($target===false||!is_file($target)||!is_readable($target)
            ||$target===$portalRoot||str_starts_with($target,$portalRoot.'/')
            ||($publicRoot!==false&&($target===$publicRoot
                ||str_starts_with($target,rtrim($publicRoot,'/').'/')))) {
            throw new RuntimeException('UC107_RECOVERY_UNAVAILABLE',503);
        }
        $privateFiles[$file]=$target;
    }
    require_once $privateFiles['inc/Uc107RecoveryPrivateClient.php'];
    require_once $privateFiles['inc/Uc106VerifiedCampusAccess.php'];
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
    // UC107 is still gated. Check the original Moodle username ↔ WEB.USUARI
    // against the exact enrollment, not a new manually verified binding.
    $db=ExistingCoursePaymentAccess::connect();
    try { Uc106VerifiedCampusAccess::assertBoundEnrollment($db,$principal,$rawId); }
    finally { $db->close(); }
    // The private HMAC carries the authenticated Moodle principal. WEB
    // checks Moodle.username=WEB.USUARI under lock before any V2 token.
    $url=Uc107RecoveryPrivateClient::portal($principal,$rawId);
    echo json_encode(['ok'=>true,'url'=>$url],JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $code=(int)$error->getCode();
    http_response_code(in_array($code,[401,403,405,409],true)?$code:503);
    echo '{"ok":false,"message":"No es pot recuperar aquest comprovant. Consulta secretaria."}';
}
