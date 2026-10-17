<?php
declare(strict_types=1);

// Private operator CLI. No public endpoint, no inferred roles, no runtime flags enabled here.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Repository\PdoLegacyDivergenceStore;
use Prisma\Sif\Service\LegacyDivergenceContract as C;
use Prisma\Sif\Service\LegacyDivergenceSnapshotInspector;
use Prisma\Sif\Service\LegacyDivergenceSummaryRecovery;
use Prisma\Sif\Service\PdoLegacyDivergenceSource;
use Prisma\Sif\Service\PdoLegacySharedEnrollmentEconomicSource;
use Prisma\Sif\Service\LegacySharedEnrollmentEconomicVerifier;
use Prisma\Sif\Service\SifLegacyReconciliationService;

try {
    if ($argc > 2 || ($argc === 2 && $argv[1] !== '--apply')) throw new InvalidArgumentException('INVALID_ARGUMENTS');
    $apply = $argc === 2;
    $raw = stream_get_contents(STDIN, 1000001);
    if (!is_string($raw) || strlen($raw) > 1000000) throw new InvalidArgumentException('INPUT_TOO_LARGE');
    $command = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($command) || array_is_list($command)) throw new InvalidArgumentException('OBJECT_REQUIRED');
    $action = $command['action'] ?? '';
    if (!in_array($action, ['preview', 'inspect', 'resolve', 'preview_shared_economic'], true)) throw new InvalidArgumentException('INVALID_ACTION');
    if ($action === 'resolve' && !$apply) throw new InvalidArgumentException('APPLY_REQUIRED');
    if ($action === 'preview_shared_economic' && $apply) throw new InvalidArgumentException('READ_ONLY_ACTION');
    $allowed = match ($action) {
        'preview' => ['action', 'scope', 'request_id', 'correlation_id'],
        'preview_shared_economic' => ['action','source_type','idpag','uuid_operation','required_uuid_payment',
            'request_id','correlation_id'],
        'inspect' => ['action', 'uuid_item', 'request_id', 'correlation_id'],
        'resolve' => ['action', 'uuid_item', 'expected_version', 'decision', 'reason', 'request_id', 'correlation_id'],
    };
    if (array_diff(array_keys($command), $allowed)) throw new InvalidArgumentException('UNKNOWN_COMMAND_FIELD');
    foreach (array_diff($allowed, ['action']) as $field) {
        if (!array_key_exists($field, $command)) throw new InvalidArgumentException('MISSING_COMMAND_FIELD');
    }
    C::token($command['request_id']); C::token($command['correlation_id']);
    if (isset($command['scope'])) $command['scope'] = C::scope($command['scope']);
    if (isset($command['uuid_item'])) C::uuid($command['uuid_item']);
    if ($action === 'preview_shared_economic') {
        C::uuid($command['uuid_operation']);
        C::uuid($command['required_uuid_payment']);
    }
    $config = require dirname(__DIR__) . '/config/sif.php';
    $environment = $config['env'] ?? '';
    $pairs = ['development' => ['sif_dev', 'web_dev'], 'preproduction' => ['sif_pre', 'web_pre']];
    if (!isset($pairs[$environment])) throw new RuntimeException('UC053_ENVIRONMENT_DISABLED');
    $policy = $config['uc053'] ?? [];
    $actor = ['actor_id' => $policy['actor_id'] ?? null, 'roles' => $policy['actor_roles'] ?? [],
        'request_id' => $command['request_id'], 'correlation_id' => $command['correlation_id']];
    C::authorize($actor, (array) ($policy[$action === 'resolve' ? 'resolve_roles' : 'read_roles'] ?? []));
    $sif = ConnectionFactory::make($config);
    if ($sif->query('SELECT DATABASE()')->fetchColumn() !== $pairs[$environment][0]) {
        throw new RuntimeException('UC053_SIF_DATABASE_MISMATCH');
    }
    if ($action === 'inspect') {
        // Inspection must remain possible during an outage of the WEB host.
        $result = (new PdoLegacyDivergenceStore($sif, $environment))->item($command['uuid_item'])
            ?? throw new RuntimeException('UC053_ITEM_NOT_FOUND');
    } else {
        $web = ConnectionFactory::makeLegacy($config);
        if ($web->query('SELECT DATABASE()')->fetchColumn() !== $pairs[$environment][1]) {
            throw new RuntimeException('UC053_WEB_DATABASE_MISMATCH');
        }
        if ($action === 'preview_shared_economic') {
            // Separate, bounded READ ONLY snapshots and canonical, pure
            // ledger/ordered-allocation policies. Never a repair or payment.
            $read = (new PdoLegacySharedEnrollmentEconomicSource($sif, $web))->read([
                'source_type' => $command['source_type'], 'idpag' => $command['idpag'],
                'uuid_operation' => $command['uuid_operation'],
                'required_uuid_payment' => $command['required_uuid_payment'],
            ], $environment);
            $result = !isset($read['capture'])
                ? ['status' => 'REVIEW_REQUIRED', 'code' => $read['source_code'],
                    'diagnostic_only' => true, 'financially_verified_globally' => false,
                    'uc082_complete' => false, 'read_only' => true]
                : ['read_only' => true, 'read_started_at' => $read['read_started_at'],
                    'read_finished_at' => $read['read_finished_at'],
                    'cross_host_atomicity_verified' => false]
                    + (new LegacySharedEnrollmentEconomicVerifier())->inspect($read['capture']);
        } else {
            $source = new PdoLegacyDivergenceSource($sif, $web);
            if ($action === 'preview') {
                $read = $source->read($command['scope']);
                $result = ['read_only' => true, 'state_hash' => $read['state_hash']]
                    + (new LegacyDivergenceSnapshotInspector())->inspect($read['snapshot']);
            } else {
                $service = new SifLegacyReconciliationService($source, new PdoLegacyDivergenceStore($sif, $environment),
                    (array) ($policy['read_roles'] ?? []), (array) ($policy['resolve_roles'] ?? []),
                    Closure::fromCallable(new LegacyDivergenceSummaryRecovery($sif, $web)));
                $result = $service->resolve($command['uuid_item'], $command['expected_version'],
                    $command['decision'], $command['reason'], $actor);
            }
        }
    }
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $error) {
    // Keep DB driver text, credentials and free-text input out of operator logs.
    fwrite(STDERR, json_encode(['ok' => false, 'error' => 'UC053_COMMAND_FAILED', 'code' => $error->getCode()], JSON_THROW_ON_ERROR) . PHP_EOL);
    exit(2);
}
