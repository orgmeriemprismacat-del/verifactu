<?php

declare(strict_types=1);

// Real UC053 -> UC047 recovery/revision/journal/verifier/WEB repositories -> UC053 final evidence.
// Only PDO/statement storage is modelled. No MySQL, HTTP, credentials, DDL or environment is used.
require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/Uc053CanonicalPdo.php';
require __DIR__ . '/Support/Uc053SummaryCompositionPdo.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacySummaryProjectionJournal;
use Prisma\Sif\Repository\LegacySyncRepository;
use Prisma\Sif\Service\LegacyReconciliationComparisonService;
use Prisma\Sif\Service\LegacyReconciliationWorkflow;
use Prisma\Sif\Service\LegacySummaryRecoveryService;
use Prisma\Sif\Service\LegacySyncPostCommitVerifier;

$pass = $fail = 0;
$check = static function (bool $condition, string $label) use (&$pass, &$fail): void {
    $condition ? $pass++ : $fail++;
    echo ($condition ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
};
$scenario = static function (string $label, callable $test) use ($check): void {
    try { $test(); } catch (Throwable $error) { $check(false, $label . ': ' . $error::class . ' ' . $error->getMessage()); }
};
$actor = ['actor_id' => 'audit-operator', 'roles' => ['OPERATOR']];
$context = ['actor_id' => 'audit-operator', 'request_id' => 'uc053-real-uc047', 'correlation_id' => 'uc053-real-uc047-case',
    'environment' => 'test', 'reason' => 'SUMMARY_REVIEW', 'channel' => 'CLI', 'roles' => ['OPERATOR'], 'can_reconcile' => true];
$setup = static function (bool $group = false) use ($context): array {
    $source = new Uc053CanonicalV3Pdo('sif'); $legacy = new Uc053CanonicalV3Pdo('web');
    $source->projection = $source->projectionItems = []; $legacy->state = $legacy->history = [];
    if ($group) {
        // A=102 is already projected. Newly participating B=101 has no current state or history.
        $a = new Uc053CanonicalV3Pdo('sif'); $p = json_decode($a->projection[0]['PAYLOAD_JSON'], true);
        $p['relations'][0]['source_id'] = 102; $key = (new LegacySummaryProjectionJournal())->key($p);
        $a->projection[0]['PROJECTION_KEY'] = $key; $a->projection[0]['PAYLOAD_JSON'] = json_encode($p, JSON_THROW_ON_ERROR);
        $a->projection[0]['ATTEMPTS'] = 1; $a->projection[0]['LAST_ERROR_CODE'] = null;
        $source->projection = $a->projection;
        $source->projectionItems = [['PROJECTION_KEY' => $key, 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => 102,
            'RESULT' => 'UPDATED', 'LAST_ERROR_CODE' => null]];
        $state = (new Uc053CanonicalV3Pdo('web'))->state[0]; $state['SOURCE_ID'] = 102; $state['PROJECTION_KEY'] = $key;
        $legacy->state = $legacy->history = [$state];
        $aRelation = $source->relations[0]; $aRelation['ID'] = 2; $aRelation['SOURCE_ID'] = 102;
        $aRelation['ID_FACTURA_LINIA'] = 8; $aRelation['LINE_SOURCE_ID'] = 102; $source->relations[] = $aRelation;
    }
    $sif = new Uc053SummaryCompositionPdo($source); $web = new Uc053SummaryCompositionPdo($legacy);
    $writer = new Uc053SummaryCompositionPdo($legacy); $factoryState = (object) ['calls' => 0, 'reserved' => false];
    $workflow = new LegacyReconciliationWorkflow($sif, $web, ['OPERATOR'], ['OPERATOR'], 'test',
        static function () use ($writer, $source, $factoryState): PDO {
            $factoryState->calls++;
            $factoryState->reserved = ($source->commands['real-uc047']['STATUS'] ?? null) === 'PENDING';
            return $writer;
        }, 'CLI');
    $comparator = new LegacyReconciliationComparisonService($sif, $web);
    $preview = $comparator->compare([101], 'preview-real', $context, true);
    $run = $comparator->compare([101], 'run-real', $context, false, $preview['input_hash']);
    $items = array_values(array_filter($run['items'], static fn(array $r): bool => $r['DIFFERENCE_CODE'] === 'SYNC_PENDING'));
    if (count($items) !== 1) throw new RuntimeException('Fixture must produce one actionable summary item');
    $uuid = $items[0]['UUID_ITEM']; $inspect = $workflow->readItemForInvestigation($uuid);
    $payload = ['action' => 'resolve', 'uuid_item' => $uuid, 'resolution' => 'SYNC_SUMMARY', 'command_key' => 'real-uc047',
        'reason' => 'SUMMARY_REVIEW', 'expected_hash' => $preview['input_hash'],
        'expected_item_evidence_hash' => $inspect['item']['item_evidence_hash']];
    return [$source, $legacy, $sif, $web, $writer, $factoryState, $workflow, $payload, $comparator];
};

$scenario('real summary recovery', function () use ($setup, $actor, $check): void {
    [$source, $legacy, $sif, $web, $writer, $factory, $workflow, $payload] = $setup();
    $fiscal = [$source->invoice, $source->relations, $source->allocations, $source->funds];
    $money = [$legacy->enrollment['A_PAGAR'], $legacy->enrollment['PAGAMENT']];
    $result = $workflow->dispatch($actor, $payload);
    $check($result['status'] === 'RESOLVED' && $factory->calls === 1 && $factory->reserved,
        'real UC047 projection starts after durable UC053 reservation and resolves after source reread');
    $check($source->projection[0]['STATUS'] === 'VERIFIED' && $source->projection[0]['ATTEMPTS'] === 1
        && $source->projectionItems[0]['RESULT'] === 'UPDATED', 'real journal proves header and enrollment checkpoint');
    $check(array_column($sif->events, 'action') === ['ATTEMPT', 'VERIFIED'], 'real journal appends attempt and verified events');
    $check(count($legacy->state) === 1 && $legacy->state === $legacy->history
        && $legacy->state[0]['PROJECTION_KEY'] === $source->projection[0]['PROJECTION_KEY'], 'real WEB repositories persist coherent current state and immutable history');
    $check($fiscal === [$source->invoice, $source->relations, $source->allocations, $source->funds]
        && $money === [$legacy->enrollment['A_PAGAR'], $legacy->enrollment['PAGAMENT']], 'summary composition preserves fiscal sources and WEB money');
    $check($workflow->dispatch($actor, $payload)['idempotency_reused'] === true
        && $factory->calls === 1 && $writer->legacyWrites === 1, 'completed receipt replay repeats no real UC047 write');
});
$scenario('DV05 real participant recovery', function () use ($setup, $actor, $check): void {
    [$source, $legacy, $sif, $web, $writer, $factory, $workflow, $payload] = $setup(true);
    $aHeader = $source->projection[0]; $aItem = $source->projectionItems[0]; $aState = $legacy->state[0];
    $check($workflow->dispatch($actor, $payload)['status'] === 'RESOLVED', 'DV05: real UC047 projects only new group participant B');
    $check($source->projection[0] === $aHeader && $source->projectionItems[0] === $aItem
        && $legacy->state[0] === $aState && $legacy->history[0] === $aState, 'A journal, checkpoint and WEB evidence remain unchanged');
    $new = json_decode($source->projection[1]['PAYLOAD_JSON'], true);
    $check($new['relations'] === [['factura_relacionada' => 23, 'source_id' => 101, 'source_type' => 'INSCRIPCIO']]
        && count($legacy->state) === 2 && $source->projection[1]['STATUS'] === 'VERIFIED', 'new immutable journal contains B alone and both participants retain evidence');
});
$scenario('real projection before terminal rollback', function () use ($setup, $actor, $check): void {
    [$source, $legacy, $sif, $web, $writer, $factory, $workflow, $payload] = $setup();
    $source->failTerminal = true;
    try { $workflow->dispatch($actor, $payload); $check(false, 'terminal failure surfaces after real projection'); }
    catch (RuntimeException $error) { $check($error->getMessage() === 'Synthetic terminal failure', 'terminal failure surfaces after real projection'); }
    $check($source->commands['real-uc047']['STATUS'] === 'PENDING' && $source->items[$payload['uuid_item']]['RESOLUTION_STATUS'] === 'PENDING'
        && $source->projection[0]['STATUS'] === 'VERIFIED' && count($legacy->history) === 1, 'UC053 rollback preserves committed UC047 proof and durable pending command');
    $source->failTerminal = false;
    $check($workflow->dispatch($actor, $payload)['status'] === 'RESOLVED' && $factory->calls === 1
        && $writer->legacyWrites === 1, 'retry verifies committed UC047 proof without repeating WEB projection');
});
$scenario('real failed WEB projection uses UC047 recovery', function () use ($setup, $actor, $check): void {
    [$source, $legacy, $sif, $web, $writer, $factory, $workflow, $payload] = $setup();
    $before = $legacy->enrollment; $writer->failWriteContaining = 'INSERT INTO sif_legacy_summary_state';
    try { $workflow->dispatch($actor, $payload); $check(false, 'WEB write failure surfaces'); }
    catch (RuntimeException $error) { $check($error->getMessage() === 'Synthetic UC047 write failure', 'WEB write failure surfaces'); }
    $check($legacy->state === [] && $legacy->history === [] && $legacy->enrollment === $before
        && $source->projection[0]['STATUS'] === 'RETRY' && $source->projectionItems[0]['RESULT'] === 'RETRY',
        'real WEB rollback and journal retain retry evidence without false synchronization');
    $writer->failWriteContaining = null;
    try { $workflow->dispatch($actor, $payload); $check(false, 'UC053 cannot restart RETRY journal'); }
    catch (SifException $error) { $check($error->getCode() === 409 && $factory->calls === 1, 'UC053 cannot restart RETRY journal'); }
    $recovery = new LegacySummaryRecoveryService(new LegacySyncPostCommitVerifier(new LegacySyncRepository()));
    $recovered = $recovery->recover($sif, $writer, $source->projection[0]['PROJECTION_KEY']);
    $check($recovered['status'] === 'VERIFIED' && $source->projection[0]['ATTEMPTS'] === 2,
        'existing UC047 recovery resumes its own immutable journal');
    $check($workflow->dispatch($actor, $payload)['status'] === 'RESOLVED' && $factory->calls === 1,
        'UC053 completes original command after UC047 recovery without another projection');
});

echo json_encode(['pass' => $pass, 'fail' => $fail, 'php' => PHP_VERSION,
    'scope' => 'real UC053 and UC047 services/repositories/gateway; PDO protocol doubles only; no MySQL/environment']) . PHP_EOL;
exit($fail === 0 ? 0 : 1);
