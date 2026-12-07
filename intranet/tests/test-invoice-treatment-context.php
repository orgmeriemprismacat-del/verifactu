<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/InvoiceTreatmentContextProjection.php';
require_once dirname(__DIR__, 2) . '/sif/src/autoload.php';

$uuid = '11111111-1111-4111-8111-111111111111';
$ancestor = '22222222-2222-4222-8222-222222222222';
$payment = '33333333-3333-4333-8333-333333333333';
$relation = ['UUID_FACTURA' => $uuid, 'RESOLVED_FOR_UUID' => $uuid,
    'RELATION_RESOLUTION' => 'DIRECT', 'SOURCE_TYPE' => 'INSCRIPCIO',
    'SOURCE_ID' => '9007199254740993', 'RELATION_TYPE' => 'PARTICIPANT',
    'FACTURA_RELACIONADA' => '000123', 'IDPAG' => 42,
    'DS_ORDER' => 'PRIVATE_SENTINEL', 'VISIBLE_ALUMNE' => 1];
$movement = ['UUID_PAYMENT' => $payment, 'TIPUS_MOVIMENT' => 'CHARGE', 'METODE' => 'TPV',
    'IMPORT' => '123.40', 'IMPORT_ASSIGNAT' => '40.00', 'TIPUS_ASSIGNACIO' => 'INVOICE_PAYMENT',
    'ESTAT' => 'CONFIRMED', 'DATA_MOVIMENT' => '2026-10-25 12:00:00',
    'PROVIDER_REF' => 'PRIVATE_SENTINEL', 'DS_ORDER' => 'PRIVATE_SENTINEL',
    'REFERENCIA_BANCARIA' => 'PRIVATE_SENTINEL', 'BANK_NAME' => 'PRIVATE_SENTINEL'];
$initial = ['invoice' => ['uuid_factura' => $uuid], 'resolved_relations' => [$relation], 'payments' => [$movement]];
$passed = 0;
$failed = [];
$same = static function (mixed $expected, mixed $actual): void {
    if ($expected !== $actual) throw new RuntimeException('Unexpected projection value');
};
$reject = static function (callable $operation): void {
    try { $operation(); } catch (RuntimeException $error) {
        if ($error->getCode() === 502) return;
        throw $error;
    }
    throw new RuntimeException('Expected malformed context rejection');
};
$case = static function (string $label, callable $test) use (&$passed, &$failed, $initial): void {
    $view = $initial;
    try { $test($view); $passed++; echo "PASS $label\n"; }
    catch (Throwable $error) { $failed[] = $label . ': ' . $error->getMessage(); }
};

$case('direct canonical graph retains IDs without floating point conversion', static function ($view) use ($uuid, $same): void {
    $result = InvoiceTreatmentContextProjection::project($view, $uuid);
    $same('ROWS_EXPOSED', $result['relations']['availability']);
    $same(['source_type' => 'INSCRIPCIO', 'source_id' => '9007199254740993',
        'relation_type' => 'PARTICIPANT', 'source_invoice_uuid' => $uuid,
        'resolution' => 'DIRECT', 'legacy_relation' => '000123', 'idpag' => '42'], $result['relations']['rows'][0]);
});
$case('rectified origin belongs to ancestor but is resolved for queried invoice', static function ($view) use ($uuid, $ancestor, $same): void {
    $view['resolved_relations'][0]['UUID_FACTURA'] = $ancestor;
    $view['resolved_relations'][0]['RELATION_RESOLUTION'] = 'RECTIFIED_ORIGIN';
    $result = InvoiceTreatmentContextProjection::project($view, strtoupper($uuid));
    $same($ancestor, $result['relations']['rows'][0]['source_invoice_uuid']);
    $same('RECTIFIED_ORIGIN', $result['relations']['rows'][0]['resolution']);
});
$case('relation rows are neither deduplicated nor counted as unique participants', static function ($view) use ($uuid, $same): void {
    $view['resolved_relations'][] = $view['resolved_relations'][0];
    $result = InvoiceTreatmentContextProjection::project($view, $uuid);
    $same(2, count($result['relations']['rows']));
    $same($result['relations']['rows'][0], $result['relations']['rows'][1]);
    $same(['availability', 'rows'], array_keys($result['relations']));
});
foreach (['resolved_relations' => 'relations', 'payments' => 'movements'] as $source => $target) {
    foreach ([null, 'missing'] as $missing) {
        $case("$source absent or redacted " . var_export($missing, true), static function ($view) use ($source, $target, $missing, $uuid, $same): void {
            if ($missing === 'missing') unset($view[$source]); else $view[$source] = null;
            $result = InvoiceTreatmentContextProjection::project($view, $uuid);
            $same(['availability' => 'NOT_EXPOSED', 'rows' => []], $result[$target]);
        });
    }
    $case("$source empty is only an empty projection", static function ($view) use ($source, $target, $uuid, $same): void {
        $view[$source] = [];
        $same(['availability' => 'EMPTY_PROJECTION', 'rows' => []], InvoiceTreatmentContextProjection::project($view, $uuid)[$target]);
    });
    foreach ([false, 'not-list', new stdClass(), ['associative' => []], [1 => []], [false]] as $index => $invalid) {
        $case("$source malformed collection/row #$index", static function ($view) use ($source, $invalid, $uuid, $reject): void {
            $view[$source] = $invalid;
            $reject(static fn () => InvoiceTreatmentContextProjection::project($view, $uuid));
        });
    }
}
$case('never falls back to raw relations when resolved graph is unavailable', static function ($view) use ($uuid, $relation, $same): void {
    unset($view['resolved_relations']);
    $view['relations'] = [$relation];
    $same(['availability' => 'NOT_EXPOSED', 'rows' => []], InvoiceTreatmentContextProjection::project($view, $uuid)['relations']);
});
foreach (['RESOLVED_FOR_UUID' => $ancestor, 'UUID_FACTURA' => $ancestor,
    'RELATION_RESOLUTION' => 'UNKNOWN'] as $field => $invalid) {
    $case("rejects inconsistent graph field $field", static function ($view) use ($field, $invalid, $uuid, $reject): void {
        $view['resolved_relations'][0][$field] = $invalid;
        $reject(static fn () => InvoiceTreatmentContextProjection::project($view, $uuid));
    });
}
$case('inherited resolution cannot point to the current owner', static function ($view) use ($uuid, $reject): void {
    $view['resolved_relations'][0]['RELATION_RESOLUTION'] = 'RECTIFIED_ORIGIN';
    $reject(static fn () => InvoiceTreatmentContextProjection::project($view, $uuid));
});
foreach (['UUID_FACTURA', 'RESOLVED_FOR_UUID', 'RELATION_RESOLUTION'] as $field) {
    $case("missing graph identity $field fails closed", static function ($view) use ($field, $uuid, $reject): void {
        unset($view['resolved_relations'][0][$field]);
        $reject(static fn () => InvoiceTreatmentContextProjection::project($view, $uuid));
    });
}
$case('partial source metadata stays unknown instead of synthesized', static function ($view) use ($uuid, $same): void {
    foreach (['SOURCE_TYPE', 'SOURCE_ID', 'RELATION_TYPE', 'FACTURA_RELACIONADA', 'IDPAG'] as $field) {
        $view['resolved_relations'][0][$field] = ['invalid'];
    }
    $row = InvoiceTreatmentContextProjection::project($view, $uuid)['relations']['rows'][0];
    foreach (['source_type', 'source_id', 'relation_type', 'legacy_relation', 'idpag'] as $field) $same(null, $row[$field]);
});
$case('transaction amount and invoice allocation are separate exact strings', static function ($view) use ($uuid, $payment, $same): void {
    $same(['payment_uuid' => $payment, 'type' => 'CHARGE', 'method' => 'TPV',
        'transaction_amount' => '123.40', 'allocated_amount' => '40.00',
        'allocation_type' => 'INVOICE_PAYMENT', 'state' => 'CONFIRMED',
        'occurred_at' => '2026-10-25 12:00:00'], InvoiceTreatmentContextProjection::project($view, $uuid)['movements']['rows'][0]);
});
$case('multiple allocations from same transaction are preserved in order', static function ($view) use ($uuid, $same): void {
    $second = $view['payments'][0]; $second['IMPORT_ASSIGNAT'] = '10.00';
    $view['payments'][] = $second;
    $result = InvoiceTreatmentContextProjection::project($view, $uuid)['movements'];
    $same(['40.00', '10.00'], array_column($result['rows'], 'allocated_amount'));
    $same(['123.40', '123.40'], array_column($result['rows'], 'transaction_amount'));
    $same(['availability', 'rows'], array_keys($result));
});
foreach (['0.00', '-0.00', '-40.00', '999999999999.99', '00001.20'] as $amount) {
    $case("exact decimal is preserved $amount", static function ($view) use ($uuid, $same, $amount): void {
        $view['payments'][0]['IMPORT'] = $amount;
        $view['payments'][0]['IMPORT_ASSIGNAT'] = $amount;
        $row = InvoiceTreatmentContextProjection::project($view, $uuid)['movements']['rows'][0];
        $same($amount, $row['transaction_amount']); $same($amount, $row['allocated_amount']);
    });
}
foreach ([null, 0, 0.0, 0.1, [], new stdClass(), true, '1', '1.2', '1.234', '1e2', ' 1.00', '+1.00', 'NaN'] as $index => $amount) {
    $case("unknown/noncanonical money stays null #$index", static function ($view) use ($uuid, $same, $amount): void {
        $view['payments'][0]['IMPORT'] = $amount;
        $view['payments'][0]['IMPORT_ASSIGNAT'] = $amount;
        $row = InvoiceTreatmentContextProjection::project($view, $uuid)['movements']['rows'][0];
        $same(null, $row['transaction_amount']); $same(null, $row['allocated_amount']);
    });
}
foreach ([null, 123, [], 'invalid'] as $index => $invalid) {
    $case("malformed payment UUID #$index", static function ($view) use ($uuid, $reject, $invalid): void {
        $view['payments'][0]['UUID_PAYMENT'] = $invalid;
        $reject(static fn () => InvoiceTreatmentContextProjection::project($view, $uuid));
    });
}
$case('bank, provider and unapproved metadata are not projected', static function ($view) use ($uuid, $same): void {
    $same(false, str_contains(json_encode(InvoiceTreatmentContextProjection::project($view, $uuid), JSON_THROW_ON_ERROR), 'PRIVATE_SENTINEL'));
});
$case('canonical MINIMAL visibility redaction remains empty and neutral', static function ($view) use ($uuid, $same): void {
    $policy = new \Prisma\Sif\Service\ResolvedInvoiceVisibilityPolicy();
    $minimal = $policy->project(['invoice_scope' => ['all' => true, 'projection' => 'MINIMAL']], $view);
    $result = InvoiceTreatmentContextProjection::project($minimal, $uuid);
    foreach (['relations', 'movements'] as $key) $same(['availability' => 'EMPTY_PROJECTION', 'rows' => []], $result[$key]);
    $same(false, str_contains(json_encode($result, JSON_THROW_ON_ERROR), '9007199254740993'));
});
$case('invalid trusted target identity fails before projection', static function ($view) use ($reject): void {
    $reject(static fn () => InvoiceTreatmentContextProjection::project($view, 'invalid'));
});
foreach ($failed as $error) fwrite(STDERR, "FAIL $error\n");
echo "Invoice treatment context: $passed PASS / " . count($failed) . " FAIL; pure projection, no DB or HTTP\n";
exit($failed === [] ? 0 : 1);
