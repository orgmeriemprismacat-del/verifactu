<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\HistoricalInvoiceCustodyProductionGate;
use Prisma\Sif\Service\HistoricalInvoiceDocumentCustodyService;
use Prisma\Sif\Service\InternalApiAuthenticator;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$environment = strtolower(trim((string) ($config['env'] ?? 'local')));
$args = custodyOptions(array_slice($argv, 1));

foreach (['uuid', 'type', 'source_file'] as $required) {
    if (trim((string) ($args[$required] ?? '')) === '') {
        fwrite(STDERR, "Missing required --" . str_replace('_', '-', $required) . ".\n");
        exit(1);
    }
}

if (!in_array($environment, ['prod', 'production'], true)
    && trim((string) ($args['actor_id'] ?? '')) === ''
) {
    fwrite(STDERR, "Missing required --actor-id.\n");
    exit(1);
}

try {
    $db = ConnectionFactory::make($config);
    $documentRoot = trim((string) ($config['documents']['root'] ?? ''));
    if ($documentRoot === '') {
        throw new \RuntimeException(
            'SIF_DOCUMENT_ROOT is required for historical custody'
        );
    }

    $context = [
        'actor_type' => 'HUMAN',
        'actor_id' => (string) ($args['actor_id'] ?? ''),
        'actor_role' => 'MIGRATION_OPERATOR',
        'request_id' => $args['correlation_id'] ?: null,
        'correlation_id' => $args['correlation_id'] ?: null,
    ];
    $productionAuthorized = false;
    $productionContext = null;

    if (in_array($environment, ['prod', 'production'], true)) {
        $migrationConfig = (array) ($config['historical_invoice_migration'] ?? []);
        $batchId = trim((string) ($args['batch_id'] ?? ''));
        if ($batchId === '') {
            throw SifException::validation(
                'Production historical custody requires --batch-id'
            );
        }

        $sourceFile = (string) $args['source_file'];
        if (is_link($sourceFile)) {
            throw SifException::validation(
                'Production historical custody source must not be a symlink'
            );
        }
        $realSource = realpath($sourceFile);
        $maxDocumentBytes = (int) ($config['documents']['max_bytes'] ?? 20971520);
        $sourceSize = $realSource === false ? false : filesize($realSource);
        if ($realSource === false
            || !is_file($realSource)
            || !is_readable($realSource)
            || $sourceSize === false
            || $sourceSize < 1
            || $sourceSize > $maxDocumentBytes
        ) {
            throw SifException::validation(
                'Production historical custody source size or path is invalid'
            );
        }

        $rawDocument = file_get_contents($realSource);
        if (!is_string($rawDocument) || strlen($rawDocument) !== (int) $sourceSize) {
            throw SifException::unavailable(
                'Historical custody source bytes are unavailable or changed while reading'
            );
        }
        $documentHash = hash('sha256', $rawDocument);
        // From this point onward use the resolved path. The service also
        // re-hashes the bytes against expected_document_hash before copying.
        $args['source_file'] = $realSource;

        $signedPath = trim((string) ($migrationConfig['custody_signed_path'] ?? ''));
        if ($signedPath === '') {
            throw new \RuntimeException(
                'Historical custody signed path is not configured'
            );
        }

        $authenticator = new InternalApiAuthenticator(
            $db,
            new InternalApiRequestRepository(),
            (string) ($config['internal_api']['key_id'] ?? ''),
            (string) ($config['internal_api']['secret'] ?? ''),
            (int) ($config['internal_api']['max_clock_skew_seconds'] ?? 300)
        );

        $actor = $authenticator->authenticate([
            'HTTP_X_SIF_KEY_ID' => $args['auth_key_id'] ?? '',
            'HTTP_X_SIF_TIMESTAMP' => $args['auth_timestamp'] ?? '',
            'HTTP_X_SIF_REQUEST_ID' => $args['auth_request_id'] ?? '',
            'HTTP_X_SIF_ACTOR_ID' => $args['auth_actor_id'] ?? '',
            'HTTP_X_SIF_ACTOR_ROLES' => $args['auth_roles'] ?? '',
            'HTTP_X_SIF_SIGNATURE' => $args['auth_signature'] ?? '',
        ], $rawDocument, 'POST', $signedPath);

        $allowedRoles = normalizeRoles(
            (array) ($migrationConfig['custody_roles'] ?? [])
        );
        $actorRoles = normalizeRoles((array) ($actor['roles'] ?? []));
        $authorizedRoles = array_values(array_intersect($actorRoles, $allowedRoles));
        if ($authorizedRoles === []) {
            throw SifException::forbidden(
                'Actor is not authorized for production historical document custody'
            );
        }
        sort($authorizedRoles, SORT_STRING);
        $actorRole = $authorizedRoles[0];

        $issuerNif = strtoupper(trim((string) ($migrationConfig['issuer_nif'] ?? '')));
        HistoricalInvoiceCustodyProductionGate::fromConfig($config, 'production')
            ->assertProductionAllowed(
                $batchId,
                (string) $args['uuid'],
                (string) $args['type'],
                $documentHash,
                $issuerNif,
                $actorRole
            );

        $context = [
            'actor_type' => 'HUMAN',
            'actor_id' => (string) $actor['actor_id'],
            'actor_role' => $actorRole,
            'request_id' => (string) $actor['request_id'],
            'correlation_id' => mb_substr(
                'UC011-CUSTODY|' . $batchId . '|' . (string) $args['uuid'],
                0,
                120,
                'UTF-8'
            ),
            'expected_issuer_nif' => $issuerNif,
            'expected_document_hash' => $documentHash,
            'expected_document_hash' => $documentHash,
        ];

        $productionAuthorized = true;
        $productionContext = [
            'batch_id' => $batchId,
            'uuid_factura' => strtolower(trim((string) $args['uuid'])),
            'document_type' => strtoupper(trim((string) $args['type'])),
            'document_hash' => $documentHash,
            'actor_id' => (string) $actor['actor_id'],
            'actor_role' => $actorRole,
            'request_id' => (string) $actor['request_id'],
        ];
    }

    $service = new HistoricalInvoiceDocumentCustodyService(
        new TransactionRunner($db),
        $documentRoot,
        (int) ($config['documents']['max_bytes'] ?? 20971520)
    );
    $result = $service->custody(
        (string) $args['uuid'],
        (string) $args['type'],
        (string) $args['source_file'],
        $context
    );
    $result['environment'] = (string) ($config['env'] ?? 'local');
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

function custodyOptions(array $arguments): array
{
    $args = [
        'uuid' => null,
        'type' => null,
        'source_file' => null,
        'actor_id' => null,
        'correlation_id' => null,
        'batch_id' => null,
        'auth_key_id' => null,
        'auth_timestamp' => null,
        'auth_request_id' => null,
        'auth_actor_id' => null,
        'auth_roles' => null,
        'auth_signature' => null,
    ];

    $map = [
        '--uuid=' => 'uuid',
        '--type=' => 'type',
        '--source-file=' => 'source_file',
        '--actor-id=' => 'actor_id',
        '--correlation-id=' => 'correlation_id',
        '--batch-id=' => 'batch_id',
        '--auth-key-id=' => 'auth_key_id',
        '--auth-timestamp=' => 'auth_timestamp',
        '--auth-request-id=' => 'auth_request_id',
        '--auth-actor-id=' => 'auth_actor_id',
        '--auth-roles=' => 'auth_roles',
        '--auth-signature=' => 'auth_signature',
    ];

    foreach ($arguments as $arg) {
        $arg = (string) $arg;
        foreach ($map as $prefix => $key) {
            if (str_starts_with($arg, $prefix)) {
                $args[$key] = trim(substr($arg, strlen($prefix)));
                break;
            }
        }
    }

    return $args;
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
