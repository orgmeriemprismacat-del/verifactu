<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\UsocSecretaryNoticeDeliverySource;
use Prisma\Sif\Service\UsocSecretaryNotificationPlan;
use Prisma\Sif\Exception\SifException;

require __DIR__ . '/Support/Uc019DeliveryFixture.php';
$passed = 0;
$assert = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$passed;
};
$guard = new UsocSecretaryNoticeDeliverySource();
$reject = static function (Uc019DeliveryFixture $db, string $label) use ($guard, $assert): void {
    try { $guard->load($db, $db, 'fixture'); } catch (SifException $error) {
        $assert(in_array($error->getCode(), [409, 422], true), $label);
        return;
    }
    throw new RuntimeException('FAIL accepted ' . $label);
};
foreach (['AFFILIATE_DISCOUNT', 'ENTITY_FINANCING'] as $model) {
    $db = new Uc019DeliveryFixture($model);
    $result = $guard->load($db, $db, 'fixture');
    $assert($result['context']['inscription']['ID'] === 101, 'exact source');
    $assert($db->quoteReads === ($model === 'ENTITY_FINANCING' ? 1 : 0), 'separate pricing models');
    $db->notice['STATUS'] = 'SENDING';
    $guard->load($db, $db, 'fixture');
    $assert(true, 'recheck after claim');
    $db->row['CORREU'] = 'changed@example.test';
    $reject($db, 'recipient changed after claim');
    $db = new Uc019DeliveryFixture($model, 2);
    $result = $guard->load($db, $db, 'fixture');
    $assert($result['context'] === null && $db->quoteReads === 0, 'denial never reads USOC financing quote');
}
foreach ([['STATE' => 'REQUESTED'], ['ACTOR_ID' => ''], ['ID_INSC' => 102],
    ['DESIRED_VALID_DESC' => 2], ['REQUEST_ID' => 'different']] as $change) {
    $db = new Uc019DeliveryFixture();$db->journal = array_replace($db->journal, $change);$reject($db, 'journal mismatch');
}
foreach ([['RECIPIENT_HASH' => str_repeat('0', 64)], ['TEMPLATE_CODE' => 'OTHER'], ['TEMPLATE_VERSION' => 'v99'],
    ['UUID_PAYMENT' => 'unexpected'], ['STATUS' => 'SENT']] as $change) {
    $db = new Uc019DeliveryFixture();$db->notice = array_replace($db->notice, $change);$reject($db, 'notice mismatch');
}
foreach ([['VALID_DESC' => 0], ['VALID_DESC' => 2], ['USOC_PAYMENT_MODEL' => 'ENTITY_FINANCING'], ['ID' => 102]] as $change) {
    $db = new Uc019DeliveryFixture();$db->row = array_replace($db->row, $change);$reject($db, 'WEB mismatch');
}
$db = new Uc019DeliveryFixture();$db->duplicate = true;$reject($db, 'duplicate IDPAG');
$db = new Uc019DeliveryFixture('ENTITY_FINANCING');$db->revoked = true;$reject($db, 'revoked quote before sending');
$db = new Uc019DeliveryFixture();$payload = json_decode($db->notice['PAYLOAD_JSON'], true);
$payload['payment_url'] = 'unexpected';$db->notice['PAYLOAD_JSON'] = json_encode($payload);$reject($db, 'unexpected bearer in payload');
echo "UC019 notice source and pre-send recheck: {$passed} PASS / 0 FAIL (PDO fixtures)\n";
