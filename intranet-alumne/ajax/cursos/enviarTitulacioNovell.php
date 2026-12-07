<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
if (($_SERVER['REQUEST_METHOD'] ?? null) !== 'POST') {
    header('Allow: POST'); http_response_code(405); echo '{"ok":false}'; return;
}
if (getenv('UC111_PORTAL_EVIDENCE_ENABLED') !== '1') {
    http_response_code(503); echo '{"ok":false}'; return;
}
try {
    $configured=getenv('PRISMA_COURSE_ACCESS_CODE_ROOT');
    $codeRoot=is_string($configured)?realpath($configured):false;
    $portalRoot=realpath(dirname(__DIR__,2));
    $documentRootRaw=$_SERVER['DOCUMENT_ROOT']??'';
    $documentRoot=is_string($documentRootRaw)&&$documentRootRaw!=='' ? realpath($documentRootRaw) : null;
    if ($codeRoot===false || !str_starts_with($codeRoot,'/') || $portalRoot===false
        || $documentRoot===false
        || $codeRoot===$portalRoot || str_starts_with($codeRoot,$portalRoot.'/')) {
        throw new RuntimeException('UC111_EVIDENCE_UNAVAILABLE',503);
    }
    $privateRoot=realpath(is_file($codeRoot.'/app/PrismaWebLayout.php') ? $codeRoot.'/app' : $codeRoot);
    $layout=$privateRoot===false ? false : realpath($privateRoot.'/PrismaWebLayout.php');
    if ($privateRoot===false || $layout===false || !is_file($layout) || !is_readable($layout)
        || !str_starts_with($layout,$privateRoot.'/')
        || $privateRoot===$portalRoot || str_starts_with($privateRoot,$portalRoot.'/')
        || str_starts_with($layout,$portalRoot.'/')
        || (is_string($documentRoot) && ($privateRoot===$documentRoot
            || str_starts_with($privateRoot,$documentRoot.'/')))) {
        throw new RuntimeException('UC111_EVIDENCE_UNAVAILABLE',503);
    }
    require_once $layout;
    $paths=[];
    foreach (['inc/Uc106VerifiedCampusAccess.php','inc/ExistingCoursePaymentAccess.php',
              'inc/Uc111PortalEvidencePrivateClient.php','inc/Uc111PortalEvidenceSignedProtocol.php',
              'inc/WebDatabaseConfig.php','inc/PrismaPayUrls.php','CourseCheckoutToken.php'] as $file) {
        $target=realpath(PrismaWebLayout::path($file));
        if ($target===false || !is_file($target) || !is_readable($target)
            || !str_starts_with($target,$privateRoot.'/')
            || str_starts_with($target,$portalRoot.'/')) {
            throw new RuntimeException('UC111_EVIDENCE_UNAVAILABLE',503);
        }
        $paths[$file]=$target;
    }
    // CampusPaymentSession validates the environment through this class before
    // it opens Moodle. It must be available in a fresh PHP request as well.
    require_once $paths['inc/PrismaPayUrls.php'];
    require_once dirname(__DIR__,2) . '/inc/CampusPaymentSession.php';
    $principal=CampusPaymentSession::principal();
    if (($fetchSite=$_SERVER['HTTP_SEC_FETCH_SITE']??null)!==null && $fetchSite!=='same-origin') {
        throw new RuntimeException('UC111_EVIDENCE_FORBIDDEN',403);
    }
    if (isset($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN']!==$principal['origin']) {
        throw new RuntimeException('UC111_EVIDENCE_FORBIDDEN',403);
    }
    if (!is_string($_POST['sesskey']??null) || !function_exists('confirm_sesskey')
        || !confirm_sesskey($_POST['sesskey'])) {
        throw new RuntimeException('UC111_EVIDENCE_FORBIDDEN',403);
    }
    $id=$_POST['idInsc']??null;
    if (!is_string($id) || preg_match('/^[1-9][0-9]*$/D',$id)!==1
        || filter_var($id,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false) {
        throw new RuntimeException('UC111_EVIDENCE_INVALID',422);
    }
    require_once $paths['inc/Uc106VerifiedCampusAccess.php'];
    require_once $paths['inc/Uc111PortalEvidencePrivateClient.php'];
    $db=ExistingCoursePaymentAccess::connect();
    try { Uc106VerifiedCampusAccess::assertBoundEnrollment($db,$principal,$id); }
    finally { $db->close(); }
    $upload=$_FILES['file']??null;
    if (!is_array($upload)) throw new RuntimeException('UC111_EVIDENCE_INVALID',422);
    $result=(new Uc111PortalEvidencePrivateClient())->send($principal,$id,$upload);
    echo json_encode(['ok'=>true,'storage_status'=>$result['storage_status']],JSON_THROW_ON_ERROR);
} catch (Throwable $ignored) {
    // No PII, course owner, MIME, SQL, paths, session or transport details.
    http_response_code(503);
    echo '{"ok":false,"message":"No s’ha pogut confirmar la custòdia. Contacta amb secretaria."}';
}
