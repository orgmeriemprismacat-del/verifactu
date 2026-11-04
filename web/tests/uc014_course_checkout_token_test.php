<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/CourseCheckoutToken.php';

const UC014_TEST_SECRET = 'UC014-test-secret-only-no-production-credentials-2026';
$previous = getenv('UC014_COURSE_CHECKOUT_HMAC_SECRET');
putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET=' . UC014_TEST_SECRET);
$passed = 0;

function check(string $name, callable $fn): void
{
    global $passed;
    $fn();
    ++$passed;
    echo "PASS {$name}\n";
}
function equal(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('Unexpected result: ' . var_export($actual, true));
    }
}
function rejects(string $token): void
{
    try {
        CourseCheckoutToken::verify($token);
    } catch (RuntimeException) {
        return;
    }
    throw new RuntimeException('Invalid token was accepted');
}
function signed(string $payload): string
{
    $mac = hash_hmac('sha256', 'UC014|COURSE_CHECKOUT|' . $payload, UC014_TEST_SECRET, true);
    return $payload . '.' . rtrim(strtr(base64_encode($mac), '+/', '-_'), '=');
}

try {
    check('round-trip binds IDPAG and ID_INSC', static function (): void {
        $issuedAt = time();
        $result = CourseCheckoutToken::verify(CourseCheckoutToken::issue(12345, 678));
        equal(12345, $result['idpag']);
        equal(678, $result['enrollment_id']);
        equal(true, $result['expires_at'] >= $issuedAt + 1799);
        equal(true, $result['expires_at'] <= $issuedAt + 1801);
    });
    check('tampered IDPAG denied', static function (): void {
        $parts = explode('.', CourseCheckoutToken::issue(12345, 678));
        $parts[1] = '12346';
        rejects(implode('.', $parts));
    });
    check('tampered enrollment denied', static function (): void {
        $parts = explode('.', CourseCheckoutToken::issue(12345, 678));
        $parts[2] = '679';
        rejects(implode('.', $parts));
    });
    check('expired signed token denied', static function (): void {
        rejects(signed('v1.12345.678.' . (time() - 1)));
    });
    check('future signed token denied', static function (): void {
        rejects(signed('v1.12345.678.' . (time() + 2000)));
    });
    check('overflow and noncanonical signed identifiers denied', static function (): void {
        rejects(signed('v1.999999999999999999999999999.678.' . (time() + 300)));
        rejects(signed('v1.0123.678.' . (time() + 300)));
    });
    check('wrong purpose, malformed and oversized denied', static function (): void {
        rejects('v2.12345.678.12345678.deadbeef');
        rejects(str_repeat('A', 300));
        rejects(' ' . CourseCheckoutToken::issue(12345, 678));
        rejects(CourseCheckoutToken::issue(12345, 678) . '.extra');
    });
    check('weak secret fails closed', static function (): void {
        putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET=weak');
        try {
            CourseCheckoutToken::issue(12345, 678);
        } catch (RuntimeException $e) {
            equal('UC014_COURSE_CHECKOUT_HMAC_SECRET_NOT_CONFIGURED', $e->getMessage());
            return;
        } finally {
            putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET=' . UC014_TEST_SECRET);
        }
        throw new RuntimeException('Weak secret was accepted');
    });
    echo "TOTAL {$passed}/8 PASS\n";
} finally {
    if ($previous === false) {
        putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET');
    } else {
        putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET=' . $previous);
    }
}
