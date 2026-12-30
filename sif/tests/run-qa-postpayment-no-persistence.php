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
