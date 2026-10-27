<?php

declare(strict_types=1);

/**
 * UC-049 restricted, private CLI. A dry-run preview, NEVER a mail sender.
 * Example, only in isolated DEV:
 *   SIF_UC049_INSPECTOR_ENABLED=1 php sif/scripts/inspect-uc049-invoice-email.php \
 *     --document-id=123 --actor-id=operator-qa --actor-role=FACTURACIO
 * The asserted CLI actor is an audit label, NOT proof of a user session.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

$env = strtolower(trim((string) getenv('SIF_ENV')));
if (!in_array($env, ['development', 'test'], true)
    || getenv('SIF_UC049_INSPECTOR_ENABLED') !== '1'
) {
    fwrite(STDERR, "UC049_INSPECTOR_DISABLED\n");
    exit(2);
}

$arguments = [];
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--(document-id|actor-id|actor-role)=(.+)$/D', $arg, $m) !== 1
        || isset($arguments[$m[1]])
    ) {
        fwrite(STDERR, "UC049_INSPECTOR_INVALID_ARGUMENTS\n");
        exit(2);
    }
    $arguments[$m[1]] = $m[2];
}
if (count($arguments) !== 3
    || preg_match('/^[1-9][0-9]{0,9}$/D', $arguments['document-id'] ?? '') !== 1
    || (int) $arguments['document-id'] > 2147483647
    || preg_match('/^[A-Za-z0-9._@:-]{1,120}$/D', $arguments['actor-id'] ?? '') !== 1
    || preg_match('/^[A-Za-z0-9_:-]{1,80}$/D', $arguments['actor-role'] ?? '') !== 1
) {
    fwrite(STDERR, "UC049_INSPECTOR_INVALID_ARGUMENTS\n");
    exit(2);
}

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Repository\DocumentAccessRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Service\InternalInvoiceScopeResolver;
use Prisma\Sif\Service\PrivateDocumentStore;
use Prisma\Sif\Service\Uc049InvoiceEmailPreflight;
use Prisma\Sif\Service\Uc049InvoiceMailInspectionService;

try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    if (strtolower((string) ($config['env'] ?? '')) !== $env) {
        throw new RuntimeException('UC049 config environment does not match');
    }
    $readRoles = $config['invoice_query']['full_read_roles'] ?? [];
    if (!is_array($readRoles) || $readRoles === []) {
        throw new RuntimeException('UC049 no full-read role configured');
    }
    // Shell access + configured full-read role are an operator-controlled QA
    // boundary, not authenticated HTTP identity or recipient authorization.
    $actor = (new InternalInvoiceScopeResolver($readRoles))->resolve([
        'actor_id' => $arguments['actor-id'],
        'roles' => [$arguments['actor-role']],
        'source_channel' => 'UC049_PRIVATE_QA_CLI',
    ]);
    $db = ConnectionFactory::make($config);
    $root = (string) ($config['documents']['root'] ?? '');
    $store = new PrivateDocumentStore($root, 20971520);
    $inspection = new Uc049InvoiceMailInspectionService(
        $db,
        new DocumentAccessRepository(),
        new InvoiceReadRepository(),
        $store,
        new Uc049InvoiceEmailPreflight()
    );
    $review = $inspection->inspect($actor, (int) $arguments['document-id']);
    // Do not print document UUID, email or hash, signed URL, actor data, bytes,
    // secrets or fiscal payload. This CLI NEVER claims recipient permission.
    echo json_encode([
        'ok' => true,
        'kind' => $review['kind'],
        'status' => $review['status'],
        'relation_scope' => $review['relation_scope'],
        'reason' => $review['reason'],
        'document_integrity_verified' => $review['document_integrity_verified'],
        'recipient_authorization' => $review['recipient_authorization'],
        'send_allowed' => false,
        'outbox_queued' => false,
    ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
} catch (Throwable $error) {
    fwrite(STDERR, "UC049_INSPECTION_FAILED\n");
    exit(1);
}
