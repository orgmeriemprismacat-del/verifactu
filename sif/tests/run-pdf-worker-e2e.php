<?php
require __DIR__ . '/bootstrap.php';
use Prisma\Sif\Tests\Support\TestDatabase;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Integration\IssueInvoiceTest;
use Prisma\Sif\Service\ManualRectificationService;
use Prisma\Sif\Service\ManualRectificationPayloadBuilder;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\RectificationRepository;
use Prisma\Sif\Service\PdfEngineFactory;
use Prisma\Sif\Service\PhpQrCodePngEncoder;
use Prisma\Sif\Service\AeatInvoiceQrUrlBuilder;
use Prisma\Sif\Service\VerifactuFiscalPdfRenderer;
use Prisma\Sif\Service\FiscalDocumentJobProcessor;
use Prisma\Sif\Service\PrivateDocumentWriter;
use Prisma\Sif\Service\PrivateDocumentStore;
use Prisma\Sif\Repository\DocumentJobRepository;
use Prisma\Sif\Repository\DocumentRepository;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Contract\FiscalDocumentRendererInterface;
if (PHP_SAPI !== 'cli' || $argc !== 2) {
    fwrite(STDERR, "Usage: php sif/tests/run-pdf-worker-e2e.php <new-private-output-directory>\n");
    exit(2);
}
$db = TestDatabase::connect();
if (!preg_match('/^sif_test_pdf_qr_[0-9]+$/D', (string) $db->query('SELECT DATABASE()')->fetchColumn())) {
    throw new RuntimeException('Requires exclusive local sif_test_pdf_qr_<digits> database; fixtures reset it');
}
$output = $argv[1];
$public = realpath(dirname(__DIR__) . '/public');
$parent = realpath(dirname($output));
if ($parent === false || $parent === $public || str_starts_with($parent, $public . DIRECTORY_SEPARATOR)
    || file_exists($output) || !mkdir($output, 0700)) {
    throw new RuntimeException('Output requires a new directory outside public/ under an existing parent');
}
$output = realpath($output);
$root = $output . '/custody';
mkdir($root, 0700);

$manifest=[];$results=[];
foreach(['tfpdf','dompdf'] as $engineName) foreach(['F1','R1-I','R1-S','F1-MULTI'] as $variant){
 $db=TestDatabase::fresh();$service=IssueInvoiceTest::serviceFor($db);
 $payload=Fixtures::invoicePayload(['idempotency_key'=>'TEST|PDF-E2E|'.$engineName.'|'.$variant,'billing'=>['name'=>'Client sintètic À Núñez']]);
 if($variant==='F1-MULTI'){
  $line=$payload['lines'][0];foreach(['unit_price','base','import_base','taxable_base','total'] as $f)$line[$f]='1.20';
  $payload['lines']=array_fill(0,100,$line);
 }
 $issued=$service->issueInvoice($payload);
 if(str_starts_with($variant,'R1')){
  $rectifier=new ManualRectificationService(new ManualPaymentInvoiceRepository(),new RectificationRepository(),new ManualRectificationPayloadBuilder(),$service);
  $issued=$rectifier->issueByUuid($db,$issued['uuid_factura'],['amount'=>$variant==='R1-I'?'-40.00':'80.00','reason'=>'CORRECCIO_SINTETICA','mode'=>$variant==='R1-I'?'DIFERENCIES':'SUBSTITUCIO','concept'=>'Prova À rectificació','created_by'=>'test-runner']);
 }
 $target=$issued['uuid_factura'];
 $stmt=$db->prepare('SELECT COUNT(*) FROM document_job WHERE UUID_FACTURA=? AND DOCUMENT_TYPE=\'PDF\'');$stmt->execute([$target]);
 if((int)$stmt->fetchColumn()!==1)throw new RuntimeException('Emission did not atomically create exactly one PDF job');
 $pdf=PdfEngineFactory::fromConfig(['pdf_engine'=>$engineName,'dompdf_autoload'=>dirname(__DIR__,2).'/web/vendor/dompdf/autoload.inc.php']);
 $renderer=new VerifactuFiscalPdfRenderer($pdf,new PhpQrCodePngEncoder(dirname(__DIR__).'/vendor/phpqrcode/phpqrcode.php'),new AeatInvoiceQrUrlBuilder('https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'),'G00000000','PROVA SINTÈTICA',35);
 $capture=new class($renderer) implements FiscalDocumentRendererInterface{
  public array $hashes=[];public function __construct(private FiscalDocumentRendererInterface $inner){}
  public function render(array $s,array $j):array{$r=$this->inner->render($s,$j);$this->hashes[$j['UUID_FACTURA']]=hash('sha256',$r['contents']);return $r;}
 };
 $worker=new FiscalDocumentJobProcessor($db,new TransactionRunner($db),new DocumentJobRepository(),$capture,new PrivateDocumentWriter($root),new DocumentRepository(),documentTypeFilter:'PDF');
 $invoiceCount=(int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn();
 $processed=[];while(($job=$worker->processNext())!==null){$processed[]=$job;if(!($job['ok']??false))throw new RuntimeException('Worker failed: '.json_encode($job));if(count($processed)>4)throw new RuntimeException('Unbounded queue');}
 $stmt=$db->prepare('SELECT * FROM factura_documents WHERE UUID_FACTURA=? AND TIPUS=\'PDF\'');$stmt->execute([$target]);$doc=$stmt->fetch(PDO::FETCH_ASSOC);
 if(!$doc||$doc['ESTAT']!=='READY')throw new RuntimeException('PDF not READY');
 $stmt=$db->prepare('SELECT STATUS FROM document_job WHERE UUID_FACTURA=? AND DOCUMENT_TYPE=\'PDF\'');$stmt->execute([$target]);if($stmt->fetchColumn()!=='COMPLETED')throw new RuntimeException('Job not COMPLETED');
 $bytes=(new PrivateDocumentStore($root))->readVerified($doc['PATH_FITXER'],$doc['HASH_FITXER']);
 if(hash('sha256',$bytes)!==$capture->hashes[$target])throw new RuntimeException('Generated/DB/reopened PDF hashes differ');
 if($worker->processNext()!==null || (int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn()!==$invoiceCount)throw new RuntimeException('Replay created work or invoice');
 $snapshot=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$target);
 $url=(new AeatInvoiceQrUrlBuilder('https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'))->build('G00000000',$snapshot['invoice']['num_visible'],$snapshot['invoice']['issued_at'],$snapshot['payload']['totals']['total'])['url'];
 $name=$engineName.'-'.$variant.'.pdf';file_put_contents($output.'/'.$name,$bytes);
 $manifest[]=['file'=>$name,'sha256'=>$doc['HASH_FITXER'],'bytes'=>strlen($bytes),'expected_url'=>$url,'qr_size_mm'=>35];
 $results[]=['engine'=>$engineName,'variant'=>$variant,'uuid'=>$target,'document'=>'READY','job'=>'COMPLETED','generated_sha256'=>$capture->hashes[$target],'db_sha256'=>$doc['HASH_FITXER'],'reopened_sha256'=>hash('sha256',$bytes),'bytes'=>strlen($bytes),'invoice_count_unchanged_by_worker'=>true,'job_created_at_emission'=>true];
 echo "$engineName $variant PASS\n";
 file_put_contents($output.'/e2e-results.json',json_encode($results,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
 file_put_contents($output.'/manifest.json',json_encode(['documents'=>$manifest],JSON_PRETTY_PRINT));
}
