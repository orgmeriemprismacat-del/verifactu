<?php
declare(strict_types=1);

// CLI-only contract test. It never bootstraps SIF, SQL, SMTP or a real HTTP client.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
if (extension_loaded('curl') || session_status() !== PHP_SESSION_NONE) {
    fwrite(STDERR, "INCOMPLETE: run in a fresh PHP CLI process with -n (no cURL).\n");
    exit(2);
}
$completed = false;
register_shutdown_function(static function () use (&$completed): void {
    if (!$completed) {
        fwrite(STDERR, "INCOMPLETE: intent/return contract aborted.\n");
        exit(2);
    }
});

// Conditional declarations keep the guard above effective even with cURL loaded.
if (!extension_loaded('curl')) {
    foreach (['CURLOPT_POST', 'CURLOPT_POSTFIELDS', 'CURLOPT_RETURNTRANSFER',
        'CURLOPT_CONNECTTIMEOUT', 'CURLOPT_TIMEOUT', 'CURLOPT_SSL_VERIFYPEER',
        'CURLOPT_SSL_VERIFYHOST', 'CURLOPT_HTTPHEADER', 'CURLINFO_RESPONSE_CODE'] as $i => $name) {
        define($name, $i + 1);
    }
    function curl_init(string $url): object { return (object) ['url' => $url, 'options' => []]; }
    function curl_setopt_array(object $handle, array $options): bool { $handle->options = $options; return true; }
    function curl_exec(object $handle): string {
        $GLOBALS['candidate_intent_calls'][] = $handle;
        return json_encode($GLOBALS['candidate_intent_wire'], JSON_THROW_ON_ERROR);
    }
    function curl_getinfo(object $handle, int $option): int { return 200; }
    function curl_error(object $handle): string { return ''; }
    function curl_close(object $handle): void {}
}

$checks = [];
$check = static function (string $name, bool $ok) use (&$checks): void {
    $checks[] = ['name' => $name, 'passed' => $ok];
};
$reject = static function (string $name, callable $action, ?int $code = null) use ($check): void {
    try { $action(); $check($name, false); }
    catch (RuntimeException $error) { $check($name, $code === null || $error->getCode() === $code); }
};
$environment = [];
foreach (['SIF_ENV', 'SIF_INTERNAL_API_BASE_URL', 'SIF_REDSYS_EXPECTED_PAY_HOST',
    'SIF_INTERNAL_API_KEY_ID', 'SIF_INTERNAL_API_SECRET'] as $name) {
    $environment[$name] = getenv($name);
}
$sessionDir = sys_get_temp_dir() . '/prisma-course-contract-' . bin2hex(random_bytes(12));
$setupOk = false;
$failure = null;
try {
    if (!mkdir($sessionDir, 0700)) throw new RuntimeException('TEMP_SESSION_SETUP_FAILED');
    if (ini_set('session.save_handler', 'files') === false
        || ini_set('session.save_path', $sessionDir) === false) {
        throw new RuntimeException('TEMP_SESSION_SETUP_FAILED');
    }
    putenv('SIF_ENV=development');
    putenv('SIF_INTERNAL_API_BASE_URL=https://pay-dev.prisma.cat');
    putenv('SIF_REDSYS_EXPECTED_PAY_HOST=pay-dev.prisma.cat');
    putenv('SIF_INTERNAL_API_KEY_ID=synthetic-course-contract');
    $secret = bin2hex(random_bytes(32));
    putenv('SIF_INTERNAL_API_SECRET=' . $secret);
    $_COOKIE = [];
    $_SERVER['HTTP_HOST'] = 'pay-dev.prisma.cat';
    $_SERVER['HTTP_ORIGIN'] = 'https://pay-dev.prisma.cat';
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['HTTP_SEC_FETCH_SITE'] = 'same-origin';

    require_once dirname(__DIR__) . '/app/SifRedsysCourseIntentClient.php';
    require_once dirname(__DIR__) . '/app/inc/PayCourseReturnContext.php';
    require_once dirname(__DIR__) . '/app/inc/PayCourseStatusClient.php';
    $setupOk = true;
    $GLOBALS['candidate_intent_calls'] = [];
    $intent = ['ds_order' => '1234TEST0001', 'idpag' => '12', 'amount' => '100.00',
        'currency' => 'EUR', 'terminal' => '1', 'status' => 'PENDING'];
    $billing = ['fixture_only' => true]; // Not a claim of accepted fiscal data.
    $GLOBALS['candidate_intent_wire'] = ['ok' => true, 'intent' => $intent];
    $client = new SifRedsysCourseIntentClient();
    $accepted = $client->create(12, '100.00', '1', $billing);
    $check('intent returns the original validated values', $accepted === $intent);
    $view = PayCourseReturnContext::remember($accepted, 12);
    $_COOKIE['PRISMA_PAY_RETURN'] = session_id();
    $check('return selector contains no enrollment or order', preg_match('/^[a-f0-9]{32}$/D', $view) === 1);
    $expires = $_SESSION['course_return_v1'][$view]['expires_at'];
    $reused = PayCourseReturnContext::remember($accepted, 12);
    $check('same intent reuses its selector', $reused === $view);
    $check('same intent does not extend expiry', $_SESSION['course_return_v1'][$view]['expires_at'] === $expires);
    $resolved = PayCourseReturnContext::resolve($view);
    $check('validated string ID becomes exact session ID', $resolved === ['ds_order' => $intent['ds_order'], 'idpag' => 12]);
    $check('session lock is released before status transport', session_status() === PHP_SESSION_NONE);
    $check('session file really exists in isolated directory', count(glob($sessionDir . '/sess_*') ?: []) === 1);

    $verifySignature = static function (string $url, string $body, array $headers, string $path) use ($secret): bool {
        $map = [];
        foreach ($headers as $header) {
            [$name, $value] = explode(': ', $header, 2);
            $map[$name] = $value;
        }
        $canonical = implode("\n", ['POST', $path, $map['X-SIF-Timestamp'],
            $map['X-SIF-Request-Id'], 'pay-prisma-cat', 'PAYMENT_CHANNEL', hash('sha256', $body)]);
        return $url === 'https://pay-dev.prisma.cat' . $path
            && ($map['X-SIF-Actor-Id'] ?? null) === 'pay-prisma-cat'
            && ($map['X-SIF-Actor-Roles'] ?? null) === 'PAYMENT_CHANNEL'
            && hash_equals(hash_hmac('sha256', $canonical, $secret), $map['X-SIF-Signature']);
    };
    $firstCall = $GLOBALS['candidate_intent_calls'][0];
    $check('intent signs its original body and correct endpoint', $verifySignature($firstCall->url,
        $firstCall->options[CURLOPT_POSTFIELDS], $firstCall->options[CURLOPT_HTTPHEADER], '/api/redsys/course-intent.php'));
    $check('intent preserves the supplied billing object', json_decode($firstCall->options[CURLOPT_POSTFIELDS], true)['billing_confirmation'] === $billing);
    $check('intent retains TLS verification options', $firstCall->options[CURLOPT_SSL_VERIFYPEER] === true
        && $firstCall->options[CURLOPT_SSL_VERIFYHOST] === 2);

    // A second tab/attempt may belong to another enrollment; no latest-intent fallback.
    $second = array_replace($intent, ['ds_order' => '1234TEST0002', 'idpag' => 13]);
    $GLOBALS['candidate_intent_wire'] = ['ok' => true, 'intent' => $second];
    $secondAccepted = $client->create(13, '100.00', '1', $billing);
    $secondView = PayCourseReturnContext::remember($secondAccepted, 13);
    $check('two attempts receive distinct selectors', $secondView !== $view);
    $check('first selector still resolves to first attempt', PayCourseReturnContext::resolve($view) === $resolved);
    $check('second selector resolves only to second attempt', PayCourseReturnContext::resolve($secondView) === ['ds_order' => $second['ds_order'], 'idpag' => 13]);

    $statusCalls = [];
    $payment = ['ds_order' => $intent['ds_order'], 'idpag' => '12', 'status' => 'PENDING'];
    $statusClient = new PayCourseStatusClient(static function (string $url, string $body, array $headers) use (&$statusCalls, &$payment): array {
        $statusCalls[] = ['url' => $url, 'body' => $body, 'headers' => $headers,
            'session_closed' => session_status() === PHP_SESSION_NONE];
        return ['status' => 200, 'body' => json_encode(['ok' => true, 'payment' => $payment], JSON_THROW_ON_ERROR)];
    });
    $intentCount = count($GLOBALS['candidate_intent_calls']);
    foreach (['PENDING', 'PROCESSING', 'REJECTED', 'REVIEW', 'CANCELLED', 'CONFIRMED'] as $state) {
        $payment['status'] = $state;
        if ($state === 'CONFIRMED') {
            $payment['uuid_payment'] = '11111111-1111-4111-8111-111111111111';
            $payment['uuid_factura'] = '22222222-2222-4222-8222-222222222222';
        }
        $fromSession = PayCourseReturnContext::resolve($view);
        $result = $statusClient->read($fromSession['ds_order'], $fromSession['idpag']);
        $check('read preserves authoritative synthetic state ' . $state, $result === ['status' => $state, 'document_status' => 'NOT_CHECKED']);
    }
    $check('status refreshes never invoke the intent creator', count($GLOBALS['candidate_intent_calls']) === $intentCount);
    $check('all status reads release the session lock', !in_array(false, array_column($statusCalls, 'session_closed'), true));
    $requestIds = [];
    foreach ($statusCalls as $index => $call) {
        $check('status request has correct identity and HMAC ' . $index,
            json_decode($call['body'], true) === $resolved
            && $verifySignature($call['url'], $call['body'], $call['headers'], '/api/redsys/course-status.php'));
        foreach ($call['headers'] as $header) {
            if (str_starts_with($header, 'X-SIF-Request-Id: ')) $requestIds[] = $header;
        }
    }
    $check('each status read gets a fresh anti-replay request ID', count(array_unique($requestIds)) === 6);
    foreach (['uuid_payment', 'uuid_factura'] as $field) {
        $saved = $payment[$field]; unset($payment[$field]);
        $reject('CONFIRMED without ' . $field . ' is not success', static fn() => $statusClient->read($resolved['ds_order'], 12), 502);
        $payment[$field] = $saved;
    }
    $payment['idpag'] = 12.9;
    $reject('status cannot coerce a fractional enrollment ID', static fn() => $statusClient->read($resolved['ds_order'], 12), 502);
    $payment['idpag'] = '12'; $payment['ds_order'] = '1234test0001';
    $reject('status cannot change the order case', static fn() => $statusClient->read($resolved['ds_order'], 12), 502);
    $payment['ds_order'] = $resolved['ds_order']; $payment['status'] = 'UNKNOWN';
    $reject('unknown status is not bank rejection or confirmation', static fn() => $statusClient->read($resolved['ds_order'], 12), 502);
    $timeoutClient = new PayCourseStatusClient(static function (): never { throw new RuntimeException('synthetic timeout'); });
    $reject('status timeout is recoverable unavailability', static fn() => $timeoutClient->read($resolved['ds_order'], 12), 503);
    $check('status failures do not call the intent creator', count($GLOBALS['candidate_intent_calls']) === $intentCount);

    foreach (['fractional id' => ['idpag' => 12.9], 'wrong amount' => ['amount' => '99.99'],
        'wrong currency' => ['currency' => 'USD'], 'terminal coercion' => ['terminal' => 1]] as $name => $delta) {
        $GLOBALS['candidate_intent_wire'] = ['ok' => true, 'intent' => array_replace($intent, $delta)];
        $reject('invalid intent rejected before remember: ' . $name, static fn() => $client->create(12, '100.00', '1', $billing));
    }
    $check('invalid intents created no extra return contexts', count($_SESSION['course_return_v1']) === 2);
    $reject('missing selector never resolves latest attempt', static fn() => PayCourseReturnContext::resolve(null), 410);
    $reject('unrelated selector never resolves latest attempt', static fn() => PayCourseReturnContext::resolve(str_repeat('0', 32)), 410);
    $cookie = $_COOKIE['PRISMA_PAY_RETURN']; unset($_COOKIE['PRISMA_PAY_RETURN']);
    $reject('lost session cannot recover from public selector alone', static fn() => PayCourseReturnContext::resolve($view), 410);
    $_COOKIE['PRISMA_PAY_RETURN'] = $cookie;
    $_SERVER['HTTP_HOST'] = 'pay.prisma.cat';
    $reject('DEV selector is not accepted on another host', static fn() => PayCourseReturnContext::resolve($view), 403);
    $_SERVER['HTTP_HOST'] = 'pay-dev.prisma.cat';
    putenv('SIF_INTERNAL_API_BASE_URL=https://pay.prisma.cat');
    $before = count($statusCalls);
    $reject('status cannot leave DEV with mismatched config', static fn() => $statusClient->read($resolved['ds_order'], 12), 503);
    $check('invalid environment rejected before status transport', count($statusCalls) === $before);
    putenv('SIF_INTERNAL_API_BASE_URL=https://pay-dev.prisma.cat');
    $_SERVER['HTTP_ORIGIN'] = 'null';
    $check('same-origin no-referrer POST reuses its context', PayCourseReturnContext::remember($accepted, 12) === $view);
    $_SERVER['HTTP_SEC_FETCH_SITE'] = 'cross-site';
    $reject('cross-site null origin cannot bind context', static fn() => PayCourseReturnContext::remember($accepted, 12), 403);
    $_SERVER['HTTP_SEC_FETCH_SITE'] = 'same-origin';

    // Expire only our isolated synthetic session; never touch application data.
    session_name('PRISMA_PAY_RETURN'); session_id($cookie);
    if (!session_start()) throw new RuntimeException('TEMP_SESSION_REOPEN_FAILED');
    $_SESSION['course_return_v1'][$view]['expires_at'] = time() - 1;
    if (!session_write_close()) throw new RuntimeException('TEMP_SESSION_CLOSE_FAILED');
    $reject('expired first context cannot fall back to second', static fn() => PayCourseReturnContext::resolve($view), 410);
    $check('second context survives first expiry', PayCourseReturnContext::resolve($secondView)['idpag'] === 13);
} catch (Throwable $error) {
    // Report only a class; exception messages could include configuration in future sources.
    $failure = get_class($error);
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    foreach ($environment as $name => $value) putenv($value === false ? $name : $name . '=' . $value);
    foreach (glob($sessionDir . '/sess_*') ?: [] as $path) if (is_file($path)) unlink($path);
    if (is_dir($sessionDir)) rmdir($sessionDir);
}
$failed = count(array_filter($checks, static fn(array $row): bool => !$row['passed']));
$report = ['scope' => 'client-intent -> private PHP session -> client-status; offline contracts only',
    'setup_complete' => $setupOk, 'exception_class' => $failure, 'expected_checks' => 50, 'checks' => $checks,
    'passed' => count($checks) - $failed, 'failed' => $failed,
    'not_executed' => ['registration handler', 'full checkout HTTP', 'browser SameSite', 'MySQL',
        'callback and worker', 'Redsys', 'SMTP', 'PDF', 'AEAT', 'hosting', 'complete repository suites'],
    'ready_to_activate' => false];
echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
$completed = true;
exit(!$setupOk || $failure !== null || count($checks) !== 50 ? 2 : ($failed > 0 ? 1 : 0));
