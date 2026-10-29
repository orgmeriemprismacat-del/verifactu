<?php

declare(strict_types=1);

// UC-011 custody boundary: real repository refuses unverified ARCHIVED
// metadata before the first SQL. No MySQL or filesystem writes.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\HistoricalInvoiceMigrationRepository;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

final class Uc011NoDocumentWritePdo extends \PDO
{
    public int $prepares = 0;
    public function __construct() {}
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->prepares++;
        throw new \RuntimeException('FISCAL_SQL_SHOULD_NOT_RUN_FOR_UNVERIFIED_DOCUMENT');
    }
}

$repo = new HistoricalInvoiceMigrationRepository(new UuidGenerator());
$passed = 0;
$failed = 0;
$check = static function (string $label, array $value) use (&$passed, &$failed, $repo): void {
    $db = new Uc011NoDocumentWritePdo();
    try {
        $repo->importHistoricalInvoice($db, [
            'document' => $value,
            'idempotency_key' => 'HISTORIC|DOCUMENT-PROOF-REJECTION',
        ]);
        $failed++;
        echo "[FAIL] {$label}: invalid document was accepted\n";
    } catch (SifException $exception) {
        if ($exception->getCode() === 422 && $db->prepares === 0) {
            $passed++;
            echo "[PASS] {$label}\n";
        } else {
            $failed++;
            echo "[FAIL] {$label}: wrong error or SQL already attempted\n";
        }
    } catch (\Throwable $exception) {
        $failed++;
        echo "[FAIL] {$label}: unexpected exception\n";
    }
};

foreach ([
    'metadata-only-pdf' => ['type'=>'PDF','path'=>'/private/missing.pdf',
        'hash'=>str_repeat('a',64),'status'=>'ARCHIVED'],
    'metadata-only-xml' => ['type'=>'XML','path'=>'/private/missing.xml',
        'hash'=>str_repeat('b',64),'status'=>'ARCHIVED'],
    'metadata-with-fake-signed-hash' => ['type'=>'PDF','path'=>'/private/missing.pdf',
        'hash'=>hash('sha256','NOT_REAL_PDF'),'status'=>'ARCHIVED'],
    'metadata-created-instead-of-archived' => ['type'=>'PDF','path'=>'/private/missing.pdf',
        'hash'=>str_repeat('c',64),'status'=>'CREATED'],
    'metadata-empty' => [],
    'metadata-versioned' => ['type'=>'PDF','path'=>'/historic/missing.pdf',
        'hash'=>str_repeat('d',64),'status'=>'ARCHIVED','document_version'=>'1'],
] as $case => $meta) {
    $check($case, $meta);
}

echo json_encode([
    'suite'=>'uc011-document-custody-boundary',
    'passed'=>$passed,'failed'=>$failed,
    'real_mysql'=>'NOT_EXECUTED','fiscal_writes'=>0,
],JSON_THROW_ON_ERROR),"\n";
exit($passed===6 && $failed===0 ? 0 : 1);
