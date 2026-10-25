<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/InvoiceTreatmentReview.php';
require_once dirname(__DIR__, 2) . '/sif/src/autoload.php';

// Pure presentation-boundary tests. No application bootstrap, DB or HTTP.
$uuid = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
$other = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
$initial = ['ok' => true, '_http_status' => 200,
    'invoice' => ['uuid_factura' => $uuid, 'num_visible' => 'A2026/0007',
        'estat_factura' => 'ISSUED', 'estat_cobrament' => 'PARTIAL',
        'estat_aeat' => 'COMPATIBILITY_ALIAS', 'estat_aeat_factura' => 'ACCEPTED',
        'estat_aeat_registre' => 'REJECTED', 'estat_aeat_divergent' => true,
        'totals' => ['total' => '123.40']],
    'lines' => [['UUID_FACTURA' => $uuid, 'CONCEPTE' => 'Synthetic course', 'TOTAL' => '123.40',
        'ID' => 'PRIVATE_STATUS_SENTINEL']],
    'fiscal_record' => ['UUID_FACTURA' => $uuid, 'ESTAT_AEAT' => 'REJECTED',
        'TIPUS_REGISTRE' => 'ANULACION', 'DATE_CREATED' => '2026-10-25 10:30:00',
        'DATE_SENT' => '2026-10-25 10:31:00', 'XML' => 'PRIVATE_STATUS_SENTINEL',
        'ERROR' => 'PRIVATE_STATUS_SENTINEL', 'ID' => 'PRIVATE_STATUS_SENTINEL'],
    'fiscal_correction_decision' => ['event_uuid' => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc',
        'classification' => ['decision' => 'RECTIFICATION', 'policy_version' => 'synthetic-v1'],
        'executed' => false, 'ready_for_uc005_ui' => true],
];
$passed = 0;
$failed = [];
$same = static function (mixed $expected, mixed $actual): void {
    if ($expected !== $actual) throw new RuntimeException('Unexpected status projection');
};
$reject = static function (callable $operation): void {
    try { $operation(); } catch (RuntimeException $error) {
        if ($error->getCode() === 502) return;
        throw $error;
    }
    throw new RuntimeException('Expected malformed invoice detail rejection');
};
$case = static function (string $label, callable $test) use (&$passed, &$failed, $initial): void {
    try { $test($initial); $passed++; echo "PASS $label\n"; }
    catch (Throwable $error) { $failed[] = $label . ': ' . $error->getMessage(); }
};
$lookup = static fn (array $view): array => InvoiceTreatmentReview::lookup(
    ['uuid_factura' => $uuid], static fn (string $requested): array => $view
);

$case('invoice, collection and both AEAT states remain separate recorded facts', static function ($view) use ($lookup, $same): void {
    $result = $lookup($view);
    $same('ISSUED', $result['invoice']['state']);
    $same('PARTIAL', $result['invoice']['payment_state']);
    $same('ACCEPTED', $result['invoice']['aeat_state']);
    $same('REJECTED', $result['invoice']['aeat_record_state']);
    $same(true, $result['invoice']['aeat_divergent']);
    $same('REJECTED', $result['fiscal_record']['state']);
    $same('123.40', $result['invoice']['total']);
    $same(['request_proposal' => false, 'confirm_classification' => false], $result['capabilities']);
});
$case('canonical divergence false is retained even if visible states differ', static function ($view) use ($lookup, $same): void {
    $view['invoice']['estat_aeat_divergent'] = false;
    $same(false, $lookup($view)['invoice']['aeat_divergent']);
});
$case('canonical divergence true is retained even if visible states agree', static function ($view) use ($lookup, $same): void {
    $view['invoice']['estat_aeat_registre'] = 'ACCEPTED';
    $same(true, $lookup($view)['invoice']['aeat_divergent']);
});
$case('absent divergence remains unknown rather than comparing AEAT states locally', static function ($view) use ($lookup, $same): void {
    unset($view['invoice']['estat_aeat_divergent']);
    $same(null, $lookup($view)['invoice']['aeat_divergent']);
});
foreach ([null, 0, 1, '0', '1', 'true', 'false', [], new stdClass()] as $index => $flag) {
    $case("nonboolean divergence flag #$index remains unknown", static function ($view) use ($lookup, $same, $flag): void {
        $view['invoice']['estat_aeat_divergent'] = $flag;
        $same(null, $lookup($view)['invoice']['aeat_divergent']);
    });
}
$case('explicit canonical null AEAT value cannot fall back to a stale compatibility alias', static function ($view) use ($lookup, $same): void {
    $view['invoice']['estat_aeat_factura'] = null;
    $same(null, $lookup($view)['invoice']['aeat_state']);
});
$case('explicit canonical empty AEAT value is retained without fallback', static function ($view) use ($lookup, $same): void {
    $view['invoice']['estat_aeat_factura'] = '';
    $same('', $lookup($view)['invoice']['aeat_state']);
});
$case('missing canonical AEAT key permits the already-authorized compatibility alias', static function ($view) use ($lookup, $same): void {
    unset($view['invoice']['estat_aeat_factura']);
    $same('COMPATIBILITY_ALIAS', $lookup($view)['invoice']['aeat_state']);
});
$case('missing both AEAT fields remains unknown without a fiscal-record fallback', static function ($view) use ($lookup, $same): void {
    unset($view['invoice']['estat_aeat_factura'], $view['invoice']['estat_aeat']);
    $same(null, $lookup($view)['invoice']['aeat_state']);
    $same('REJECTED', $lookup($view)['fiscal_record']['state']);
});
$case('missing collection state is not inferred from totals or an issued invoice', static function ($view) use ($lookup, $same): void {
    unset($view['invoice']['estat_cobrament']);
    $same(null, $lookup($view)['invoice']['payment_state']);
});
$case('hostile status and record text remains data rather than HTML or a permission', static function ($view) use ($lookup, $same): void {
    $view['invoice']['estat_cobrament'] = '<img src=x onerror=attack()>';
    $view['fiscal_record']['TIPUS_REGISTRE'] = '<script>attack()</script>';
    $result = $lookup($view);
    $same('<img src=x onerror=attack()>', $result['invoice']['payment_state']);
    $same('<script>attack()</script>', $result['fiscal_record']['type']);
    $same(false, $result['capabilities']['confirm_classification']);
});

$case('latest fiscal record allowlist includes only its registered presentation metadata', static function ($view) use ($lookup, $same): void {
    $result = $lookup($view);
    $same(['availability' => 'ROW_EXPOSED', 'state' => 'REJECTED', 'type' => 'ANULACION',
        'created_at' => '2026-10-25 10:30:00', 'sent_at' => '2026-10-25 10:31:00'], $result['fiscal_record']);
    $same(false, str_contains(json_encode($result, JSON_THROW_ON_ERROR), 'PRIVATE_STATUS_SENTINEL'));
});
foreach (['missing', null] as $variant) {
    $case('unexposed fiscal record stays unknown ' . var_export($variant, true), static function ($view) use ($lookup, $same, $variant): void {
        if ($variant === 'missing') unset($view['fiscal_record']); else $view['fiscal_record'] = null;
        $result = $lookup($view);
        $same(['availability' => 'NOT_EXPOSED', 'state' => null, 'type' => null,
            'created_at' => null, 'sent_at' => null], $result['fiscal_record']);
        $same('REJECTED', $result['invoice']['aeat_record_state']);
    });
}
$case('record optional fields remain null without guessing from invoice metadata', static function ($view) use ($lookup, $same, $uuid): void {
    $view['fiscal_record'] = ['UUID_FACTURA' => $uuid];
    $same(['availability' => 'ROW_EXPOSED', 'state' => null, 'type' => null,
        'created_at' => null, 'sent_at' => null], $lookup($view)['fiscal_record']);
});
$case('record uppercase owner is normalized and accepted', static function ($view) use ($lookup, $same, $uuid): void {
    $view['fiscal_record']['UUID_FACTURA'] = strtoupper($uuid);
    $same('ROW_EXPOSED', $lookup($view)['fiscal_record']['availability']);
});
foreach ([[], [1], false, true, 'record', 1, new stdClass()] as $index => $record) {
    $case("malformed exposed fiscal record #$index fails closed", static function ($view) use ($lookup, $reject, $record): void {
        $view['fiscal_record'] = $record;
        $reject(static fn () => $lookup($view));
    });
}
foreach ([null, false, 1, [], 'bad-uuid', $other, '00000000-0000-0000-0000-000000000000',
    'aaaaaaaa-aaaa-6aaa-8aaa-aaaaaaaaaaaa', 'aaaaaaaa-aaaa-4aaa-7aaa-aaaaaaaaaaaa'] as $index => $owner) {
    $case("invalid or foreign fiscal record owner #$index fails closed", static function ($view) use ($lookup, $reject, $owner): void {
        $view['fiscal_record']['UUID_FACTURA'] = $owner;
        $reject(static fn () => $lookup($view));
    });
}
$case('missing fiscal record owner fails closed', static function ($view) use ($lookup, $reject): void {
    unset($view['fiscal_record']['UUID_FACTURA']);
    $reject(static fn () => $lookup($view));
});

foreach (['missing', null, []] as $index => $lines) {
    $case("unexposed or empty invoice lines #$index stay empty without a count claim", static function ($view) use ($lookup, $same, $lines): void {
        if ($lines === 'missing') unset($view['lines']); else $view['lines'] = $lines;
        $same([], $lookup($view)['lines']);
    });
}
foreach ([false, true, 'lines', 1, new stdClass(), ['associative' => []], [1 => []]] as $index => $lines) {
    $case("malformed invoice lines collection #$index fails closed", static function ($view) use ($lookup, $reject, $lines): void {
        $view['lines'] = $lines;
        $reject(static fn () => $lookup($view));
    });
}
foreach ([null, false, 1, 'line', new stdClass(), []] as $index => $line) {
    $case("malformed invoice line row #$index fails closed", static function ($view) use ($lookup, $reject, $line): void {
        $view['lines'] = [$line];
        $reject(static fn () => $lookup($view));
    });
}
foreach ([null, false, 1, [], 'bad-uuid', $other, '00000000-0000-0000-0000-000000000000',
    'aaaaaaaa-aaaa-6aaa-8aaa-aaaaaaaaaaaa', 'aaaaaaaa-aaaa-4aaa-7aaa-aaaaaaaaaaaa'] as $index => $owner) {
    $case("invalid or foreign line owner #$index fails closed", static function ($view) use ($lookup, $reject, $owner): void {
        $view['lines'][0]['UUID_FACTURA'] = $owner;
        $reject(static fn () => $lookup($view));
    });
}
$case('missing line owner fails closed', static function ($view) use ($lookup, $reject): void {
    unset($view['lines'][0]['UUID_FACTURA']);
    $reject(static fn () => $lookup($view));
});
$case('a foreign second line invalidates the entire response rather than being silently omitted', static function ($view) use ($lookup, $reject, $other): void {
    $view['lines'][] = ['UUID_FACTURA' => $other, 'CONCEPTE' => 'Foreign course'];
    $reject(static fn () => $lookup($view));
});
$case('line order and duplicates survive ownership validation with exact decimal strings', static function ($view) use ($lookup, $same, $uuid): void {
    $view['lines'] = [
        ['UUID_FACTURA' => strtoupper($uuid), 'CONCEPTE' => 'Third', 'TOTAL' => '-12.30'],
        ['UUID_FACTURA' => $uuid, 'CONCEPTE' => 'First', 'TOTAL' => '0.00'],
        ['UUID_FACTURA' => $uuid, 'CONCEPTE' => 'Third', 'TOTAL' => '-12.30'],
    ];
    $same([['description' => 'Third', 'total' => '-12.30'], ['description' => 'First', 'total' => '0.00'],
        ['description' => 'Third', 'total' => '-12.30']], $lookup($view)['lines']);
});
$case('optional line values may remain unknown without dropping the authorized row', static function ($view) use ($lookup, $same, $uuid): void {
    $view['lines'] = [['UUID_FACTURA' => $uuid]];
    $same([['description' => null, 'total' => null]], $lookup($view)['lines']);
});

foreach ([true, false] as $executed) {
    $case('explicit execution evidence flag ' . var_export($executed, true) . ' stays explicit', static function ($view) use ($lookup, $same, $executed): void {
        $view['fiscal_correction_decision']['executed'] = $executed;
        $same($executed, $lookup($view)['decision']['executed']);
    });
}
$case('missing execution status is unknown, not a negative execution claim', static function ($view) use ($lookup, $same): void {
    unset($view['fiscal_correction_decision']['executed']);
    $same(null, $lookup($view)['decision']['executed']);
});
foreach ([null, 0, 1, 'true', 'false', [], new stdClass()] as $index => $executed) {
    $case("nonboolean execution flag #$index stays unknown", static function ($view) use ($lookup, $same, $executed): void {
        $view['fiscal_correction_decision']['executed'] = $executed;
        $same(null, $lookup($view)['decision']['executed']);
    });
}
$case('execution object and stored approval do not invent execution status or enable fiscal actions', static function ($view) use ($lookup, $same): void {
    unset($view['fiscal_correction_decision']['executed']);
    $view['fiscal_correction_decision']['execution'] = ['uuid_factura_rectificativa' => 'executed-invoice',
        'result' => 'SUCCEEDED', 'correction' => 'PRIVATE_STATUS_SENTINEL'];
    $result = $lookup($view);
    $same(null, $result['decision']['executed']);
    $same(['uuid_invoice' => 'executed-invoice', 'result' => 'SUCCEEDED'], $result['decision']['execution']);
    $same(false, $result['capabilities']['request_proposal']);
    $same(false, str_contains(json_encode($result, JSON_THROW_ON_ERROR), 'PRIVATE_STATUS_SENTINEL'));
});
$case('canonical MINIMAL policy preserves permitted collection and AEAT metadata without restoring hidden detail', static function ($view) use ($lookup, $same): void {
    $view['invoice']['estat_aeat'] = 'MINIMAL_VISIBLE_AEAT';
    $policy = new Prisma\Sif\Service\ResolvedInvoiceVisibilityPolicy();
    $minimal = $policy->project(['invoice_scope' => ['all' => true, 'projection' => 'MINIMAL']], $view);
    $result = $lookup($minimal);
    $same('ISSUED', $result['invoice']['state']);
    $same('PARTIAL', $result['invoice']['payment_state']);
    $same('MINIMAL_VISIBLE_AEAT', $result['invoice']['aeat_state']);
    $same(null, $result['invoice']['aeat_record_state']);
    $same(null, $result['invoice']['aeat_divergent']);
    $same('NOT_EXPOSED', $result['fiscal_record']['availability']);
    $same([], $result['lines']);
    $same(null, $result['decision']);
    $same(null, $result['invoice']['total']);
});

foreach ($failed as $failure) fwrite(STDERR, "FAIL $failure\n");
echo 'Invoice treatment status: ' . $passed . ' PASS / ' . count($failed) . " FAIL; pure adapter, no DB or HTTP\n";
exit($failed === [] ? 0 : 1);
