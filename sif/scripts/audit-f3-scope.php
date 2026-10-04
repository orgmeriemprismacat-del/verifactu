<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\InvoiceTypeCoverageAuditService;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    $db = ConnectionFactory::make($config);

    $audit = (new InvoiceTypeCoverageAuditService())->audit($db);
    $audit['environment'] = (string) ($config['env'] ?? 'unknown');
    $audit['database'] = (string) $db->query('SELECT DATABASE()')->fetchColumn();
    $audit['generated_at_utc'] = gmdate('c');
    $audit['decision'] = 'DEC-AEAT-F3-2026-10-04';

    echo json_encode(
        $audit,
        JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
    ), PHP_EOL;

    exit($audit['f3_absent'] ? 0 : 2);
} catch (\Throwable $exception) {
    echo json_encode([
        'scope' => 'SIF_FACTURA_TABLE',
        'audit_ok' => false,
        'error' => 'F3_SCOPE_AUDIT_FAILED',
    ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), PHP_EOL;
    exit(1);
}
