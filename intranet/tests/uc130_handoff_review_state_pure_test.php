<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/uc130/CommercialPaymentHandoff.php';

use Prisma\Intranet\Uc130\{CommercialPaymentHandoff, Uc130Error};

/**
 * Offline state-policy regression. No PDO construction, no SQL or payment.
 * Reflection targets the single production helper, not a copied policy.
 */
$method = new ReflectionMethod(CommercialPaymentHandoff::class, 'assertLiveState');
if (!$method->isStatic()) {
    throw new RuntimeException('UC130 state guard must stay static');
}
$checks = 0;
$allowed = static function (string $state) use ($method, &$checks): void {
    $method->invoke(null, ['state' => $state]);
    $checks++;
};
$blocked = static function (array $row) use ($method, &$checks): void {
    try {
        $method->invoke(null, $row);
    } catch (Uc130Error $e) {
        if ($e->errorCode !== 'UC130_HANDOFF_IN_REVIEW' || $e->getCode() !== 409) {
            throw new RuntimeException('Unexpected REVIEW rejection', 0, $e);
        }
        $checks++;
        return;
    }
    throw new RuntimeException('Unsafe handoff state accepted');
};

$allowed('QUEUED');
$allowed('ACKNOWLEDGED');
$blocked(['state' => 'REVIEW']);
$blocked(['state' => '']);
$blocked(['state' => 'PENDING']);
$blocked(['state' => 'queued']);
$blocked(['state' => null]);
$blocked([]);
echo "UC130 handoff state guard: {$checks} PASS (offline, no SQL)\n";
