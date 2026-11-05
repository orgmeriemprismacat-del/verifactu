<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\HistoricalInvoiceMigrationRepository;
use Prisma\Sif\Service\HistoricalInvoiceMigrationService;
use Prisma\Sif\Service\HistoricalInvoicePayloadBuilder;
use Prisma\Sif\Service\HistoricalInvoicePrivateInputGuard;
use Prisma\Sif\Service\HistoricalInvoiceMigrationPreflight;
use Prisma\Sif\Service\HistoricalInvoiceCoexistencePermit;
use Prisma\Sif\Service\HistoricalInvoiceCoexistencePermitPreparation;
use Prisma\Sif\Service\HistoricalInvoiceCoexistenceHold;
use Prisma\Sif\Service\HistoricalInvoiceFiniteArchivePermit;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$args = array_slice($argv, 1);
// The preparation route is pure: do not read runtime secrets/configuration or
// instantiate any connection before producing a private, reviewable plan.
if (in_array('--prepare-coexistence-plan', $args, true)) {
    try {
        $summary = (new HistoricalInvoiceCoexistencePermitPreparation())->prepareFromCli($args);
        echo json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
        exit(0);
    } catch (\Throwable) {
        echo json_encode(['ok' => false, 'error_code' => 'UC011_COEXISTENCE_PREPARATION_REJECTED',
            'ready_for_import' => false, 'database_connections' => 0]), PHP_EOL;
        exit(1);
    }
}

$config = require dirname(__DIR__) . '/config/sif.php';

$environment = strtolower(trim((string) ($config['env'] ?? 'local')));
$targetDsn = (string) ($config['db']['dsn'] ?? '');
if (!in_array($environment, ['dev', 'development'], true)
    || preg_match('/(?:^|;)dbname=sif_dev(?:;|$)/i', $targetDsn) !== 1) {
    fwrite(STDERR, "UC011_WRITE_REQUIRES_EXPLICIT_SIF_DEV\n");
    exit(1);
}

$controlModes = array_values(array_filter($args, static fn (string $arg): bool => in_array($arg,
    ['--inspect-coexistence-target','--plan-coexistence-hold','--activate-coexistence-hold'], true)));
if ($controlModes !== []) {
    try {
        $result = coexistenceControl($args, $controlModes, $config);
        echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
        exit(0);
    } catch (\Throwable) {
        echo json_encode(['ok' => false, 'error_code' => 'UC011_COEXISTENCE_CONTROL_REJECTED',
            'ready_for_import' => false,
            'persistent_hold_may_be_active' => in_array('--activate-coexistence-hold', $controlModes, true)]), PHP_EOL;
        exit(1);
    }
}

$confirmation = array_values(array_filter(
    $args, static fn (string $arg): bool => str_starts_with($arg, '--confirm=')
));
if (count($confirmation) !== 1
    || $confirmation[0] !== '--confirm=IMPORT_HISTORICAL_ONLY_TO_SIF_DEV') {
    fwrite(STDERR, "UC011_EXPLICIT_DEV_CONFIRMATION_REQUIRED\n");
    exit(1);
}
$payloadFile = payloadFile($args, 'process');

try {
    $payload = readPayloadFile($payloadFile);
    $permit = coexistencePermit($args);
    $finiteArchivePermit = finiteArchivePermit($args);
    $sifDb = ConnectionFactory::make($config);
    if ((string) $sifDb->query('SELECT DATABASE()')->fetchColumn() !== 'sif_dev') {
        throw SifException::unavailable('UC011_DESTINATION_MUST_BE_SIF_DEV');
    }
    $service = new HistoricalInvoiceMigrationService(
        new TransactionRunner($sifDb),
        new HistoricalInvoicePayloadBuilder(),
        new HistoricalInvoiceMigrationRepository(new UuidGenerator()),
        new HistoricalInvoiceMigrationPreflight($permit),
        finiteArchivePermit: $finiteArchivePermit
    );

    $result = $service->importHistoricalInvoice($payload);
    $result['verifactu_record_created'] = false;
    $result['aeat_queue_created'] = false;

    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(0);
} catch (\Throwable $exception) {
    // Do not echo billing details, private source paths or PDO statements.
    echo json_encode([
        'ok' => false,
        'error_code' => 'UC011_IMPORT_REJECTED',
        'status_code' => $exception instanceof SifException
            && in_array($exception->getCode(), [409, 422, 503], true)
                ? $exception->getCode() : 503,
        'production_authorized' => false,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(1);
}

function payloadFile(array $args, string $script): string
{
    $paths = [];
    foreach ($args as $arg) {
        $arg = (string) $arg;
        if ($arg === '--confirm=IMPORT_HISTORICAL_ONLY_TO_SIF_DEV') {
            continue;
        }
        if (str_starts_with($arg, '--coexistence-permit-file=')
            || str_starts_with($arg, '--coexistence-permit-sha256=')
            || str_starts_with($arg, '--finite-archive-permit-file=')
            || str_starts_with($arg, '--finite-archive-permit-sha256=')) {
            continue;
        }
        if (str_starts_with($arg, '--payload-file=')) {
            $paths[] = trim(substr($arg, strlen('--payload-file=')));
            continue;
        }
        if ($arg !== '' && !str_starts_with($arg, '--')) {
            $paths[] = trim($arg);
            continue;
        }
        usage($script);
    }
    if (count($paths) !== 1 || $paths[0] === '') {
        usage($script);
    }
    return $paths[0];
}

/** Existing UC011 control entrypoint; these modes never import an invoice. */
function coexistenceControl(array $args, array $modes, array $config): array
{
    if (count($modes) !== 1) throw SifException::validation('One historical coexistence control mode is required');
    $mode = $modes[0];
    $options = [];
    foreach ($args as $arg) {
        if ($arg === $mode) continue;
        if ($arg === '--operator-writers-quiesced') {
            if (isset($options['operator-writers-quiesced'])) throw SifException::validation('Duplicate operator attestation');
            $options['operator-writers-quiesced'] = true;
            continue;
        }
        if (preg_match('/^--(output-file|coexistence-permit-file|coexistence-permit-sha256|hold-plan-file|hold-plan-sha256|confirm)=(.+)$/D', $arg, $match) !== 1
            || isset($options[$match[1]])) {
            throw SifException::validation('Unsupported or duplicate historical control argument');
        }
        $options[$match[1]] = $match[2];
    }
    $expected = ['output-file'];
    if ($mode !== '--inspect-coexistence-target') {
        array_push($expected, 'coexistence-permit-file', 'coexistence-permit-sha256');
    }
    if ($mode === '--activate-coexistence-hold') {
        array_push($expected, 'hold-plan-file', 'hold-plan-sha256', 'confirm', 'operator-writers-quiesced');
    }
    $keys = array_keys($options); sort($keys); sort($expected);
    if ($keys !== $expected) throw SifException::validation('Historical control arguments do not match the selected operation');
    $permit = $mode === '--inspect-coexistence-target' ? null : coexistencePermit($args);
    $reviewedPlan = null;
    if ($mode === '--activate-coexistence-hold') {
        if ($options['confirm'] !== HistoricalInvoiceCoexistenceHold::ACTIVATION_CONFIRMATION) {
            throw SifException::validation('Explicit historical hold activation confirmation is required');
        }
        $bytes = HistoricalInvoicePrivateInputGuard::readBytes($options['hold-plan-file'],
            dirname(__DIR__, 2), dirname(__DIR__) . '/public', 1024 * 1024);
        if (preg_match('/^[a-f0-9]{64}$/D', $options['hold-plan-sha256']) !== 1
            || !hash_equals($options['hold-plan-sha256'], hash('sha256', $bytes))) {
            throw SifException::validation('Historical hold plan differs from the externally reviewed bytes');
        }
        $reviewedPlan = json_decode($bytes, true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($reviewedPlan)) throw SifException::validation('Historical hold plan must be an object');
    }
    // Reserve the new private result before opening a connection. An existing
    // report is never overwritten, including on an activation retry.
    $handle = newPrivateControlOutput($options['output-file']);
    try {
        $db = ConnectionFactory::make($config);
        if ((string) $db->query('SELECT DATABASE()')->fetchColumn() !== 'sif_dev') {
            throw SifException::unavailable('UC011_DESTINATION_MUST_BE_SIF_DEV');
        }
        $hold = new HistoricalInvoiceCoexistenceHold();
        $profile = $hold->inspectTarget($db);
        if ($permit !== null) $permit->assertTargetProfile($profile);
        if ($mode === '--inspect-coexistence-target') {
            $result = $profile;
        } elseif ($mode === '--plan-coexistence-hold') {
            $result = $hold->planActivation($db, $permit->holdBinding());
        } else {
            // This is an explicit operator declaration, not a computed proof
            // of workers/network/AEAT quiescence. The DB allocation barrier is
            // qualified independently and the result keeps that distinction.
            $result = $hold->activate($db, $permit->holdBinding(), $reviewedPlan,
                $options['confirm'], $options['operator-writers-quiesced']);
        }
        $bytes = json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        if (fwrite($handle, $bytes) !== strlen($bytes) || !fflush($handle)) {
            throw SifException::unavailable('Historical private control result could not be preserved');
        }
        $preserved = HistoricalInvoicePrivateInputGuard::readBytes($options['output-file'],
            dirname(__DIR__, 2), dirname(__DIR__) . '/public', 1024 * 1024);
        if (!hash_equals(hash('sha256', $bytes), hash('sha256', $preserved))) {
            throw SifException::unavailable('Historical private control result readback differs');
        }
        return ['ok' => true, 'operation' => substr($mode, 2),
            'output_sha256' => hash('sha256', $bytes), 'ready_for_import' => false,
            'invoices_imported' => 0,
            'activation_performed' => $mode === '--activate-coexistence-hold',
            'automatic_release_available' => false,
            'workers_network_AEAT_quiescence_certified' => false];
    } finally {
        fclose($handle);
    }
}

/** Exclusive output under a real private parent; never a symlink or overwrite. */
function newPrivateControlOutput(string $path)
{
    if ($path === '' || $path[0] !== '/' || str_contains($path, "\0")) {
        throw SifException::validation('Private historical control output is required');
    }
    $cursor = '';
    foreach (explode('/', substr($path, 1)) as $part) {
        if ($part === '' || $part === '.' || $part === '..') {
            throw SifException::validation('Private historical control output path is invalid');
        }
        $cursor .= '/' . $part;
        if (is_link($cursor)) throw SifException::validation('Historical control output cannot follow symlinks');
    }
    $parent = realpath(dirname($path));
    $checkout = realpath(dirname(__DIR__, 2));
    $public = realpath(dirname(__DIR__) . '/public');
    if ($parent === false || $checkout === false || !is_dir($parent)
        || file_exists($path) || $parent === $checkout || str_starts_with($parent, $checkout . '/')
        || ($public !== false && ($parent === $public || str_starts_with($parent, $public . '/')))) {
        throw SifException::validation('Historical control output must be new and outside the checkout/public roots');
    }
    $handle = @fopen($path, 'xb');
    if (!is_resource($handle)) throw SifException::unavailable('Historical control output could not be reserved');
    if (!chmod($path, 0600)) {
        fclose($handle);
        throw SifException::unavailable('Historical control output permissions could not be set');
    }
    return $handle;
}

/** Optional C43 capability; default historical preflight remains unchanged. */
function coexistencePermit(array $args): ?HistoricalInvoiceCoexistencePermit
{
    $path = $digest = null;
    foreach ($args as $arg) {
        if (str_starts_with($arg, '--coexistence-permit-file=')) {
            if ($path !== null) throw SifException::validation('Duplicate historical coexistence permit');
            $path = substr($arg, strlen('--coexistence-permit-file='));
        } elseif (str_starts_with($arg, '--coexistence-permit-sha256=')) {
            if ($digest !== null) throw SifException::validation('Duplicate historical coexistence digest');
            $digest = substr($arg, strlen('--coexistence-permit-sha256='));
        }
    }
    if ($path === null && $digest === null) return null;
    if ($path === null || $digest === null) {
        throw SifException::validation('Historical coexistence requires private bytes and an external digest');
    }
    $bytes = HistoricalInvoicePrivateInputGuard::readBytes(
        $path, dirname(__DIR__, 2), dirname(__DIR__) . '/public', 1024 * 1024
    );
    return HistoricalInvoiceCoexistencePermit::fromJson($bytes, $digest);
}

/** Optional exact documentary cohort; no alternative writer or destination. */
function finiteArchivePermit(array $args): ?HistoricalInvoiceFiniteArchivePermit
{
    $path = $digest = null;
    foreach ($args as $arg) {
        if (str_starts_with($arg, '--finite-archive-permit-file=')) {
            if ($path !== null) throw SifException::validation('Duplicate finite historical archive permit');
            $path = substr($arg, strlen('--finite-archive-permit-file='));
        } elseif (str_starts_with($arg, '--finite-archive-permit-sha256=')) {
            if ($digest !== null) throw SifException::validation('Duplicate finite historical archive digest');
            $digest = substr($arg, strlen('--finite-archive-permit-sha256='));
        }
    }
    if ($path === null && $digest === null) return null;
    if ($path === null || $digest === null) {
        throw SifException::validation('Finite historical archive requires private bytes and an external digest');
    }
    $bytes = HistoricalInvoicePrivateInputGuard::readBytes(
        $path, dirname(__DIR__, 2), dirname(__DIR__) . '/public', 65536
    );
    return HistoricalInvoiceFiniteArchivePermit::fromJson($bytes, $digest);
}

function readPayloadFile(string $payloadFile): array
{
    try {
        $json = HistoricalInvoicePrivateInputGuard::readBytes(
            $payloadFile, dirname(__DIR__, 2), dirname(__DIR__) . '/public'
        );
    } catch (\InvalidArgumentException) {
        throw SifException::validation('UC011_PRIVATE_PAYLOAD_REQUIRED');
    }
    $payload = json_decode($json, true);
    if (!is_array($payload) || array_is_list($payload)) {
        throw SifException::validation('Invalid historical invoice migration payload JSON');
    }

    return $payload;
}

function usage(string $script): never
{
    fwrite(
        STDERR,
        "Usage: php sif/scripts/{$script}-historical-invoice-migration.php --payload-file=/private/payload.json --confirm=IMPORT_HISTORICAL_ONLY_TO_SIF_DEV [--coexistence-permit-file=/private/permit.json --coexistence-permit-sha256=SHA256] [--finite-archive-permit-file=/private/finite.json --finite-archive-permit-sha256=SHA256]\n"
        . "Preparation without configuration/DB: --prepare-coexistence-plan --ordinary-report-file=FILE --ordinary-report-sha256=SHA256 --rectification-manifest-file=FILE --rectification-manifest-sha256=SHA256 --output-dir=PRIVATE_DIRECTORY\n"
        . "Controlled target profile: --inspect-coexistence-target --output-file=NEW_PRIVATE_FILE\n"
        . "Read-only hold plan: --plan-coexistence-hold --coexistence-permit-file=FILE --coexistence-permit-sha256=SHA256 --output-file=NEW_PRIVATE_FILE\n"
        . "Explicit hold activation: --activate-coexistence-hold --coexistence-permit-file=FILE --coexistence-permit-sha256=SHA256 --hold-plan-file=FILE --hold-plan-sha256=SHA256 --confirm=ACTIVATE_REVIEWED_HISTORICAL_COEXISTENCE_HOLD --operator-writers-quiesced --output-file=NEW_PRIVATE_FILE\n"
    );
    exit(1);
}
