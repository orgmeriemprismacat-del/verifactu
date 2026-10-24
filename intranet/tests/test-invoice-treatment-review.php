<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/InvoiceTreatmentReview.php';
require_once dirname(__DIR__) . '/InvoiceTreatmentReviewRuntime.php';

// Pure adapter/deny-mode tests. No application bootstrap, database or HTTP.
$uuid = '11111111-1111-4111-8111-111111111111';
$initial = [
    '_http_status' => 200, 'ok' => true,
    'invoice' => ['uuid_factura' => $uuid, 'num_visible' => 'A2026/000123',
        'data_emissio' => '2026-10-24', 'estat_factura' => 'ISSUED', 'tipus_factura' => 'F1',
        'billing' => ['name' => 'Synthetic recipient', 'nif' => 'SYNTHETIC',
            'address' => 'NOT_FOR_THIS_VIEW', 'email' => 'private@example.invalid'],
        'totals' => ['total' => '123.40'], 'created_by' => 'NOT_FOR_THIS_VIEW'],
    'lines' => [['CONCEPTE' => '<img src=x onerror=alert(1)>', 'TOTAL' => '123.40',
        'UUID_FACTURA' => $uuid, 'PRIVATE_KEY' => 'NOT_FOR_THIS_VIEW']],
    'fiscal_record' => ['ESTAT_AEAT' => 'PENDING', 'XML' => '<SECRET>NOT_FOR_THIS_VIEW</SECRET>'],
    'payments' => [['provider_ref' => 'NOT_FOR_THIS_VIEW']],
    'credentials' => 'NOT_FOR_THIS_VIEW',
    'fiscal_correction_decision' => null,
];
$passed = 0;
$failed = [];
$same = static function (mixed $expected, mixed $actual): void {
    if ($expected !== $actual) throw new RuntimeException('Unexpected result');
};
$throws = static function (int $status, callable $operation): void {
    try { $operation(); }
    catch (RuntimeException | InvalidArgumentException $error) {
        if ($error->getCode() === $status) return;
        throw new RuntimeException('Expected status ' . $status . ', got ' . $error->getCode());
    }
    throw new RuntimeException('Expected rejection ' . $status);
};
$case = static function (string $name, callable $test) use (&$passed, &$failed, $initial, $uuid): void {
    $state = $initial;
    $calls = [];
    $lookup = static function (array $payload) use (&$state, &$calls): array {
        return InvoiceTreatmentReview::lookup($payload, static function (string $id) use (&$state, &$calls): mixed {
            $calls[] = $id;
            return $state;
        });
    };
    try {
        $test($lookup, $state, $calls);
        $passed++;
        echo "PASS $name\n";
    } catch (Throwable $error) {
        $failed[] = $name . ': ' . $error->getMessage();
    }
};

$case('valid lookup forwards normalized UUID only once', static function ($lookup, &$state, &$calls) use ($same, $uuid): void {
    $result = $lookup(['uuid_factura' => strtoupper($uuid)]);
    $same([$uuid], $calls);
    $same($uuid, $result['invoice']['uuid']);
    $same('A2026/000123', $result['invoice']['number']);
    $same('123.40', $result['invoice']['total']);
    $same('PENDING', $result['fiscal_record']['state']);
});
foreach ([null, [], new stdClass(), 123, true, '', '../invoice', ' ' . $uuid, $uuid . "\n"] as $index => $invalid) {
    $case('invalid UUID #' . $index . ' rejected before callback', static function ($lookup, &$state, &$calls) use ($invalid, $same, $throws): void {
        $throws(422, static fn () => $lookup(['uuid_factura' => $invalid]));
        $same([], $calls);
    });
}
foreach (['action' => 'approve_rectification', 'roles' => ['ADMIN'], 'actor' => 'someone-else',
    'approval' => ['confirmed' => true], 'correction' => ['amount' => '1.00'],
    'facts' => 'Browser facts', 'return_amount' => '123.40', 'uuid_factura_other' => $uuid] as $field => $value) {
    $case('rejects browser field ' . $field . ' before callback', static function ($lookup, &$state, &$calls) use ($uuid, $field, $value, $throws, $same): void {
        $throws(422, static fn () => $lookup(['uuid_factura' => $uuid, $field => $value]));
        $same([], $calls);
    });
}
$case('missing UUID and list-shaped request rejected', static function ($lookup, &$state, &$calls) use ($throws, $same, $uuid): void {
    $throws(422, static fn () => $lookup([]));
    $throws(422, static fn () => $lookup([$uuid]));
    $same([], $calls);
});
$case('output allowlist omits raw fiscal XML, private billing and payments', static function ($lookup, &$state, &$calls) use ($same, $uuid): void {
    $result = $lookup(['uuid_factura' => $uuid]);
    $same(false, str_contains(json_encode($result, JSON_THROW_ON_ERROR), 'NOT_FOR_THIS_VIEW'));
    $same(['description' => '<img src=x onerror=alert(1)>', 'total' => '123.40'], $result['lines'][0]);
    // The adapter transports data; the DOM renderer must insert it as text.
    $same(['name' => 'Synthetic recipient', 'nif' => 'SYNTHETIC'], $result['invoice']['billing']);
});
$case('unknown or redacted amounts are never inferred from payments', static function ($lookup, &$state, &$calls) use ($same, $uuid): void {
    unset($state['invoice']['billing'], $state['invoice']['totals']);
    $state['payments'] = [['AMOUNT' => '999999.99']];
    $state['lines'] = [null, ['CONCEPTE' => ['invalid'], 'TOTAL' => 0.1]];
    $result = $lookup(['uuid_factura' => $uuid]);
    $same(null, $result['invoice']['total']);
    $same(null, $result['invoice']['currency']);
    $same(['name' => null, 'nif' => null], $result['invoice']['billing']);
    $same([['description' => null, 'total' => null]], $result['lines']);
});
foreach (['0.00', '-12.30', '999999999999.99'] as $amount) {
    $case('retains exact decimal string ' . $amount, static function ($lookup, &$state, &$calls) use ($same, $uuid, $amount): void {
        $state['invoice']['totals']['total'] = $amount;
        $same($amount, $lookup(['uuid_factura' => $uuid])['invoice']['total']);
    });
}
$case('wrong response invoice cannot be displayed', static function ($lookup, &$state, &$calls) use ($same, $uuid, $throws): void {
    $state['invoice']['uuid_factura'] = '22222222-2222-4222-8222-222222222222';
    $throws(502, static fn () => $lookup(['uuid_factura' => $uuid]));
    $same([$uuid], $calls);
});
foreach ([null, ['ok' => true], ['ok' => true, 'invoice' => []], ['ok' => 'true', 'invoice' => ['uuid_factura' => $uuid]]] as $index => $invalid) {
    $case('malformed response #' . $index . ' cannot be displayed', static function ($lookup, &$state, &$calls) use ($invalid, $uuid, $throws): void {
        $state = $invalid;
        $throws(502, static fn () => $lookup(['uuid_factura' => $uuid]));
    });
}
foreach ([401, 403, 404, 409, 500] as $status) {
    $case('upstream failure ' . $status . ' cannot return invoice data', static function ($lookup, &$state, &$calls) use ($status, $uuid, $throws): void {
        $state['_http_status'] = $status;
        $state['error'] = 'SELECT credentials: NEVER_EXPOSE';
        $throws($status === 500 ? 502 : $status, static fn () => $lookup(['uuid_factura' => $uuid]));
    });
}
$case('missing history does not infer NO_FISCAL_EFFECT or authority', static function ($lookup, &$state, &$calls) use ($same, $uuid): void {
    unset($state['fiscal_correction_decision']);
    $result = $lookup(['uuid_factura' => $uuid]);
    $same(null, $result['decision']);
    $same('CLASSIFICATION_NOT_AVAILABLE', $result['review_state']);
    $same(['request_proposal' => false, 'confirm_classification' => false], $result['capabilities']);
});
foreach ([false, true, 'true'] as $executed) {
    $case('recorded history cannot grant authority: executed=' . var_export($executed, true), static function ($lookup, &$state, &$calls) use ($same, $uuid, $executed): void {
        $state['fiscal_correction_decision'] = [
            'event_uuid' => '33333333-3333-4333-8333-333333333333',
            'classification' => ['policy_version' => '2026-test', 'decision' => 'RECTIFICATION',
                'invoice_type' => 'R1', 'rectification_mode' => 'DIFERENCIES',
                'reason_code' => 'TEST', 'source_fingerprint' => 'NOT_FOR_THIS_VIEW'],
            'eligible_for_uc005' => true, 'ready_for_uc005_ui' => true,
            'correction' => ['amount' => '123.40', 'billing' => ['email' => 'NOT_FOR_THIS_VIEW']],
            'executed' => $executed,
            'execution' => ['uuid_factura_rectificativa' => '44444444-4444-4444-8444-444444444444',
                'result' => 'COMPLETED', 'credentials' => 'NOT_FOR_THIS_VIEW'],
        ];
        $result = $lookup(['uuid_factura' => $uuid]);
        $same('2026-test', $result['decision']['policy_version']);
        $same($executed === true, $result['decision']['executed']);
        $same(['request_proposal' => false, 'confirm_classification' => false], $result['capabilities']);
        $same(false, str_contains(json_encode($result, JSON_THROW_ON_ERROR), 'NOT_FOR_THIS_VIEW'));
    });
}
$case('all error messages omit driver messages and internal details', static function () use ($same): void {
    foreach ([0, 401, 403, 404, 405, 409, 413, 415, 422, 500, 502, 503] as $code) {
        [$status, $response] = InvoiceTreatmentReviewRuntime::error(new RuntimeException('SQL SELECT password raw-secret', $code));
        $same(in_array($code, [401, 403, 404, 405, 409, 413, 415, 422, 502, 503], true) ? $code : 503, $status);
        $same(false, $response['ok']);
        $same(false, str_contains(json_encode($response, JSON_THROW_ON_ERROR), 'raw-secret'));
        $same(false, str_contains(json_encode($response, JSON_THROW_ON_ERROR), 'SELECT'));
    }
});
$case('disabled or ambiguous read flags fail before session bootstrap', static function () use ($throws, $same): void {
    $flags = ['SIF_UC001_INVOICE_PAGE_ENABLED', 'SIF_UC007_QUERY_ENABLED'];
    $saved = array_map('getenv', $flags);
    try {
        foreach ([[false, false], ['0', '1'], ['1', '0'], ['true', '1'], ['1', 'yes'], [' 1', '1']] as $values) {
            foreach ($flags as $i => $flag) putenv($values[$i] === false ? $flag : $flag . '=' . $values[$i]);
            foreach ([false, true] as $ajax) {
                $throws(503, static fn () => InvoiceTreatmentReviewRuntime::authorize($ajax));
            }
        }
        $same(false, class_exists('SifInvoiceReadContext', false));
        $same(false, class_exists('SifInternalApiClient', false));
    } finally {
        foreach ($flags as $i => $flag) putenv($saved[$i] === false ? $flag : $flag . '=' . $saved[$i]);
    }
});

foreach ($failed as $failure) fwrite(STDERR, "FAIL $failure\n");
echo "Invoice treatment review backend: $passed PASS / " . count($failed) . " FAIL; pure adapter and deny-mode, no DB or HTTP\n";
exit($failed === [] ? 0 : 1);
