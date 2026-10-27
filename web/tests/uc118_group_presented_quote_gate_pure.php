<?php
declare(strict_types=1);
require_once __DIR__ . '/../inc/Uc118GroupPresentedQuoteGate.php';

$passed = 0; $failed = 0;
function testCase(string $name, callable $fn, bool $reject = false): void
{
    global $passed, $failed;
    try {
        $fn();
        if ($reject) throw new RuntimeException('Expected rejection');
        ++$passed;
    } catch (DomainException $e) {
        if ($reject && $e->getMessage() === 'UC118_GROUP_PRESENTATION_REQUIRED') ++$passed;
        else { ++$failed; echo "FAIL $name: " . $e->getMessage() . "\n"; }
    } catch (Throwable $e) {
        ++$failed; echo "FAIL $name: " . $e->getMessage() . "\n";
    }
}
$fingerprint = str_repeat('a', 64);
$session = [];
$_SERVER['REQUEST_METHOD'] = 'GET';
$token = Uc118GroupPresentedQuoteGate::present($session, $fingerprint, 'session-A', 100);
$_SERVER['REQUEST_METHOD'] = 'POST';
testCase('valid separate GET then POST', fn() => Uc118GroupPresentedQuoteGate::verify($session, $token, '1', $fingerprint, 'session-A', 101));
testCase('valid at ttl', fn() => Uc118GroupPresentedQuoteGate::verify($session, $token, '1', $fingerprint, 'session-A', 1000));
testCase('no explicit confirmation', fn() => Uc118GroupPresentedQuoteGate::verify($session, $token, '0', $fingerprint, 'session-A', 101), true);
testCase('no token', fn() => Uc118GroupPresentedQuoteGate::verify($session, null, '1', $fingerprint, 'session-A', 101), true);
testCase('other token', fn() => Uc118GroupPresentedQuoteGate::verify($session, str_repeat('b',64), '1', $fingerprint, 'session-A', 101), true);
testCase('wrong composition', fn() => Uc118GroupPresentedQuoteGate::verify($session, $token, '1', str_repeat('b',64), 'session-A', 101), true);
testCase('wrong session', fn() => Uc118GroupPresentedQuoteGate::verify($session, $token, '1', $fingerprint, 'session-B', 101), true);
testCase('expired', fn() => Uc118GroupPresentedQuoteGate::verify($session, $token, '1', $fingerprint, 'session-A', 1001), true);
testCase('clock reversal', fn() => Uc118GroupPresentedQuoteGate::verify($session, $token, '1', $fingerprint, 'session-A', 99), true);
testCase('missing GET', fn() => Uc118GroupPresentedQuoteGate::verify([], $token, '1', $fingerprint, 'session-A', 101), true);
$_SERVER['REQUEST_METHOD'] = 'GET';
testCase('POST required', fn() => Uc118GroupPresentedQuoteGate::verify($session, $token, '1', $fingerprint, 'session-A', 101), true);
testCase('invalid fingerprint cannot present', function() { $s=[]; Uc118GroupPresentedQuoteGate::present($s, 'not-a-sha', 'session-A', 100); }, true);
testCase('blank session cannot present', function() use ($fingerprint) { $s=[]; Uc118GroupPresentedQuoteGate::present($s, $fingerprint, '', 100); }, true);
Uc118GroupPresentedQuoteGate::invalidate($session);
$_SERVER['REQUEST_METHOD'] = 'POST';
testCase('invalidated when editing', fn() => Uc118GroupPresentedQuoteGate::verify($session, $token, '1', $fingerprint, 'session-A', 101), true);
echo "UC118 presented quote: $passed PASS / $failed FAIL\n";
exit($failed ? 1 : 0);
