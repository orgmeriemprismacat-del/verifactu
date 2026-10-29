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

$validDb = new class extends PDO {
    public int $prepares = 0;
    public ?array $lastParams = null;

    public function __construct()
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->prepares;
        return new class($this) extends PDOStatement {
            public function __construct(private PDO $db)
            {
            }

            public function execute(?array $params = null): bool
            {
                $this->db->lastParams = $params;
                return true;
            }
        };
    }

    public function lastInsertId(?string $name = null): string|false
    {
        return '7';
    }
};

$bytes = '%PDF-1.4 sample\n%%EOF';
$result = $repo->registerDocument(
    $validDb,
    '11111111-1111-4111-8111-111111111111',
    'PDF',
    'factures/test.pdf',
    $bytes,
    'READY'
);
$hash = hash('sha256', $bytes);
if ($validDb->prepares !== 1
    || $validDb->lastParams !== [
        '11111111-1111-4111-8111-111111111111', 'PDF', 'factures/test.pdf', $hash, 'READY',
    ]
    || $result['hash'] !== $hash
    || $result['document_id'] !== 7
    || $result['status'] !== 'READY') {
    throw new RuntimeException('Valid document metadata registration regressed');
}
++$count;

// A non-throwing PDO driver must never produce a false READY when SQL fails.
foreach (['prepare_false', 'execute_false', 'insert_id_false', 'insert_id_zero', 'insert_id_overflow'] as $mode) {
    $failingDb = new class($mode) extends PDO {
        public int $prepares = 0;
        public int $executes = 0;

        public function __construct(private string $mode)
        {
        }

        public function failureMode(): string
        {
            return $this->mode;
        }

        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            ++$this->prepares;
            if ($this->mode === 'prepare_false') {
                return false;
            }

            return new class($this) extends PDOStatement {
                public function __construct(private PDO $db)
                {
                }

                public function execute(?array $params = null): bool
                {
                    ++$this->db->executes;
                    return $this->db->failureMode() !== 'execute_false';
                }
            };
        }

        public function lastInsertId(?string $name = null): string|false
        {
            return match ($this->mode) {
                'insert_id_false' => false,
                'insert_id_zero' => '0',
                'insert_id_overflow' => '9223372036854775808',
                default => '123',
            };
        }
    };

    try {
        $repo->registerDocument(
            $failingDb,
            '11111111-1111-4111-8111-111111111111',
            'PDF',
            'factures/test.pdf',
            $bytes,
            'READY'
        );
        throw new RuntimeException("UC-055 {$mode} falsely reported document READY");
    } catch (SifException $error) {
        $expected = in_array($mode, ['prepare_false', 'execute_false'], true)
            ? 'Document metadata could not be persisted'
            : 'Document metadata insert id is invalid';
        if ($error->getCode() !== 503 || $error->getMessage() !== $expected) {
            throw new RuntimeException("Unexpected failure for UC-055 {$mode}", 0, $error);
        }
    }

    if ($failingDb->prepares !== 1
        || $failingDb->executes !== ($mode === 'prepare_false' ? 0 : 1)) {
        throw new RuntimeException("UC-055 {$mode} SQL simulation was not exercised as expected");
    }
    ++$count;
}

echo "UC-055 document metadata boundary: {$count}/15 PASS (no database)\n";
