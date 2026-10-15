<?php

declare(strict_types=1);

/**
 * UC-058 static contract for the COURSE notification CLI worker.
 * This test has no DB, SMTP, fiscal, or external side effects.
 */
$path = __DIR__ . '/../../scripts/process-course-notification-outbox.php';
if (!is_file($path)) {
    fwrite(STDERR, "FAIL: course runner not found\n");
    exit(1);
}
$source = file_get_contents($path);
if (!is_string($source)) {
    fwrite(STDERR, "FAIL: cannot read course runner\n");
    exit(1);
}
$markers = [
    'dev_guard' => 'SIF_DEV_SMTP_TEST_RECIPIENT_REQUIRED',
    'smtp_setup' => '    $mail = buildMailer();',
    'html_render' => "renderCoursePaymentHtml(\$payload, \$recipient['name'])",
    'text_render' => "renderCoursePaymentText(\$payload, \$recipient['name'])",
    'claim' => "    \$claim = \$delivery->claim(\$sifDb, \$uuid, 'SMTP');",
    'send' => '        $accepted = $mail->send();',
];
$positions = [];
foreach ($markers as $label => $marker) {
    $position = strpos($source, $marker);
    if ($position === false) {
        fwrite(STDERR, "FAIL: missing {$label}\n");
        exit(1);
    }
    $positions[$label] = $position;
}
if (!($positions['dev_guard'] < $positions['smtp_setup']
    && $positions['smtp_setup'] < $positions['html_render']
    && $positions['html_render'] < $positions['claim']
    && $positions['text_render'] < $positions['claim']
    && $positions['claim'] < $positions['send'])
    || substr_count($source, '$mail->send();') !== 1
    || substr_count($source, '$delivery->claim($sifDb, $uuid,') !== 1
) {
    fwrite(STDERR, "FAIL: unsafe COURSE preparation/claim order\n");
    exit(1);
}
echo "PASS: UC-058 COURSE static pre-claim contract\n";
