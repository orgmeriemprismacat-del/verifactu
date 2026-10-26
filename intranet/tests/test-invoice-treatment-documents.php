<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/InvoiceTreatmentContextProjection.php';
require_once dirname(__DIR__) . '/InvoiceTreatmentReview.php';
require_once dirname(__DIR__, 2) . '/sif/src/autoload.php';

$uuid = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
$other = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
$document = ['ID' => '2147483647', 'UUID_FACTURA' => $uuid, 'TIPUS' => 'PDF',
    'ESTAT' => 'READY', 'CREATED_AT' => '2026-10-25 12:00:00',
    'STORAGE_KEY' => 'PRIVATE_DOCUMENT_SENTINEL', 'PATH' => 'PRIVATE_DOCUMENT_SENTINEL',
    'URL' => 'PRIVATE_DOCUMENT_SENTINEL', 'SHA256' => 'PRIVATE_DOCUMENT_SENTINEL',
    'XML' => 'PRIVATE_DOCUMENT_SENTINEL', 'DETAILS' => 'PRIVATE_DOCUMENT_SENTINEL'];
$initial = ['invoice' => ['uuid_factura' => $uuid, 'pdf_status' => 'READY'], 'documents' => [$document],
    'document_jobs' => [['ID' => 'PRIVATE_DOCUMENT_SENTINEL', 'LAST_ERROR' => 'PRIVATE_DOCUMENT_SENTINEL']]];
$passed = 0;
$failed = [];
$same = static function (mixed $expected, mixed $actual): void {
    if ($expected !== $actual) throw new RuntimeException('Unexpected document projection value');
};
$reject = static function (callable $operation): void {
    try { $operation(); } catch (RuntimeException $error) {
        if ($error->getCode() === 502) return;
        throw $error;
    }
    throw new RuntimeException('Expected malformed document rejection');
};
$case = static function (string $label, callable $test) use (&$passed, &$failed, $initial): void {
    try { $test($initial); $passed++; echo "PASS $label\n"; }
    catch (Throwable $error) { $failed[] = $label . ': ' . $error->getMessage(); }
};
$project = static fn (array $view): array => InvoiceTreatmentContextProjection::project($view, $uuid)['documents'];
$lookup = static function (array $view) use ($uuid): array {
    return InvoiceTreatmentReview::lookup(['uuid_factura' => $uuid], static function (string $requested) use ($view, $uuid): array {
        if ($requested !== $uuid) throw new RuntimeException('Wrong invoice lookup identity');
        return ['ok' => true, '_http_status' => 200, ...$view];
    });
};

$case('authorized document metadata is allowlisted with a decimal string identifier', static function ($view) use ($project, $uuid, $same): void {
    $same(['availability' => 'ROWS_EXPOSED', 'rows' => [[
        'id' => '2147483647', 'invoice_uuid' => $uuid, 'type' => 'PDF',
        'state' => 'READY', 'created_at' => '2026-10-25 12:00:00',
    ]]], $project($view));
});
$case('owner UUID is case insensitive and projected canonically', static function ($view) use ($project, $uuid, $same): void {
    $view['documents'][0]['UUID_FACTURA'] = strtoupper($uuid);
    $same($uuid, $project($view)['rows'][0]['invoice_uuid']);
});
$case('requested UUID is normalized before document ownership validation', static function ($view) use ($uuid, $same): void {
    $same($uuid, InvoiceTreatmentContextProjection::project($view, strtoupper($uuid))['documents']['rows'][0]['invoice_uuid']);
});
foreach ([1, '1', 2147483647, '2147483647', '999999999', '1000000000'] as $index => $id) {
    $case("canonical document ID boundary #$index", static function ($view) use ($project, $same, $id): void {
        $view['documents'][0]['ID'] = $id;
        $same((string) $id, $project($view)['rows'][0]['id']);
    });
}
foreach ([null, true, false, 0, -1, 1.0, 1.5, [], new stdClass(), '', '0', '-1', '+1',
    '01', ' 1', '1 ', '1.0', '1e2', '2147483648', 2147483648, '9999999999',
    '99999999999', "1\n", '١', '9007199254740993'] as $index => $id) {
    $case("noncanonical or out-of-range document ID #$index fails closed", static function ($view) use ($project, $reject, $id): void {
        $view['documents'][0]['ID'] = $id;
        $reject(static fn () => $project($view));
    });
}
$case('missing document ID is rejected', static function ($view) use ($project, $reject): void {
    unset($view['documents'][0]['ID']);
    $reject(static fn () => $project($view));
});
foreach ([null, false, 1, [], 'bad-uuid', '00000000-0000-0000-0000-000000000000', $other,
    'aaaaaaaa-aaaa-6aaa-8aaa-aaaaaaaaaaaa', 'aaaaaaaa-aaaa-4aaa-7aaa-aaaaaaaaaaaa'] as $index => $owner) {
    $case("invalid or foreign document owner #$index fails closed", static function ($view) use ($project, $reject, $owner): void {
        $view['documents'][0]['UUID_FACTURA'] = $owner;
        $reject(static fn () => $project($view));
    });
}
$case('missing document owner is rejected', static function ($view) use ($project, $reject): void {
    unset($view['documents'][0]['UUID_FACTURA']);
    $reject(static fn () => $project($view));
});
foreach (['missing', null] as $value) {
    $case('absent or redacted documents stay not exposed ' . var_export($value, true), static function ($view) use ($project, $same, $value): void {
        if ($value === 'missing') unset($view['documents']); else $view['documents'] = null;
        $same(['availability' => 'NOT_EXPOSED', 'rows' => []], $project($view));
    });
}
$case('empty documents are an empty projection without an existence claim', static function ($view) use ($project, $same): void {
    $view['documents'] = [];
    $same(['availability' => 'EMPTY_PROJECTION', 'rows' => []], $project($view));
});
foreach ([false, 'not-list', new stdClass(), ['associative' => []], [1 => []], [false], [[]]] as $index => $value) {
    $case("malformed document collection or row #$index fails closed", static function ($view) use ($project, $reject, $value): void {
        $view['documents'] = $value;
        $reject(static fn () => $project($view));
    });
}
$case('a foreign second document invalidates the whole response instead of being omitted', static function ($view) use ($project, $other, $reject): void {
    $view['documents'][] = ['ID' => 1, 'UUID_FACTURA' => $other];
    $reject(static fn () => $project($view));
});
$case('order and duplicate document metadata are retained', static function ($view) use ($project, $same): void {
    $view['documents'][] = $view['documents'][0];
    $view['documents'][] = ['ID' => 1, 'UUID_FACTURA' => $view['documents'][0]['UUID_FACTURA']];
    $result = $project($view);
    $same(['2147483647', '2147483647', '1'], array_column($result['rows'], 'id'));
    $same($result['rows'][0], $result['rows'][1]);
});
$case('missing optional metadata remains null', static function ($view) use ($project, $same): void {
    foreach (['TIPUS', 'ESTAT', 'CREATED_AT'] as $key) unset($view['documents'][0][$key]);
    $row = $project($view)['rows'][0];
    foreach (['type', 'state', 'created_at'] as $key) $same(null, $row[$key]);
});
$case('nonscalar metadata remains null without coercion', static function ($view) use ($project, $same): void {
    $view['documents'][0]['TIPUS'] = [];
    $view['documents'][0]['ESTAT'] = true;
    $view['documents'][0]['CREATED_AT'] = new stdClass();
    $row = $project($view)['rows'][0];
    foreach (['type', 'state', 'created_at'] as $key) $same(null, $row[$key]);
});
$case('state and type are recorded text without readiness inference or permission', static function ($view) use ($project, $same): void {
    $view['documents'][0]['TIPUS'] = '<img src=x onerror=alert(1)>';
    $view['documents'][0]['ESTAT'] = 'UNKNOWN_RECORDED_STATE';
    $row = $project($view)['rows'][0];
    $same('<img src=x onerror=alert(1)>', $row['type']);
    $same('UNKNOWN_RECORDED_STATE', $row['state']);
    $same(['id', 'invoice_uuid', 'type', 'state', 'created_at'], array_keys($row));
});
$case('storage, paths, URL, hash, XML, details and job errors are excluded', static function ($view) use ($uuid, $same): void {
    $same(false, str_contains(json_encode(InvoiceTreatmentContextProjection::project($view, $uuid), JSON_THROW_ON_ERROR), 'PRIVATE_DOCUMENT_SENTINEL'));
});
$case('document jobs cannot substitute for missing document metadata', static function ($view) use ($project, $same): void {
    unset($view['documents']);
    $same(['availability' => 'NOT_EXPOSED', 'rows' => []], $project($view));
});
$case('real canonical MINIMAL policy retains neutral redaction without metadata fallback', static function ($view) use ($project, $same): void {
    $policy = new \Prisma\Sif\Service\ResolvedInvoiceVisibilityPolicy();
    $minimal = $policy->project(['invoice_scope' => ['all' => true, 'projection' => 'MINIMAL']], $view);
    $same(['availability' => 'EMPTY_PROJECTION', 'rows' => []], $project($minimal));
    $same(false, str_contains(json_encode($project($minimal), JSON_THROW_ON_ERROR), '2147483647'));
});

$case('Review lookup includes the validated document projection without raw metadata', static function ($view) use ($lookup, $project, $same): void {
    $result = $lookup($view);
    $same($project($view), $result['documents']);
    $same(false, str_contains(json_encode($result, JSON_THROW_ON_ERROR), 'PRIVATE_DOCUMENT_SENTINEL'));
});
foreach (['READY', 'NOT_ENQUEUED', 'QUEUED', 'FAILED', 'UNKNOWN_RECORDED_STATUS', '<b>READY</b>', ''] as $status) {
    $case('Review preserves recorded PDF status string ' . var_export($status, true), static function ($view) use ($lookup, $same, $status): void {
        $view['invoice']['pdf_status'] = $status;
        $same($status, $lookup($view)['invoice']['pdf_status']);
    });
}
$case('Review preserves missing PDF status as unknown', static function ($view) use ($lookup, $same): void {
    unset($view['invoice']['pdf_status']);
    $same(null, $lookup($view)['invoice']['pdf_status']);
});
foreach ([null, false, true, 0, 1, 1.0, [], new stdClass()] as $index => $status) {
    $case("Review leaves non-string PDF status unknown #$index", static function ($view) use ($lookup, $same, $status): void {
        $view['invoice']['pdf_status'] = $status;
        $same(null, $lookup($view)['invoice']['pdf_status']);
    });
}
$case('READY PDF job status does not infer metadata rows or fiscal capabilities', static function ($view) use ($lookup, $same): void {
    unset($view['documents']);
    $view['invoice']['pdf_status'] = 'READY';
    $result = $lookup($view);
    $same('READY', $result['invoice']['pdf_status']);
    $same(['availability' => 'NOT_EXPOSED', 'rows' => []], $result['documents']);
    $same(['request_proposal' => false, 'confirm_classification' => false], $result['capabilities']);
    $same('CLASSIFICATION_NOT_AVAILABLE', $result['review_state']);
});
$case('Review rejects foreign document metadata returned through the view callback', static function ($view) use ($lookup, $other, $reject): void {
    $view['documents'][0]['UUID_FACTURA'] = $other;
    $reject(static fn () => $lookup($view));
});
$case('Review of real MINIMAL projection preserves PDF status without documents or permissions', static function ($view) use ($lookup, $same): void {
    $policy = new \Prisma\Sif\Service\ResolvedInvoiceVisibilityPolicy();
    $minimal = $policy->project(['invoice_scope' => ['all' => true, 'projection' => 'MINIMAL']], $view);
    $result = $lookup($minimal);
    $same('READY', $result['invoice']['pdf_status']);
    $same(['availability' => 'EMPTY_PROJECTION', 'rows' => []], $result['documents']);
    $same(['request_proposal' => false, 'confirm_classification' => false], $result['capabilities']);
    $same(false, str_contains(json_encode($result, JSON_THROW_ON_ERROR), '2147483647'));
});

foreach ($failed as $error) fwrite(STDERR, "FAIL $error\n");
echo "Invoice treatment documents: $passed PASS / " . count($failed) . " FAIL; pure projection, no DB or HTTP\n";
exit($failed === [] ? 0 : 1);
