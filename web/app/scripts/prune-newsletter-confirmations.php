<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/NewsletterConfirmationCapability.php');

// Run with the same SIF_ENV and OS user as WEB. This never reads subscriber
// lists, queries a DB, sends mail, or activates a scheduler.
try {
    if ($argc > 2 || (isset($argv[1]) && preg_match('/^[1-9][0-9]{0,4}$/D', $argv[1]) !== 1)) {
        throw new InvalidArgumentException('INVALID_CLEANUP_LIMIT');
    }
    $capability = new NewsletterConfirmationCapability();
    $result = $capability->cleanupExpired(isset($argv[1]) ? (int) $argv[1] : 1000);
    echo json_encode(['scope'=>'EXPIRED_NEWSLETTER_CAPABILITIES_ONLY'] + $result, JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, "NEWSLETTER_CAPABILITY_CLEANUP_UNAVAILABLE\n");
    exit(1);
}
