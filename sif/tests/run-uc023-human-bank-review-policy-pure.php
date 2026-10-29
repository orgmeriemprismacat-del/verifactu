<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualHumanBankReceiptReviewPolicy;

$receipt = [
    'route' => 'RECORD_HUMAN_BANK_REVIEW',
    'creates_payment' => false, 'creates_invoice' => false,
    'receipt' => [
        'origin' => 'BBVA', 'bank' => 'BBVA', 'method' => 'TRANSFERENCIA',
        'ds_order' => null, 'bank_reference' => 'TR-BBVA-902',
        'reference' => 'TR-BBVA-902', 'amount' => '40.00',
        'movement_date' => '2026-10-22',
    ],
    'review' => [
        'kind' => 'HUMAN_BANK_CHECK_ASSERTED_NOT_PROVIDER_ATTESTED',
        'requires_durable_server_record' => true,
        'actor_id' => 'operator-01', 'actor_role' => 'FACTURACIO',
    ],
];
$trusted = [
    'authenticated_internal' => true, 'can_verify_bank_payment' => true,
    'actor_id' => 'operator-01', 'actor_role' => 'FACTURACIO',
    'inscription_id' => 12, 'idpag' => 25,
    'uuid_operation' => 'cb111111-1111-4111-8111-111111111111',
    'command_id' => 'cb222222-2222-4222-8222-222222222222',
    'bank_account_code' => null, 'document_sha256' => null,
];
$policy = new ManualHumanBankReceiptReviewPolicy();
$tests = [
    'bank review is never bank-provider signed' => static function () use ($policy,$receipt,$trusted): bool {
        $r=$policy->prepare($receipt,$trusted);
        return $r['bank_provider_signed'] === false
            && $r['creates_payment'] === false && $r['creates_invoice'] === false
            && $r['facts']['source'] === 'OPERATOR_BANK_VIEWED';
    },
    'review is linked to exact bank/reference' => static function () use ($policy,$receipt,$trusted): bool {
        $r=$policy->prepare($receipt,$trusted);
        return $r['review_key'] === 'HUMAN_BANK_REVIEW|' . hash('sha256',"BBVA\n\nTR-BBVA-902");
    },
    'facts digest matches canonical JSON' => static function () use ($policy,$receipt,$trusted): bool {
        $r=$policy->prepare($receipt,$trusted);
        return $r['facts_sha256'] === hash('sha256',
            json_encode($r['facts'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
    },
    'same command and source is idempotent despite new clock' => static function () use ($policy,$receipt,$trusted): bool {
        return $policy->prepare($receipt,$trusted)['facts_sha256']
            === $policy->prepare($receipt,$trusted)['facts_sha256'];
    },
    'different account has a different claim key' => static function () use ($policy,$receipt,$trusted): bool {
        $a=$policy->prepare($receipt,$trusted);
        $b=$policy->prepare($receipt,array_replace($trusted,['bank_account_code'=>'BBVA-02']));
        return $a['review_key'] !== $b['review_key'];
    },
    'private document SHA attaches to operator review, not to bank signature' => static function () use ($policy,$receipt,$trusted): bool {
        $r=$policy->prepare($receipt,array_replace($trusted,['document_sha256'=>str_repeat('a',64)]));
        return $r['facts']['document_sha256'] === str_repeat('a',64)
            && $r['bank_provider_signed'] === false;
    },
];
$invalid = [
    'TPV must not become bank human review' => [array_replace($receipt,['route'=>'RECONCILE_TPV']),$trusted,403],
    'forged bank origin' => [array_replace($receipt,['receipt'=>array_replace($receipt['receipt'],['bank'=>'OTHER'])]),$trusted,403],
    'browser actor changed' => [array_replace($receipt,['review'=>array_replace($receipt['review'],['actor_id'=>'admin'])]),$trusted,403],
    'unprivileged actor' => [$receipt,array_replace($trusted,['can_verify_bank_payment'=>false]),403],
    'unsigned external flags' => [array_replace($receipt,['review'=>array_replace($receipt['review'],['kind'=>'BANK_RECONCILIATION'])]),$trusted,403],
    'missing command' => [$receipt,array_replace($trusted,['command_id'=>'']),422],
    'incorrect receipt amount' => [array_replace($receipt,['receipt'=>array_replace($receipt['receipt'],['amount'=>'4.001'])]),$trusted,422],
    'incorrect transfer date' => [array_replace($receipt,['receipt'=>array_replace($receipt['receipt'],['movement_date'=>'2026-13-01'])]),$trusted,422],
    'forged Redsys order' => [array_replace($receipt,['receipt'=>array_replace($receipt['receipt'],['ds_order'=>'RDS-1'])]),$trusted,403],
    'bad document digest' => [$receipt,array_replace($trusted,['document_sha256'=>'abc']),422],
    'inscription overflow' => [$receipt,array_replace($trusted,['inscription_id'=>'9223372036854775808']),422],
];
foreach ($invalid as $name => [$draft,$scope,$code]) {
    $tests[$name] = static function () use ($policy,$draft,$scope,$code): bool {
        try { $policy->prepare($draft,$scope); }
        catch (SifException $e) { return $e->getCode() === $code; }
        return false;
    };
}
$pass=0;$fail=0;
foreach ($tests as $name=>$check) {
    try {
        if (!$check()) throw new RuntimeException('Unexpected result');
        echo "PASS {$name}\n"; $pass++;
    } catch (Throwable $e) {
        echo "FAIL {$name}: {$e->getMessage()}\n"; $fail++;
    }
}
echo "UC023 human bank-review policy: {$pass} PASS / {$fail} FAIL\n";
exit($fail > 0 ? 1 : 0);
