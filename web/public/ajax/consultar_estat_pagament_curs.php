<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo '{"ok":false,"error":"METHOD_NOT_ALLOWED"}';
    exit;
}
try {
    require_once PrismaWebLayout::path('inc/PayCourseReturnContext.php');
    require_once PrismaWebLayout::path('inc/PayCourseStatusClient.php');
    PayCourseReturnContext::assertPayHost();
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest'
        || (isset($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN'] !== PrismaPayUrls::base())
        || (isset($_SERVER['HTTP_SEC_FETCH_SITE']) && $_SERVER['HTTP_SEC_FETCH_SITE'] !== 'same-origin')) {
        throw new RuntimeException('STATUS_ORIGIN_INVALID', 403);
    }
    $identity = PayCourseReturnContext::resolve($_GET['view'] ?? null);
    $payment = (new PayCourseStatusClient())->read($identity['ds_order'], $identity['idpag']);
    require_once PrismaWebLayout::path('inc/PayReturnNavigation.php');
    $continuation = PayReturnNavigation::link('course',(int)$identity['idpag'],(string)($_GET['view']??''));
    if($continuation!==null)$payment['return_url']=$continuation;
    echo json_encode(['ok' => true, 'payment' => $payment], JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $code = in_array($error->getCode(), [403, 410], true) ? $error->getCode() : 503;
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $code === 503 ? 'STATUS_UNAVAILABLE' : 'CONTEXT_UNAVAILABLE']);
}
