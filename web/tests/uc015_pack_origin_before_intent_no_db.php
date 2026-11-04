<?php

declare(strict_types=1);

// Run with php -n: the fake mysqli makes it impossible to reach real MySQL.
// PHP predeclares top-level classes, so class_exists('mysqli') would always
// be true even for our own fake. Only extension_loaded detects a real driver.
// This exercises the actual PACK entry point and its actual shared PAY return
// guard, not a copy of the Origin predicate or a synthetic route.
if (extension_loaded('mysqli')) {
    throw new RuntimeException('Run with php -n so mysqli cannot access MySQL');
}
class mysqli
{
    public int $queries = 0;
    public function prepare(string $sql): mixed
    {
        $this->queries++;
        throw new RuntimeException('FAKE_DATABASE_PROBE');
    }
}

require dirname(__DIR__) . '/app/inc/PayPackReturnContext.php';
require dirname(__DIR__) . '/app/inc/PackPaymentGate.php';

putenv('SIF_ENV=development');
putenv('SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED=0');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTP_HOST'] = 'pay-dev.prisma.cat';
$_SERVER['HTTP_ORIGIN'] = 'https://pay-dev.prisma.cat';
$_SERVER['HTTP_SEC_FETCH_SITE'] = 'same-origin';

$count = 0;
function uc015OriginCheck(bool $ok, string $why): void
{
    global $count;
    if (!$ok) throw new RuntimeException('UC015 ORIGIN FAILURE: ' . $why);
    ++$count;
}
function uc015OriginRejected(callable $fn, int $code, string $why): void
{
    global $count;
    try { $fn(); }
    catch (RuntimeException $e) {
        if ($e->getCode() !== $code) throw new RuntimeException(
            'UC015 ORIGIN FAILURE: wrong rejection ' . $why . ' ' . $e->getMessage()
        );
        ++$count;
        return;
    }
    throw new RuntimeException('UC015 ORIGIN FAILURE: not rejected ' . $why);
}

$db = new mysqli();
PayPackReturnContext::assertSameOriginPost();
uc015OriginCheck($db->queries === 0, 'valid same-origin post has no DB side effects');

$invalid = [
    ['HTTP_ORIGIN','https://evil.invalid','foreign origin'],
    ['HTTP_ORIGIN','https://web-dev.prisma.cat','WEB cross-site origin'],
    ['HTTP_ORIGIN','','missing origin'],
    ['HTTP_ORIGIN','https://pay-dev.prisma.cat/','Origin cannot contain path'],
    ['HTTP_ORIGIN','data:','unrelated opaque Origin'],
    ['HTTP_SEC_FETCH_SITE','cross-site','cross-site fetch metadata'],
    ['HTTP_SEC_FETCH_SITE','same-site','same-site is not same-origin'],
    ['HTTP_HOST','pay.prisma.cat','other PAY environment host'],
    ['REQUEST_METHOD','GET','GET cannot start a payment'],
    ['REQUEST_METHOD','HEAD','HEAD cannot start a payment'],
];
$original = $_SERVER;
foreach ($invalid as [$field,$value,$reason]) {
    $_SERVER[$field] = $value;
    uc015OriginRejected(
        fn() => PayPackReturnContext::assertSameOriginPost(), 403, $reason . ' origin guard'
    );
    uc015OriginRejected(
        fn() => PackPaymentGate::assertCanPrepare($db, ['idPag'=>'940']), 403,
        $reason . ' before any PACK intent'
    );
    uc015OriginCheck($db->queries === 0, $reason . ' never reached SQL');
    $_SERVER = $original;
}

// Absence of Origin is not proof of a same-origin browser form.
unset($_SERVER['HTTP_ORIGIN']);
uc015OriginRejected(
    fn() => PackPaymentGate::assertCanPrepare($db, ['idPag'=>'940']), 403,
    'absent origin before any PACK SQL'
);
uc015OriginCheck($db->queries === 0, 'absent origin stops before SQL');
$_SERVER = $original;

// The legacy valid browser without Sec-Fetch-Site remains compatible.
unset($_SERVER['HTTP_SEC_FETCH_SITE']);
PayPackReturnContext::assertSameOriginPost();
uc015OriginCheck($db->queries === 0, 'old same-origin browser is allowed');
$_SERVER = $original;

// An opaque origin is not same-origin when browser metadata says otherwise.
$_SERVER['HTTP_ORIGIN'] = 'null';
$_SERVER['HTTP_SEC_FETCH_SITE'] = 'none';
uc015OriginRejected(
    fn() => PackPaymentGate::assertCanPrepare($db, ['idPag'=>'940']), 403,
    'opaque non-same-origin rejected'
);
uc015OriginCheck($db->queries === 0, 'opaque foreign form never queried SQL');
$_SERVER = $original;

// Origin:null is allowed only with same-origin fetch metadata, preserving
// the exact approved PAY return capability rule.
$_SERVER['HTTP_ORIGIN'] = 'null';
PayPackReturnContext::assertSameOriginPost();
uc015OriginCheck($db->queries === 0, 'opaque Origin with same-origin signal allowed');
$_SERVER = $original;

// A valid POST reaches strictly typed PACK commercial validation. Empty or
// array IDPAG must be rejected before touching the database.
uc015OriginRejected(
    fn() => PackPaymentGate::assertCanPrepare($db, ['idPag'=>[]]), 409,
    'malformed PHP array IDPAG'
);
uc015OriginCheck($db->queries === 0, 'array-valued identifier stops before SQL');
uc015OriginRejected(
    fn() => PackPaymentGate::assertCanPrepare($db, ['idPag'=>'']), 0,
    'empty IDPAG remains denied'
);
uc015OriginCheck($db->queries === 0, 'empty identifier stops before SQL');

// A permissive numeric cast or bind_param('d') could alias these strings to
// another existing IDPAG. Reject without reaching a SQL read or payment.
foreach (['000940', '0940', '940.0', '9e2', '-940',
    '9223372036854775808', '99999999999999999999999999999999',
    '940' . str_repeat('9', 100)] as $invalidId) {
    uc015OriginRejected(
        fn() => PackPaymentGate::assertCanPrepare($db, ['idPag'=>$invalidId]), 0,
        'noncanonical/overflowing IDPAG ' . substr($invalidId, 0, 20)
    );
    uc015OriginCheck($db->queries === 0, 'invalid IDPAG never queries DB');
}

// A malformed amount or payer may be an array or an unbounded string.
// Fail closed before reading commercial rows or producing a signed intent.
foreach ([
    ['idPag'=>'940','importPagare'=>[],'dni'=>'12345678Z'],
    ['idPag'=>'940','importPagare'=>'80.00','dni'=>['12345678Z']],
    ['idPag'=>'940','importPagare'=>str_repeat('9',65),'dni'=>'12345678Z'],
    ['idPag'=>'940','importPagare'=>'80.00','dni'=>str_repeat('A',129)],
    ['idPag'=>'940','importPagare'=>'80.00'],
    ['idPag'=>'940','dni'=>'12345678Z'],
] as $badForm) {
    uc015OriginRejected(
        fn() => PackPaymentGate::assertCanPrepare($db, $badForm), 409,
        'malformed PACK payment/payer field'
    );
    uc015OriginCheck($db->queries === 0,
        'malformed PAY form cannot reach database or create SIF intent');
}

// Positive valid origin, IDPAG and typed amount/payer reach the DB reader.
// This is a sentry, not a real connection or SIF intent.
try {
    PackPaymentGate::assertCanPrepare($db, [
        'idPag'=>'940', 'importPagare'=>'80.00', 'dni'=>'12345678Z'
    ]);
    throw new RuntimeException('UC015 ORIGIN FAILURE: query probe not reached');
} catch (RuntimeException $e) {
    uc015OriginCheck($e->getMessage() === 'FAKE_DATABASE_PROBE'
        && $db->queries === 1, 'legitimate PAY POST proceeds to existing DB reader only');
}

uc015OriginCheck(session_status() === PHP_SESSION_NONE,
    'origin guard never opens PAY return/billing sessions');
echo "UC015 PACK same-origin before SIF intent: {$count}/{$count} PASS\n";
