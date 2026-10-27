<?php

declare(strict_types=1);

// TEST-ONLY three-PR source composition. Real UC078 policy, UC080 document
// service, audit repository and private reader; simulated PDO, no real DB.
if (PHP_SAPI !== 'cli') { exit(2); }
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DocumentAccessRepository;
use Prisma\Sif\Repository\FiscalDocumentAccessRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Service\InvoiceDocumentAccessService;
use Prisma\Sif\Service\PrivateDocumentStore;
use Prisma\Sif\Service\ResolvedDocumentAuthorizationPolicy;

final class ComposePdo extends PDO
{
    public array $document = [], $invoice = [], $audits = [];
    public bool $tx = false, $implicit = false, $failPrepare = false, $failExecute = false;
    public bool $failDocumentPrepare = false, $failDocumentExecute = false;
    public int $errorMode = PDO::ERRMODE_EXCEPTION;
    public function __construct() {}
    public function inTransaction(): bool { return $this->tx; }
    public function getAttribute(int $attribute): mixed
    {
        if ($attribute === PDO::ATTR_ERRMODE) return $this->errorMode;
        throw new RuntimeException('Unexpected synthetic PDO attribute');
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->failPrepare && str_contains($query, 'INSERT INTO fiscal_document_access')) return false;
        if ($this->failDocumentPrepare && str_contains($query, 'FROM factura_documents')) return false;
        return new ComposeStatement($this, $query);
    }
}
final class ComposeStatement extends PDOStatement
{
    public function __construct(private ComposePdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        if ($this->db->failDocumentExecute && str_contains($this->sql, 'FROM factura_documents')) return false;
        if (str_contains($this->sql, 'INSERT INTO fiscal_document_access')) {
            if ($this->db->failExecute) return false;
            if ($this->db->implicit) $this->db->tx = true;
            $this->db->audits[] = [$params[4], $params[12]];
        }
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (str_contains($this->sql, 'FROM factura_documents')) return $this->db->document ?: false;
        if (str_contains($this->sql, 'FROM factura WHERE')) return $this->db->invoice ?: false;
        return false;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return []; }
}
$passed = 0;
$check = static function (bool $ok, string $name) use (&$passed): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $name);
    $passed++;
    echo 'PASS ' . $name . "\n";
};
$reject = static function (callable $run, int $status, string $name) use ($check): void {
    try { $run(); } catch (SifException $e) {
        $check($e->getCode() === $status, $name);
        return;
    }
    throw new RuntimeException('FAIL expected status ' . $status . ': ' . $name);
};
$failedAudit = static function (callable $run, string $name) use ($check): void {
    try { $run(); } catch (RuntimeException $e) {
        $check(str_contains($e->getMessage(), 'Document access audit persistence failed'), $name);
        return;
    }
    throw new RuntimeException('FAIL expected audit failure: ' . $name);
};
$uuid = '8c2e0c4a-0478-4f3a-afe1-ef078f1a9bcd';
$root = sys_get_temp_dir() . '/uc078-080-composed-' . bin2hex(random_bytes(8));
if (!mkdir($root, 0700)) throw new RuntimeException('Cannot create fixture');
$bytes = "%PDF-1.4\nSynthetic composer fixture\n%%EOF\n";
file_put_contents($root . '/invoice.pdf', $bytes);
$db = new ComposePdo();
$db->invoice = ['UUID_FACTURA' => $uuid, 'NUM_VISIBLE' => 'SYNTHETIC'];
$db->document = ['ID'=>8, 'UUID_FACTURA'=>$uuid, 'TIPUS'=>'PDF', 'ESTAT'=>'READY',
    'PATH_FITXER'=>'invoice.pdf', 'STORAGE_REF'=>'', 'HASH_FITXER'=>hash('sha256',$bytes)];
$service = new InvoiceDocumentAccessService($db, new DocumentAccessRepository(),
    new InvoiceReadRepository(), new ResolvedDocumentAuthorizationPolicy(),
    new PrivateDocumentStore($root,1024), new FiscalDocumentAccessRepository(new UuidGenerator()));
$actor = ['actor_id'=>'synthetic', 'roles'=>['FACTURACIO'], 'invoice_scope_role'=>'FACTURACIO',
    'invoice_scope'=>['invoices'=>[$uuid=>'FULL']]];
$last = static fn () => end($db->audits);
try {
    $check($service->download($actor,8)['bytes']===$bytes, 'READY PDF exact verified bytes');
    $check($last()[0]==='ALLOWED' && $last()[1]==='OK', 'success audit written');
    $db->document['ESTAT']='ARCHIVED';
    $check($service->download($actor,8)['bytes']===$bytes, 'ARCHIVED PDF readable');
    $db->document['ESTAT']='READY';
    foreach (['XML','QR','BIN',''] as $type) {
        $db->document['TIPUS']=$type;
        $reject(fn()=>$service->download($actor,8),403,'format denied '.($type?:'empty'));
    }
    $db->document['TIPUS']='PDF';
    $db->document['ESTAT']='CREATED';
    $reject(fn()=>$service->download($actor,8),503,'CREATED not readable');
    $db->document['ESTAT']='READY';
    $minimal=$actor;
    $minimal['invoice_scope']=['invoices'=>[strtoupper($uuid)=>'MINIMAL'],'all'=>true,'projection'=>'FULL'];
    $reject(fn()=>$service->download($minimal,8),403,'uppercase MINIMAL blocks global FULL');
    $ambiguous=$actor;
    $ambiguous['invoice_scope']=['invoices'=>[$uuid=>'FULL',strtoupper($uuid)=>'MINIMAL']];
    $reject(fn()=>$service->download($ambiguous,8),403,'case collision blocks FULL');
    $db->document['HASH_FITXER']=str_repeat('0',64);
    $reject(fn()=>$service->download($actor,8),409,'tampered hash denied');
    $db->document['HASH_FITXER']=hash('sha256',$bytes);
    $db->errorMode=PDO::ERRMODE_SILENT;
    $reject(fn()=>$service->download($actor,8),503,'silent PDO mode must not classify document access');
    $db->errorMode=PDO::ERRMODE_EXCEPTION;
    $db->failDocumentPrepare=true;
    $reject(fn()=>$service->download($actor,8),503,'failed document prepare is 503, not 404');
    $db->failDocumentPrepare=false;
    $db->failDocumentExecute=true;
    $reject(fn()=>$service->download($actor,8),503,'failed document execute is 503, not 404');
    $db->failDocumentExecute=false;
    $db->tx=true;
    $reject(fn()=>$service->download($actor,8),503,'open transaction blocks delivery');
    $db->tx=false; $db->implicit=true;
    $reject(fn()=>$service->download($actor,8),503,'implicit audit transaction blocks delivery');
    $db->tx=false; $db->implicit=false;
    $db->failPrepare=true;
    $failedAudit(fn()=>$service->download($actor,8),'silent audit prepare failure blocks bytes');
    $db->failPrepare=false; $db->failExecute=true;
    $failedAudit(fn()=>$service->download($actor,8),'silent audit execute failure blocks bytes');
    $db->failExecute=false;
    $db->document=[];
    $reject(fn()=>$service->download($actor,8),404,'missing document fails closed');
    $reject(fn()=>$service->download($actor,-1),422,'invalid ID fails closed');
    echo "UC078/UC080 composite smoke: {$passed} PASS, 0 FAIL (fake PDO)\n";
} finally {
    @unlink($root.'/invoice.pdf'); @rmdir($root);
}
