<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/Uc019DeliveryFixture.php';

use Prisma\Sif\Service\UsocSecretaryPaymentAccessService;
use Prisma\Sif\Exception\SifException;

putenv('SIF_ENV=development');
putenv('SIF_UC019_SECRETARIA_DEV_ENABLED=1');
putenv('SIF_PAY_WEB_ROOT=' . dirname(__DIR__, 2) . '/web');
putenv('SIF_UC019_PAYMENT_HANDOFF_SECRET=' . str_repeat('fixture-only-', 8));
$passed = 0;
$assert = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$passed;
};
$service = new UsocSecretaryPaymentAccessService();
$reject = static function (Uc019DeliveryFixture $db, string $label) use ($assert, $service): void {
    try { $service->create($db, $db, 101); } catch (SifException|RuntimeException $error) {
        $assert(in_array($error->getCode(), [400, 409, 422, 503], true), $label);
        return;
    }
    throw new RuntimeException('FAIL accepted ' . $label);
};
foreach (['AFFILIATE_DISCOUNT', 'ENTITY_FINANCING'] as $model) {
    $db = new Uc019DeliveryFixture($model);
    $access = $service->create($db, $db, 101);
    $assert(str_starts_with($access['url'], 'https://pay-dev.prisma.cat/pagament/usoc2.'), 'canonical PAY route');
    $token = substr($access['url'], strlen('https://pay-dev.prisma.cat/pagament/'));
    $claims = UsocPaymentHandoffToken::verify($token);
    $assert($claims['model'] === $model && $claims['id_insc'] === 101 && $claims['idpag'] === 201, 'actual context bound');
    $assert($claims['recipient_hash'] === hash('sha256', 'student@example.test'), 'recipient bound');
    $assert($access['purpose'] === 'ENROLLMENT_ACCESS_ONLY' && !$access['payment_created'] && !$access['notification_sent'], 'no mail or money');
    $again = $service->create($db, $db, 101);
    $assert($again['url'] !== $access['url'], 'operator can regenerate expired/lost access');
    foreach (['REQUESTED', 'REVIEW_REQUIRED'] as $state) {
        $db->journal['STATE'] = $state;$reject($db, 'latest journal unresolved');
    }
    $db->journal['STATE'] = 'COMMITTED';$db->journal['DESIRED_VALID_DESC'] = 2;
    $reject($db, 'latest journal denied');
}
$db = new Uc019DeliveryFixture();$db->row['VALID_DESC'] = 2;$reject($db, 'WEB denial');
$db = new Uc019DeliveryFixture('ENTITY_FINANCING');$db->revoked = true;$reject($db, 'revoked agreement');
$db = new Uc019DeliveryFixture();$db->duplicate = true;$reject($db, 'ambiguous source');
putenv('SIF_PAY_WEB_ROOT=' . dirname(__DIR__) . '/public');
$reject(new Uc019DeliveryFixture(), 'public runtime rejected');
putenv('SIF_PAY_WEB_ROOT=' . dirname(__DIR__, 2) . '/web');
putenv('SIF_UC019_PAYMENT_HANDOFF_SECRET=');
$reject(new Uc019DeliveryFixture(), 'missing token key');
echo "UC019 secretary access recovery: {$passed} PASS / 0 FAIL (PDO fixtures, no HTTP/SMTP)\n";
