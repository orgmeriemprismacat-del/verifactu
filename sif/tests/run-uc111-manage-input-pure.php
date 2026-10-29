<?php

declare(strict_types=1);

/** Real controller GET boundary and helpers; no POST, database or transport. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$unexpectedLoads = [];
spl_autoload_register(static function (string $class) use (&$unexpectedLoads): void {
    if (str_starts_with($class, 'Prisma\\Sif\\')
        && !in_array($class, ['Prisma\\Sif\\Http\\JsonResponse', 'Prisma\\Sif\\Exception\\SifException',
            'Prisma\\Sif\\Service\\NoviceSecretaryDecisionJournalPolicy'], true)
    ) {
        $unexpectedLoads[] = $class;
        throw new RuntimeException('Database/business classes are forbidden in this pure test.');
    }
});
$_SERVER['REQUEST_METHOD'] = 'GET';
ob_start();
require dirname(__DIR__) . '/public/api/novice-promotion/manage.php';
$response = ob_get_clean();
$status = http_response_code();

$passed = 0;
$failed = 0;
$test = static function (string $name, callable $case) use (&$passed, &$failed): void {
    try { $case(); ++$passed; echo "[PASS] {$name}\n"; }
    catch (Throwable $e) { ++$failed; echo "[FAIL] {$name}: {$e->getMessage()}\n"; }
};
$check = static function (bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
};
$test('GET exits before business/database classes', static function () use ($check, $status, $response, &$unexpectedLoads): void {
    $check($status === 405 && json_decode((string) $response, true)
        === ['ok' => false, 'error' => 'Method not allowed'], 'Wrong GET boundary.');
    $check($unexpectedLoads === [], 'GET reached a business/database dependency.');
});
foreach ([1, 17, PHP_INT_MAX, '1', '17', (string) PHP_INT_MAX] as $index => $value) {
    $test('canonical enrollment ID ' . $index, static function () use ($check, $value): void {
        $check(positiveInt($value, 'Invalid novice enrollment ID') === (int) $value, 'ID changed.');
    });
}
foreach ([0, -1, '0', '-1', '01', '+1', ' 1', '1 ', 1.5, 1.0, INF, NAN,
    '1.5', '1e3', '1.0', '1invalid', '', null, true, false, [], ['1'],
    (string) PHP_INT_MAX . '0', str_repeat('9', 100), new stdClass()] as $index => $value) {
    $test('reject noncanonical enrollment ID ' . $index, static function () use ($check, $value): void {
        try { $result = positiveInt($value, 'Invalid novice enrollment ID'); }
        catch (Prisma\Sif\Exception\SifException $e) {
            $check($e->getCode() === 422 && $e->getMessage() === 'Invalid novice enrollment ID', 'Wrong validation error.');
            return;
        }
        throw new RuntimeException('Invalid ID was converted to ' . $result);
    });
}
foreach (['req-111', 'A_0:z', 'a.b-c:9', str_repeat('a', 120), '  req-111  '] as $index => $value) {
    $test('valid secretary journal request ID ' . $index, static function () use ($check, $value): void {
        $expected = trim($value);
        $check(requiredRequestId($value) === $expected, 'API request ID changed.');
        $check(Prisma\Sif\Service\NoviceSecretaryDecisionJournalPolicy::canonicalRequestId($value)
            === $expected, 'Journal request ID diverged from API.');
    });
}
foreach ([
    null, false, true, 0, 1, 1.0, 1.2, INF, NAN,
    [], ['req-111'], ['id' => 'req-111'], new stdClass(),
    '', '  ', '1 2', "abc\\n", 'invalid/email', 'éclair',
    str_repeat('a', 121), "abc\n", "\nabc", "abc\r\n", "\tabc",
] as $index => $value) {
    $test('reject nonstring/malformed secretary journal request ID ' . $index, static function () use ($check, $value): void {
        foreach ([
            static fn() => requiredRequestId($value),
            static fn() => Prisma\Sif\Service\NoviceSecretaryDecisionJournalPolicy::canonicalRequestId($value),
        ] as $boundary) {
            try {
                $result = $boundary();
            } catch (Prisma\Sif\Exception\SifException $error) {
                $check($error->getCode() === 422
                    && $error->getMessage() === 'Invalid novice decision request id',
                    'Wrong request ID denial.');
                continue;
            }
            throw new RuntimeException('Invalid request ID accepted: ' . $result);
        }
    });
}
$test('authorized role preserved', static function (): void {
    assertNoviceManageRole(['roles' => ['secretaria']], ['SECRETARIA']);
});
foreach ([[['roles' => []], ['SECRETARIA']], [['roles' => ['STUDENT']], ['SECRETARIA']],
    [['roles' => ['SECRETARIA']], []]] as $index => [$actor, $roles]) {
    $test('unauthorized role ' . $index, static function () use ($check, $actor, $roles): void {
        try { assertNoviceManageRole($actor, $roles); }
        catch (Prisma\Sif\Exception\SifException $e) { $check($e->getCode() === 403, 'Wrong role error.'); return; }
        throw new RuntimeException('Missing role authorization was accepted.');
    });
}
echo "UC-111 manage pure: {$passed} passed, {$failed} failed\n";
exit($failed > 0 || $passed === 0 ? 1 : 0);
