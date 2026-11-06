<?php
declare(strict_types=1);

/** Explicit, bounded route into the canonical runner; never a second executor. */
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\MigrationRunner;
use Prisma\Sif\Database\StructureMigrationPlan;
use Prisma\Sif\Database\HistoricalInvoiceCoexistenceHoldMigrationGuard;
use Prisma\Sif\Database\StructureDevTransitionAuthority;

if (PHP_SAPI !== 'cli') exit(2);

function prefixPrivateJson(string $path, string $expectedHash): array
{
    if ($path === '' || is_link($path) || !is_file($path) || filesize($path) > 4 * 1024 * 1024
        || preg_match('/^[a-f0-9]{64}$/D', $expectedHash) !== 1) {
        throw new InvalidArgumentException('EXPLICIT_PRIVATE_REVIEW_FILE_AND_SHA_REQUIRED');
    }
    $raw = file_get_contents($path);
    if (!is_string($raw) || !hash_equals($expectedHash, hash('sha256', $raw))) {
        throw new RuntimeException('PRIVATE_REVIEW_FILE_CONTENT_CHANGED');
    }
    $value = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($value)) throw new InvalidArgumentException('INVALID_PRIVATE_REVIEW_JSON');
    return $value;
}

function prefixAssertPrivateOutput(string $path): void
{
    $parent = realpath(dirname($path));
    $repo = realpath(dirname(__DIR__, 2));
    if ($parent === false || $repo === false || $parent === $repo
        || str_starts_with($parent, $repo.DIRECTORY_SEPARATOR) || is_link($path) || file_exists($path)) {
        throw new InvalidArgumentException('NEW_PRIVATE_OUTPUT_OUTSIDE_CHECKOUT_REQUIRED');
    }
}

function prefixPrivateOutput(string $path, string $raw): void
{
    prefixAssertPrivateOutput($path);
    $oldMask = umask(0077);
    try {
        $stream = fopen($path, 'x');
        if ($stream === false) throw new RuntimeException('PRIVATE_PREFIX_OUTPUT_UNAVAILABLE');
        try {
            if (fwrite($stream, $raw) !== strlen($raw) || !fflush($stream)) {
                throw new RuntimeException('PRIVATE_PREFIX_OUTPUT_INCOMPLETE');
            }
        } finally { fclose($stream); }
    } finally { umask($oldMask); }
}

$options = getopt('', ['plan', 'execute', 'reviewed-plan:', 'expected-plan-sha256:',
    'expected-schema:', 'expected-server-uuid:', 'limit:', 'reviewed-prefix:',
    'expected-prefix-sha256:', 'confirm:', 'writers-quiesced', 'out-private:', 'coexistence-hold-schema',
    'dev-transition-review', 'dev-transition-permit:', 'expected-dev-transition-permit-sha256:']);
try {
    $planning = array_key_exists('plan', $options);
    $executing = array_key_exists('execute', $options);
    if ($planning === $executing) throw new InvalidArgumentException('EXACTLY_ONE_PREFIX_MODE_REQUIRED');
    $holdSchema = array_key_exists('coexistence-hold-schema', $options);
    $devTransition = array_key_exists('dev-transition-review', $options);
    if ($holdSchema && $devTransition) throw new InvalidArgumentException('DEV_TRANSITION_AND_HOLD_MODES_ARE_SEPARATE');
    if (!$devTransition && (isset($options['dev-transition-permit']) || isset($options['expected-dev-transition-permit-sha256'])))
        throw new InvalidArgumentException('DEV_TRANSITION_PERMIT_REQUIRES_EXPLICIT_MODE');
    if ($planning && (isset($options['dev-transition-permit']) || isset($options['expected-dev-transition-permit-sha256'])))
        throw new InvalidArgumentException('PLANNING_NEVER_ACCEPTS_AN_APPROVAL_PERMIT');
    $limitRaw = (string) ($options['limit'] ?? '');
    if ($holdSchema ? isset($options['limit']) : preg_match('/^(?:[1-9]|[1-8][0-9]|90)$/D', $limitRaw) !== 1)
        throw new InvalidArgumentException('STRUCTURE_PREFIX_LIMIT_UNSUPPORTED');
    $limit = $holdSchema ? 0 : (int) $limitRaw;
    $path = (string) ($options['reviewed-plan'] ?? '');
    $sha = (string) ($options['expected-plan-sha256'] ?? '');
    // Validate provenance and execution confirmation before opening any DB.
    $sourcePlan = prefixPrivateJson($path, $sha);
    if ($holdSchema && (($sourcePlan['pending_migration_count'] ?? null) !== 91
        || ($sourcePlan['files'][90]['migration_file'] ?? null) !== HistoricalInvoiceCoexistenceHoldMigrationGuard::MIGRATION
        || ($sourcePlan['files'][90]['sha256'] ?? null) !== HistoricalInvoiceCoexistenceHoldMigrationGuard::SOURCE_SHA256))
        throw new InvalidArgumentException('EXACT_CURRENT91_C43_PLAN_REQUIRED');
    $review = [];
    if ($executing) {
        $requiredConfirmation = $holdSchema ? 'APPLY_REVIEWED_CANONICAL_HISTORICAL_COEXISTENCE_HOLD_SCHEMA'
            : ($devTransition ? StructureDevTransitionAuthority::CONFIRMATION : 'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX');
        if (($options['confirm'] ?? '') !== $requiredConfirmation
            || !array_key_exists('writers-quiesced', $options)) {
            throw new InvalidArgumentException('EXPLICIT_STRUCTURE_PREFIX_CONFIRMATION_AND_QUIESCENCE_REQUIRED');
        }
        $review = prefixPrivateJson((string) ($options['reviewed-prefix'] ?? ''),
            (string) ($options['expected-prefix-sha256'] ?? ''));
    } elseif (isset($options['reviewed-prefix']) || isset($options['expected-prefix-sha256'])
        || isset($options['confirm']) || array_key_exists('writers-quiesced', $options)) {
        throw new InvalidArgumentException('EXECUTION_OPTIONS_REQUIRE_EXECUTE_MODE');
    }
    $schema = (string) ($options['expected-schema'] ?? '');
    $uuid = (string) ($options['expected-server-uuid'] ?? '');
    // The exception for canonical trigger replacement is lab-only. Enforce
    // this before configuration/ConnectionFactory can open any DB session.
    if (!$holdSchema && !$devTransition && $limit > 14 && preg_match('/^migration_lab_[A-Za-z0-9_]+$/D', $schema) !== 1) {
        throw new InvalidArgumentException('STRUCTURE_TRANSITION_PREFIX_REQUIRES_ISOLATED_LAB');
    }
    if (($schema !== 'sif_dev' && preg_match('/^migration_lab_[A-Za-z0-9_]+$/D', $schema) !== 1)
        || preg_match('/^[a-fA-F0-9]{8}(?:-[a-fA-F0-9]{4}){3}-[a-fA-F0-9]{12}$/D', $uuid) !== 1
        || !getenv('SIF_DB_DSN')) {
        throw new InvalidArgumentException('EXPLICIT_NONPRODUCTION_STRUCTURE_TARGET_REQUIRED');
    }
    $devAuthority = null;
    if ($devTransition) {
        $devAuthority = StructureDevTransitionAuthority::preview($schema, $uuid, $limit, $sha);
        if ($executing) {
            $permit = prefixPrivateJson((string) ($options['dev-transition-permit'] ?? ''),
                (string) ($options['expected-dev-transition-permit-sha256'] ?? ''));
            $devAuthority = StructureDevTransitionAuthority::approved($permit, $review, $schema, $uuid, $limit, $sha);
        }
    }
    $config = require dirname(__DIR__).'/config/sif.php';
    if (!in_array($config['env'] ?? null, ['local', 'test', 'development'], true)) {
        throw new RuntimeException('NONPRODUCTION_ENVIRONMENT_REQUIRED');
    }
    if (isset($options['out-private'])) prefixAssertPrivateOutput((string) $options['out-private']);
    $runner = new MigrationRunner(dirname(__DIR__).'/database', $devAuthority);
    if ($holdSchema) (new StructureMigrationPlan($runner))->fromReviewedPlan($sourcePlan);
    $db = ConnectionFactory::make($config);
    // Dedicated new-mode session only; no SQL modes are relaxed or replaced.
    $db->exec("SET SESSION time_zone='+00:00'");
    $result = $holdSchema
        ? ($planning ? $runner->planHistoricalCoexistenceHoldMigration($db,$schema,$uuid)
            : $runner->migrateHistoricalCoexistenceHoldMigration($db,$schema,$uuid,$review,(string)$options['confirm'],true))
        : ($planning ? $runner->planStructurePrefix($db, $path, $sha, $schema, $uuid, $limit)
            : $runner->migrateStructurePrefix($db, $path, $sha, $schema, $uuid, $limit, $review,
                (string) $options['confirm'], true));
    $raw = json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
    if (isset($options['out-private'])) {
        prefixPrivateOutput((string) $options['out-private'], $raw);
        echo json_encode(['ok' => true, 'mode' => $planning ? 'plan' : 'execute',
            'private_output_sha256' => hash('sha256', $raw),
            'selected_count' => $result['selected_count'], 'seeds_executed' => false,
            'full_package_certified_complete' => false], JSON_THROW_ON_ERROR), PHP_EOL;
    } else { echo $raw; }
    exit($planning ? 1 : 0);
} catch (Throwable $exception) {
    $message = $exception->getMessage();
    $code = preg_match('/^[A-Z][A-Z0-9_]+$/D', $message) === 1
        ? $message : 'CANONICAL_STRUCTURE_PREFIX_BLOCKED_REVIEW_PRIVATE_STATE';
    fwrite(STDERR, json_encode(['ok' => false, 'error_code' => $code,
        'application_allowed' => false, 'full_package_certified_complete' => false], JSON_THROW_ON_ERROR).PHP_EOL);
    exit(2);
}
