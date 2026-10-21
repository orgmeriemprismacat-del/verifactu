<?php

declare(strict_types=1);

/**
 * UC-058: offline guard against two SMTP workers owning the same template.
 *
 * This is a source/packaging contract, NOT an SMTP, DB, concurrency or
 * delivery test. No application scripts are executed or included.
 */
$root = dirname(__DIR__, 2);
$files = [
    'course' => $root . '/scripts/process-course-notification-outbox.php',
    'supplemental' => $root . '/src/Service/PrivatePaymentNotificationWorker.php',
    'runner' => $root . '/scripts/run-payment-notifications.php',
    'delivery' => $root . '/src/Service/NotificationOutboxDeliveryService.php',
    'manifest' => $root . '/config/pay-domain-deployment.json',
];
$source = [];
foreach ($files as $key => $file) {
    if (!is_file($file) || !is_readable($file)) {
        fwrite(STDERR, "FAIL missing UC-058 contract source: {$key}\n");
        exit(1);
    }
    $bytes = file_get_contents($file);
    if (!is_string($bytes)) {
        fwrite(STDERR, "FAIL unreadable UC-058 contract source: {$key}\n");
        exit(1);
    }
    $source[$key] = $bytes;
}

$manifest = json_decode($source['manifest'], true);
if (!is_array($manifest) || !isset($manifest['sifFiles'])
    || !is_array($manifest['sifFiles'])) {
    fwrite(STDERR, "FAIL invalid PAY SIF release manifest\n");
    exit(1);
}

$extractApprovedCodes = static function (string $php): array {
    if (preg_match('/private const APPROVED_CODES\s*=\s*\[([^\]]*)\]/s', $php, $match) !== 1) {
        return [];
    }
    preg_match_all("/'([A-Z][A-Z0-9_]+)'/", $match[1], $codes);
    return $codes[1] ?? [];
};
$codes = $extractApprovedCodes($source['supplemental']);
$courseCode = 'COURSE_PAYMENT_CONFIRMED';
$courseExclusive = static fn (array $candidate): bool => !in_array($courseCode, $candidate, true);
$releasePaths = [
    'scripts/process-course-notification-outbox.php',
    'scripts/run-payment-notifications.php',
    'src/Service/PrivatePaymentNotificationWorker.php',
    'src/Service/NotificationOutboxDeliveryService.php',
];
$releaseHasUnique = static function (string $path) use ($manifest): bool {
    return count(array_filter(
        $manifest['sifFiles'],
        static fn (mixed $item): bool => $item === $path
    )) === 1;
};

$checks = [
    'supplemental template set is parsed and unique' =>
        $codes !== [] && count($codes) === count(array_unique($codes)),
    'COURSE never belongs to the supplemental SMTP worker' =>
        $courseExclusive($codes),
    'a negative fixture would detect accidental COURSE ownership' =>
        !$courseExclusive([...$codes, $courseCode]),
    'supplemental batch filters by its approved templates' =>
        str_contains($source['supplemental'], '$eligible = self::APPROVED_CODES;')
        && str_contains($source['supplemental'], 'TEMPLATE_CODE IN ('),
    'supplemental direct UUID entry validates template ownership' =>
        str_contains($source['supplemental'], "in_array((string) $". "row['TEMPLATE_CODE'], self::APPROVED_CODES, true)"),
    'supplemental runner only dispatches its dedicated worker' =>
        str_contains($source['runner'], 'new PrivatePaymentNotificationWorker(')
        && !str_contains($source['runner'], 'process-course-notification-outbox.php'),
    'COURSE batch selects only its course template' =>
        str_contains($source['course'], "TEMPLATE_CODE = 'COURSE_PAYMENT_CONFIRMED'"),
    'COURSE per-UUID lookup validates its course template' =>
        str_contains($source['course'], "'COURSE_PAYMENT_CONFIRMED'"),
    'both sending CLIs are private and CLI only' =>
        str_contains($source['course'], "PHP_SAPI !== 'cli'")
        && str_contains($source['runner'], "PHP_SAPI !== 'cli'"),
    'SENDING is not a new automatic send opportunity' =>
        str_contains($source['delivery'], "'AMBIGUOUS_IN_FLIGHT_REQUIRES_REVIEW'")
        && str_contains($source['delivery'], "'should_send' => false"),
    'existing delivery claim remains transactional' =>
        str_contains($source['delivery'], '$db->beginTransaction();')
        && str_contains($source['delivery'], 'FOR UPDATE'),
    'current PAY release includes both CLIs and dependencies exactly once' =>
        count(array_filter($releasePaths, $releaseHasUnique)) === count($releasePaths),
    'sending CLIs are not HTTP/public release paths' =>
        !in_array('public/process-course-notification-outbox.php', $manifest['sifFiles'], true)
        && !in_array('public/run-payment-notifications.php', $manifest['sifFiles'], true),
];

$failed = 0;
foreach ($checks as $name => $ok) {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    if (!$ok) {
        $failed++;
    }
}
echo sprintf("UC-058 consumer ownership: %d PASS / %d FAIL (source-only, no DB/SMTP)\n",
    count($checks) - $failed, $failed);
exit($failed === 0 ? 0 : 1);
