<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\ManualFirstFractionIndependentReceiptIntake;
use Prisma\Sif\Service\ManualFirstFractionSignedEvidenceSource;
use Prisma\Sif\Exception\SifException;

$public = null;
$secret = null;
$tests = [];
if (!function_exists('sodium_crypto_sign_keypair')) {
    fwrite(STDERR, "NO EXECUTAT: PHP sodium extension is unavailable\n");
    exit(2);
}
$keypair = sodium_crypto_sign_keypair();
$public = sodium_crypto_sign_publickey($keypair);
$secret = sodium_crypto_sign_secretkey($keypair);
$uuid = 'cb111111-1111-4111-8111-111111111111';
$row = [
    'version' => 'UC023-MANUAL-RECEIPT-v1',
    'key_id' => 'collector-v1',
    'environment' => 'test',
    'status' => 'CONFIRMED',
    'provenance' => 'BANK_RECONCILIATION',
    'uuid_operation' => $uuid,
    'inscription_id' => 145,
    'idpag' => 271,
    'reference' => 'BANK-2026-000001',
    'method' => 'TRANSFERENCIA',
    'source_channel' => 'INTRANET',
    'amount' => '40.00',
    'movement_date' => '2026-10-22',
    'bank' => 'EXTERNAL_BANK',
    'evidence_id' => 'cb222222-2222-4222-8222-222222222222',
    'evidence_sha256' => str_repeat('a', 64),
    'verified_by' => 'approved-bank-ingestor',
    'verified_at' => '2026-10-22 15:00:00',
];
$config = [
    'environment' => 'test',
    'key_id' => 'collector-v1',
    'external_key_id' => 'bank-ed25519-v1',
    'external_public_key_hex' => bin2hex($public),
    'internal_mac_key_hex' => str_repeat('d', 64),
    'approved_verifiers' => ['approved-bank-ingestor'],
];
$sign = static fn (array $r): string => bin2hex(sodium_crypto_sign_detached(
    ManualFirstFractionSignedEvidenceSource::canonicalMessage($r), $secret
));
$signature = $sign($row);
$verify = static fn (array $r, string $sig, array $conf): array =>
    ManualFirstFractionIndependentReceiptIntake::authenticate($r, $sig, $conf);
$tests['legitimate bank signed envelope'] = static function () use ($row, $config, $signature, $verify): bool {
    $out = $verify($row, $signature, $config);
    return $out['values'] === $row && $out['external_signature'] === $signature
        && $out['external_key_id'] === 'bank-ed25519-v1'
        && $out['mac'] === hash_hmac('sha256', ManualFirstFractionSignedEvidenceSource::canonicalMessage($row), hex2bin($config['internal_mac_key_hex']));
};
$tests['legitimate accounting receipt'] = static function () use ($row, $config, $verify, $sign): bool {
    $r = $row; $r['provenance'] = 'ACCOUNTING_RECEIPT_VERIFIED'; $r['method'] = 'MANUAL'; $r['bank'] = null;
    return $verify($r, $sign($r), $config)['values'] === $r;
};
$negative = [
    'tamper amount without new independent signature' => [array_replace($row, ['amount'=>'99.00']), $signature, $config],
    'forged signature' => [$row, str_repeat('a', 128), $config],
    'invalid signer public key' => [$row, $signature, array_replace($config, ['external_public_key_hex'=>str_repeat('a',64)])],
    'unconfigured internal MAC key' => [$row, $signature, array_replace($config, ['internal_mac_key_hex'=>''])],
    'unknown external bank verifier' => [$row, $signature, array_replace($config, ['approved_verifiers'=>['untrusted']])],
    'no approved verifiers' => [$row, $signature, array_replace($config, ['approved_verifiers'=>[]])],
    'production target' => [$row, $signature, array_replace($config, ['environment'=>'production'])],
    'wrong environment' => [$row, $signature, array_replace($config, ['environment'=>'development'])],
    'wrong key identity' => [$row, $signature, array_replace($config, ['key_id'=>'different'])],
    'extra unsigned field' => [array_replace($row, ['browser_claim'=>true]), $signature, $config],
    'unsigned missing field' => [array_diff_key($row, ['bank'=>true]), $signature, $config],
    'float amount' => [array_replace($row, ['amount'=>40.0]), $signature, $config],
    'zero amount' => [array_replace($row, ['amount'=>'0.00']), $signature, $config],
    'forged DS_ORDER' => [array_replace($row, ['ds_order'=>'000111']), $signature, $config],
    'wrong source channel' => [array_replace($row, ['source_channel'=>'WEB']), $signature, $config],
    'absent evidence digest' => [array_replace($row, ['evidence_sha256'=>'']), $signature, $config],
    'unknown status' => [array_replace($row, ['status'=>'PENDING']), $signature, $config],
    'transfer without bank' => [array_replace($row, ['bank'=>null]), $signature, $config],
    'inscription from different owner' => [array_replace($row, ['inscription_id'=>123]), $signature, $config],
];
foreach ($negative as $name => [$r, $sig, $conf]) {
    $tests[$name] = static function () use ($r, $sig, $conf, $verify): bool {
        try {
            $verify($r, $sig, $conf);
        } catch (SifException $e) {
            return in_array($e->getCode(), [409, 503], true);
        }
        return false;
    };
}
$pass = 0; $fail = 0;
foreach ($tests as $name => $fn) {
    try {
        if (!$fn()) {
            throw new RuntimeException('Incorrect verdict');
        }
        echo "PASS $name\n";
        $pass++;
    } catch (Throwable $error) {
        echo "FAIL $name: {$error->getMessage()}\n";
        $fail++;
    }
}
echo "UC023 independent signature: $pass PASS / $fail FAIL\n";
exit($fail > 0 ? 1 : 0);
