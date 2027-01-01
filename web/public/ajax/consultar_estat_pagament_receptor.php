<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

require_once PrismaWebLayout::path('inc/RecipientScopedReturnContext.php');
require_once PrismaWebLayout::path('inc/SifRecipientPaymentIntentClient.php');
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer'); header('X-Content-Type-Options: nosniff'); header('X-Robots-Tag: noindex, nofollow, noarchive');
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') { header('Allow: GET'); throw new RuntimeException('METHOD_NOT_ALLOWED', 405); }
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest'
        || (isset($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN'] !== PrismaPayUrls::base())
        || (isset($_SERVER['HTTP_SEC_FETCH_SITE']) && $_SERVER['HTTP_SEC_FETCH_SITE'] !== 'same-origin')
        || count($_GET) !== 1 || !array_key_exists('view', $_GET)) {
        throw new RuntimeException('STATUS_ORIGIN_INVALID', 403);
    }
    $identity = RecipientScopedReturnContext::resolve($_GET['view']);
    $client = new SifRecipientPaymentIntentClient();
    $payment = $client->status($identity);

    $payment['summary'] = RecipientScopedReturnContext::summary($_GET['view'], $payment);
    require_once PrismaWebLayout::path('inc/PayReturnNavigation.php');
    $continuation = PayReturnNavigation::link('recipient',(int)$identity['idpag'],(string)($_GET['view']??''));
    if($continuation!==null)$payment['return_url']=$continuation;
    echo json_encode(['ok' => true, 'payment' => $payment], JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    http_response_code(in_array($e->getCode(), [403, 405, 410], true) ? $e->getCode() : 503);
    echo '{"ok":false,"error":"STATUS_UNAVAILABLE"}';
}
