<?php
require dirname(__DIR__).'/src/autoload.php';
require dirname(__DIR__).'/scripts/qa-fraction-postpayment-fixtures-20261231.php';
use Prisma\Sif\Qa\FractionPostpaymentFixture as Fixture;
$issuer=['name'=>'Emissor fictici QA','nif'=>'00000000T','address'=>'Carrer de Prova 2','postal_code'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES'];
$engine=new class implements \Prisma\Sif\Contract\PdfEngineInterface {
    public string $html='';
    public function renderHtml(string $html): string {$this->html=$html;return "%PDF-1.4\n%%EOF\n";}
};
$qr=new class implements \Prisma\Sif\Contract\QrCodePngEncoderInterface {
    public function encode(string $payload,string $errorCorrection='M'): string {throw new RuntimeException('Unexpected QR call');}
};
$renderer=new \Prisma\Sif\Service\VerifactuFiscalPdfRenderer($engine,$qr,new \Prisma\Sif\Service\AeatInvoiceQrUrlBuilder('https://example.invalid/qa'),$issuer['nif'],$issuer['name'],35,true);
$cases=Fixture::buildAll($issuer,new DateTimeImmutable('2026-12-31 10:00:00'));
if(count($cases)!==9)throw new RuntimeException('Expected nine fractions');
foreach($cases as $label=>$case){
    $renderer->render($case['snapshot'],['DOCUMENT_TYPE'=>'PDF']);
    foreach(['name','nif','address'] as $field) if(!str_contains($engine->html,$case['billing'][$field]))throw new RuntimeException('Missing PDF recipient '.$label.' '.$field);
    if(!str_contains($engine->html,$case['number'])||!str_contains($engine->html,'PROVA QA')||
       !str_contains($case['mail']['subject'],Fixture::RUN)||!str_contains($case['mail']['text'],'CAP PAGAMENT REAL'))
        throw new RuntimeException('Missing QA label '.$label);
    foreach($cases as $otherLabel=>$other){
        if($other['source']!==$case['source']||$otherLabel===$label)continue;
        if(str_contains($engine->html,$other['billing']['name'])||str_contains($engine->html,$other['billing']['nif'])||
            str_contains($case['mail']['html'],$other['number']))throw new RuntimeException('Cross-fraction recipient leak');
    }
    echo "PASS $label amount=".$case['receipt']." pending=".$case['plan']['pending_payment_after']." shared=".$case['shared_route']." PDF_HTML+MAIL\n";
}
try {\Prisma\Sif\Database\ConnectionFactory::resolveQaPostpaymentSmtpProfile([]);throw new RuntimeException('Unexpected authorization');}
catch(RuntimeException $e){if($e->getMessage()!=='QA_SMTP_WEB_READER_CONTEXT')throw $e;}
echo "PASS SMTP reader rejects arbitrary callsite\n";
$runner=file_get_contents(dirname(__DIR__).'/scripts/qa-fraction-postpayment-no-persist-20261231.php');
foreach(['putenv(','ConnectionFactory::make(','ConnectionFactory::makeLegacy(','->issueInvoice(','->registerPayment(','->settleSharedConfirmedReceipt('] as $wrong)
    if(str_contains($runner,$wrong))throw new RuntimeException('Unsafe runner '.$wrong);
foreach(["'archive_payment_copy'=>false",'QA_ALREADY_RUN','QA_AEAT_OR_QR_NOT_EXPLICITLY_OFF','QA_DEPLOYMENT_REVISION_MISMATCH','qa-fraction-postpayment-20261231-r1-preflight.json'] as $required)
    if(!str_contains($runner,$required))throw new RuntimeException('Missing runner guard');
echo "PASS exclusive private DEV runner, flags unchanged and no persistence calls\n";
