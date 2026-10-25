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
    'fiscal_record' => ['UUID_FACTURA' => $uuid, 'ESTAT_AEAT' => 'PENDING', 'XML' => '<SECRET>NOT_FOR_THIS_VIEW</SECRET>'],
    'payments' => [['UUID_PAYMENT' => '44444444-4444-4444-8444-444444444444', 'provider_ref' => 'NOT_FOR_THIS_VIEW']],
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
$case('output allowlist omits raw fiscal XML, private billing and private payment references', static function ($lookup, &$state, &$calls) use ($same, $uuid): void {
    $result = $lookup(['uuid_factura' => $uuid]);
    $same(false, str_contains(json_encode($result, JSON_THROW_ON_ERROR), 'NOT_FOR_THIS_VIEW'));
    $same(['description' => '<img src=x onerror=alert(1)>', 'total' => '123.40'], $result['lines'][0]);
    // The adapter transports data; the DOM renderer must insert it as text.
    $same(['name' => 'Synthetic recipient', 'nif' => 'SYNTHETIC'], $result['invoice']['billing']);
});
$case('unknown or redacted amounts are never inferred from payments', static function ($lookup, &$state, &$calls) use ($same, $uuid): void {
    unset($state['invoice']['billing'], $state['invoice']['totals']);
    $state['payments'] = [['UUID_PAYMENT' => '44444444-4444-4444-8444-444444444444', 'AMOUNT' => '999999.99']];
    $state['lines'] = [['UUID_FACTURA' => $uuid, 'CONCEPTE' => ['invalid'], 'TOTAL' => 0.1]];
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
        $same(is_bool($executed) ? $executed : null, $result['decision']['executed']);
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

// Number search resolves one visible identity, then re-reads its authorized view.
$number = 'A2026/000123';
$numberCase = static function (string $name, callable $test) use (&$passed, &$failed, $initial, $uuid, $number): void {
    $state = $initial;
    $matches = ['_http_status' => 200, 'ok' => true,
        'results' => [['uuid_factura' => $uuid, 'num_visible' => $number]],
        'count' => 1, 'has_more' => false];
    $calls = [];
    $lookup = static function (array $payload) use (&$state, &$matches, &$calls): array {
        return InvoiceTreatmentReview::lookup($payload,
            static function (string $id) use (&$state, &$calls): mixed {
                $calls[] = ['view', $id];
                return $state;
            },
            static function (string $number) use (&$matches, &$calls): mixed {
                $calls[] = ['search', $number];
                return $matches;
            });
    };
    try {
        $test($lookup, $matches, $state, $calls);
        ++$passed;
        echo "PASS $name\n";
    } catch (Throwable $error) {
        $failed[] = $name . ': ' . $error->getMessage();
    }
};
$numberCase('number search forwards normalized literal and rereads one UUID', static function ($lookup, &$matches, &$state, &$calls) use ($same, $uuid, $number): void {
    $result = $lookup(['num_visible' => ' a2026/000123 ']);
    $same([['search', $number], ['view', $uuid]], $calls);
    $same($number, $result['invoice']['number']);
    $same('123.40', $result['invoice']['total']);
    $same(['request_proposal' => false, 'confirm_classification' => false], $result['capabilities']);
});
$numberCase('number normalization counts Unicode characters and preserves literal separators', static function () use ($same, $throws): void {
    $same(str_repeat('é', 40), InvoiceTreatmentReview::number(str_repeat('é', 40)));
    $same('R-2026/000001_%', InvoiceTreatmentReview::number('r-2026/000001_%'));
    $throws(422, static fn () => InvoiceTreatmentReview::number(str_repeat('é', 41)));
});
foreach ([null, [], new stdClass(), 123, true, '', '   ', "A\n1", "A\t1", "A\0", "A\u{0085}", "A\xFF", str_repeat('x', 41)] as $index => $invalid) {
    $numberCase('invalid invoice number #' . $index . ' rejected before search or view', static function ($lookup, &$matches, &$state, &$calls) use ($invalid, $same, $throws): void {
        $throws(422, static fn () => $lookup(['num_visible' => $invalid]));
        $same([], $calls);
    });
}
foreach ([['num_visible' => $number, 'uuid_factura' => $uuid],
    ['uuid_factura' => $uuid, 'num_visible' => $number],
    ['num_visible' => $number, 'action' => 'approve_rectification'],
    ['num_visible' => $number, 'roles' => ['ADMIN']],
    ['num_visible' => $number, 'facts' => 'not for transport'],
    ['num_visible' => $number, 'limit' => 1]] as $index => $payload) {
    $numberCase('mixed or injected number criterion #' . $index . ' rejected before callbacks', static function ($lookup, &$matches, &$state, &$calls) use ($payload, $same, $throws): void {
        $throws(422, static fn () => $lookup($payload));
        $same([], $calls);
    });
}
$case('number lookup without search callback fails closed', static function ($lookup, &$state, &$calls) use ($same, $throws, $number): void {
    $throws(503, static fn () => $lookup(['num_visible' => $number]));
    $same([], $calls);
});
$numberCase('zero authorized results is not found and does not view', static function ($lookup, &$matches, &$state, &$calls) use ($same, $throws, $number): void {
    $matches['results'] = [];
    $matches['count'] = 0;
    $throws(404, static fn () => $lookup(['num_visible' => $number]));
    $same([['search', $number]], $calls);
});
$numberCase('duplicate accessible numbers never choose the first invoice', static function ($lookup, &$matches, &$state, &$calls) use ($same, $throws, $number): void {
    $matches['results'][] = ['uuid_factura' => '22222222-2222-4222-8222-222222222222', 'num_visible' => $number];
    $matches['count'] = 2;
    $throws(409, static fn () => $lookup(['num_visible' => $number]));
    $same([['search', $number]], $calls);
});
foreach ([0, 1] as $count) {
    $numberCase('truncated number search with count=' . $count . ' is ambiguous', static function ($lookup, &$matches, &$state, &$calls) use ($count, $same, $throws, $number): void {
        if ($count === 0) $matches['results'] = [];
        $matches['count'] = $count;
        $matches['has_more'] = true;
        $throws(409, static fn () => $lookup(['num_visible' => $number]));
        $same([['search', $number]], $calls);
    });
}
foreach ([null, [], ['_http_status' => 200, 'ok' => true],
    ['_http_status' => 200, 'ok' => true, 'results' => [], 'count' => '0', 'has_more' => false],
    ['_http_status' => 200, 'ok' => true, 'results' => [], 'count' => 1, 'has_more' => false],
    ['_http_status' => 200, 'ok' => true, 'results' => [], 'count' => 0, 'has_more' => 'false'],
    ['_http_status' => 200, 'ok' => true, 'results' => ['key' => []], 'count' => 1, 'has_more' => false],
    ['_http_status' => 200, 'ok' => 'true', 'results' => [], 'count' => 0, 'has_more' => false],
    ['_http_status' => '200', 'ok' => true, 'results' => [], 'count' => 0, 'has_more' => false],
] as $index => $invalid) {
    $numberCase('malformed number search response #' . $index . ' rejected before view', static function ($lookup, &$matches, &$state, &$calls) use ($invalid, $same, $throws, $number): void {
        $matches = $invalid;
        $throws(502, static fn () => $lookup(['num_visible' => $number]));
        $same([['search', $number]], $calls);
    });
}
foreach ([401, 403, 404, 409, 500] as $status) {
    $numberCase('search upstream failure ' . $status . ' is never followed by view', static function ($lookup, &$matches, &$state, &$calls) use ($status, $same, $throws, $number): void {
        $matches['_http_status'] = $status;
        $matches['error'] = 'SELECT private-data';
        $throws($status === 500 ? 502 : $status, static fn () => $lookup(['num_visible' => $number]));
        $same([['search', $number]], $calls);
    });
}
foreach ([null, 'not-an-invoice', ['uuid_factura' => []], ['uuid_factura' => 'not-a-uuid']] as $index => $candidate) {
    $numberCase('invalid number-search candidate #' . $index . ' rejected before view', static function ($lookup, &$matches, &$state, &$calls) use ($candidate, $same, $throws, $number): void {
        $matches['results'] = [$candidate];
        $throws(502, static fn () => $lookup(['num_visible' => $number]));
        $same([['search', $number]], $calls);
    });
}
$numberCase('number mismatch in search summary is a conflict without viewing', static function ($lookup, &$matches, &$state, &$calls) use ($same, $throws, $number): void {
    $matches['results'][0]['num_visible'] = 'A2026/123';
    $throws(409, static fn () => $lookup(['num_visible' => $number]));
    $same([['search', $number]], $calls);
});
$numberCase('search metadata is not exposed or treated as the authorized view', static function ($lookup, &$matches, &$state, &$calls) use ($same, $number): void {
    $matches['results'][0]['billing'] = ['name' => 'SEARCH_PRIVATE_SENTINEL'];
    $matches['results'][0]['totals'] = ['total' => 'SEARCH_PRIVATE_SENTINEL'];
    $result = $lookup(['num_visible' => $number]);
    $same('Synthetic recipient', $result['invoice']['billing']['name']);
    $same(false, str_contains(json_encode($result, JSON_THROW_ON_ERROR), 'SEARCH_PRIVATE_SENTINEL'));
});
$numberCase('number changed between search and authorized view is a conflict', static function ($lookup, &$matches, &$state, &$calls) use ($same, $throws, $number, $uuid): void {
    $state['invoice']['num_visible'] = 'A2026/CHANGED';
    $throws(409, static fn () => $lookup(['num_visible' => $number]));
    $same([['search', $number], ['view', $uuid]], $calls);
});
$numberCase('missing number in reread cannot silently satisfy the search', static function ($lookup, &$matches, &$state, &$calls) use ($throws, $number): void {
    unset($state['invoice']['num_visible']);
    $throws(409, static fn () => $lookup(['num_visible' => $number]));
});
$numberCase('changed UUID in authoritative reread is rejected', static function ($lookup, &$matches, &$state, &$calls) use ($throws, $number): void {
    $state['invoice']['uuid_factura'] = '22222222-2222-4222-8222-222222222222';
    $throws(502, static fn () => $lookup(['num_visible' => $number]));
});
$numberCase('permission revoked after visible search is respected by reread', static function ($lookup, &$matches, &$state, &$calls) use ($same, $throws, $number, $uuid): void {
    $state = ['ok' => false, '_http_status' => 403, 'error' => 'private-policy-details'];
    $throws(403, static fn () => $lookup(['num_visible' => $number]));
    $same([['search', $number], ['view', $uuid]], $calls);
});

foreach ($failed as $failure) fwrite(STDERR, "FAIL $failure\n");
echo "Invoice treatment review backend: $passed PASS / " . count($failed) . " FAIL; pure adapter and deny-mode, no DB or HTTP\n";
exit($failed === [] ? 0 : 1);
