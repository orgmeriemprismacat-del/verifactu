<?php
declare(strict_types=1);

/**
 * Shared pre-cutover Redsys callback entrypoint.
 *
 * No WEB DB connection, SIF payment registration, fiscal issuance, mail or
 * enrollment mutation is permitted on this path. All channels use the SIF
 * /api/redsys/callback.php for NEW, intent-bound callbacks.
 */
final class LegacyRedsysCallbackHandler
{
    public static function run(string $channel): void
    {
        header('Cache-Control: no-store, max-age=0');
        header('Pragma: no-cache');
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        header('X-Robots-Tag: noindex, nofollow');
        header('Content-Type: text/plain; charset=UTF-8');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            header('Allow: POST');
            http_response_code(405);
            exit('Method not allowed');
        }
        require_once __DIR__ . '/apiRedsys.php';
        require_once __DIR__ . '/LegacyRedsysCallbackVerifier.php';
        require_once __DIR__ . '/LegacyRedsysReviewInbox.php';
        try {
            $receipt = LegacyRedsysCallbackVerifier::verify($_POST, $_GET, $channel);
        } catch (Throwable $error) {
            // Never echo details or untrusted payloads in responses/logs.
            error_log('Legacy Redsys notification rejected: ' . get_class($error));
            if (in_array($error->getMessage(), [
                'LEGACY_REDSYS_KEY_NOT_CONFIGURED',
                'LEGACY_REDSYS_MERCHANT_CONFIG_MISSING',
            ], true)) {
                // Infrastructure is broken; ask Redsys to retry, not to discard
                // an authentic pre-cutover bank charge.
                http_response_code(503);
                exit('Verification temporarily unavailable');
            }
            http_response_code(403);
            exit('Invalid notification');
        }
        try {
            LegacyRedsysReviewInbox::store($receipt, $_POST, $_GET);
        } catch (Throwable $error) {
            // Do NOT acknowledge before durable, complete custody. Redsys
            // retries cannot duplicate invoices or payments on this endpoint.
            error_log('Legacy Redsys evidence custody unavailable: ' . get_class($error));
            http_response_code(503);
            exit('Review custody unavailable');
        }
        // A 200 confirms RECEIPT CUSTODY ONLY. An old valid/late/revoked/
        // expired order may still require manual finance reconciliation.
        http_response_code(200);
        exit('OK');
    }
}
