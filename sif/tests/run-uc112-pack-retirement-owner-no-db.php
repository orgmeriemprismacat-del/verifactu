<?php
declare(strict_types=1);

/**
 * UC-112 PACK owner wiring: static/executable PHP contract over original source.
 * Does not create invoices, payment intents or touch DB/flags.
 * Tests the opt-in branch only, not the full fiscal multi-recipient design.
 */
$root = dirname(__DIR__);
$src = @file_get_contents($root . '/src/Service/RedsysPackPaymentIntentService.php');
$passed = $failed = 0;
$check = static function (string $name, bool $valid) use (&$passed, &$failed): void {
    echo ($valid ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
    $valid ? ++$passed : ++$failed;
};
try {
    if (!is_string($src)) throw new RuntimeException('PACK file missing');
    token_get_all($src, TOKEN_PARSE);
    $check('PACK complete PHP class parses', true);
} catch (Throwable $error) {
    $check('PACK complete PHP class parses', false);
}
$createOffset = is_string($src) ? strpos($src, 'private function createSharedFractionIntent(') : false;
$reuseOffset = is_string($src) ? strpos($src, 'private function existingIntentResult(') : false;
$fraction = ($createOffset !== false && $reuseOffset !== false && $reuseOffset > $createOffset)
    ? substr($src, $createOffset, $reuseOffset - $createOffset) : '';
$check('PACK fractional entry exists', $fraction !== '');
$pattern = '~->findUnnotifiedBySource\(\s*\$db\s*,\s*["\x27]PACK["\x27]\s*,\s*\(string\)\s*\$packId\s*,\s*true\s*,\s*\$idpag\s*,\s*true\s*\)~s';
$check('PACK lookup excludes only durably retired attempts with IDPAG + row locks',
    preg_match($pattern, $fraction) === 1);
$check('PACK no broad unfiltered unnotified SELECT remains in fraction',
    $fraction !== '' && !str_contains($fraction, 'SELECT i.* FROM redsys_payment_intent i'));
$guard = strpos($fraction, 'PackSharedProjectedBalanceGuard::assertMatches(');
$lookup = strpos($fraction, '->findUnnotifiedBySource(');
$check('PACK SIF balance validation precedes idempotent lookup',
    $guard !== false && $lookup !== false && $guard < $lookup);
$recipient = strpos($fraction, 'SharedCheckoutFiscalRecipientPreflightGuard');
$check('PACK fiscal recipient guard precedes bank intent lookup',
    $recipient !== false && $lookup !== false && $recipient < $lookup);
$check('PACK validated prior receipt cannot open duplicate bank intent',
    str_contains($fraction, "AND n.STATUS = 'VALIDATED'") &&
    str_contains($fraction, 'pt.UUID_PAYMENT IS NULL'));
echo "UC-112 PACK owner contracts: {$passed} PASS / {$failed} FAIL; no side effects." . PHP_EOL;
exit($failed === 0 && $passed > 0 ? 0 : 1);
