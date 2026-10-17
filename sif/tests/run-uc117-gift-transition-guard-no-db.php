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
    $caught = null;
    try { $action(); } catch (\Throwable $error) { $caught = $error; }
    if ($accepted && $caught !== null) { throw $caught; }
    if (!$accepted && $caught === null) { throw new \RuntimeException('Forbidden state accepted: ' . $name); }
    if (!$accepted) {
        if ($errorCode === 409 && !($caught instanceof SifException && $caught->getCode() === 409)) {
            throw new \RuntimeException('Expected SIF 409: ' . $name, 0, $caught);
        }
        if ($errorCode === null && !($caught instanceof \LogicException
            && $caught->getMessage() === 'GIFT_ENTITLEMENT_TRANSACTION_REQUIRED')) {
            throw new \RuntimeException('Expected missing-transaction LogicException: ' . $name, 0, $caught);
        }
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
// Keep the SIF preview predicate and mutation predicate identical. In
// particular malformed UTC DATETIME must not become an implicit valid right.
$test('preview no expiry returns false', static function () use ($now): void {
    if (Guard::isExpired([], $now)) throw new RuntimeException('Unbounded gift reported expired');
}, true);
$test('preview future expiry returns false', static function () use ($now): void {
    if (Guard::isExpired(['EXPIRES_AT'=>'2026-10-17 12:00:01'], $now)) {
        throw new RuntimeException('Future gift reported expired');
    }
}, true);
$test('preview expired at boundary returns true', static function () use ($now): void {
    if (!Guard::isExpired(['EXPIRES_AT'=>'2026-10-17 12:00:00'], $now)) {
        throw new RuntimeException('Equal boundary not expired');
    }
}, true);
$test('preview uses UTC for Madrid instant', static function () use ($now): void {
    if (!Guard::isExpired(['EXPIRES_AT'=>'2026-10-17 11:59:59'],
        $now->setTimezone(new DateTimeZone('Europe/Madrid')))) {
        throw new RuntimeException('Incorrect time zone conversion');
    }
}, true);
$test('valid leap date is not expired', static function (): void {
    $at = new DateTimeImmutable('2028-02-28 23:59:59', new DateTimeZone('UTC'));
    if (Guard::isExpired(['EXPIRES_AT'=>'2028-02-29 00:00:00'], $at)) {
        throw new RuntimeException('Leap date incorrectly rejected');
    }
}, true);
$test('invalid leap date fails closed in preview', static fn() =>
    Guard::isExpired(['EXPIRES_AT'=>'2027-02-29 00:00:00'], $now), false, 409);
$test('invalid hour fails closed in preview', static fn() =>
    Guard::isExpired(['EXPIRES_AT'=>'2026-10-17 25:00:00'], $now), false, 409);
$test('invalid integer expiry fails closed in preview', static fn() =>
    Guard::isExpired(['EXPIRES_AT'=>1729166400], $now), false, 409);
$test('preview and mutation agree on expired entitlement', static function () use ($now): void {
    $row = ['EXPIRES_AT'=>'2026-10-17 11:59:59'];
    if (!Guard::isExpired($row, $now)) throw new RuntimeException('Wrong preview status');
    try { Guard::requireUnexpired($row, $now); }
    catch (SifException $e) {
        if ($e->getCode() === 409) return;
        throw $e;
    }
    throw new RuntimeException('Mutation allowed expired right');
}, true);
echo "UC117 GIFT transition guard: $checks PASS (pure / no DB).\n";
