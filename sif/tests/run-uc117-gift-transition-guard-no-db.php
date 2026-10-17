<?php

declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\GiftEntitlementTransitionGuard as Guard;
use Prisma\Sif\Exception\SifException;

final class Uc117TransactionPDO extends PDO
{
    public function __construct(public bool $active = false) {}
    public function inTransaction(): bool { return $this->active; }
}

$checks = 0;
$test = static function (string $name, callable $action, bool $accepted, ?int $errorCode = null) use (&$checks): void {
    try {
        $action();
        if (!$accepted) { throw new \RuntimeException('Forbidden state accepted: ' . $name); }
    } catch (\Throwable $error) {
        if ($accepted) { throw $error; }
        if ($errorCode !== null && $error->getCode() !== $errorCode) { throw $error; }
    }
    $checks++;
    echo "PASS $name\n";
};
$now = new DateTimeImmutable('2026-10-17 12:00:00', new DateTimeZone('UTC'));
$test('mutation without a transaction forbidden', static fn() => Guard::requireTransaction(new Uc117TransactionPDO(false)), false);
$test('mutation with active transaction permitted', static fn() => Guard::requireTransaction(new Uc117TransactionPDO(true)), true);
$test('entitlement without expiry permitted', static fn() => Guard::requireUnexpired(['EXPIRES_AT'=>null], $now), true);
$test('entitlement with absent expiry permitted', static fn() => Guard::requireUnexpired([], $now), true);
$test('future expiry permitted', static fn() => Guard::requireUnexpired(['EXPIRES_AT'=>'2026-10-17 12:00:01'], $now), true);
$test('equal timestamp is expired', static fn() => Guard::requireUnexpired(['EXPIRES_AT'=>'2026-10-17 12:00:00'], $now), false, 409);
$test('earlier timestamp is expired', static fn() => Guard::requireUnexpired(['EXPIRES_AT'=>'2026-10-17 11:59:59'], $now), false, 409);
$test('invalid calendar date fails closed', static fn() => Guard::requireUnexpired(['EXPIRES_AT'=>'2026-02-30 11:59:59'], $now), false, 409);
$test('UTC offset is not accepted as a DB DATETIME', static fn() => Guard::requireUnexpired(['EXPIRES_AT'=>'2026-10-17T12:00:01+02:00'], $now), false, 409);
$test('non-string timestamp fails closed', static fn() => Guard::requireUnexpired(['EXPIRES_AT'=>123], $now), false, 409);
$test('past in Europe/Madrid timezone is expired in UTC', static fn() => Guard::requireUnexpired(['EXPIRES_AT'=>'2026-10-17 11:59:59'], $now->setTimezone(new DateTimeZone('Europe/Madrid'))), false, 409);
$test('future from Europe/Madrid is future in UTC', static fn() => Guard::requireUnexpired(['EXPIRES_AT'=>'2026-10-17 12:00:01'], $now->setTimezone(new DateTimeZone('Europe/Madrid'))), true);
$test('malformed timestamp with delimiter fails closed', static fn() => Guard::requireUnexpired(['EXPIRES_AT'=>'2026-10-17 12:00:01|INJECT'], $now), false, 409);
echo "UC117 GIFT transition guard: $checks PASS (pure / no DB).\n";
