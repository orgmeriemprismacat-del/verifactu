<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'none'");
if (($_SERVER['REQUEST_METHOD']??null)!=='POST') {
    header('Allow: POST'); http_response_code(405); echo '{"ok":false}'; return;
}
if (getenv('UC111_PORTAL_EVIDENCE_ENABLED')!=='1') {
    http_response_code(503); echo '{"ok":false}'; return;
}
try {
    require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');
    require_once PrismaWebLayout::path('inc/Uc111PortalEvidenceSignedProtocol.php');
    require_once PrismaWebLayout::path('inc/Uc111PortalEvidenceAdmission.php');
    require_once PrismaWebLayout::path('inc/SifNovicePrivateEvidenceClient.php');
    require_once PrismaWebLayout::path('inc/Uc106VerifiedCampusAccess.php');
    require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
    require_once PrismaWebLayout::path('inc/WebDatabaseConfig.php');
    $expectedHost=parse_url(PrismaPayUrls::webBase(),PHP_URL_HOST);
    if (!in_array(strtolower((string)($_SERVER['HTTPS']??'')),['on','1'],true)
        || ($_SERVER['HTTP_HOST']??null)!==$expectedHost
        || ($_SERVER['CONTENT_TYPE']??null)!=='application/json') {
        throw new RuntimeException('UC111_EVIDENCE_UNAVAILABLE',503);
    }
    $limit=intdiv(Uc111PortalEvidenceSignedProtocol::MAX_BYTES+2,3)*4+4096;
    $contentLength=$_SERVER['CONTENT_LENGTH']??null;
    if (!is_string($contentLength) || !ctype_digit($contentLength)
        || (int)$contentLength<1 || (int)$contentLength>$limit) {
        throw new RuntimeException('UC111_EVIDENCE_INVALID',422);
    }
    $input=fopen('php://input','rb');
    if ($input===false) throw new RuntimeException('UC111_EVIDENCE_INVALID',422);
    try { $raw=stream_get_contents($input,$limit+1); }
    finally { fclose($input); }
    if (!is_string($raw)||strlen($raw)!==(int)$contentLength) {
        throw new RuntimeException('UC111_EVIDENCE_INVALID',422);
    }
    $data=Uc111PortalEvidenceSignedProtocol::verify($_SERVER,$raw);
    $principal=['origin'=>$data['moodle_origin'],
        'user_id'=>$data['moodle_user_id'],'username'=>$data['moodle_username']];
    $id=$data['id_insc'];
    $cfg=WebDatabaseConfig::read();
    $db=new mysqli($cfg['host'],$cfg['user'],$cfg['password'],$cfg['name'],$cfg['port']);
    if ($db->connect_errno || !$db->set_charset('utf8mb4')) {
        throw new RuntimeException('UC111_EVIDENCE_DB_UNAVAILABLE',503);
    }
    $active=false;
    try {
        Uc111PortalEvidenceAdmission::assertInnoDb($db);
        if (!$db->begin_transaction()) throw new RuntimeException('UC111_EVIDENCE_DB_UNAVAILABLE',503);
        $active=true;
        // DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02: use the authenticated
        // canonical Moodle username against WEB.inscripcions.USUARI, never Moodle.user.id or manual VERIFIED binding.
        Uc106VerifiedCampusAccess::assertBoundEnrollment($db,$principal,$id,true);
        Uc111PortalEvidenceAdmission::assertPendingJasom($db,$id);
        $result=(new SifNovicePrivateEvidenceClient())->submitVerifiedPortalBytes(
            (int)$id,$data['evidence_bytes'],$data['mime_type']
        );
        unset($data['evidence_bytes']);
        if (($result['storage_status']??null)!=='READY') {
            throw new RuntimeException('UC111_EVIDENCE_OUTCOME_REQUIRES_REVIEW',503);
        }
        if (!$db->commit()) throw new RuntimeException('UC111_EVIDENCE_COMMIT_UNCERTAIN',503);
        $active=false;
    } finally {
        if ($active) { try { $db->rollback(); } catch (Throwable $ignored) {} }
        $db->close();
    }
    echo '{"ok":true,"storage_status":"READY"}';
} catch (Throwable $ignored) {
    // A remote store may already have committed. Never retry automatically.
    http_response_code(503);
    echo '{"ok":false}';
}
