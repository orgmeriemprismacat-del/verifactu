<?php

declare(strict_types=1);

/**
 * PAY GRUP/PACK GET-only duplicate-close guard regression.
 * Native no-DB test with fake statements, no real mysqli, SIF, HTTP, keys,
 * filesystem writes, notifications, sessions, payments or Redsys.
 *
 * php sif/tests/run-pay-group-readonly-duplicate-close-no-db.php
 */
if (PHP_SAPI !== 'cli') {
    exit(2);
}

require_once dirname(__DIR__, 2) . '/web/app/ConnexioBBDD_PreparedStatment.php';

final class FakeAlreadyClosedStatement
{
    public int $closes = 0;
    private bool $closed = false;

    public function close(): void
    {
        ++$this->closes;
        if ($this->closed) {
            throw new Error('mysqli_stmt object is already closed');
        }
        $this->closed = true;
    }
}

final class FakeUnexpectedCloseError
{
    public function close(): void
    {
        throw new Error('Unrelated DB statement failure');
    }
}

final class FakeUnexpectedCloseException
{
    public function close(): void
    {
        throw new RuntimeException('Unexpected close exception');
    }
}

$checks = 0;
$check = static function (bool $condition, string $description) use (&$checks): void {
    if (!$condition) {
        throw new RuntimeException('FAILED: ' . $description);
    }
    ++$checks;
};
$wrapper = static function (object|null $stmt): ConnexioBBDDSTMT {
    // Skip the real DB constructor; exercise the ACTUAL wrapper method.
    $object = (new ReflectionClass(ConnexioBBDDSTMT::class))->newInstanceWithoutConstructor();
    $object->sentencia = $stmt;
    return $object;
};
$throws = static function (callable $callback, string $expected): bool {
    try {
        $callback();
    } catch (Throwable $exception) {
        return $exception instanceof $expected;
    }
    return false;
};

try {
    $stmt = new FakeAlreadyClosedStatement();
    $conn = $wrapper($stmt);
    $conn->closeStmt();
    $check($stmt->closes === 1, 'first close is executed normally');
    $check($throws(static fn () => $conn->closeStmt(), Error::class),
        'by default a duplicate close still throws (all other routes)');

    ConnexioBBDDSTMT::setGroupedReadOnlyDuplicateCloseRecovery(true);
    $conn->closeStmt();
    $check($stmt->closes === 3,
        'read-only group compatibility catches only already-closed error');
    $check($throws(static fn () => $wrapper(new FakeUnexpectedCloseError())->closeStmt(), Error::class),
        'unexpected Error must still propagate with compatibility enabled');
    $check($throws(static fn () => $wrapper(new FakeUnexpectedCloseException())->closeStmt(), RuntimeException::class),
        'unexpected RuntimeException must still propagate');
    $check($throws(static fn () => $wrapper(null)->closeStmt(), Error::class),
        'missing/unprepared statement still throws, never becomes success');

    $fresh = new FakeAlreadyClosedStatement();
    $wrapper($fresh)->closeStmt();
    $check($fresh->closes === 1,
        'normal first close remains a real statement close while enabled');

    ConnexioBBDDSTMT::setGroupedReadOnlyDuplicateCloseRecovery(false);
    $check($throws(static fn () => $conn->closeStmt(), Error::class),
        'after group rendering, duplicate close throws again');
    $check($throws(static fn () => $wrapper(new FakeUnexpectedCloseError())->closeStmt(), Error::class),
        'other routes remain fail-closed after recovery scope ends');

    $webSource = file_get_contents(dirname(__DIR__, 2)
        . '/web/public/ajax/mostrar_pagina_pagament_grup_automatic.php');
    $paySource = file_get_contents(dirname(__DIR__)
        . '/private/checkout-release/ajax/mostrar_pagina_pagament_grup_automatic.php');
    $check(is_string($webSource) && $webSource === $paySource,
        'WEB/PAY group GET reader mirrors are identical');
    $check(substr_count($webSource, 'setGroupedReadOnlyDuplicateCloseRecovery(true)') === 1
        && substr_count($webSource, 'setGroupedReadOnlyDuplicateCloseRecovery(false)') === 1,
        'recovery enabled and disabled exactly once in authenticated GROUP/PACK reader');
    $check(preg_match('/try\s*\{(?:(?!\} finally).)*\$pagament->mostrar\(\);\s*\} finally \{\s*ConnexioBBDDSTMT::setGroupedReadOnlyDuplicateCloseRecovery\(false\);/s', $webSource) === 1,
        'renderer is in a finally-protected read-only compatibility scope');
    $check(!str_contains($webSource, 'realitzaPagamentGrupAutomatic.php')
        && !str_contains($webSource, 'api/redsys'),
        'group read-only renderer does not prepare bank charges');

    echo 'PAY GRUP/PACK read-only duplicate-close: ' . $checks
        . ' PASS / 0 FAIL (fake statement, no MySQL/HTTP)' . PHP_EOL;
} finally {
    ConnexioBBDDSTMT::setGroupedReadOnlyDuplicateCloseRecovery(false);
}
