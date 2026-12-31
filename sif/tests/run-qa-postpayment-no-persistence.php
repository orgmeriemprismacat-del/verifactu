<?php
require dirname(__DIR__).'/src/autoload.php';
require dirname(__DIR__).'/scripts/qa-postpayment-fixtures-20261230.php';
use Prisma\Sif\Qa\PostpaymentFixture as Fixture;
$issuer=['name'=>'Emissor fictici QA','nif'=>'00000000T','address'=>'Carrer de Prova 2','postal_code'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES'];
$engine=new class implements \Prisma\Sif\Contract\PdfEngineInterface {
    public string $html='';
    public function renderHtml(string $html): string {$this->html=$html;return "%PDF-1.4\n%%EOF\n";}
};
$qr=new class implements \Prisma\Sif\Contract\QrCodePngEncoderInterface {
    public function encode(string $payload,string $errorCorrection='M'): string {throw new RuntimeException('Unexpected QR call');}
};
$renderer=new \Prisma\Sif\Service\VerifactuFiscalPdfRenderer($engine,$qr,new \Prisma\Sif\Service\AeatInvoiceQrUrlBuilder('https://example.invalid/qa'),$issuer['nif'],$issuer['name'],35,true);
foreach(Fixture::cases() as $source=>$case) {
    $b=Fixture::compose($source,$case,$issuer,new DateTimeImmutable('2026-12-30 20:00:00'));
    $result=$renderer->render($b['snapshot'],['DOCUMENT_TYPE'=>'PDF']);
    if (!str_contains($engine->html,'QA-SENSE-VALIDESA-'.$source)||!str_contains($engine->html,'PROVA QA')||
        !str_contains($b['mail']['html'],'CAP PAGAMENT REAL')||
        !str_contains($b['mail']['text'],'CAP PAGAMENT REAL')||
        !str_contains($b['mail']['subject'],Fixture::RUN)) throw new RuntimeException('Missing QA label');
    echo "PASS $source canonical routing, PDF HTML renderer (stub engine), QR blocked and original confirmation email\n";
}

// The resolver cannot be invoked from this test or any worker/web route.
try {
    \Prisma\Sif\Database\ConnectionFactory::resolveQaPostpaymentSmtpProfile([]);
    throw new RuntimeException('Unexpected QA SMTP authorization');
} catch (RuntimeException $error) {
    if ($error->getMessage()!=='QA_SMTP_WEB_READER_CONTEXT') throw $error;
}
echo "PASS QA SMTP resolver rejects arbitrary entrypoint before opening DB\n";
$runner=file_get_contents(dirname(__DIR__).'/scripts/qa-postpayment-no-persist-20261230.php');
if (str_contains($runner,'putenv(')||str_contains($runner,'ConnectionFactory::make(')||str_contains($runner,'ConnectionFactory::makeLegacy(')
    ||str_contains($runner,'runtimeSmtpConfigurationValid(')||!str_contains($runner,"'archive_payment_copy'=>false")
    ||!str_contains($runner,"'/qa-postpayment-20261230-r3'")) throw new RuntimeException('QA no-persistence fixture contract changed');
echo "PASS QA fixture no flag mutations, SIF PDO, operational reader, alternate SMTP or real archive\n";

// Regression: bootstrap failures are caught and get a private DEV-only
// report, distinct from the exclusive SMTP directory/journal. The runner
// detects a mismatched fixture revision before reserving the send directory.
foreach(['R3-PREFLIGHT-20261231','qa-postpayment-20261230-r3-preflight.json',
    'QA_DEPLOYMENT_REVISION_MISMATCH','QA_OUTPUT_DIRECTORY_CREATE_FAILED',
    'QA_PREFLIGHT_STDOUT_ONLY','QA_PREFLIGHT_REPORT_SAVED'] as $required) {
    if (!str_contains($runner,$required)) throw new RuntimeException('Missing preflight reporting contract: '.$required);
}
$begin=strpos($runner,"$"."stage='CLI_ARGUMENTS'");
$bootstrap=strpos($runner,"$"."stage='AUTOLOAD'");
$revision=strpos($runner,'QA_DEPLOYMENT_REVISION_MISMATCH');
$reservation=strpos($runner,'!@mkdir($candidate,0700)');
$attempt=strpos($runner,"'/smtp-'");
if ($begin===false || $bootstrap===false || $revision===false || $reservation===false || $attempt===false
    || !($begin<$bootstrap && $bootstrap<$revision && $revision<$reservation && $reservation<$attempt)
    || !str_contains($runner,"elseif (getenv('SIF_ENV')==='development'")
    || !str_contains($runner,"fopen($"."file,'xb')")) throw new RuntimeException('Preflight or exclusive send ordering changed');
echo "PASS private DEV-only bootstrap report and preserved exclusive send reservation\n";
