<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');


/**
 * Signed backend-only recovery endpoint on the selected WEB domain.
 * Publicly routable but NON-PUBLIC contract: no anonymous read or V1 bearer.
 * The WEB server owns params.keyEncriptar and rechecks every enrollment.
 */
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Content-Type: application/json; charset=utf-8');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'none'");

if (($_SERVER['REQUEST_METHOD']??null)!=='POST') {
    header('Allow: POST');
    http_response_code(405);
    echo '{"ok":false}';
    return;
}

try {
    require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
    require_once PrismaWebLayout::path('inc/Uc107RecoverySignedProtocol.php');
    require_once PrismaWebLayout::path('inc/Uc107ConfirmationRecovery.php');
    require_once PrismaWebLayout::path('inc/WebDatabaseConfig.php');

    if (getenv('UC107_CONFIRMATION_RECOVERY_ENABLED')!=='1') {
        throw new RuntimeException('UC107_RECOVERY_UNAVAILABLE',503);
    }
    // No trust in client-controlled X-Forwarded-*; HTTPS vhost must be correct.
    $expectedHost=parse_url(PrismaPayUrls::webBase(),PHP_URL_HOST);
    $https=strtolower((string)($_SERVER['HTTPS']??''));
    if (($https!=='on' && $https!=='1')
        || ($_SERVER['HTTP_HOST']??null)!==$expectedHost) {
        throw new RuntimeException('UC107_RECOVERY_UNAVAILABLE',503);
    }
    $length=$_SERVER['CONTENT_LENGTH']??null;
    if (!is_string($length) || !ctype_digit($length)
        || (int)$length<1 || (int)$length>1536) {
        throw new RuntimeException('UC107_RECOVERY_REQUEST_INVALID',403);
    }
    $raw=file_get_contents('php://input',false,null,0,1537);
    if (!is_string($raw) || strlen($raw)!==(int)$length) {
        throw new RuntimeException('UC107_RECOVERY_REQUEST_INVALID',403);
    }
    $verified=Uc107RecoverySignedProtocol::verify($_SERVER,$raw);
    $data=$verified['payload'];
    $conf=WebDatabaseConfig::read();
    $db=new mysqli($conf['host'],$conf['user'],$conf['password'],$conf['name'],$conf['port']);
    if ($db->connect_errno || !$db->set_charset('utf8mb4')) {
        throw new RuntimeException('UC107_RECOVERY_DB_UNAVAILABLE',503);
    }
    try {
        if ($verified['channel']==='PORTAL') {
            $url=Uc107ConfirmationRecovery::forStudent(
                $db,[
                    'origin'=>$data['moodleOrigin'],
                    'user_id'=>$data['moodleUserId'],
                    'username'=>$data['username'],
                ],$data['idInsc'],$verified['request_hash']
            );
        } else {
            $url=Uc107ConfirmationRecovery::forSecretary(
                $db,$data['idInsc'],$data['actor'],$data['roles'],
                $data['verificationRef'],$data['verified'],$verified['request_hash']
            );
        }
    } finally {$db->close();}
    echo json_encode(['ok'=>true,'url'=>$url],JSON_THROW_ON_ERROR);
} catch (Throwable $failure) {
    $code=(int)$failure->getCode();
    http_response_code(in_array($code,[401,403,409,422],true)?$code:503);
    // Never include tokens, keys, table names, SQL, staff/student IDs or stack.
    echo '{"ok":false}';
}
