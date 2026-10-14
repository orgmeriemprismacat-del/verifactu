<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\GroupV1ReviewEvidence;
use Prisma\Sif\Service\GroupV1SifReadOnlyPreviewService as Preview;

function assertReview(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
}
function rejectReview(callable $cb, string $label): void {
    try { $cb(); } catch (Throwable $e) { return; }
    throw new RuntimeException('EXPECTED REJECTION: ' . $label);
}
$bankKey = base64_encode(str_repeat('X', 24)); // Synthetic, not a merchant secret.
$payload = json_encode([
    'Ds_Order' => '123456789012', 'Ds_Amount' => '8000',
    'Ds_Response' => '0000', 'Ds_MerchantCode' => '123456789',
    'Ds_Terminal' => '001', 'Ds_Currency' => '978',
    'Ds_TransactionType' => '0',
], JSON_THROW_ON_ERROR);
$parameters = base64_encode($payload);
$derived = openssl_encrypt(str_pad('123456789012', 16, "\0"), 'des-ede3-cbc',
    base64_decode($bankKey, true), OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING,
    str_repeat("\0", 8));
assertReview(is_string($derived), 'synthetic HMAC derivation');
$signature = strtr(base64_encode(hash_hmac('sha256', $parameters, $derived, true)), '+/', '-_');
$hash = hash('sha256', $parameters);
$record = [
    'schema' => 'GRUP_REDSYS_V1_REVIEW/1',
    'status' => 'REVIEW_REQUIRED',
    'auto_ledger_write' => false, 'settlement_authorized' => false,
    'signature_verified' => true,
    'signature_version' => 'HMAC_SHA256_V1',
    'ds_order' => '123456789012',
    'amount_cents' => 8000, 'response_code' => '0000',
    'merchant_code' => '123456789', 'terminal' => '001', 'currency' => '978',
    'provider_authorized' => true,
    'redsys_signed_parameters' => $parameters,
    'redsys_signature' => $signature,
    'signed_parameters_sha256' => $hash,
];
$signed = GroupV1ReviewEvidence::reverify($record, $bankKey, '123456789', '1');
assertReview($signed['amount_cents'] === 8000 && $signed['provider_authorized_response'] === true,
    'independent signature and cents');
$altered = $record; $altered['amount_cents'] = 8100;
rejectReview(fn () => GroupV1ReviewEvidence::reverify($altered, $bankKey, '123456789', '1'),
    'archived amount changed');
$altered = $record; $altered['redsys_signature'] = str_repeat('A', 44);
rejectReview(fn () => GroupV1ReviewEvidence::reverify($altered, $bankKey, '123456789', '1'),
    'signed signature changed');
rejectReview(fn () => GroupV1ReviewEvidence::reverify($record, $bankKey, '987654321', '1'),
    'merchant mismatch');
rejectReview(fn () => GroupV1ReviewEvidence::reverify($record, $bankKey, '123456789', '2'),
    'terminal mismatch');

$dir = sys_get_temp_dir() . '/sif-group-v1-review-' . bin2hex(random_bytes(8));
assertReview(mkdir($dir, 0700) && chmod($dir, 0700), 'private fixture dir');
$file = $dir . '/' . hash('sha256', 'GRUP_V1|123456789012') . '-' . $hash . '.json';
try {
    assertReview(file_put_contents($file, json_encode($record, JSON_THROW_ON_ERROR) . "\n") !== false
        && chmod($file, 0600), 'private fixture receipt');
    $found = GroupV1ReviewEvidence::load($dir, '123456789012', $hash);
    assertReview($found['amount_cents'] === 8000, 'load exact hash and verified envelope');
    rejectReview(fn () => GroupV1ReviewEvidence::load($dir, '123456789012', str_repeat('0',64)),
        'wrong payload hash cannot locate receipt');
    chmod($file, 0644);
    rejectReview(fn () => GroupV1ReviewEvidence::load($dir, '123456789012', $hash),
        'world-readable receipt rejected');
} finally {
    @unlink($file);
    @rmdir($dir);
}

$base = Preview::classify($signed, [], [], [], []);
assertReview($base['result'] === 'PENDING_RECONCILIATION'
    && !$base['ready_for_write'] && !$base['may_create_invoice']
    && in_array('NO_TRUSTED_SIF_ORDER_ENROLLMENT_BINDING', $base['reason_codes'], true),
    'unknown historical order never authorizes emission');
$matched = Preview::classify($signed,
    [['SOURCE_TYPE'=>'GRUP','EXPECTED_AMOUNT'=>'80.00','CURRENCY'=>'EUR','TERMINAL'=>'1','STATUS'=>'PENDING']],
    [['SIGNATURE_VALID'=>1,'IMPORT'=>'80.00','RESPONSE_CODE'=>'0000']],
    [['UUID_PAYMENT'=>'PAY-A','TIPUS_MOVIMENT'=>'CHARGE','METODE'=>'REDSYS','ESTAT'=>'CONFIRMED','IMPORT'=>'80.00']],
    ['PAY-A'=>[
        ['IMPORT_ASSIGNAT'=>'60.00','UUID_FACTURA'=>'F-A','ESTAT_FACTURA'=>'ISSUED'],
        ['IMPORT_ASSIGNAT'=>'20.00','UUID_FACTURA'=>'F-B','ESTAT_FACTURA'=>'ISSUED'],
    ]]
);
assertReview($matched['result'] === 'PENDING_RECONCILIATION'
    && $matched['evidence_counts']['sif_allocation_rows'] === 2
    && in_array('EXISTING_SIF_CHARGE_REQUIRES_BANK_CROSSCHECK', $matched['reason_codes'],true)
    && !$matched['may_create_payment'], 'existing exact ledger still review, not second CHARGE');
$conflict = Preview::classify($signed, [], [],
    [['UUID_PAYMENT'=>'PAY-A','TIPUS_MOVIMENT'=>'CHARGE','METODE'=>'REDSYS','ESTAT'=>'CONFIRMED','IMPORT'=>'80.00'],
     ['UUID_PAYMENT'=>'PAY-B','TIPUS_MOVIMENT'=>'CHARGE','METODE'=>'REDSYS','ESTAT'=>'CONFIRMED','IMPORT'=>'80.00']],
    ['PAY-A'=>[], 'PAY-B'=>[]]);
assertReview($conflict['result'] === 'CONFLICT' && !$conflict['ready_for_write'],
    'two SIF CHARGE duplicates blocked');
$missing = Preview::classify($signed, [], [],
    [['UUID_PAYMENT'=>'PAY-A','TIPUS_MOVIMENT'=>'CHARGE','METODE'=>'REDSYS','ESTAT'=>'CONFIRMED','IMPORT'=>'80.00']],
    ['PAY-A'=>[['IMPORT_ASSIGNAT'=>'79.99','UUID_FACTURA'=>'F-A','ESTAT_FACTURA'=>'ISSUED']]]);
assertReview(in_array('SIF_ALLOCATION_SUM_CONFLICT', $missing['reason_codes'], true),
    'one cent mismatch');
$denied = $signed; $denied['response_code'] = '0190';
$result = Preview::classify($denied, [], [], [], []);
assertReview(!$result['signed_bank_response_authorized']
    && in_array('SIGNED_BANK_RESPONSE_DENIED',$result['reason_codes'],true),
    'provider refused payment has no charge');
$deniedWithCharge = Preview::classify($denied, [], [],
    [['UUID_PAYMENT'=>'PAY-A','TIPUS_MOVIMENT'=>'CHARGE','METODE'=>'REDSYS',
      'ESTAT'=>'CONFIRMED','IMPORT'=>'80.00']],
    ['PAY-A'=>[['IMPORT_ASSIGNAT'=>'80.00','UUID_FACTURA'=>'F-A','ESTAT_FACTURA'=>'ISSUED']]]);
assertReview($deniedWithCharge['result'] === 'CONFLICT'
    && in_array('DENIED_CALLBACK_HAS_SIF_PAYMENT', $deniedWithCharge['reason_codes'],true),
    'denied signed callback contradicts confirmed CHARGE');

echo "PASS P1 historical GRUP V1 private evidence + pure SIF preview (no DB, no emails, no bank)\n";
