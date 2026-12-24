<?php

declare(strict_types=1);

// Three standalone HTTP method attempts while the candidate is disabled.
// The includes must return before session bootstrap, DB, HMAC and SMTP.
putenv('SIF_NOVICE_SECRETARY_DECISION_ENABLED=0');
putenv('SIF_NOVICE_SECRETARY_CUTOVER_QUALIFIED=0');
$target = dirname(__DIR__) . '/app/ajax/alumnes/sendMsgValidatProfessorNovell.php';
$passed = 0;
$messages = [];
foreach (['GET', 'POST', 'PUT'] as $method) {
    $_SERVER['REQUEST_METHOD'] = $method;
    $_POST = ['idInsc' => '13', 'verificat' => '1', 'requestId' => 'test-only'];
    $_SESSION = ['uc111_test_sentinel' => 'unchanged'];
    http_response_code(200);
    ob_start();
    include $target;
    $json = json_decode((string) ob_get_clean(), true);
    if (http_response_code() !== 503
        || ($json['error_code'] ?? '') !== 'UC111_SECRETARY_CUTOVER_PENDING'
        || ($json['mutation_performed'] ?? null) !== false
        || ($json['notification_queued'] ?? null) !== false
        || $_SESSION !== ['uc111_test_sentinel' => 'unchanged']
        || session_status() === PHP_SESSION_ACTIVE
    ) {
        throw new RuntimeException('UC-111 disabled boundary failed for ' . $method);
    }
    $messages[] = '[PASS] UC-111 disabled ' . $method . ' without dependencies or side effects';
    ++$passed;
}
echo implode(PHP_EOL, $messages), PHP_EOL;
echo "UC-111 secretary default-off: {$passed} PASS / 0 FAIL (offline)\n";
