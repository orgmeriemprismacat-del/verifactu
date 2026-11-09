<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');


/**
 * UC-014 TALLER V1 draining endpoint.
 *
 * The historic callback used unsigned GET IDPAG to issue invoices and update
 * the WEB payment balance. No new TALLER legacy attempt is created outside
 * Redsys TEST. Any outstanding V1 callback is now archived for reconciliation,
 * NEVER automatically settled, because the old attempt has no immutable SIF
 * order-to-enrollment binding. The SIF V2 callback uses a different endpoint.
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
require_once PrismaWebLayout::path('inc/TallerLegacyAmountGuard.php');
require_once PrismaWebLayout::path('inc/TallerLegacyCallbackVerifier.php');
require_once PrismaWebLayout::path('inc/TallerLegacyReviewInbox.php');

try {
    $verified = TallerLegacyCallbackVerifier::verify(
        $_POST,
        $_GET,
        trim((string) getenv('REDSYS_MERCHANT_KEY')),
        trim((string) getenv('REDSYS_MERCHANT_CODE')),
        trim((string) getenv('REDSYS_TERMINAL'))
    );
} catch (Throwable $exception) {
    // No customer identifiers or callback payloads are sent to the logs.
    error_log('TALLER V1 notification signature/identity rejected: ' . get_class($exception));
    http_response_code(403);
    exit('Invalid notification');
}

try {
    TallerLegacyReviewInbox::store($verified, $_GET, $_POST);
} catch (Throwable $exception) {
    // A 503 asks Redsys to retry. Do NOT send 200 until durable custody exists.
    error_log('TALLER V1 notification custody failed: ' . get_class($exception));
    http_response_code(503);
    exit('Review inbox unavailable');
}

// This acknowledgement means only "signed notification archived for review".
// It NEVER means paid, invoiced, booked, or processed by SIF.
// The old invoicing/inscription/email side effects are intentionally removed.
http_response_code(200);
exit('OK');
