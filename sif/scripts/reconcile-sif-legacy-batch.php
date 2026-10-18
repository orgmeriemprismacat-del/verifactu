<?php
declare(strict_types=1);

/** CLI-only diagnostic ledger; capture/run/status are explicit separate steps. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$autoload = dirname(__DIR__) . '/src/autoload.php';
if (!is_file($autoload)) { fwrite(STDERR, "UC082_BATCH_UNAVAILABLE_OR_INVALID\n"); exit(2); }
require $autoload;

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\LegacyReconciliationRunRepository;
use Prisma\Sif\Repository\LegacyReconciliationEconomicEvidenceRepository;
use Prisma\Sif\Service\LegacyReconciliationEconomicRunService;
use Prisma\Sif\Service\LegacyReconciliationEconomicCoverageGate;
use Prisma\Sif\Service\LegacySharedEnrollmentEconomicVerifier;
use Prisma\Sif\Service\PdoLegacySharedEnrollmentEconomicSource;
use Prisma\Sif\Service\LegacyDivergenceSnapshotInspector;
use Prisma\Sif\Service\LegacyReconciliationBatchPlan;
use Prisma\Sif\Service\LegacyReconciliationBatchService;
use Prisma\Sif\Service\LegacyReconciliationSnapshotCapture;
use Prisma\Sif\Service\LegacyReconciliationQueryService;
use Prisma\Sif\Tools\Uc082\RunIdentity;

function uc082ReadLocalJson(string $path): array
{
    if (is_link($path) || !is_file($path)) throw new InvalidArgumentException('Invalid input');
    $stream = @fopen($path, 'rb');
    if ($stream === false) throw new InvalidArgumentException('Missing input');
    try { $bytes = stream_get_contents($stream, 15_000_001); }
    finally { fclose($stream); }
    if (!is_string($bytes) || strlen($bytes) > 15_000_000) throw new InvalidArgumentException('Input limit');
    $data = json_decode($bytes, true, 64, JSON_THROW_ON_ERROR);
    if (!is_array($data)) throw new InvalidArgumentException('Invalid JSON shape');
    return $data;
}

try {
    $action = $argv[1] ?? '';
    if (!((in_array($action,['capture','recheck'],true) && $argc === 4)
        || (in_array($action, ['run','status'], true) && $argc === 3)
        || ($action === 'economic-review' && $argc === 4)
        || ($action === 'list' && $argc >= 2 && $argc <= 4))) {
        fwrite(STDERR, "Usage: reconcile-sif-legacy-batch.php capture scope.json key | run bundle.json | recheck UUID bundle.json | status UUID | economic-review UUID_RUN scope-families.json | list [after_id] [limit]\n");
        exit(2);
    }
    // Fail before loading configuration/opening PDO. This is not an active scheduler.
    if (getenv('SIF_UC082_ENABLED') !== '1') throw new DomainException('Disabled');
    $configuration = dirname(__DIR__) . '/config/sif.php';
    if (!is_file($configuration)) throw new RuntimeException('Missing configuration');
    $config = require $configuration;
    $environment = (string) ($config['env'] ?? '');
    $actorId = (string) getenv('SIF_UC082_ACTOR_ID');
    $allowed = array_filter(array_map('trim', explode(',', (string) getenv('SIF_UC082_ALLOWED_ACTORS'))));
    if (!in_array($actorId, $allowed, true)) throw new DomainException('Forbidden');
    $request = 'UC082:' . bin2hex(random_bytes(16));
    $actor = ['actor_id' => $actorId, 'role' => 'TECHNICAL_RECONCILER',
        'environment' => $environment, 'request_id' => $request, 'correlation_id' => $request];
    LegacyReconciliationBatchService::authorize($actor);
    if ($action === 'economic-review') {
        // Exactly one stored UUID_RUN and an operator-supplied SCOPE only.
        // Never accept precomputed proof JSON from a caller.
        $bundle = uc082ReadLocalJson($argv[3]);
        if (array_is_list($bundle) || count($bundle) !== 2
            || array_diff(array_keys($bundle), ['scope_ids','families']) !== []
            || !is_array($bundle['scope_ids'] ?? null) || !is_array($bundle['families'] ?? null)) {
            throw new InvalidArgumentException('UC082_INVALID_ECONOMIC_SCOPE_BUNDLE');
        }
        // #918 and #1027 are unmerged owners: no alternate local algorithm.
        if (!class_exists(LegacyReconciliationEconomicCoverageGate::class)
            || !class_exists(LegacySharedEnrollmentEconomicVerifier::class)
            || !class_exists(PdoLegacySharedEnrollmentEconomicSource::class)) {
            throw new DomainException('UC082_ECONOMIC_DEPENDENCIES_NOT_INTEGRATED');
        }
        $db = ConnectionFactory::make($config);
        $expected = ['development'=>'sif_dev','preproduction'=>'sif_pre'][$environment] ?? null;
        if ($expected === null || $db->query('SELECT DATABASE()')->fetchColumn() !== $expected) {
            throw new DomainException('UC082_ECONOMIC_DB_MISMATCH');
        }
        $web = ConnectionFactory::makeLegacy($config);
        $store = new LegacyReconciliationRunRepository($db, new UuidGenerator());
        $queries = new LegacyReconciliationQueryService($store);
        $source = new PdoLegacySharedEnrollmentEconomicSource($db, $web);
        $verifier = new LegacySharedEnrollmentEconomicVerifier();
        $audit = new LegacyReconciliationEconomicEvidenceRepository($db, new UuidGenerator());
        $reader = static function (array $family, array $actor) use ($source, $verifier, $environment): array {
            $read = $source->read($family, $environment);
            if (!isset($read['capture'])) {
                return ['read_only'=>true, 'diagnostic_only'=>true,
                    'status'=>'REVIEW_REQUIRED', 'code'=>$read['source_code'] ?? 'UC082_SHARED_SOURCE_REVIEW',
                    'writes_any_database'=>false, 'cross_host_atomicity_verified'=>false,
                    'financially_verified_globally'=>false, 'uc082_complete'=>false];
            }
            return ['read_only'=>true, 'read_started_at'=>$read['read_started_at'],
                'read_finished_at'=>$read['read_finished_at'],
                'cross_host_atomicity_verified'=>false]
                + $verifier->inspect($read['capture']);
        };
        $recorder = static fn(string $uuid, array $run, array $view, array $evidence, array $actor): array =>
            $audit->record($uuid, $run, $view, $evidence, $actor);
        $result = (new LegacyReconciliationEconomicRunService($queries, $reader, $recorder))
            ->review($argv[2], $bundle['scope_ids'], $bundle['families'], $actor);
    } elseif ($action === 'capture') {
        $scope = uc082ReadLocalJson($argv[2]);
        LegacyReconciliationSnapshotCapture::scope($scope);
        if (!preg_match('/^[A-Za-z0-9:_.@\/-]{1,120}$/D', $argv[3])) throw new InvalidArgumentException('Invalid key');
        $result = (new LegacyReconciliationSnapshotCapture())->capture(
            ConnectionFactory::make($config), ConnectionFactory::makeLegacy($config),
            $scope, $environment, $argv[3], $actor);
    } else {
        if (in_array($action,['run','recheck'],true)) {
            $identityFile = dirname(__DIR__) . '/tools/uc082/RunIdentity.php';
            if (!is_file($identityFile) || !class_exists(LegacyDivergenceSnapshotInspector::class)) {
                throw new RuntimeException('UC082_DEPENDENCIES_NOT_INTEGRATED');
            }
            require_once $identityFile;
            $planner = new LegacyReconciliationBatchPlan(new RunIdentity(), new LegacyDivergenceSnapshotInspector());
            $bundle = uc082ReadLocalJson($argv[$action === 'recheck' ? 3 : 2]);
            if (!is_array($bundle['manifest'] ?? null) || !is_string($bundle['sif'] ?? null)
                || !is_string($bundle['web'] ?? null)) throw new InvalidArgumentException('Invalid bundle');
            // Validate the entire plan before opening a write-capable connection.
            $planner->prepare($bundle['manifest'], $bundle['sif'], $bundle['web']);
        }
        if ($action === 'list') {
            foreach(array_slice($argv,2) as $number) {
                if(!preg_match('/^(?:0|[1-9][0-9]{0,15})$/D',$number)) throw new InvalidArgumentException('Invalid page');
            }
        }
        $db = ConnectionFactory::make($config);
        $expected = ['development' => 'sif_dev', 'preproduction' => 'sif_pre'][$environment];
        if ($db->query('SELECT DATABASE()')->fetchColumn() !== $expected) throw new DomainException('DB mismatch');
        $store = new LegacyReconciliationRunRepository($db,new UuidGenerator());
        if ($action === 'status' || $action === 'list') {
            $queries = new LegacyReconciliationQueryService($store);
            $result = $action === 'status' ? $queries->status($argv[2],$actor)
                : $queries->page((int)($argv[2]??0),(int)($argv[3]??25),$actor);
        } else {
            $service = new LegacyReconciliationBatchService($planner,$store);
            $result = $action === 'recheck' ? $service->revalidate($argv[2],$bundle['manifest'],$bundle['sif'],$bundle['web'],$actor)
                : $service->run($bundle['manifest'],$bundle['sif'],$bundle['web'],$actor);
        }
    }
    echo json_encode($result, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
    exit(3); // Diagnostic ledger completion never asserts fiscal/economic GO.
} catch (Throwable $e) {
    // No paths, rows, UUIDs, credentials, SQL or raw exception messages in logs.
    fwrite(STDERR, "UC082_BATCH_UNAVAILABLE_OR_INVALID\n");
    exit(2);
}
