<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');


/**
 * GRUP historical Redsys V1 callback drain.
 *
 * The original handler trusted unsigned GET (IDPAG, payment amount, buyer)
 * and could issue a legacy F1 without authenticating the signed callback.
 * Existing bank notifications MUST be retained for reconciliation, but a
 * signature alone cannot prove which enrollment or invoice they belong to.
 *
 * DO NOT revive legacy fiscal writes, emails or registration changes here.
 * New GRUP checkouts must use the PAY -> SIF signed-intent path.
 */
header('Cache-Control: no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Content-Type: text/plain; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed');
}

require_once PrismaWebLayout::path('inc/apiRedsys.php');
require_once PrismaWebLayout::path('inc/GroupLegacyCallbackVerifier.php');
require_once PrismaWebLayout::path('inc/GroupLegacyReviewInbox.php');

// The old key must be supplied through private runtime configuration.
// Deliberately NO fallback to a source-code secret or a new SIF key.
$key = trim((string) getenv('SIF_GROUP_LEGACY_REDSYS_KEY'));
$merchant = trim((string) getenv('SIF_GROUP_LEGACY_REDSYS_MERCHANT_CODE'));
$terminal = trim((string) getenv('SIF_GROUP_LEGACY_REDSYS_TERMINAL'));
if ($key === '' || $merchant === '' || $terminal === '') {
    error_log('GRUP V1 historical callback configuration unavailable');
    http_response_code(503);
    exit('Notification verification temporarily unavailable');
}

try {
    $verified = GroupLegacyCallbackVerifier::verify($_POST, $key, $merchant, $terminal);
} catch (Throwable $exception) {
    error_log('GRUP V1 callback signature or signed contract rejected: ' . get_class($exception));
    http_response_code(403);
    exit('Invalid notification');
}

try {
    GroupLegacyReviewInbox::store($verified, $_GET, $_POST);
} catch (Throwable $exception) {
    // Retry is required unless the signed notification has durable custody.
    error_log('GRUP V1 callback review custody unavailable: ' . get_class($exception));
    http_response_code(503);
    exit('Review custody temporarily unavailable');
}

// 200 acknowledges durable evidence only: NOT a CHARGE, F1, enrollment,
// cleared debt, credit balance, settlement, or authorized payer switch.
http_response_code(200);
exit('OK');
