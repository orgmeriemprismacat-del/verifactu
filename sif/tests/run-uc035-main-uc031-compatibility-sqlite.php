<?php
declare(strict_types=1);

// Consumer regression for the UC031 frozen blocks integrated at e1a7f3b.
// Synthetic SQLite only: does not execute the fiscal producer or contact AEAT.
define('UC035_GRANT_LIFECYCLE_FIXTURES_ONLY', true);
require __DIR__ . '/run-uc035-grant-lifecycle-sqlite.php';

use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Service\FiscalAuditReadService;

$db = ulFixture();
$last = $db->query('SELECT * FROM factura_registres WHERE ID=4')->fetch(PDO::FETCH_ASSOC);
$payload = json_decode($last['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
$payload['subsanation_source'] = [
    'protocol' => 'UC031_AEAT_STATE_V2',
    'private_fixture' => 'PRIVATE_CORRECTION_ORIGIN',
];
$payload['subsanation_state'] = [
    'protocol_version' => 'UC031_AEAT_STATE_V2',
    'remote_presence' => 'ABSENT',
    'recommended_kind' => 'SIN_REGISTRO_PREVIO',
    'latest_terminal' => ['record_id' => 3, 'status' => 'REJECTED', 'queue_status' => 'DEAD_LETTER'],
];
$json = ulJson($payload);
$hash = (new HashCalculator())->calculate($payload, $last['HASH_FACT_ANT']);
$db->prepare('UPDATE factura_registres SET HASH_FACT=?,PAYLOAD_JSON=? WHERE ID=4')->execute([$hash, $json]);
$db->prepare('UPDATE fiscal_queue SET PAYLOAD_JSON=? WHERE ID=4')->execute([$json]);
$db->prepare('UPDATE fiscal_chain_state SET LAST_HASH=?')->execute([$hash]);

$data = (new FiscalAuditReadService())->history($db, uc035Actor(), ['uuid_factura' => UC035_INVOICE], uc035Config());
uc035Same('PASS', $data['chain']['status']);
uc035Same('4', $data['records'][2]['queues'][0]['ID']);
foreach (['subsanation_state', 'PRIVATE_CORRECTION_ORIGIN', 'UC031_AEAT_STATE_V2'] as $hidden) {
    ulCheck(!str_contains(ulJson($data), $hidden), 'Additional frozen proof escaped the allowlist');
}

$payload['subsanation_state']['remote_presence'] = 'EXISTS';
$db->prepare('UPDATE factura_registres SET PAYLOAD_JSON=? WHERE ID=4')->execute([ulJson($payload)]);
$corrupt = (new FiscalAuditReadService())->history($db, uc035Actor(), ['uuid_factura' => UC035_INVOICE], uc035Config());
uc035Same('FAIL', $corrupt['chain']['status']);
uc035Same('FAIL', $corrupt['records'][2]['integrity']['payload_hash']);

$report = [
    'prior_main' => '673c94ab332e6495ce823fa0c101b76b0896b46b',
    'uc031_main_reviewed' => 'e1a7f3bd9f0777b942e5a7e2bafba02af0bb6c6b',
    'final_main_reviewed' => '94a80d08f6ea42491c2eeb2452df22e2c1f03a6f',
    'fixture' => 'SQLite in-memory consumer compatibility probe; no fiscal producer or live AEAT execution',
    'checks' => [
        'additional_frozen_blocks_are_hashed_bound_and_redacted' => 'PASS',
        'tampering_extra_proof_without_rehash_is_visible' => 'PASS',
    ],
    'passed' => 2,
    'failed' => 0,
];
if (isset($argv[1])) {
    file_put_contents($argv[1], json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
}
echo json_encode($report, JSON_THROW_ON_ERROR), "\n";
