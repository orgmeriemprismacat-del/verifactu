<?php
declare(strict_types=1);

require dirname(__DIR__).'/app/IntranetDiscountDocumentFailureDiagnostic.php';

$checks = 0;
$check = static function(bool $ok, string $label) use (&$checks):void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
$reason = [IntranetDiscountDocumentFailureDiagnostic::class, 'reason'];

foreach ([
    ['UC116_CSRF_UNVERIFIED', 403, 'LOOKUP_CSRF_REJECTED'],
    ['UC020b session confirmation is missing.', 403, 'REVIEW_CSRF_REJECTED'],
    ['INTRA_DISCOUNTS_SESSION_REQUIRED', 401, 'SESSION_UNVERIFIED'],
    ['INTRA_DISCOUNTS_ROUTE_PERMISSION_DENIED', 403, 'APARTATS_ROLE_DENIED'],
    ['UC116 internal endpoint is not configured safely.', 503, 'CLIENT_ENDPOINT_INVALID'],
    ['UC116 secure transport is unavailable.', 503, 'CLIENT_CURL_UNAVAILABLE'],
    ['UC116 response is uncertain; reconcile or retry with the same business request id.', 503, 'CLIENT_TRANSPORT_UNCERTAIN'],
    ['UC116_UPSTREAM_HTTP_401', 401, 'UPSTREAM_HTTP_401'],
    ['UC116_UPSTREAM_HTTP_403', 403, 'UPSTREAM_HTTP_403'],
    ['UC116_UPSTREAM_HTTP_503', 503, 'UPSTREAM_HTTP_503'],
    ['UC116_UPSTREAM_JSON_INVALID', 503, 'UPSTREAM_JSON_INVALID'],
    ['UC116_UPSTREAM_REPLY_INVALID', 503, 'UPSTREAM_REPLY_INVALID'],
    ['UC116_QUEUE_NOT_CONFIRMED', 503, 'LOOKUP_UPSTREAM_UNCONFIRMED'],
    ['UC020b review availability is not verified.', 409, 'REVIEW_REPLY_INVALID'],
] as [$message, $code, $expected]) {
    $check($reason(new RuntimeException($message, $code)) === $expected,
        'fixed safe reason for ' . $expected);
}
$check($reason(new RuntimeException('PASSWORD=private-secret', 503)) === 'UNAVAILABLE_UNCLASSIFIED',
    'unexpected exception details never become a log reason');
$check($reason(new RuntimeException("user_id=123\ncsrf=hidden", 403)) === 'AUTHORIZATION_UNCLASSIFIED',
    'user input and newline do not reach diagnostics');
$check($reason(new JsonException('untrusted-response-body')) === 'JSON_FAILURE',
    'invalid JSON stays classified without body');
$check($reason(new TypeError('untrusted php expression')) === 'PHP_TYPE_ERROR',
    'type errors do not leak messages');

// Structural checks: this is an offline contract, not a HTTP/DB integration test.
$root = dirname(__DIR__);
$evidence = file_get_contents($root.'/app/ajax/alumnes/manageSensitiveDiscountEvidence.php');
$lookup = file_get_contents($root.'/app/ajax/uc116-justificants.php');
$client = file_get_contents($root.'/app/SifInternalDiscountEvidenceClient.php');
foreach ([$evidence, $lookup] as $source) {
    $check(is_string($source)
        && str_contains($source, 'IntranetDiscountDocumentFailureDiagnostic::report(')
        && str_contains($source, "'SECTION_ACL'")
        && str_contains($source, "'CSRF'"),
        'both public handlers record private phase-coded failures');
    $check(!str_contains($source, 'error_log($error->getMessage())')
        && !str_contains($source, 'error_log($e->getMessage())'),
        'no dynamic exception messages are written to logs');
}
$check(is_string($client) && str_contains($client, 'UC116_UPSTREAM_HTTP_')
    && str_contains($client, 'UC116_UPSTREAM_JSON_INVALID')
    && str_contains($client, 'UC116_UPSTREAM_REPLY_INVALID'),
    'client distinguishes transport response classes without exposing bodies');
$check(str_contains($evidence, "'REVIEW_REQUIRED':'UNAVAILABLE'")
    && str_contains($lookup, 'REVIEW_REQUIRED'),
    'public JSON error shapes are preserved');


// Exercise only synthetic bodies. The classifier must never return raw bytes.
require_once $root.'/app/SifInternalDiscountEvidenceClient.php';
foreach ([
    ['', 'application/json', 'EMPTY_JSON'],
    ['  ', null, 'EMPTY_UNKNOWN'],
    ['<!doctype html><html><body>private</body></html>', 'text/html; charset=utf-8', 'HTML_PAGE_HTML'],
    ['<br /><b>Warning</b> private-path', 'text/html', 'MARKUP_PREFIX_HTML'],
    ['{"ok":true} unwanted trailing output', 'application/json', 'JSON_PREFIX_JSON'],
    ["\xEF\xBB\xBF".'{"ok":true}', 'application/json', 'UTF8_BOM_JSON'],
    ['untrusted diagnostic contains SECRET', 'text/plain', 'OTHER_TEXT_TEXT'],
] as [$body, $type, $expected]) {
    $shape = SifInternalDiscountEvidenceClient::invalidJsonShape($body, $type);
    $check($shape === $expected, 'synthetic upstream shape ' . $expected);
    $classification = $reason(new RuntimeException('UC116_UPSTREAM_JSON_INVALID_' . $shape, 503));
    $check($classification === 'UPSTREAM_JSON_INVALID_' . $expected
        && !str_contains($classification, 'private')
        && !str_contains($classification, 'SECRET'),
        'private body is never included in reason ' . $expected);
}
$check($reason(new RuntimeException('UC116_UPSTREAM_JSON_INVALID_ATTACK')) === 'UNAVAILABLE_UNCLASSIFIED',
    'malformed category is rejected instead of logged');
$check(str_contains($client, 'invalidJsonShape($response, curl_getinfo($curl,CURLINFO_CONTENT_TYPE))'),
    'malformed JSON captures content type as a fixed class only');

echo "UC116 INTRA diagnostic contract: {$checks} PASS / 0 FAIL (offline, no network).\n";
