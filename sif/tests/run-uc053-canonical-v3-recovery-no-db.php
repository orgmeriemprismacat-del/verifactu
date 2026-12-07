<?php

declare(strict_types=1);

namespace Prisma\Sif\Service {
    /** Only the remote UC-047 mutation is substituted. Its implementation has its own contract suite. */
    final class LegacySummaryRecoveryService
    {
        public static ?\Closure $project = null;
        public function __construct(LegacySyncPostCommitVerifier $verifier) {}
        public function project(\PDO $sif, \PDO $writer, array $relations, string $uuid, string $number, string $state): array
        {
            return (self::$project)($sif, $writer, $relations, $uuid, $number, $state);
        }
    }
}

namespace {
    require dirname(__DIR__) . '/src/autoload.php';
    require __DIR__ . '/Support/Uc053CanonicalPdo.php';

    use Prisma\Sif\Exception\SifException;
    use Prisma\Sif\Service\LegacyReconciliationComparisonService;
    use Prisma\Sif\Service\LegacyReconciliationWorkflow;
    use Prisma\Sif\Service\LegacySummaryRecoveryService;

    $pass = $fail = 0;
    $check = static function (bool $value, string $message) use (&$pass, &$fail): void {
        $value ? $pass++ : $fail++;
        echo ($value ? 'PASS ' : 'FAIL ') . $message . PHP_EOL;
    };
    $actor = ['actor_id' => 'audit-operator', 'roles' => ['OPERATOR']];
    $context = ['actor_id' => 'audit-operator', 'request_id' => 'uc053-recovery', 'correlation_id' => 'uc053-recovery-case',
        'environment' => 'test', 'reason' => 'SUMMARY_REVIEW', 'channel' => 'CLI', 'roles' => ['OPERATOR'], 'can_reconcile' => true];
    $setup = static function (?Closure $factory = null) use ($context): array {
        $sif = new Uc053CanonicalV3Pdo('sif'); $web = new Uc053CanonicalV3Pdo('web');
        $sif->projection = $sif->projectionItems = []; $web->state = $web->history = [];
        $comparator = new LegacyReconciliationComparisonService($sif, $web);
        $preview = $comparator->compare([101], 'preview', $context, true);
        $run = $comparator->compare([101], 'run', $context, false, $preview['input_hash']);
        $workflow = new LegacyReconciliationWorkflow($sif, $web, ['OPERATOR'], ['OPERATOR'], 'test',
            $factory ?? static fn(): PDO => new Uc053CanonicalV3Pdo('web'), 'CLI');
        $uuid = $run['items'][0]['UUID_ITEM'];
        $item = $workflow->readItemForInvestigation($uuid);
        $payload = ['action' => 'resolve', 'uuid_item' => $uuid, 'resolution' => 'SYNC_SUMMARY',
            'expected_hash' => $preview['input_hash'], 'expected_item_evidence_hash' => $item['item']['item_evidence_hash'],
            'command_key' => 'summary-recovery', 'reason' => 'SUMMARY_REVIEW'];
        return [$sif, $web, $workflow, $payload];
    };
    $apply = static function (Uc053CanonicalV3Pdo $sif, Uc053CanonicalV3Pdo $web): void {
        $s = new Uc053CanonicalV3Pdo('sif'); $w = new Uc053CanonicalV3Pdo('web');
        $sif->projection = $s->projection; $sif->projectionItems = $s->projectionItems;
        $web->state = $w->state; $web->history = $w->history;
    };
    $run = static function (string $name, callable $test) use ($check): void {
        try { $test(); }
        catch (Throwable $error) { $check(false, $name . ': ' . $error::class . ' ' . $error->getMessage()); }
    };

    $run('new missing projection', function () use ($setup, $apply, $actor, $check): void {
        [$sif, $web, $workflow, $payload] = $setup(); $calls = 0;
        LegacySummaryRecoveryService::$project = function (PDO $source, PDO $writer, array $relations, string $uuid) use ($sif, $web, $apply, $check, &$calls): array {
            $calls++;
            $reservation = $sif->commands['summary-recovery'];
            $proof = json_decode($reservation['RESULT_JSON'], true);
            $check($reservation['STATUS'] === 'PENDING' && strlen($proof['item_evidence_hash']) === 64,
                'frozen command reservation is durable before UC047 delegation');
            $check($source === $sif && $writer !== $web && $writer !== $sif, 'UC047 receives its independent WEB writer');
            $check($relations === [['source_type' => 'INSCRIPCIO', 'source_id' => 101, 'factura_relacionada' => 23]]
                && $uuid === Uc053CanonicalV3Pdo::INVOICE, 'recovery delegates only the selected enrollment and missing invoice');
            $apply($sif, $web);
            return ['status' => 'VERIFIED'];
        };
        $result = $workflow->dispatch($actor, $payload);
        $check($result['status'] === 'RESOLVED' && $calls === 1, 'new summary is re-read through V3 and closes after one delegated recovery');
        $check($workflow->dispatch($actor, $payload)['idempotency_reused'] === true && $calls === 1,
            'completed SYNC_SUMMARY replay cannot repeat UC047');
    });
    $run('WEB commit before lost acknowledgement', function () use ($setup, $apply, $actor, $check): void {
        [$sif, $web, $workflow, $payload] = $setup(); $calls = 0;
        LegacySummaryRecoveryService::$project = function () use ($sif, $web, $apply, &$calls): array {
            $calls++; $apply($sif, $web); throw new RuntimeException('Synthetic lost WEB acknowledgement');
        };
        try { $workflow->dispatch($actor, $payload); $check(false, 'lost WEB acknowledgement surfaces'); }
        catch (RuntimeException $error) { $check($error->getMessage() === 'Synthetic lost WEB acknowledgement', 'lost WEB acknowledgement surfaces'); }
        $check($sif->commands['summary-recovery']['STATUS'] === 'PENDING'
            && $sif->items[$payload['uuid_item']]['RESOLUTION_STATUS'] === 'PENDING', 'uncertain remote result preserves the same durable command and pending item');
        $result = $workflow->dispatch($actor, $payload);
        $check($result['status'] === 'RESOLVED' && $calls === 1, 'retry observes committed structured proof and does not project twice');
    });
    $run('writer must be distinct', function () use ($setup, $actor, $check): void {
        [$sif, $web, $_, $payload] = $setup(); $calls = 0;
        $workflow = new LegacyReconciliationWorkflow($sif, $web, ['OPERATOR'], ['OPERATOR'], 'test', static fn(): PDO => $web, 'CLI');
        LegacySummaryRecoveryService::$project = function () use (&$calls): array { $calls++; return ['status' => 'VERIFIED']; };
        try { $workflow->dispatch($actor, $payload); $check(false, 'WEB reader cannot be promoted into a writer'); }
        catch (SifException $error) { $check($error->getCode() === 409, 'WEB reader cannot be promoted into a writer'); }
        $check($calls === 0 && $sif->items[$payload['uuid_item']]['RESOLUTION_STATUS'] === 'PENDING', 'invalid writer boundary invokes no recovery');
    });
    $run('reservation persistence fails', function () use ($setup, $actor, $check): void {
        $writerCalls = 0;
        [$sif, $web, $workflow, $payload] = $setup(function () use (&$writerCalls): PDO { $writerCalls++; return new Uc053CanonicalV3Pdo('web'); });
        $sif->failQueryContaining = 'INSERT INTO legacy_reconciliation_command'; $calls = 0;
        LegacySummaryRecoveryService::$project = function () use (&$calls): array { $calls++; return ['status' => 'VERIFIED']; };
        try { $workflow->dispatch($actor, $payload); $check(false, 'reservation failure surfaces'); }
        catch (RuntimeException $error) { $check($error->getMessage() === 'Synthetic source outage', 'reservation failure surfaces'); }
        $check($writerCalls === 0 && $calls === 0 && $sif->commands === [], 'failed reservation prevents opening writer or mutating WEB');
    });
    $run('project result is not source evidence', function () use ($setup, $actor, $check): void {
        [$sif, $web, $workflow, $payload] = $setup(); $calls = 0;
        LegacySummaryRecoveryService::$project = function () use (&$calls): array { $calls++; return ['status' => 'VERIFIED']; };
        try { $workflow->dispatch($actor, $payload); $check(false, 'unobserved projection cannot resolve'); }
        catch (SifException $error) { $check($error->getCode() === 409, 'unobserved projection cannot resolve'); }
        $check($calls === 1 && $sif->items[$payload['uuid_item']]['RESOLUTION_STATUS'] === 'PENDING', 'VERIFIED response alone never replaces structured postconditions');
    });

    echo json_encode(['pass' => $pass, 'fail' => $fail, 'php' => PHP_VERSION,
        'scope' => 'real canonical V3 workflow/readers/audit; PDO and UC047 mutation doubles; no MySQL, WEB writes or environment']) . PHP_EOL;
    exit($fail === 0 ? 0 : 1);
}
