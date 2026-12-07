<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/InvoiceTreatmentContextProjection.php';
require_once dirname(__DIR__, 2) . '/sif/src/autoload.php';

$a = '11111111-1111-4111-8111-111111111111';
$b = '22222222-2222-4222-8222-222222222222';
$c = '33333333-3333-4333-8333-333333333333';
$d = '44444444-4444-4444-8444-444444444444';
$e = '55555555-5555-4555-8555-555555555555';
$edge = static fn (string $original, string $rectification, string $suffix = ''): array => [
    'UUID_FACTURA_RECTIFICADA' => $original,
    'UUID_FACTURA_RECTIFICATIVA' => $rectification,
    'RECTIFICADA_NUM_VISIBLE' => 'A2026/000001' . $suffix,
    'RECTIFICATIVA_NUM_VISIBLE' => 'R2026/000002' . $suffix,
    'MOTIU' => '<img src=x onerror=alert(1)>',
    'MODE_RECTIFICACIO' => 'DIFERENCIES',
    'CREATED_AT' => '2026-10-25 12:00:00',
    'ID' => 'PRIVATE_SENTINEL',
    'DETAILS' => ['recipient' => 'PRIVATE_SENTINEL'],
    'unapproved' => 'PRIVATE_SENTINEL',
];
$passed = 0;
$failed = [];
$same = static function (mixed $expected, mixed $actual): void {
    if ($expected !== $actual) throw new RuntimeException('Unexpected family projection');
};
$reject = static function (callable $operation): void {
    try { $operation(); }
    catch (RuntimeException $error) {
        if ($error->getCode() === 502) return;
        throw $error;
    }
    throw new RuntimeException('Expected malformed fiscal family rejection');
};
$project = static fn (array $view, string $uuid): array => InvoiceTreatmentContextProjection::project($view, $uuid)['fiscal_family'];
$case = static function (string $label, callable $test) use (&$passed, &$failed): void {
    try { $test(); $passed++; echo "PASS $label\n"; }
    catch (Throwable $error) { $failed[] = $label . ': ' . $error->getMessage(); }
};

$case('direct original to rectification preserves approved read fields only', static function () use ($a, $b, $edge, $project, $same): void {
    $result = $project(['rectifications' => [$edge($a, $b)]], $a);
    $same('ROWS_EXPOSED', $result['availability']);
    $same([[
        'original_uuid' => $a, 'original_number' => 'A2026/000001',
        'rectification_uuid' => $b, 'rectification_number' => 'R2026/000002',
        'reason' => '<img src=x onerror=alert(1)>', 'mode' => 'DIFERENCIES',
        'created_at' => '2026-10-25 12:00:00',
    ]], $result['rows']);
    $same(false, str_contains(json_encode($result, JSON_THROW_ON_ERROR), 'PRIVATE_SENTINEL'));
});
$case('querying the rectification accepts its original endpoint', static function () use ($a, $b, $edge, $project, $same): void {
    $result = $project(['rectifications' => [$edge($a, $b)]], $b);
    $same($a, $result['rows'][0]['original_uuid']);
    $same($b, $result['rows'][0]['rectification_uuid']);
});
foreach (['root' => $a, 'middle' => $b, 'leaf' => $d] as $position => $query) {
    $case("full multi-hop family is accepted when querying $position", static function () use ($a, $b, $c, $d, $edge, $query, $project, $same): void {
        // Several returned edges intentionally do not directly touch the query.
        $rows = [$edge($b, $c, '-second'), $edge($c, $d, '-third'), $edge($a, $b, '-first')];
        $result = $project(['rectifications' => $rows], $query);
        $same('ROWS_EXPOSED', $result['availability']);
        $same([$b, $c, $a], array_column($result['rows'], 'original_uuid'));
        $same([$c, $d, $b], array_column($result['rows'], 'rectification_uuid'));
    });
}
$case('sibling rectification remains part of the family without touching current invoice', static function () use ($a, $b, $c, $edge, $project, $same): void {
    $result = $project(['rectifications' => [$edge($a, $b), $edge($a, $c)]], $b);
    $same([$b, $c], array_column($result['rows'], 'rectification_uuid'));
});
$case('duplicates retain their source order rather than being hidden', static function () use ($a, $b, $edge, $project, $same): void {
    $result = $project(['rectifications' => [$edge($a, $b), $edge($a, $b)]], $a);
    $same(2, count($result['rows']));
    $same($result['rows'][0], $result['rows'][1]);
});
$case('connected graph does not classify fiscal legality or grant actions', static function () use ($a, $b, $c, $edge, $project, $same): void {
    // Presentation cannot decide whether recorded economic/fiscal edges were legal.
    $result = $project(['rectifications' => [$edge($a, $b), $edge($b, $c), $edge($c, $a)],
        'capabilities' => ['confirm_classification' => true], 'classification' => 'APPROVE'], $a);
    $same(3, count($result['rows']));
    $same(['availability', 'rows'], array_keys($result));
    $same(['original_uuid', 'original_number', 'rectification_uuid', 'rectification_number', 'reason', 'mode', 'created_at'], array_keys($result['rows'][0]));
});
$case('uppercase UUIDs normalize without altering visible numbers', static function () use ($a, $b, $edge, $project, $same): void {
    $letterUuid = 'abcdefab-cdef-4abc-8def-abcdefabcdef';
    $row = $edge(strtoupper($letterUuid), strtoupper($b));
    $row['RECTIFICADA_NUM_VISIBLE'] = 'A2026/0000001';
    $result = $project(['rectifications' => [$row]], strtoupper($letterUuid));
    $same($letterUuid, $result['rows'][0]['original_uuid']);
    $same('A2026/0000001', $result['rows'][0]['original_number']);
});
$case('unrelated injected edge rejects the entire family', static function () use ($a, $b, $d, $e, $edge, $project, $reject): void {
    $reject(static fn () => $project(['rectifications' => [$edge($a, $b), $edge($d, $e)]], $a));
});
$case('nonempty graph that omits queried invoice fails closed', static function () use ($a, $b, $c, $edge, $project, $reject): void {
    $reject(static fn () => $project(['rectifications' => [$edge($b, $c)]], $a));
});
$case('self-loop is rejected even if connected to queried invoice', static function () use ($a, $edge, $project, $reject): void {
    $reject(static fn () => $project(['rectifications' => [$edge($a, $a)]], $a));
});
foreach ([false, 'not-list', new stdClass(), ['assoc' => []], [1 => []], [false], [null], [[]]] as $index => $invalid) {
    $case("malformed family collection or row #$index fails closed", static function () use ($a, $project, $reject, $invalid): void {
        $reject(static fn () => $project(['rectifications' => $invalid], $a));
    });
}
foreach (['UUID_FACTURA_RECTIFICADA', 'UUID_FACTURA_RECTIFICATIVA'] as $field) {
    foreach ([null, [], true, 123, 'invalid', '00000000-0000-0000-0000-000000000000'] as $index => $invalid) {
        $case("malformed endpoint $field #$index fails closed", static function () use ($a, $b, $edge, $field, $invalid, $project, $reject): void {
            $row = $edge($a, $b); $row[$field] = $invalid;
            $reject(static fn () => $project(['rectifications' => [$row]], $a));
        });
    }
    $case("missing endpoint $field fails closed", static function () use ($a, $b, $edge, $field, $project, $reject): void {
        $row = $edge($a, $b); unset($row[$field]);
        $reject(static fn () => $project(['rectifications' => [$row]], $a));
    });
}
foreach (['missing', null] as $absent) {
    $case('missing or null family is unavailable ' . var_export($absent, true), static function () use ($a, $absent, $project, $same): void {
        $view = $absent === 'missing' ? [] : ['rectifications' => null];
        $same(['availability' => 'NOT_EXPOSED', 'rows' => []], $project($view, $a));
    });
}
$case('empty family is an empty projection not proof no rectifications exist', static function () use ($a, $project, $same): void {
    $same(['availability' => 'EMPTY_PROJECTION', 'rows' => []], $project(['rectifications' => []], $a));
});
$case('raw relations and history cannot substitute for absent family', static function () use ($a, $b, $edge, $project, $same): void {
    $same(['availability' => 'NOT_EXPOSED', 'rows' => []], $project([
        'relations' => [$edge($a, $b)],
        'fiscal_correction_decision' => ['execution' => ['uuid_factura_rectificativa' => $b]],
    ], $a));
});
$case('absent or malformed optional descriptions remain unknown without inference', static function () use ($a, $b, $edge, $project, $same): void {
    $row = $edge($a, $b);
    unset($row['RECTIFICADA_NUM_VISIBLE'], $row['RECTIFICATIVA_NUM_VISIBLE']);
    $row['MOTIU'] = ['unsafe']; $row['MODE_RECTIFICACIO'] = false; $row['CREATED_AT'] = 0.1;
    $actual = $project(['rectifications' => [$row]], $a)['rows'][0];
    foreach (['original_number', 'rectification_number', 'reason', 'mode', 'created_at'] as $field) $same(null, $actual[$field]);
});
$case('real canonical MINIMAL policy preserves redacted family as neutral empty projection', static function () use ($a, $b, $edge, $project, $same): void {
    $policy = new \Prisma\Sif\Service\ResolvedInvoiceVisibilityPolicy();
    $view = ['ok' => true, 'invoice' => ['uuid_factura' => $a], 'rectifications' => [$edge($a, $b)]];
    $minimal = $policy->project(['invoice_scope' => ['all' => true, 'projection' => 'MINIMAL']], $view);
    $same(['availability' => 'EMPTY_PROJECTION', 'rows' => []], $project($minimal, $a));
});
$case('family projection does not alter existing relation and movement availability', static function () use ($a, $b, $edge, $same): void {
    $result = InvoiceTreatmentContextProjection::project(['rectifications' => [$edge($a, $b)]], $a);
    foreach (['relations', 'movements'] as $field) $same(['availability' => 'NOT_EXPOSED', 'rows' => []], $result[$field]);
});

foreach ($failed as $error) fwrite(STDERR, "FAIL $error\n");
echo "Invoice treatment fiscal family: $passed PASS / " . count($failed) . " FAIL; pure graph projection, no DB or HTTP\n";
exit($failed === [] ? 0 : 1);
