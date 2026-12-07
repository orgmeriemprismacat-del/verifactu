<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/Uc019DeliveryFixture.php';

use Prisma\Sif\Service\UsocSecretaryPaymentAccessService;
use Prisma\Sif\Exception\SifException;

putenv('SIF_ENV=development');
putenv('SIF_UC019_SECRETARIA_DEV_ENABLED=1');
putenv('SIF_PAY_WEB_ROOT=' . dirname(__DIR__, 2) . '/web/app');
putenv('SIF_UC019_PAYMENT_HANDOFF_SECRET=' . str_repeat('renewal-synthetic-only-', 4));
require_once dirname(__DIR__, 2) . '/web/app/inc/LegacyPaymentToken.php';

$pass = 0;
$assert = static function (bool $ok, string $label) use (&$pass): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$pass;
};
$reject = static function (callable $run, string $label) use ($assert): void {
    try { $run(); } catch (SifException|RuntimeException $error) { $assert(true, $label); return; }
    throw new LogicException('FAIL accepted ' . $label);
};
$access = new UsocSecretaryPaymentAccessService();
foreach (['AFFILIATE_DISCOUNT','ENTITY_FINANCING'] as $model) {
    foreach ([1,2] as $decision) {
        $db = new Uc019DeliveryFixture($model, $decision, 'SECRETARIA');
        $expected = $decision === 1 ? $model : 'DENIED_USOC_ORDINARY';
        $expired = UsocPaymentHandoffToken::issue(101, 201, $expected,
            hash('sha256','student@example.test'), $db->journal['REQUEST_ID'], time() - 86401);
        $reject(fn () => UsocPaymentHandoffToken::verify($expired), 'expired original access cannot be used');
        $before = [$db->row, $db->offer, $db->journal, $db->notice];
        $renewed = $access->create($db, $db, 101);
        $token = substr($renewed['url'], strlen('https://pay-dev.prisma.cat/pagament/'));
        $claims = UsocPaymentHandoffToken::verify($token);
        $assert($token !== $expired && $claims['expires_at'] > time(), 'backend renews expiring encrypted access');
        $assert($claims['request_id'] === $db->journal['REQUEST_ID']
            && $claims['model'] === $expected && $claims['id_insc'] === 101 && $claims['idpag'] === 201, 'renewal reuses exact committed decision');
        $assert($claims['recipient_hash'] === hash('sha256','student@example.test'), 'renewal never binds token to Secretaria mailbox');
        $assert($renewed['purpose'] === 'ENROLLMENT_ACCESS_ONLY' && $renewed['expires_in_seconds'] === 86400
            && $renewed['payment_created'] === false && $renewed['notification_sent'] === false, 'renewal is access only');
        $assert([$db->row, $db->offer, $db->journal, $db->notice] === $before, 'renewal never repeats a decision, outbox or payment write');
        foreach ($db->queries as $query) $assert(str_starts_with($query, 'SELECT '), 'renewal executes SELECT only');
        UsocPaymentHandoffToken::assertEnrollment($claims, $db->row);
    }
}
foreach (['pending decision','uncommitted journal','wrong journal enrollment','missing actor','novice pending','revoked quote','amount drift','duplicate IDPAG'] as $case) {
    $db = new Uc019DeliveryFixture('ENTITY_FINANCING');
    if ($case === 'pending decision') $db->row['VALID_DESC'] = 0;
    if ($case === 'uncommitted journal') $db->journal['STATE'] = 'REQUESTED';
    if ($case === 'wrong journal enrollment') $db->journal['ID_INSC'] = 999;
    if ($case === 'missing actor') $db->journal['ACTOR_ID'] = '';
    if ($case === 'novice pending') $db->noviceStatus = 0;
    if ($case === 'revoked quote') $db->revoked = true;
    if ($case === 'amount drift') $db->row['A_PAGAR'] = '20.00';
    if ($case === 'duplicate IDPAG') $db->duplicate = true;
    $reject(fn () => $access->create($db, $db, 101), $case);
}
echo "UC019 expiring payment access recovery: {$pass} PASS / 0 FAIL (real token, SELECT-only fixtures)\n";

