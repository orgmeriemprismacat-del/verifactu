<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DocumentRepository;

// Never connects to a database: any attempt to persist invalid bytes fails.
$db = new class extends PDO {
    public int $prepares = 0;

    public function __construct()
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->prepares;
        throw new RuntimeException('Unexpected persistence in validation-only test');
    }
};

$repo = new DocumentRepository();
$count = 0;
foreach (['PDF', 'XML', 'QR'] as $type) {
    foreach (['CREATED', 'READY', 'ARCHIVED'] as $status) {
        try {
            $repo->registerDocument(
                $db,
                '11111111-1111-4111-8111-111111111111',
                $type,
                'factures/test.' . strtolower($type),
                '',
                $status
            );
            throw new RuntimeException("UC-055 empty {$type}/{$status} was accepted");
        } catch (SifException $error) {
            if ($error->getCode() !== 422 || $error->getMessage() !== 'Document bytes cannot be empty') {
                throw new RuntimeException("Unexpected UC-055 validation for {$type}/{$status}", 0, $error);
            }
            ++$count;
        }
    }
}

if ($db->prepares !== 0) {
    throw new RuntimeException('Empty document reached SQL');
}

echo "UC-055 metadata empty-content guard: {$count}/9 PASS (no database)\n";
