<?php
declare(strict_types=1);

require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Repository\DocumentJobRepository;
use Prisma\Sif\Exception\SifException;

function check(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}
final class ScopeStatement extends PDOStatement
{
    public function __construct() {}
    public function execute(?array $params = null): bool { return true; }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0): mixed {return false;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {return [];}
    public function rowCount(): int {return 0;}
    public function fetchColumn(int $column=0): mixed {return 4;}
}
final class ScopeConnection extends PDO
{
    public array $queries=[];
    public function __construct() {}
    public function prepare(string $query,array $options=[]): PDOStatement|false
    {
        $this->queries[]=$query;
        return new ScopeStatement();
    }
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs): PDOStatement|false
    {
        return $this->prepare($query);
    }
}
foreach ([true,false] as $scoped) {
    $jobs = new DocumentJobRepository(transitionalPdfOnly:$scoped);
    $db = new ScopeConnection();
    $jobs->findStaleExhaustedForDocumentRecovery($db,documentType:'PDF');
    $jobs->recoverStaleProcessing($db,documentType:'PDF');
    $jobs->claimNext($db,documentType:'PDF');
    $jobs->findTerminalErrorsWithoutIncident($db,documentType:'PDF');
    check(count($db->queries)===5,'Five independent selectors/recovery statements');
    foreach ($db->queries as $query) {
        check(str_contains($query,'JSON_TYPE(JSON_EXTRACT')===$scoped,'All selectors use the same explicit scope');
        check(str_contains($query,'TIPUS_REGISTRE = \'ALTA\'')===$scoped,'Unique ALTA scope');
    }
    check($jobs->countDeferredTransitionalPdfJobs($db)===($scoped?4:0),'Read-only deferred count');
    if ($scoped) check(str_contains($db->queries[5],'AND NOT (j.DOCUMENT_TYPE'), 'Deferred count is inverse of eligibility');
    $jobs->assertSnapshotInScope(['payload'=>['fiscal_qr_enabled'=>false]]);
    foreach ([[],['fiscal_qr_enabled'=>true],['fiscal_qr_enabled'=>'false'],['fiscal_qr_enabled'=>null],['fiscal_qr_enabled'=>0]] as $payload) {
        $rejected=false;
        try {$jobs->assertSnapshotInScope(['payload'=>$payload]);}
        catch (SifException) {$rejected=true;}
        check($rejected===$scoped,'Only explicit false accepted by scoped custody check');
    }
}
echo "TRANSITIONAL_PDF_QUEUE_SCOPE_OK\n";
