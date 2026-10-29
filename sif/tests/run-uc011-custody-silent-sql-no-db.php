<?php

declare(strict_types=1);

// UC-011 custody service with real filesystem and PDO fakes.
// Verify failed SQL cannot claim archived bytes. Never writes a database.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\HistoricalInvoiceDocumentCustodyService;

if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }

final class Uc011CustodySilentStmt extends \PDOStatement
{
    public function __construct(private string $sql, private bool $failExecution,
        private bool $hasExistingMetadata = false, private string $sourceHash = '') {}
    public function execute(?array $params = null): bool { return !$this->failExecution; }
    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT,
                          int $cursorOffset = 0): mixed
    {
        return [
            'UUID_FACTURA'=>'11111111-2222-3333-4444-555555555555',
            'ESTAT_FACTURA'=>'HISTORICAL','ESTAT_AEAT'=>'NO_VERIFACTU',
            'NUM_VISIBLE'=>'A2024/123',
        ];
    }
    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (str_contains($this->sql, 'FROM factura_documents')) {
            return $this->hasExistingMetadata ? [[
                'ID'=>1,'UUID_FACTURA'=>'11111111-2222-3333-4444-555555555555',
                'TIPUS'=>'PDF','PATH_FITXER'=>'/legacy/test.pdf',
                'HASH_FITXER'=>$this->sourceHash,'STORAGE_REF'=>'','ESTAT'=>'CREATED',
            ]] : [];
        }
        return [];
    }
}

final class Uc011CustodySilentPdo extends \PDO
{
    private bool $transaction = false;
    public int $rollbacks = 0;
    public function __construct(public string $failSql, public string $failMode,
        public bool $hasExistingMetadata = false, public string $sourceHash = '') {}
    public function beginTransaction(): bool { $this->transaction = true; return true; }
    public function inTransaction(): bool { return $this->transaction; }
    public function rollBack(): bool { $this->transaction = false; $this->rollbacks++; return true; }
    public function commit(): bool { throw new \RuntimeException('UC011_CUSTODY_SILENT_SQL_MUST_NOT_COMMIT'); }
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        if ($this->failMode === 'prepare' && str_contains($query, $this->failSql)) return false;
        return new Uc011CustodySilentStmt(
            $query,
            $this->failMode === 'execute' && str_contains($query, $this->failSql),
            $this->hasExistingMetadata, $this->sourceHash
        );
    }
}
$passed=0; $failed=[];
$cases=[
    ['FROM factura WHERE UUID_FACTURA', 'prepare'],
    ['FROM factura WHERE UUID_FACTURA', 'execute'],
    ['FROM factura_documents', 'prepare'],
    ['FROM factura_documents', 'execute'],
    ['INSERT INTO factura_documents', 'prepare'],
    ['INSERT INTO factura_documents', 'execute'],
    ['UPDATE factura_documents', 'prepare'],
    ['UPDATE factura_documents', 'execute'],
];
foreach ($cases as [$sql,$failMode]) {
    $temp = sys_get_temp_dir().'/uc011_custody_fake_'.bin2hex(random_bytes(6));
    $root=$temp.'/private'; $source=$temp.'/original.pdf';
    mkdir($root,0700,true);
    file_put_contents($source,'%PDF-1.4 synthetic historical evidence');
    $db=new Uc011CustodySilentPdo(
        $sql,$failMode,str_starts_with($sql,'UPDATE factura_documents'),
        hash('sha256','%PDF-1.4 synthetic historical evidence')
    );
    try {
        $service=new HistoricalInvoiceDocumentCustodyService(new TransactionRunner($db),$root);
        try {
            $service->custody('11111111-2222-3333-4444-555555555555','PDF',$source);
            $failed[]=$sql.'/'.$failMode.'/UNEXPECTED_SUCCESS';
        } catch (SifException $exception) {
            if ($exception->getCode()!==503 || $db->rollbacks!==1) {
                $failed[]=$sql.'/'.$failMode.'/WRONG_STATUS_OR_ROLLBACK';
            } else {
                $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(
                    $root,\FilesystemIterator::SKIP_DOTS
                ));
                $leaked=false;
                foreach ($iterator as $item) {
                    if ($item->isFile()) { $leaked=true; break; }
                }
                if ($leaked) $failed[]=$sql.'/'.$failMode.'/LEFT_ARCHIVED_BYTES';
                else { $passed++; echo "[PASS] {$sql} {$failMode}\n"; }
            }
        }
    } catch (\Throwable $error) {
        $failed[]=$sql.'/'.$failMode.'/'.get_class($error);
    } finally {
        $iterator=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(
            $temp,\FilesystemIterator::SKIP_DOTS
        ),\RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $item) { $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname()); }
        @rmdir($temp);
    }
}
echo json_encode([
    'suite'=>'uc011-custody-silent-sql','passed'=>$passed,
    'failed'=>count($failed),'failure_cases'=>$failed,
    'mysql'=>'NOT_EXECUTED','committed_documents'=>0,
], JSON_THROW_ON_ERROR),"\n";
exit($passed===8 && $failed===[] ? 0 : 1);
