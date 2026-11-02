<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/inc/Uc118GroupPresentedQuoteGate.php';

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
$offer = str_repeat('a', 64);
$academic = ['2026-11-01', '2027-01-31', '30', null];
$fingerprint = Uc118GroupPresentedQuoteGate::fingerprint($offer, 'grup', $academic);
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
// When DATAI/DATAF/HORES/DATA_RESOL changes between the displayed GET
// and the accepting POST, unchanged commercial price is not enough.
foreach ([
    'start date' => ['2026-11-02', $academic[1], $academic[2], $academic[3]],
    'end date' => [$academic[0], '2027-02-01', $academic[2], $academic[3]],
    'hours' => [$academic[0], $academic[1], '31', $academic[3]],
    'resolution' => [$academic[0], $academic[1], $academic[2], '2026-10-27'],
] as $reason => $changed) {
    testCase('academic changed since GET: ' . $reason, static fn() =>
        Uc118GroupPresentedQuoteGate::verify(
            $session, $token, '1',
            Uc118GroupPresentedQuoteGate::fingerprint($offer, 'grup', $changed),
            'session-A', 101
        ), true);
}
testCase('int and varchar equivalent hours', fn() =>
    Uc118GroupPresentedQuoteGate::verify(
        $session, $token, '1',
        Uc118GroupPresentedQuoteGate::fingerprint(
            $offer, 'grup', [$academic[0], $academic[1], 30, $academic[3]]
        ),
        'session-A', 101
    ));
testCase('different enrollment type', fn() =>
    Uc118GroupPresentedQuoteGate::verify(
        $session, $token, '1',
        Uc118GroupPresentedQuoteGate::fingerprint($offer, 'centre-escolar', $academic),
        'session-A', 101
    ), true);
testCase('incomplete academic details', fn() =>
    Uc118GroupPresentedQuoteGate::fingerprint($offer, 'grup', [$academic[0]]), true);
testCase('invalid course duration', fn() =>
    Uc118GroupPresentedQuoteGate::fingerprint(
        $offer, 'grup', [$academic[0], $academic[1], '30h', $academic[3]]
    ), true);
$_SERVER['REQUEST_METHOD'] = 'GET';
testCase('POST required', fn() => Uc118GroupPresentedQuoteGate::verify($session, $token, '1', $fingerprint, 'session-A', 101), true);
testCase('invalid fingerprint cannot present', function() { $s=[]; Uc118GroupPresentedQuoteGate::present($s, 'not-a-sha', 'session-A', 100); }, true);
testCase('blank session cannot present', function() use ($fingerprint) { $s=[]; Uc118GroupPresentedQuoteGate::present($s, $fingerprint, '', 100); }, true);
Uc118GroupPresentedQuoteGate::invalidate($session);
$_SERVER['REQUEST_METHOD'] = 'POST';
testCase('invalidated when editing', fn() => Uc118GroupPresentedQuoteGate::verify($session, $token, '1', $fingerprint, 'session-A', 101), true);
echo "UC118 presented quote: $passed PASS / $failed FAIL\n";
exit($failed ? 1 : 0);
