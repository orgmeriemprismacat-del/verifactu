<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Shared request-scoped PDF sample from validated server-side fiscal previews.
 * Never calls InvoiceService, reserves a number, creates a QR or stores a document. */
final class ManualWorkspaceDraftPdf
{
    /** A renderer failure must not change the result of the fiscal validation. */
    public static function fields(array $config,array $draft,string $type='F1',array $rectification=[]):array
    {
        $pdf=null;
        try{$pdf=self::render($config,$draft,$type,$rectification);}
        catch(\Throwable $error){error_log('SIF_MANUAL_DRAFT_PDF_UNAVAILABLE type='.get_class($error));}
        return ['draft_pdf_available'=>$pdf!==null,'draft_pdf_base64'=>$pdf];
    }

    /** UC023 commercial slices carry only the total. The frozen fiscal
     * approval is explicitly E1; do not infer VAT from a course label. */
    public static function courseTotals(array $draft,array $fiscalTax):array
    {
        $totals=$draft['totals'];
        if(($fiscalTax['iva_regim']??null)==='EXEMPT'&&($fiscalTax['exemption_reason']??null)==='E1')
            $totals+=['taxable_base'=>$totals['total'],'iva_import'=>'0.00','iva_regim'=>'EXEMPT','exemption_reason'=>'E1'];
        return $totals;
    }

    /** Approved and proposed corrections must preserve the classified invoice type. */
    public static function rectificationFields(array $config,array $draft):array
    {
        $classification=$draft['classification']??[];
        $type=$classification['invoice_type']??'';
        $details=[];
        if(isset($draft['num_visible_rectificada']))$details[]='Factura rectificada: '.$draft['num_visible_rectificada'];
        if(isset($classification['rectification_mode']))$details[]='Modalitat: '.$classification['rectification_mode'];
        if(isset($classification['reason_code']))$details[]='Motiu: '.$classification['reason_code'];
        if(!is_string($type)||!str_starts_with($type,'R'))return ['draft_pdf_available'=>false,'draft_pdf_base64'=>null];
        return self::fields($config,$draft,$type,$details);
    }

    /** Request-scoped draft only. No numbering, QR, persistence, archive or fiscal job. */
    public static function render(array $config,array $payload,string $type='F1',array $rectification=[]):string
    {
        if(!in_array($type,['F1','F2','R1','R2','R3','R4','R5'],true))throw SifException::validation('Unsupported draft invoice type');
        $docs=$config['documents']??[];
        if(($docs['pdf_engine']??'tfpdf')!=='tfpdf')throw SifException::unavailable('Branded draft PDF requires canonical tFPDF engine');
        $issuer=$config['issuer']??[];
        $name=trim((string)($issuer['name']??''));
        $nif=trim((string)($issuer['nif']??''));
        $address=trim((string)getenv('SIF_ISSUER_ADDRESS'));
        $postal=trim((string)getenv('SIF_ISSUER_POSTAL_CODE'));
        $city=trim((string)getenv('SIF_ISSUER_CITY'));
        $province=trim((string)getenv('SIF_ISSUER_PROVINCE'));
        $country=trim((string)getenv('SIF_ISSUER_COUNTRY'));
        if($name===''||$nif===''||$address===''||$postal===''||$city===''||$country==='')
            throw SifException::unavailable('Issuer draft PDF settings incomplete');
        $e=static fn($value):string=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $b=$payload['billing'];$t=$payload['totals'];
        $issuerLines=[$name,'NIF: '.$nif,$address,$postal.' '.$city];
        if($province!==''&&strcasecmp($province,$city)!==0)$issuerLines[]=$province;
        if(strtoupper($country)!=='ES')$issuerLines[]=$country;
        $recipient=[$b['name'],$b['nif'],$b['address'],trim($b['cp'].' '.$b['city'].(($b['province']??'')!==''&&strcasecmp($b['province'],$b['city'])!==0?' ('.$b['province'].')':''))];
        if(strtoupper($b['country']??'ES')!=='ES')$recipient[]=$b['country'];
        $rows='';
        foreach((Uc004InvoicePresentation::from($payload)['lines']??$payload['lines']) as $line){
            $concept=trim((string)($line['concept']??''));
            if($concept===''||!isset($line['total']))throw SifException::validation('Incomplete draft line');$detail=trim((string)($line['detail']??''));
            if($detail!==''&&$detail!==$concept)$concept.="\n".$detail;
            if(isset($line['discount_amount'])&&(string)$line['discount_amount']!=='0.00'&&!str_starts_with((string)$line['total'],'-'))$concept.="\nDescompte: ".$line['discount_amount'].' €';
            $rows.='<tr><td>'.nl2br($e($concept)).'</td><td>'.$e($line['quantity']??'').'</td><td>'.$e($line['unit_price']??'').'</td><td>'.$e($line['total']).'</td></tr>';
        }
        foreach(['taxable_base','iva_import','total'] as $required)
            if(!isset($t[$required]))throw SifException::validation('Incomplete fiscal draft totals');
        $tax=['Base imposable: '.$t['taxable_base'].' €','Quota IVA: '.$t['iva_import'].' €'];
        if(isset($t['iva_regim']))$tax[]='Règim IVA: '.$t['iva_regim'];
        if(($t['exemption_reason']??'')!=='')$tax[]='Exempció: '.$t['exemption_reason'];
        $html='<html><body data-prisma-fiscal="v2" data-prisma-draft="1" data-invoice-number="MOSTRA NO EMESA" data-invoice-type="'.$e($type).'" data-fiscal-qr="0">'
            .'<div class="invoice-issuer">'.implode('<br>',array_map($e,$issuerLines)).'</div>'
            .'<div class="invoice-recipient">'.implode('<br>',array_map($e,$recipient)).'</div>'
            .'<div class="invoice-dates">Data d’emissió pendent</div>'
            .($rectification===[]?'':'<div class="invoice-rectification">'.implode('<br>',array_map($e,$rectification)).'</div>')
            .'<div class="invoice-tax">'.implode('<br>',array_map($e,$tax)).'</div>'
            .'<table><tbody>'.$rows.'</tbody></table><strong>Total factura: '.$e($t['total']).' €</strong>'
            .'<p class="invoice-exemption-law">Previsualització no fiscal. No acredita cap emissió, cobrament o registre AEAT.</p></body></html>';
        $bytes=PdfEngineFactory::fromConfig($docs)->renderHtml($html);
        if(!str_starts_with($bytes,'%PDF-')||strlen($bytes)>4500000)throw SifException::unavailable('Draft PDF unavailable');
        return base64_encode($bytes);
    }

}
