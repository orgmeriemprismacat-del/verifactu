<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/IntranetMutationCsrf.php';

$passed = 0;
$failed = [];

function csrfCase(string $name, callable $test): void
{
    global $passed, $failed;
    try {
        $test();
        ++$passed;
    } catch (Throwable $exception) {
        $failed[] = $name . ': ' . $exception->getMessage();
    }
}

function csrfExpectCode(int $expected, callable $action): void
{
    try {
        $action();
    } catch (Throwable $exception) {
        if ($exception->getCode() === $expected) {
            return;
        }
        throw new RuntimeException('Expected HTTP ' . $expected . ', got ' . $exception->getCode());
    }
    throw new RuntimeException('Expected exception HTTP ' . $expected);
}

csrfCase('no session cannot mint token', static function (): void {
    csrfExpectCode(401, static fn () => IntranetMutationCsrf::token('legacy_invoice'));
});

if (!session_start()) {
    fwrite(STDERR, "Cannot start CLI session\n");
    exit(1);
}
$_SESSION = [];

$scope = 'legacy_invoice';
$server = ['REQUEST_METHOD' => 'POST'];
$token = IntranetMutationCsrf::token($scope);

csrfCase('token is 256-bit hex', static function () use ($token): void {
    if (preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) throw new RuntimeException('Invalid token');
});
csrfCase('token reused during valid TTL', static function () use ($token, $scope): void {
    if (IntranetMutationCsrf::token($scope) !== $token) throw new RuntimeException('Unexpected rotation');
});
csrfCase('different scope has different token', static function () use ($token): void {
    if (IntranetMutationCsrf::token('other_mutation') === $token) throw new RuntimeException('Scope collision');
});
csrfCase('matching header and POST pass', static function () use ($scope, $server, $token): void {
    IntranetMutationCsrf::assertValid($scope, $server + ['HTTP_X_CSRF_TOKEN' => $token]);
});
csrfCase('missing header rejected', static function () use ($scope, $server): void {
    csrfExpectCode(403, static fn () => IntranetMutationCsrf::assertValid($scope, $server));
});
csrfCase('wrong token rejected', static function () use ($scope, $server): void {
    csrfExpectCode(403, static fn () => IntranetMutationCsrf::assertValid($scope, $server + ['HTTP_X_CSRF_TOKEN' => str_repeat('0', 64)]));
});
csrfCase('malformed header array rejected', static function () use ($scope, $server): void {
    csrfExpectCode(403, static fn () => IntranetMutationCsrf::assertValid($scope, $server + ['HTTP_X_CSRF_TOKEN' => ['x']]));
});
csrfCase('uppercase header rejected', static function () use ($scope, $server, $token): void {
    csrfExpectCode(403, static fn () => IntranetMutationCsrf::assertValid($scope, $server + ['HTTP_X_CSRF_TOKEN' => strtoupper($token)]));
});
csrfCase('GET rejected before token check', static function () use ($scope, $token): void {
    csrfExpectCode(405, static fn () => IntranetMutationCsrf::assertValid($scope, ['REQUEST_METHOD' => 'GET', 'HTTP_X_CSRF_TOKEN' => $token]));
});
csrfCase('scope isolation on validation', static function () use ($token, $server): void {
    csrfExpectCode(403, static fn () => IntranetMutationCsrf::assertValid('other_mutation', $server + ['HTTP_X_CSRF_TOKEN' => $token]));
});
csrfCase('invalid scope rejected', static function (): void {
    csrfExpectCode(422, static fn () => IntranetMutationCsrf::token('../../bad'));
});
csrfCase('expired token rejected', static function () use ($scope, $server, $token): void {
    $_SESSION['_sif_intranet_mutation_csrf'][$scope]['created_at'] = time() - 7201;
    csrfExpectCode(403, static fn () => IntranetMutationCsrf::assertValid($scope, $server + ['HTTP_X_CSRF_TOKEN' => $token]));
});
csrfCase('expired token rotates on next page load', static function () use ($scope, $token): void {
    if (IntranetMutationCsrf::token($scope) === $token) throw new RuntimeException('Expired token reused');
});
csrfCase('future timestamp rejected', static function () use ($scope, $server): void {
    $_SESSION['_sif_intranet_mutation_csrf'][$scope]['created_at'] = time() + 60;
    csrfExpectCode(403, static fn () => IntranetMutationCsrf::assertValid($scope, $server + ['HTTP_X_CSRF_TOKEN' => $_SESSION['_sif_intranet_mutation_csrf'][$scope]['token']]));
});
csrfCase('malformed stored token rejected', static function () use ($scope, $server): void {
    $_SESSION['_sif_intranet_mutation_csrf'][$scope]['token'] = 'bad';
    csrfExpectCode(403, static fn () => IntranetMutationCsrf::assertValid($scope, $server + ['HTTP_X_CSRF_TOKEN' => str_repeat('a', 64)]));
});

session_write_close();
csrfCase('closed session rejects validation', static function () use ($scope, $server): void {
    csrfExpectCode(401, static fn () => IntranetMutationCsrf::assertValid($scope, $server));
});

foreach ($failed as $error) fwrite(STDERR, $error . "\n");
echo sprintf("UC-001 session CSRF tests: %d passed, %d failed\n", $passed, count($failed));
exit($failed === [] ? 0 : 1);
