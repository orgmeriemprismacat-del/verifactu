<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
try {
    require_once dirname(__DIR__, 2) . '/app/PrismaWebLayout.php';
    if (getenv('SIF_ENV') !== 'development' || getenv('WEB_ERROR_NOTIFICATIONS_FEED_ENABLED') !== '1'
        || ($_SERVER['HTTP_HOST'] ?? '') !== 'web-dev.prisma.cat'
        || ($_SERVER['HTTPS'] ?? '') !== 'on') {
        http_response_code(404); exit;
    }
    require_once PrismaWebLayout::path('inc/ApplicationErrorNotificationFeedProtocol.php');
    require_once PrismaWebLayout::path('inc/ApplicationErrorNotificationJournal.php');
    $body = (string)file_get_contents('php://input', false, null, 0, 513);
    $request = ApplicationErrorNotificationFeedProtocol::verify($_SERVER, $body,
        (string)getenv('WEB_ERROR_NOTIFICATIONS_HMAC_SECRET'));
    $page = ApplicationErrorNotificationJournal::page(dirname(__DIR__, 2),
        $request['stream'], $request['offset'], $request['limit']);
    echo json_encode($page, JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $status = in_array($error->getCode(), [403,422], true) ? (int)$error->getCode() : 503;
    http_response_code($status);
    echo json_encode(['error' => 'ERROR_FEED_UNAVAILABLE']);
}
