<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\GiftRedemptionConfirmationRecoveryReader as Reader;
$valid = ['ID'=>10, 'ELIGIBLE'=>1];
$invalid = ['ID'=>11, 'ELIGIBLE'=>0];
$n = 0;
foreach ([
    [[$valid], $valid],
    [[['ID'=>10,'ELIGIBLE'=>'1']], ['ID'=>10,'ELIGIBLE'=>'1']],
    [[], null],
    [[$invalid], null],
    [[$valid,$invalid], null],
    [[$invalid,$valid], null],
    [[$valid,$valid], null],
    [[['ID'=>10]], null],
    [[['ID'=>10,'ELIGIBLE'=>true]], null],
] as [$rows,$expected]) {
    if (Reader::uniqueEligibleGift($rows) !== $expected) throw new RuntimeException('Unexpected WEB uniqueness decision');
    ++$n;
}
$source = file_get_contents(dirname(__DIR__).'/src/Service/GiftRedemptionConfirmationRecoveryReader.php');
foreach (["WHERE r.USAT = ?\n              LIMIT 2", 'commercial_entitlement_event ev', 'e.CONSUMED_AT IS NOT NULL',
    'commercial_operation op', 'commercial_operation dp', 'commercial_entitlement ce', 'self::legacyRows($legacyDb, $enrollmentId)) !== $gift',
    "rev.MOVEMENT_TYPE = 'REVERSAL'",
    "i.`INSC CURS` AS INSC_CURS", "UPPER(COALESCE(i.`INSC CURS`, '')) = 'R'",
    "UPPER(COALESCE(i.TIPUS_INSC, '')) = 'R'", "UPPER(COALESCE(i.OBSERVACIONS, '')) LIKE '%CURS REGAL%'",
    "i.A_PAGAR = 0", "BINARY i.pag_observacions = BINARY r.CODI",
    'GiftRedemptionDocumentIdentity::verificationKey($identity)',
    'CommercialEntitlementRepository::unclaimedGiftHolderKey($codeHash)',
    'e.UUID_ENTITLEMENT = ? AND d.IDEMPOTENCY_KEY = ?',
    '$holderKey, $entitlementUuid, $destinationKey, (string) $gift[\'IMPORT\']'] as $fragment) {
    if (!str_contains($source,$fragment)) throw new RuntimeException('Missing recovery guard');
    ++$n;
}
echo 'GIFT_CONFIRMATION_RECOVERY: '.$n.' PASS (pure and static checks; no DB)'.PHP_EOL;
