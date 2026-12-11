<?php
declare(strict_types=1);
// Only local fixtures; bypass constructor to isolate transport, not production access checks.
if (PHP_SAPI !== 'cli' || function_exists('curl_init') || !isset($argv[1])
    || !preg_match('~^http://127\.0\.0\.1:[1-9]\d{0,4}$~D', $argv[1])) {
    exit(2);
}
$classes = [
    'SifInternalDocumentClient', 'SifUc004DocumentClient',
    'SifInternalIncidentClient', 'SifInternalUsocClient',
    'CreditCreationClient', 'RefundRegistrationClient',
    'InvoiceFiscalCaseClient', 'Uc030RejectedHeadClient',
];
$pass = 0;
function check(bool $ok, string $message): void {
    global $pass;
    if (!$ok) throw new LogicException('FAIL ' . $message);
    ++$pass;
    echo 'PASS ' . $message . PHP_EOL;
}
foreach ($classes as $class) {
    require_once dirname(__DIR__) . '/app/' . $class . '.php';
    $ref = new ReflectionClass($class);
    $client = $ref->newInstanceWithoutConstructor();
    if ($ref->hasProperty('timeout')) $ref->getProperty('timeout')->setValue($client, 5);
    $send = $ref->getMethod('send');
    $call = static function (string $path) use ($ref, $client, $send, $argv): array {
        $ref->getProperty('url')->setValue($client, $argv[1] . $path);
        return $send->invoke($client, ['Content-Type: application/json'], '{"fixture":true}');
    };
    $document = in_array($class, ['SifInternalDocumentClient', 'SifUc004DocumentClient'], true);
    $rejectsRedirect = in_array($class, ['CreditCreationClient', 'InvoiceFiscalCaseClient', 'Uc030RejectedHeadClient'], true);
    $refund = $class === 'RefundRegistrationClient';
    foreach ([200, 422, 503] as $status) {
        $result = $call('/status/' . $status);
        check(($document ? $result['status'] : $result[0]) === $status
            && ($document ? $result['bytes'] : $result[1]) === '{"fixture":true}', $class . ' status/body ' . $status);
        if ($document) check(($result['headers']['x-fixture'] ?? null) === 'local', $class . ' header ' . $status);
    }
    // USOC previously followed Location in streams; do not silently change that policy here.
    $redirect = $class === 'SifInternalUsocClient' ? '/status/302' : '/redirect';
    if ($rejectsRedirect) {
        try {
            $call($redirect);
            throw new LogicException('redirect not rejected');
        } catch (RuntimeException $e) {
            check($e->getCode() === 502, $class . ' redirect rejected');
        }
    } else {
        $result = $call($redirect);
        check(($document ? $result['status'] : $result[0]) === 302
            && ($document ? $result['bytes'] : $result[1]) === '{"fixture":true}', $class . ' redirect status/body');
    }
    check(!empty(http_get_last_response_headers()), $class . ' previous headers exist');
    if ($refund) {
        check(@$call('/disconnect') === [0, false], $class . ' failed request contract');
    } else {
        try {
            @$call('/disconnect');
            throw new LogicException('disconnect not rejected');
        } catch (RuntimeException $e) {
            check(str_contains($e->getMessage(), 'unavailable') || str_contains($e->getMessage(), 'Could not reach'), $class . ' failed request contract');
        }
    }
    check(http_get_last_response_headers() === null, $class . ' stale headers cleared');
    if ($document || $rejectsRedirect || $refund) {
        $limit = $document ? 20971520 : 1048576;
        $result = $call('/size/' . $limit);
        check(strlen($document ? $result['bytes'] : $result[1]) === $limit, $class . ' exact response limit');
        if ($refund) {
            $result = $call('/size/' . ($limit + 2));
            check(strlen($result[1]) === $limit + 1, $class . ' bounded overflow for caller validation');
        } else {
            try {
                $call('/size/' . ($limit + 1));
                throw new LogicException('overflow not rejected');
            } catch (RuntimeException $e) {
                check($document ? str_contains($e->getMessage(), 'exceeds the reader limit') : $e->getCode() === 502, $class . ' oversized response rejected');
            }
        }
    }
}
echo $pass . ' PASS / 0 FAIL' . PHP_EOL;
