<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\HistoricalInvoiceMigrationRepository;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\HistoricalInvoiceMigrationService;
use Prisma\Sif\Service\HistoricalInvoicePayloadBuilderFactory;
use Prisma\Sif\Service\HistoricalInvoicePreflightEvidenceVerifier;
use Prisma\Sif\Service\HistoricalInvoiceProductionGate;
use Prisma\Sif\Service\InternalApiAuthenticator;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$environment = strtolower(trim((string) ($config['env'] ?? 'local')));
$options = migrationOptions(array_slice($argv, 1));

try {
    [$rawPayload, $payload] = readPayloadEnvelope($options['payload_file']);
    $sifDb = ConnectionFactory::make($config);

    $productionAuthorized = false;
    $productionContext = null;

    if (in_array($environment, ['prod', 'production'], true)) {
        $migrationConfig = (array) ($config['historical_invoice_migration'] ?? []);
        $batchId = trim((string) ($options['batch_id'] ?? ''));
        if ($batchId === '') {
            throw SifException::validation(
                'Production historical migration requires --batch-id'
            );
        }

        $signedPath = trim((string) ($migrationConfig['signed_path'] ?? ''));
        if ($signedPath === '') {
            throw new \RuntimeException(
                'Historical migration signed path is not configured'
            );
        }

        $authenticator = new InternalApiAuthenticator(
            $sifDb,
            new InternalApiRequestRepository(),
            (string) ($config['internal_api']['key_id'] ?? ''),
            (string) ($config['internal_api']['secret'] ?? ''),
            (int) ($config['internal_api']['max_clock_skew_seconds'] ?? 300)
        );

        $actor = $authenticator->authenticate([
            'HTTP_X_SIF_KEY_ID' => $options['auth_key_id'] ?? '',
            'HTTP_X_SIF_TIMESTAMP' => $options['auth_timestamp'] ?? '',
            'HTTP_X_SIF_REQUEST_ID' => $options['auth_request_id'] ?? '',
            'HTTP_X_SIF_ACTOR_ID' => $options['auth_actor_id'] ?? '',
            'HTTP_X_SIF_ACTOR_ROLES' => $options['auth_roles'] ?? '',
            'HTTP_X_SIF_SIGNATURE' => $options['auth_signature'] ?? '',
        ], $rawPayload, 'POST', $signedPath);

        $allowedRoles = normalizeRoles(
            (array) ($migrationConfig['production_roles'] ?? [])
        );
        $actorRoles = normalizeRoles((array) ($actor['roles'] ?? []));
        $authorizedRoles = array_values(array_intersect($actorRoles, $allowedRoles));
        if ($authorizedRoles === []) {
            throw SifException::forbidden(
                'Actor is not authorized for production historical migration'
            );
        }
        sort($authorizedRoles, SORT_STRING);
        $actorRole = $authorizedRoles[0];

        $issuerNif = strtoupper(trim((string) ($migrationConfig['issuer_nif'] ?? '')));
        $payloadHash = hash('sha256', $rawPayload);
        $preflightEvidenceFile = trim((string) ($options['preflight_evidence_file'] ?? ''));
        if ($preflightEvidenceFile === '') {
            throw SifException::validation(
                'Production historical migration requires --preflight-evidence-file'
            );
        }

        $preflightEvidence = (new HistoricalInvoicePreflightEvidenceVerifier())
            ->verify($preflightEvidenceFile, $payloadHash);

        HistoricalInvoiceProductionGate::fromConfig($config, 'production')
            ->assertProductionAllowed(
                $batchId,
                $payloadHash,
                (string) $preflightEvidence['evidence_hash'],
                $issuerNif,
                $actorRole
            );

        $payload['actor_type'] = 'HUMAN';
        $payload['actor_id'] = (string) $actor['actor_id'];
        $payload['actor_role'] = $actorRole;
        $payload['request_id'] = (string) $actor['request_id'];
        $payload['correlation_id'] = mb_substr(
            'UC011|' . $batchId,
            0,
            120,
            'UTF-8'
        );
        $payload['created_by'] = (string) $actor['actor_id'];

        $productionAuthorized = true;
        $productionContext = [
            'batch_id' => $batchId,
            'payload_hash' => $payloadHash,
            'preflight_evidence_hash' => (string) $preflightEvidence['evidence_hash'],
            'actor_id' => (string) $actor['actor_id'],
            'actor_role' => $actorRole,
            'request_id' => (string) $actor['request_id'],
        ];
    }

    $service = new HistoricalInvoiceMigrationService(
        new TransactionRunner($sifDb),
        HistoricalInvoicePayloadBuilderFactory::fromConfig($config),
        new HistoricalInvoiceMigrationRepository(new UuidGenerator())
    );

    $result = $service->importHistoricalInvoice($payload);
    $result['verifactu_record_created'] = false;
    $result['aeat_queue_created'] = false;
    $result['production_authorized'] = $productionAuthorized;

    if ($productionContext !== null) {
        $result['production_context'] = $productionContext;
    }

    echo json_encode(
        $result,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    ), PHP_EOL;
    exit(0);
} catch (\Throwable $exception) {
    echo json_encode([
        'ok' => false,
        'production_authorized' => false,
        'error' => $exception->getMessage(),
        'code' => $exception->getCode(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(1);
}

function migrationOptions(array $args): array
{
    $options = [
        'payload_file' => null,
        'batch_id' => null,
        'auth_key_id' => null,
        'auth_timestamp' => null,
        'auth_request_id' => null,
        'auth_actor_id' => null,
        'auth_roles' => null,
        'auth_signature' => null,
        'preflight_evidence_file' => null,
    ];

    foreach ($args as $arg) {
        $arg = (string) $arg;
        $map = [
            '--payload-file=' => 'payload_file',
            '--batch-id=' => 'batch_id',
            '--auth-key-id=' => 'auth_key_id',
            '--auth-timestamp=' => 'auth_timestamp',
            '--auth-request-id=' => 'auth_request_id',
            '--auth-actor-id=' => 'auth_actor_id',
            '--auth-roles=' => 'auth_roles',
            '--auth-signature=' => 'auth_signature',
            '--preflight-evidence-file=' => 'preflight_evidence_file',
        ];

        $matched = false;
        foreach ($map as $prefix => $key) {
            if (!str_starts_with($arg, $prefix)) {
                continue;
            }
            $options[$key] = trim(substr($arg, strlen($prefix)));
            $matched = true;
            break;
        }

        if (!$matched && !str_starts_with($arg, '--') && $options['payload_file'] === null) {
            $options['payload_file'] = trim($arg);
        }
    }

    if (!is_string($options['payload_file']) || $options['payload_file'] === '') {
        usage();
    }

    return $options;
}

function readPayloadEnvelope(string $payloadFile): array
{
    $json = file_get_contents($payloadFile);
    if ($json === false) {
        throw SifException::validation(
            'Could not read historical invoice migration payload file'
        );
    }

    $payload = json_decode($json, true);
    if (!is_array($payload)) {
        throw SifException::validation(
            'Invalid historical invoice migration payload JSON'
        );
    }

    return [$json, $payload];
}

function normalizeRoles(array $roles): array
{
    $normalized = [];
    foreach ($roles as $role) {
        $role = strtoupper(trim((string) $role));
        if ($role !== '') {
            $normalized[$role] = true;
        }
    }

    return array_keys($normalized);
}

function usage(): never
{
    fwrite(
        STDERR,
        "Usage: php sif/scripts/process-historical-invoice-migration.php "
        . "--payload-file=payload.json [--batch-id=...] [--preflight-evidence-file=preflight.json] "
        . "[--auth-key-id=... --auth-timestamp=... --auth-request-id=... "
        . "--auth-actor-id=... --auth-roles=... --auth-signature=...]\n"
    );
    exit(1);
}
