<?php

declare(strict_types=1);

require dirname(__DIR__) . '/PassarPagamentsUc023FormPolicy.php';

$trusted = [
    'authenticated_internal' => true, 'can_register_payment' => true,
    'actor_id' => 'secretaria-01', 'actor_role' => 'FACTURACIO',
    'invoice_already_issued' => false,
];
$transfer = [
    'payment_origin' => 'BBVA', 'payment_reference' => 'TR-9988',
    'amount' => '40.5', 'movement_date' => '2026-10-22',
    'bank_review_confirmed' => true, 'billing_mode' => 'ORIGINAL',
    'fiscal_confirmed_in_ui' => true,
];
$tpv = [
    'payment_origin' => 'TPV', 'payment_reference' => '001234567890',
    'amount' => '40.00', 'movement_date' => '2026-10-22',
    'bank_review_confirmed' => false, 'billing_mode' => 'ORIGINAL',
];
$tests = [
    'BBVA checked creates NO ledger record' => static function () use ($transfer, $trusted): bool {
        $r = PassarPagamentsUc023FormPolicy::normalize($transfer, $trusted);
        return $r['route'] === 'RECORD_HUMAN_BANK_REVIEW'
            && $r['receipt']['amount'] === '40.50'
            && $r['receipt']['bank'] === 'BBVA'
            && $r['receipt']['bank_reference'] === 'TR-9988'
            && $r['receipt']['ds_order'] === null
            && $r['review']['requires_durable_server_record'] === true
            && $r['creates_payment'] === false && $r['creates_invoice'] === false;
    },
    'Caixa checked' => static function () use ($transfer, $trusted): bool {
        $draft = array_replace($transfer, ['payment_origin' => 'CAIXA']);
        $r = PassarPagamentsUc023FormPolicy::normalize($draft, $trusted);
        return $r['receipt']['bank'] === 'CAIXA';
    },
    'TPV routes only to Redsys reconciliation' => static function () use ($tpv, $trusted): bool {
        $r = PassarPagamentsUc023FormPolicy::normalize($tpv, $trusted);
        return $r['route'] === 'RECONCILE_TPV'
            && $r['receipt']['ds_order'] === '001234567890'
            && $r['receipt']['bank_reference'] === null
            && $r['receipt']['method'] === 'REDSYS'
            && $r['creates_payment'] === false;
    },
    'saved entity is ID-only and requires server reload' => static function () use ($transfer, $trusted): bool {
        $d = array_replace($transfer, ['billing_mode' => 'SAVED_ENTITY',
            'billing_entity_id' => '23', 'name' => 'browser forgery']);
        $r = PassarPagamentsUc023FormPolicy::normalize($d, $trusted);
        return $r['billing']['entity_id'] === 23
            && $r['billing']['requires_entity_reload'] === true
            && !isset($r['billing']['name']);
    },
    'custom fiscal recipient remains candidate only' => static function () use ($transfer, $trusted): bool {
        $d = $transfer;
        $d['billing_mode'] = 'CUSTOM';
        $d['billing_custom'] = [
            'name' => 'Empresa Example SL', 'nif' => 'B12345678',
            'address' => 'Carrer Example 1', 'city' => 'Barcelona',
            'province' => 'Barcelona', 'country' => 'ES', 'cp' => '08001'
        ];
        $r = PassarPagamentsUc023FormPolicy::normalize($d, $trusted);
        return ($r['billing']['proposal']['nif'] ?? null) === 'B12345678'
            && $r['billing']['requires_fiscal_confirmation'] === true
            && $r['creates_invoice'] === false;
    },
    'original invoice keeps original receiver' => static function () use ($transfer, $trusted): bool {
        $r = PassarPagamentsUc023FormPolicy::normalize($transfer,
            array_replace($trusted, ['invoice_already_issued' => true]));
        return $r['billing']['requires_fiscal_confirmation'] === false;
    },
];
$negatives = [
    'unconfirmed BBVA is forbidden' => [$transfer, ['bank_review_confirmed' => false], $trusted, []],
    'new manual F1 without fiscal acknowledgement is forbidden' => [$transfer, ['fiscal_confirmed_in_ui' => false], $trusted, []],
    'unconfirmed Caixa is forbidden' => [$transfer, ['payment_origin'=>'CAIXA','bank_review_confirmed'=>false], $trusted, []],
    'TPV cannot inherit human confirmation' => [$tpv, ['bank_review_confirmed'=>true], $trusted, []],
    'empty transfer reference' => [$transfer, ['payment_reference'=>''], $trusted, []],
    'empty TPV order' => [$tpv, ['payment_reference'=>''], $trusted, []],
    'TPV forged invoice number' => [$tpv, ['payment_reference'=>'F1/2026/32'], $trusted, []],
    'unknown bank' => [$transfer, ['payment_origin'=>'ALTRE'], $trusted, []],
    'subcent amount' => [$transfer, ['amount'=>'40.001'], $trusted, []],
    'decimal from float forbidden' => [$transfer, ['amount'=>40.0], $trusted, []],
    'negative amount' => [$transfer, ['amount'=>'-1.00'], $trusted, []],
    'calendar impossible' => [$transfer, ['movement_date'=>'2026-02-30'], $trusted, []],
    'future bank date' => [$transfer, ['movement_date'=>'2030-01-01'], $trusted, []],
    'spoof actor from browser' => [$transfer, ['actor_id'=>'admin'], $trusted, []],
    'spoof signed evidence' => [$transfer, ['bank_evidence_mac'=>'fake'], $trusted, []],
    'operator without payment permission' => [$transfer, [], array_replace($trusted,['can_register_payment'=>false]), [403]],
    'anonymous operator' => [$transfer, [], array_replace($trusted,['authenticated_internal'=>false]), [403]],
    'no trusted fiscal state' => [$transfer, [], array_diff_key($trusted,['invoice_already_issued'=>true]), [503]],
    'override issued invoice fiscal receiver' => [$transfer, ['billing_mode'=>'SAVED_ENTITY','billing_entity_id'=>'12'], array_replace($trusted,['invoice_already_issued'=>true]), [409]],
    'invalid saved entity ID' => [$transfer, ['billing_mode'=>'SAVED_ENTITY','billing_entity_id'=>'0'], $trusted, []],
    'overflow saved entity ID' => [$transfer, ['billing_mode'=>'SAVED_ENTITY','billing_entity_id'=>'9223372036854775808'], $trusted, []],
    'custom fiscal ID missing' => [$transfer, ['billing_mode'=>'CUSTOM','billing_custom'=>[]], $trusted, []],
];
foreach ($negatives as $label => [$base, $replace, $scope, $expectedCodes]) {
    $tests[$label] = static function () use ($base, $replace, $scope, $expectedCodes): bool {
        try {
            PassarPagamentsUc023FormPolicy::normalize(array_replace($base, $replace), $scope);
        } catch (InvalidArgumentException|LogicException $e) {
            return in_array($e->getCode(), $expectedCodes === [] ? [422] : $expectedCodes, true);
        }
        return false;
    };
}

$pass=0;$fail=0;
foreach ($tests as $label => $check) {
    try {
        if (!$check()) {
            throw new RuntimeException('Unexpected verdict');
        }
        echo "PASS {$label}\n";
        $pass++;
    } catch (Throwable $exception) {
        echo "FAIL {$label}: {$exception->getMessage()}\n";
        $fail++;
    }
}
echo "UC023 Passar pagaments intake: {$pass} PASS / {$fail} FAIL\n";
exit($fail > 0 ? 1 : 0);
