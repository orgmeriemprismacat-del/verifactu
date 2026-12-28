<?php
declare(strict_types=1);

namespace Prisma\Sif\Exception {
    final class SifException extends \RuntimeException {
        public static function validation(string $m):self{return new self($m);}
        public static function unavailable(string $m):self{return new self($m);}
    }
}
namespace Prisma\Sif\Service {
    // Capture only the render boundary; this test does not claim a real PDF or DB test.
    final class PdfEngineFactory {
        public static string $html='';
        public static function fromConfig(array $docs):self{return new self();}
        public function renderHtml(string $html):string{self::$html=$html;return '%PDF-contract-test';}
    }
}
namespace {
    use Prisma\Sif\Service\ManualWorkspaceDraftPdf as Draft;
    use Prisma\Sif\Service\PdfEngineFactory as Engine;
    require __DIR__.'/../src/Service/Uc004InvoicePresentation.php';
    require __DIR__.'/../src/Service/ManualWorkspaceDraftPdf.php';
    function check(bool $ok,string $m):void{if(!$ok)throw new RuntimeException($m);}
    foreach(['ADDRESS'=>'Carrer de prova','POSTAL_CODE'=>'08001','CITY'=>'Barcelona','PROVINCE'=>'Barcelona','COUNTRY'=>'ES'] as $k=>$v)putenv('SIF_ISSUER_'.$k.'='.$v);
    $config=['issuer'=>['name'=>'Emissor prova','nif'=>'TEST']];
    $draft=['billing'=>['name'=>'Prova <client>','nif'=>'TEST','address'=>'Carrer de mostra','cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES'],
        'lines'=>[['concept'=>'Curs de prova','total'=>'100.00'],['concept'=>'Descompte','total'=>'-20.00','discount_amount'=>'20.00']],
        'totals'=>['total'=>'80.00']];
    $draft['totals']=Draft::courseTotals($draft,['iva_regim'=>'EXEMPT','exemption_reason'=>'E1']);
    check($draft['totals']['taxable_base']==='80.00','E1 base');
    check(!isset(Draft::courseTotals(['totals'=>['total'=>'80.00']],[])['iva_import']),'no invented VAT');
    $r=Draft::fields($config,$draft);
    check($r['draft_pdf_available']&&base64_decode($r['draft_pdf_base64'])==='%PDF-contract-test','PDF boundary');
    check(str_contains(Engine::$html,'data-invoice-type="F1"')&&str_contains(Engine::$html,'data-fiscal-qr="0"')&&str_contains(Engine::$html,'MOSTRA NO EMESA'),'draft identity');
    check(str_contains(Engine::$html,'&lt;client&gt;')&&str_contains(Engine::$html,'-20.00')&&!str_contains(Engine::$html,'Descompte: 20.00'),'escape and signed discount');
    $draft['classification']=['invoice_type'=>'R4','rectification_mode'=>'SUBSTITUCIO','reason_code'=>'RECIPIENT_CORRECTION'];
    $draft['num_visible_rectificada']='A2026/12';
    $r=Draft::rectificationFields($config,$draft);
    check($r['draft_pdf_available']&&str_contains(Engine::$html,'data-invoice-type="R4"')&&str_contains(Engine::$html,'A2026/12')&&str_contains(Engine::$html,'SUBSTITUCIO'),'rectification metadata');
    $draft['classification']['invoice_type']='F1';
    check(Draft::rectificationFields($config,$draft)['draft_pdf_available']===false,'no fallback type for rectification');
    check(Draft::fields(['documents'=>['pdf_engine'=>'other']],$draft)['draft_pdf_available']===false,'fallback without PDF');
    echo "PASS: shared PDF draft boundary, E1, escaped lines, rectification and fallback (no DB)\n";
}
