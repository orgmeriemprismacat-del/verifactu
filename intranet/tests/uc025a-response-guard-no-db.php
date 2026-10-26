<?php

declare(strict_types=1);

require dirname(__DIR__) . '/IdpagInspectionResponseGuard.php';

$search = [
    'ok' => true, 'diagnostic_only' => true,
    'creates_payments' => false, 'creates_invoices' => false,
    'classification' => 'REPEATED_ENROLLMENT_IDENTITY_NOT_DUPLICATE_PAYMENT',
    'candidates' => [['IDPAG' => '9007199254740993', 'ENROLLMENT_COUNT' => '2']],
    'next_after_idpag' => '9007199254740993',
];
$searchRequest = ['action' => 'search_idpag_candidates',
    'after_idpag' => '9007199254740991', 'limit' => 25];
$snapshot = [
    'ok' => true, 'diagnostic_only' => true,
    'creates_payments' => false, 'creates_invoices' => false,
    'bank_settlement_verified' => false, 'sources_atomic_together' => false,
    'idpag' => '9007199254740993', 'classification' => 'REVIEW_REQUIRED',
    'findings' => ['MULTIPLE_ENROLLMENTS_FOR_IDPAG'], 'truncated_sources' => [],
    'snapshot' => [
        'enrollments' => [['ID' => 1, 'IDPAG' => '9007199254740993']],
        'intents' => [], 'jobs' => [], 'payments' => [],
        'notifications' => [], 'signed_evidence' => [], 'relations' => [],
        'allocations' => [], 'receipt_claims' => [],
    ],
];
$inspectRequest = ['action' => 'inspect_idpag', 'idpag' => '9007199254740993'];
$passed = $failed = 0;
$accept = static function (array $receipt, array $request, string $case) use (&$passed, &$failed): void {
    try {
        IdpagInspectionResponseGuard::validate($receipt, $request);
        ++$passed;
        echo '[PASS] valid ' . $case . PHP_EOL;
    } catch (Throwable $error) {
        ++$failed;
        echo '[FAIL] valid ' . $case . ': ' . $error->getMessage() . PHP_EOL;
    }
};
$reject = static function (array $receipt, array $request, string $case) use (&$passed, &$failed): void {
    try {
        IdpagInspectionResponseGuard::validate($receipt, $request);
        ++$failed;
        echo '[FAIL] malformed ' . $case . ' accepted' . PHP_EOL;
    } catch (RuntimeException $error) {
        if ($error->getCode() !== 502) {
            ++$failed;
        } else {
            ++$passed;
            echo '[PASS] malformed ' . $case . ' rejected 502' . PHP_EOL;
        }
    }
};
$accept($search, $searchRequest, 'candidate search');
$accept($snapshot, $inspectRequest, 'inspection snapshot');
$none = $search; $none['candidates'] = []; $none['next_after_idpag'] = null;
$accept($none, $searchRequest, 'empty last page');
$truncated = $snapshot; $truncated['classification'] = 'INCOMPLETE_SCOPE';
$truncated['truncated_sources'] = ['enrollments'];
$accept($truncated, $inspectRequest, 'truncated snapshot');
$cases = [];
$x = $search; unset($x['candidates']); $cases['missing candidates'] = [$x, $searchRequest];
$x = $search; $x['candidates'] = 'bad'; $cases['nonarray candidates'] = [$x, $searchRequest];
$x = $search; $x['candidates'][0]['IDPAG'] = '9007199254740990'; $cases['cursor regression'] = [$x, $searchRequest];
$x = $search; $x['next_after_idpag'] = '9007199254740995'; $cases['unlinked cursor'] = [$x, $searchRequest];
$x = $search; $x['candidates'][0]['IDPAG'] = 9.007199254740992e15; $cases['float identity'] = [$x, $searchRequest];
$x = $search; $x['candidates'][0]['ENROLLMENT_COUNT'] = 1; $cases['nonduplicate count'] = [$x, $searchRequest];
$x = $search; $x['creates_payments'] = true; $cases['economic mutation flag'] = [$x, $searchRequest];
$x = $snapshot; unset($x['snapshot']); $cases['missing snapshot'] = [$x, $inspectRequest];
$x = $snapshot; $x['idpag'] = '9007199254740995'; $cases['other idpag'] = [$x, $inspectRequest];
$x = $snapshot; $x['snapshot']['intents'] = null; $cases['missing intent source'] = [$x, $inspectRequest];
$x = $snapshot; $x['snapshot']['jobs'] = [['LAST_ERROR' => 'secret']]; $cases['leaked error'] = [$x, $inspectRequest];
$x = $snapshot; $x['snapshot']['intents'] = [['SNAPSHOT_JSON' => 'secret']]; $cases['leaked checkout'] = [$x, $inspectRequest];
$x = $snapshot; $x['snapshot']['enrollments'][0]['IDPAG'] = '9007199254740995'; $cases['wrong enrollment identity'] = [$x, $inspectRequest];
$x = $snapshot; $x['bank_settlement_verified'] = true; $cases['false settlement proof'] = [$x, $inspectRequest];
$x = $snapshot; $x['truncated_sources'] = ['enrollments']; $cases['false complete scope'] = [$x, $inspectRequest];
$x = $snapshot; $x['truncated_sources'] = ['invalid']; $cases['unknown source'] = [$x, $inspectRequest];
$x = $snapshot; $x['findings'] = 'review'; $cases['invalid findings'] = [$x, $inspectRequest];
$x = $search; $x['candidates'][0]['DNI'] = 'SHOULD_NOT_LEAK';
$cases['candidate private column'] = [$x, $searchRequest];
$x = $snapshot; $x['snapshot']['enrollments'][0]['EMAIL'] = 'SHOULD_NOT_LEAK';
$cases['enrollment unknown column'] = [$x, $inspectRequest];
$x = $snapshot; $x['snapshot']['intents'][] = ['EXTRA_CONTEXT' => 'SHOULD_NOT_LEAK'];
$cases['intent unknown column'] = [$x, $inspectRequest];
$x = $snapshot; $x['snapshot']['unreviewed_extra_source'] = [];
$cases['extra snapshot source'] = [$x, $inspectRequest];
$x = $search; $x['debug_bank_payload'] = 'SHOULD_NOT_LEAK';
$cases['search unexpected root field'] = [$x, $searchRequest];
$x = $snapshot; $x['raw_receipt'] = 'SHOULD_NOT_LEAK';
$cases['snapshot unexpected root field'] = [$x, $inspectRequest];
$x = $snapshot; $x['payment_audit_changeset'] = ['secret' => 'SHOULD_NOT_LEAK'];
$cases['internal audit changeset leaked'] = [$x, $inspectRequest];
foreach ($cases as $case => [$receipt, $request]) {
    $reject($receipt, $request, $case);
}
echo "UC025a response guard: {$passed} PASS / {$failed} FAIL (no DB)" . PHP_EOL;
exit($failed === 0 ? 0 : 1);
