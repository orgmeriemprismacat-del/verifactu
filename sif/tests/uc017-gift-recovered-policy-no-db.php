<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/Exception/SifException.php';
require dirname(__DIR__) . '/src/Service/RedsysGiftPaymentIntentService.php';
require dirname(__DIR__) . '/src/Service/PaymentAccessOtpService.php';

use Prisma\Sif\Service\PaymentAccessOtpService;
use Prisma\Sif\Service\RedsysGiftPaymentIntentService;

final class GiftGuardStatement extends PDOStatement {
    public function __construct(private string $result) {}
    public function execute(?array $params = null): bool {
        if ($params !== ['77']) throw new LogicException('Gift scope lost');
        if ($this->result === 'exception') throw new PDOException('synthetic');
        return $this->result !== 'execute-error';
    }
    public function fetchColumn(int $column = 0): mixed { return $this->result === 'covered' ? 1 : false; }
    public function errorCode(): ?string { return $this->result === 'fetch-error' ? 'HY000' : '00000'; }
}
final class GiftGuardPdo extends PDO {
    public array $queries = [];
    public function __construct(private array $results) {}
    public function prepare(string $query, array $options = []): PDOStatement|false {
        $this->queries[] = $query;
        $result = array_shift($this->results);
        if ($result === null) throw new LogicException('Unexpected query');
        return $result === 'prepare-error' ? false : new GiftGuardStatement($result);
    }
}
$count = 0;
function check(bool $ok, string $label): void {
    global $count;
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$count;
}
function denies(callable $fn, int $code, string $label): void {
    try { $fn(); } catch (RuntimeException $error) { check($error->getCode() === $code, $label); return; }
    throw new RuntimeException('FAIL expected rejection: ' . $label);
}
$clear = new GiftGuardPdo(['none', 'none', 'none']);
RedsysGiftPaymentIntentService::assertNoCoveredPurchase($clear, 77);
check(count($clear->queries) === 3, 'all authoritative checks performed');
foreach (['fact_rels', 'commercial_operation', 'redsys_notifications'] as $i => $table) {
    check(str_contains($clear->queries[$i], $table), 'query ' . $table);
    $results = ['none', 'none', 'none']; $results[$i] = 'covered';
    $db = new GiftGuardPdo($results);
    denies(fn() => RedsysGiftPaymentIntentService::assertNoCoveredPurchase($db, 77), 409, 'covered ' . $table);
    check(count($db->queries) === $i + 1, 'stops after ' . $table);
}
foreach (['prepare-error', 'execute-error', 'fetch-error', 'exception'] as $error) {
    denies(fn() => RedsysGiftPaymentIntentService::assertNoCoveredPurchase(new GiftGuardPdo([$error]), 77), 503, $error);
}
denies(fn() => RedsysGiftPaymentIntentService::assertNoCoveredPurchase(new GiftGuardPdo([]), 0), 422, 'invalid ID');

$env = [
    'SIF_ENV'=>'development', 'SIF_PAYMENT_ACCESS_OTP_ENABLED'=>'1',
    'SIF_PAYMENT_GIFT_ACCESS_CODE_ENABLED'=>'1', 'SIF_REDSYS_GIFT_CUTOVER_ENABLED'=>'1',
    'SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED'=>'1', 'SIF_PAYMENT_ACCESS_OTP_SECRET'=>str_repeat('o', 40),
    'UC014_COURSE_CHECKOUT_HMAC_SECRET'=>str_repeat('c', 40),
    'SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET'=>str_repeat('g', 40),
];
$before = [];
foreach ($env as $key => $value) { $before[$key] = getenv($key); putenv($key . '=' . $value); }
try {
    $make = static function (string $payload, string $secret): string {
        return $payload . '.' . rtrim(strtr(base64_encode(hash_hmac('sha256', $payload, $secret, true)), '+/', '-_'), '=');
    };
    $expiry = time() + 600;
    $token = $make('77.' . $expiry, str_repeat('g', 40));
    foreach (['development', 'preproduction'] as $environment) {
        putenv('SIF_ENV=' . $environment);
        check(PaymentAccessOtpService::giftEnabled(), $environment . ' enabled');
        $claims = PaymentAccessOtpService::claims($token);
        check($claims === ['idpag'=>77, 'id_insc'=>77, 'expires_at'=>$expiry, 'source'=>'REGAL'], $environment . ' exact scope');
    }
    putenv('SIF_ENV=production');
    denies(fn() => PaymentAccessOtpService::claims($token), 503, 'PROD remains disabled');
    putenv('SIF_ENV=preproduction');
    foreach (['SIF_PAYMENT_ACCESS_OTP_ENABLED','SIF_PAYMENT_GIFT_ACCESS_CODE_ENABLED','SIF_REDSYS_GIFT_CUTOVER_ENABLED','SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED'] as $key) {
        putenv($key . '=0');
        check(!PaymentAccessOtpService::giftEnabled(), $key . ' is a prerequisite');
        denies(fn() => PaymentAccessOtpService::claims($token), $key === 'SIF_PAYMENT_ACCESS_OTP_ENABLED' ? 503 : 403, $key . ' denial');
        putenv($key . '=1');
    }
    denies(fn() => PaymentAccessOtpService::claims($make('77.' . (time() - 1), str_repeat('g', 40))), 403, 'expired token');
    denies(fn() => PaymentAccessOtpService::claims($make('78.' . $expiry, str_repeat('x', 40))), 403, 'other secret');
    denies(fn() => PaymentAccessOtpService::claims('78.' . $expiry . '.' . explode('.', $token)[2]), 403, 'substituted gift ID');
    putenv('SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET=' . str_repeat('x', 40));
    denies(fn() => PaymentAccessOtpService::claims($token), 403, 'independent environment key');
    putenv('SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET=<' . str_repeat('x', 40) . '>');
    denies(fn() => PaymentAccessOtpService::claims($token), 503, 'placeholder secret');
} finally {
    foreach ($before as $key => $value) $value === false ? putenv($key) : putenv($key . '=' . $value);
}
echo "UC017_GIFT_RECOVERED_POLICY_OK {$count}\n";
