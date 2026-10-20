<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\LegacyReconciliationEconomicCoverageGate;
use Prisma\Sif\Service\LegacySharedEnrollmentEconomicVerifier;

function groupCapture(int $shift = 0, int $idpag = 777): array
{
    $op = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
    $p = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
    $invoice = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';
    $lot = static function (int $line, int $id, string $amount) use ($op, $p, $invoice): array {
        return ['uuid_payment' => $p, 'uuid_factura' => $invoice,
            'invoice_line_id' => $line, 'id_insc' => $id, 'amount' => $amount,
            'movement_type' => 'EXTERNAL_ALLOCATION', 'owner_evidence' => 'owner-' . $line,
            'owner_source_type' => 'GRUP', 'fiscal_source_type' => 'INSCRIPCIO',
            'fiscal_source_id' => $id, 'line_operation' => $op,
            'link_type' => 'MATERIALISED_AS'];
    };
    return [
        'scope_complete' => true, 'source_type' => 'GRUP', 'currency' => 'EUR',
        'idpag' => $idpag, 'uuid_operation' => $op,
        'required_uuid_payment' => $p,
        'commercial_lines' => [
            ['id_insc' => 103 + $shift, 'net_amount' => '50.00'],
            ['id_insc' => 102 + $shift, 'net_amount' => '70.00'],
            ['id_insc' => 101 + $shift, 'net_amount' => '80.00'],
        ],
        'web_inscriptions' => [
            ['id' => 103 + $shift, 'idpag' => $idpag, 'tipus_insc' => 'G', 'a_pagar' => '50.00', 'pagament' => '0.00'],
            ['id' => 102 + $shift, 'idpag' => $idpag, 'tipus_insc' => 'G', 'a_pagar' => '70.00', 'pagament' => '30.00'],
            ['id' => 101 + $shift, 'idpag' => $idpag, 'tipus_insc' => 'G', 'a_pagar' => '80.00', 'pagament' => '80.00'],
        ],
        'allocations' => [[
            'uuid_payment' => $p, 'uuid_factura' => $invoice,
            'amount' => '110.00', 'receipt_amount' => '110.00',
            'global_allocated' => '110.00', 'status' => 'CONFIRMED',
            'movement_type' => 'CHARGE',
        ]],
        'fund_lots' => [
            $lot(11, 101 + $shift, '80.00'),
            $lot(12, 102 + $shift, '30.00'),
        ],
    ];
}

function economicProof(int $shift = 0, int $idpag = 777): array
{
    $capture = groupCapture($shift, $idpag);
    $view = (new LegacySharedEnrollmentEconomicVerifier())->inspect($capture);
    if ($view['status'] !== 'EVIDENCE_CONSISTENT') {
        throw new RuntimeException('Real UC053 verifier fixture no longer consistent');
    }
    return ['read_only' => true, 'cross_host_atomicity_verified' => false,
        'read_started_at' => '2026-10-18T09:00:00Z',
        'read_finished_at' => '2026-10-18T09:00:01Z'] + $view;
}

function frozenRun(array $ids): array
{
    $scopeKey = 'development:INSCRIPCIO:' . hash('sha256', json_encode($ids, JSON_THROW_ON_ERROR));
    return [
        'status' => 'COMPLETED', 'diagnostic_only' => true,
        'financially_verified' => false, 'uc082_complete' => false,
        'items' => [[
            'DIFFERENCE_CODE' => 'ECONOMIC_SCOPE_NOT_VERIFIED',
            'RESOLUTION_STATUS' => 'PENDING',
        ]],
        'summary' => [
            'environment' => 'development', 'rule_version' => 'UC082-IDENTITY-V2',
            'inventory_mode' => 'FULL', 'coverage' => 'IDENTITY_ONLY',
            'financially_verified' => false, 'uc082_complete' => false,
            'expected_items' => 1, 'scope_hash' => hash('sha256', $scopeKey),
            'source_evidence' => [
                'SIF' => ['captured_at' => '2026-10-18T08:00:00.123456+00:00',
                    'read_finished_at' => '2026-10-18T08:00:02.123456+00:00',
                    'scope_complete_as_declared' => true],
                'WEB' => ['captured_at' => '2026-10-18T08:00:01.654321+00:00',
                    'read_finished_at' => '2026-10-18T08:00:03.654321+00:00',
                    'scope_complete_as_declared' => true],
            ],
        ],
    ];
}

function gateTest(bool $expected, string $code, array $run, array $scope, array $proofs): void
{
    $baseline = hash('sha256', serialize([$run, $scope, $proofs]));
    $actual = (new LegacyReconciliationEconomicCoverageGate())->assess($run, $scope, $proofs);
    if (($actual['code'] ?? null) !== $code
        || (($actual['status'] ?? null) === 'COVERAGE_PRESENT_FOR_SUPERVISED_REVIEW') !== $expected
        || ($actual['uc082_complete'] ?? null) !== false
        || ($actual['can_resolve_economic_sentinel'] ?? null) !== false
        || ($actual['financially_verified_globally'] ?? null) !== false
        || ($actual['proof_source_authenticated'] ?? null) !== false
        || ($actual['writes_any_database'] ?? null) !== false
        || $baseline !== hash('sha256', serialize([$run, $scope, $proofs]))) {
        throw new RuntimeException('Unexpected coverage result: ' . json_encode($actual));
    }
}

$scope = ['101', '102', '103'];
$run = frozenRun($scope);
$proof = economicProof();
$tests = [
    'one complete family maps every enrolled ID but never returns fiscal GO' => function () use ($run, $scope, $proof): void {
        gateTest(true, 'UC082_ECONOMIC_ALL_SCOPED_IDS_HAVE_PREVIEW', $run, $scope, [$proof]);
        $result = (new LegacyReconciliationEconomicCoverageGate())->assess($run, $scope, [$proof]);
        if ($result['claimed_paid_total'] !== '110.00' || $result['family_count'] !== 1
            || $result['covered_enrollments'] !== 3) throw new RuntimeException('Incorrect coverage summary');
    },
    'separate families can cover a full wider scope' => function () use ($run, $proof): void {
        $scope2 = ['101', '102', '103', '201', '202', '203'];
        $second = economicProof(100, 778);
        gateTest(true, 'UC082_ECONOMIC_ALL_SCOPED_IDS_HAVE_PREVIEW', frozenRun($scope2), $scope2, [$second, $proof]);
    },
    'incomplete predecessor cannot produce a positive coverage view' => function () use ($run, $scope, $proof): void {
        $x = $run; $x['status'] = 'RUNNING';
        gateTest(false, 'UC082_ECONOMIC_RUN_NOT_COMPLETE', $x, $scope, [$proof]);
    },
    'original legacy V1 inventory is not silently upgraded' => function () use ($run, $scope, $proof): void {
        $x = $run; $x['summary']['rule_version'] = 'UC082-IDENTITY-V1';
        gateTest(false, 'UC082_ECONOMIC_RUN_PROVENANCE_INVALID', $x, $scope, [$proof]);
    },
    'missing monetary sentinel blocks implicit financial closure' => function () use ($run, $scope, $proof): void {
        $x = $run; $x['items'] = []; $x['summary']['expected_items'] = 0;
        gateTest(false, 'UC082_ECONOMIC_SENTINEL_NOT_FROZEN', $x, $scope, [$proof]);
    },
    'previously resolved monetary sentinel is not silently reused' => function () use ($run, $scope, $proof): void {
        $x = $run; $x['items'][0]['RESOLUTION_STATUS'] = 'RESOLVED';
        gateTest(false, 'UC082_ECONOMIC_SENTINEL_NOT_FROZEN', $x, $scope, [$proof]);
    },
    'different scope fingerprint refuses foreign proof set' => function () use ($run, $scope, $proof): void {
        $x = $run; $x['summary']['scope_hash'] = str_repeat('a', 64);
        gateTest(false, 'UC082_ECONOMIC_SCOPE_HASH_MISMATCH', $x, $scope, [$proof]);
    },
    'scope IDs must be canonical strings in numeric order' => function () use ($run, $proof): void {
        gateTest(false, 'UC082_ECONOMIC_SCOPE_IDS_INVALID', $run, ['102', '101', '103'], [$proof]);
    },
    'identity source descriptor incomplete cannot be interpreted as complete' => function () use ($run, $scope, $proof): void {
        $x = $run; $x['summary']['source_evidence']['WEB']['scope_complete_as_declared'] = false;
        gateTest(false, 'UC082_ECONOMIC_SOURCE_INCOMPLETE', $x, $scope, [$proof]);
    },
    'JSON object key reorder cannot invalidate correct frozen source evidence' => function () use ($run, $scope, $proof): void {
        $x = $run; $x['summary']['source_evidence'] = ['WEB' => $run['summary']['source_evidence']['WEB'], 'SIF' => $run['summary']['source_evidence']['SIF']];
        gateTest(true, 'UC082_ECONOMIC_ALL_SCOPED_IDS_HAVE_PREVIEW', $x, $scope, [$proof]);
    },
    'missing completion marker in an old identity run is advisory only' => function () use ($run, $scope, $proof): void {
        $x = $run; unset($x['summary']['source_evidence']['WEB']['read_finished_at']);
        gateTest(false, 'UC082_ECONOMIC_SOURCE_FINISH_MISSING_OR_INVALID', $x, $scope, [$proof]);
    },
    'invalid completion marker is rejected' => function () use ($run, $scope, $proof): void {
        $x = $run; $x['summary']['source_evidence']['SIF']['read_finished_at'] = '2026-02-30T08:05:00Z';
        gateTest(false, 'UC082_ECONOMIC_SOURCE_FINISH_MISSING_OR_INVALID', $x, $scope, [$proof]);
    },
    'completion preceding source start is rejected' => function () use ($run, $scope, $proof): void {
        $x = $run; $x['summary']['source_evidence']['WEB']['read_finished_at'] = '2026-10-18T07:00:00Z';
        gateTest(false, 'UC082_ECONOMIC_SOURCE_TIME_INVALID', $x, $scope, [$proof]);
    },
    'an economic read overlapping an unfinished WEB capture is not posterior' => function () use ($run, $scope, $proof): void {
        $x = $run;
        $x['summary']['source_evidence']['SIF']['read_finished_at'] = '2026-10-18T09:00:04Z';
        $x['summary']['source_evidence']['WEB']['read_finished_at'] = '2026-10-18T09:00:05Z';
        $p = $proof; $p['read_started_at'] = '2026-10-18T09:00:03Z';
        $p['read_finished_at'] = '2026-10-18T09:00:06Z';
        gateTest(false, 'UC082_ECONOMIC_PROOF_NOT_POSTERIOR', $x, $scope, [$p]);
    },
    'a read genuinely after both source endings keeps advisory positive status' => function () use ($run, $scope, $proof): void {
        $x = $run;
        $x['summary']['source_evidence']['SIF']['read_finished_at'] = '2026-10-18T09:00:04Z';
        $x['summary']['source_evidence']['WEB']['read_finished_at'] = '2026-10-18T09:00:05Z';
        $p = $proof; $p['read_started_at'] = '2026-10-18T09:01:00Z';
        $p['read_finished_at'] = '2026-10-18T09:01:01Z';
        gateTest(true, 'UC082_ECONOMIC_ALL_SCOPED_IDS_HAVE_PREVIEW', $x, $scope, [$p]);
    },
    'receipt preview predating identities cannot be used' => function () use ($run, $scope, $proof): void {
        $x = $proof; $x['read_started_at'] = '2026-10-18T07:59:59Z';
        gateTest(false, 'UC082_ECONOMIC_PROOF_NOT_POSTERIOR', $run, $scope, [$x]);
    },
    'untrusted or write-capable economic preview is rejected' => function () use ($run, $scope, $proof): void {
        $x = $proof; $x['read_only'] = false;
        gateTest(false, 'UC082_ECONOMIC_PROOF_UNSUPPORTED_OR_UNVERIFIED', $run, $scope, [$x]);
    },
    'nonmatching UC053 finding must stay REVIEW_REQUIRED' => function () use ($run, $scope, $proof): void {
        $x = $proof; $x['status'] = 'REVIEW_REQUIRED';
        gateTest(false, 'UC082_ECONOMIC_PROOF_UNSUPPORTED_OR_UNVERIFIED', $run, $scope, [$x]);
    },
    'no proofs never closes the monetary sentinel' => function () use ($run, $scope): void {
        gateTest(false, 'UC082_ECONOMIC_PROOF_SET_EMPTY_OR_UNBOUNDED', $run, $scope, []);
    },
    'duplicates of same IDPAG are rejected' => function () use ($run, $scope, $proof): void {
        gateTest(false, 'UC082_ECONOMIC_DUPLICATE_FAMILY', $run, $scope, [$proof, $proof]);
    },
    'foreign enrollment prevents accepting the economic preview' => function () use ($run, $scope, $proof): void {
        $x = $proof; $x['enrollments'][2]['id_insc'] = 404;
        gateTest(false, 'UC082_ECONOMIC_FOREIGN_DUPLICATE_OR_UNORDERED', $run, $scope, [$x]);
    },
    'missing scoped inscription means partial coverage' => function () use ($run, $scope, $proof): void {
        $x = $proof; array_pop($x['enrollments']);
        $x['paid_total'] = '110.00';
        gateTest(false, 'UC082_ECONOMIC_SCOPE_NOT_FULLY_COVERED', $run, $scope, [$x]);
    },
    'misordered rows cannot masquerade as ordered verification' => function () use ($run, $scope, $proof): void {
        $x = $proof; $x['enrollments'] = array_reverse($x['enrollments']);
        gateTest(false, 'UC082_ECONOMIC_FOREIGN_DUPLICATE_OR_UNORDERED', $run, $scope, [$x]);
    },
    'one cent discrepancy is rejected at join' => function () use ($run, $scope, $proof): void {
        $x = $proof; $x['enrollments'][0]['web_paid'] = '79.99';
        gateTest(false, 'UC082_ECONOMIC_PROOF_AMOUNTS_CONFLICT', $run, $scope, [$x]);
    },
    'float or invalid money never enters exact-cents join' => function () use ($run, $scope, $proof): void {
        $x = $proof; $x['enrollments'][0]['a_pagar'] = 80.00;
        gateTest(false, 'UC082_ECONOMIC_PROOF_DECIMAL_INVALID', $run, $scope, [$x]);
    },
    'global paid total must equal covered enrollment cents' => function () use ($run, $scope, $proof): void {
        $x = $proof; $x['paid_total'] = '110.01';
        gateTest(false, 'UC082_ECONOMIC_PROOF_TOTAL_CONFLICT', $run, $scope, [$x]);
    },
    'times without timezone or invalid dates are rejected' => function () use ($run, $scope, $proof): void {
        $x = $proof; $x['read_started_at'] = '2026-02-30T09:00:00Z';
        gateTest(false, 'UC082_ECONOMIC_PROOF_NOT_POSTERIOR', $run, $scope, [$x]);
    },
];
$pass = $fail = 0;
foreach ($tests as $label => $test) {
    try { $test(); echo "PASS $label\n"; ++$pass; }
    catch (Throwable $e) { echo "FAIL $label: {$e->getMessage()}\n"; ++$fail; }
}
echo "UC082_ECONOMIC_SCOPE_GATE: $pass PASS / $fail FAIL; LIVE UC053 VERIFIER, FAKE UC082 RUN, no MySQL/HTTP/authorization\n";
exit($fail === 0 && $pass === count($tests) ? 0 : 1);
