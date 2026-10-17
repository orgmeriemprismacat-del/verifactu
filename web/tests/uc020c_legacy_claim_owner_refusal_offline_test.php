<?php
declare(strict_types=1);

// UC-020c safety regression: old main/#978 has claimUnique() but no
// UC020d row-fingerprint proof under FOR UPDATE. Must fail before calling it.
// Run separately: php -n web/tests/uc020c_legacy_claim_owner_refusal_offline_test.php
if (extension_loaded('mysqli')) {
    fwrite(STDERR, "Use php -n (synthetic mysqli)\n");
    exit(2);
}
class mysqli {}
final class CourseRegistrationPromotionGuard
{
    public static int $calls = 0;
    public static function assertTransactionalTables(mysqli $db): void
    {
        ++self::$calls;
    }
    public static function claimUnique(mysqli $db, array $promotion): void
    {
        ++self::$calls;
    }
}

require_once dirname(__DIR__) . '/inc/CourseTemporalStackedClaimTicket.php';

$checks = 0;
$deny = static function (callable $fn, string $label) use (&$checks): void {
    try {
        $fn();
    } catch (RuntimeException $e) {
        if ($e->getMessage() !== 'COURSE_STACKED_FINGERPRINT_CAS_OWNER_REQUIRED') {
            throw new LogicException('Wrong refusal '.$label.': '.$e->getMessage(), 0, $e);
        }
        ++$checks;
        return;
    }
    throw new LogicException('Legacy UC020d owner unexpectedly accepted: '.$label);
};

$db = new mysqli();
$deny(static fn() => CourseTemporalStackedClaimTicket::assertBeforeReservation($db),
    'preflight with legacy owner');
$deny(static fn() => CourseTemporalStackedClaimTicket::claim(
    $db, [], [], '72.00'
), 'claim without row-fingerprint CAS owner');
if (CourseRegistrationPromotionGuard::$calls !== 0) {
    throw new LogicException('Legacy owner was invoked before gate');
}
++$checks;
echo "UC020c legacy claim CAS owner denied: {$checks} PASS (no DB or claim)\n";
