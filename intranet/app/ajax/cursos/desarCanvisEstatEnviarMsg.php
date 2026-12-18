<?php
declare(strict_types=1);
// Original endpoint: read-only impact or explicitly opted-in DEV ordinary transition.
header('Cache-Control: private, no-store, max-age=0');
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

try {
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {
        header('Allow: POST');
        throw new RuntimeException('METHOD_NOT_ALLOWED',405);
    }
    $body=file_get_contents('php://input',false,null,0,8193);
    if (!is_string($body) || strlen($body)>8192) throw new RuntimeException('BODY_TOO_LARGE',413);
    require_once dirname(__DIR__,2).'/CourseStatusPreviewBridge.php';
    $result=CourseStatusPreviewBridge::run($_SERVER,$body);
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $e) {
    $code=(int)$e->getCode();
    $status=in_array($code,[401,403,405,409,413,415,422,503],true)?$code:503;
    http_response_code($status);
    // Never return SQL, credentials, personal data or raw exception messages.
    echo json_encode(['status'=>match($status) {
        401=>'SESSION_REQUIRED',403=>'ACCESS_DENIED',409=>'STALE_OR_UNAVAILABLE_EDITION',
        405=>'METHOD_NOT_ALLOWED',413=>'BODY_TOO_LARGE',415=>'JSON_REQUIRED',
        422=>'INVALID_REQUEST',default=>'PREVIEW_UNAVAILABLE_OR_EXECUTION_BLOCKED',
    },'execution_allowed'=>false],JSON_THROW_ON_ERROR);
}
