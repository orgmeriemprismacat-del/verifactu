<?php
declare(strict_types=1);

/** Fixed owner diagnostic; do not expose SQL, credentials or invoice data. */
final class IntranetLegacyInvoiceGroupUnavailable extends RuntimeException
{
    public readonly string $owner;
    public readonly int $mysqlErrno;
    public function __construct(string $owner,Throwable $previous)
    {
        $this->owner=$owner==='GESTIO'?'GESTIO':'WEB';
        $this->mysqlErrno=$previous instanceof mysqli_sql_exception?(int)$previous->getCode():0;
        parent::__construct('Consulta de factures històriques no disponible.',503,$previous);
    }
}

/** Original WEB enrollment group, historical documents owned by GESTIO.
 * Read-only: never issues, updates generada or creates a SIF relation. */
final class IntranetLegacyEnrollmentInvoices
{
    public static function read(Usuari $user, int $id, string $dni, ?int $documentId = null, bool $preview = false): array
    {
        require_once __DIR__.'/LegacyInvoiceReadAuthorization.php';
        require_once __DIR__.'/IntranetEnrollmentEconomicHistory.php';
        LegacyInvoiceReadAuthorization::assertCanView($user, '/alumnes/factura/');
        IntranetEnrollmentEconomicHistory::assertEnrollment($id, $dni);
        ['group'=>$group,'rows'=>$rows]=self::readGroupRows($id,$dni,$documentId);
        IntranetEnrollmentEconomicHistory::assertEnrollment($id,$dni);
        if ($documentId !== null) {
            if (count($rows)!==1 || !($preview?self::previewable($rows[0]):self::issued($rows[0]))) throw new RuntimeException('Còpia WEB no disponible per a aquesta matrícula.',404);
            // Preserve the original group in the document snapshot, including
            // the controller's post-render equality check.
            return ['LEGACY_GROUP'=>(string)$group]+$rows[0];
        }
        $status=$group===null?'NO_REFERENCE':(!$rows?'MISSING_ROWS':'LINKED');
        return ['ok'=>true,'id'=>$id,'coverage'=>'LEGACY_WEB_GROUP','status'=>$status,
            'documents'=>$status==='LINKED'?self::project($rows):[],
            'pdf_readiness'=>self::pdfReadiness()];
    }

    public static function groupSql(): string
    {
        return 'SELECT i.FACTURA_RELACIONADA AS LEGACY_GROUP FROM inscripcions i WHERE i.ID=? AND BINARY i.DNI=BINARY ? LIMIT 2';
    }

    public static function projectGroup(array $rows): ?int
    {
        if (count($rows)!==1 || !array_key_exists('LEGACY_GROUP',$rows[0]))
            throw new RuntimeException('Ha canviat la matrícula o l’alumne.',409);
        $value=$rows[0]['LEGACY_GROUP'];
        if (in_array($value,[null,'',0,'0'],true)) return null;
        $group=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);
        if ($group===false) throw new RuntimeException('Grup històric WEB no verificat.',409);
        return $group;
    }

    /** Separate owner reads; never return stale documents if the WEB group
     * changes during the GESTIO lookup. No lookup when the group is absent. */
    public static function readVerifiedGroup(callable $readWeb,callable $readHistorical): array
    {
        $group=$readWeb();
        // A missing reference is also a snapshot; do not claim no document
        // if another operation links a group between the reads.
        $rows=$group===null?[]:$readHistorical($group);
        if ($readWeb()!==$group) throw new RuntimeException('Ha canviat el grup de factura de la matrícula.',409);
        return ['group'=>$group,'rows'=>$rows];
    }

    /** Internal reader shared by the independently authorized contextual and
     * historical panels. The browser never supplies the group. */
    public static function readGroupRows(int $id,string $dni,?int $documentId=null): array
    {
        require_once __DIR__.'/ConnexioWeb.php';
        require_once __DIR__.'/ConnexioGestio.php';
        require_once __DIR__.'/IntranetStudentIdentityEditor.php';
        $web=new ConnexioWeb();$gestio=null;$owner='WEB';
        try {
            $web->connectarBD();
            return self::readVerifiedGroup(
                static function()use($web,$id,$dni,&$owner):?int {
                    $owner='WEB';
                    return self::projectGroup(IntranetStudentIdentityEditor::rows($web->connexio,self::groupSql(),'is',[$id,$dni]));
                },
                static function(int $group)use($documentId,&$gestio,&$owner):array {
                    $owner='GESTIO';
                    $gestio=new ConnexioGestio();$gestio->connectarBD();
                    $sql=self::selectionSql($documentId!==null);
                    return $documentId===null
                        ?IntranetStudentIdentityEditor::rows($gestio->connexio,$sql.' ORDER BY f.id LIMIT 51','i',[$group])
                        :IntranetStudentIdentityEditor::rows($gestio->connexio,$sql.' AND f.id=? LIMIT 2','ii',[$group,$documentId]);
                });
        } catch(Throwable $error) {
            if (!($error instanceof mysqli_sql_exception) && in_array($error->getCode(),[403,404,409,422],true)) throw $error;
            throw new IntranetLegacyInvoiceGroupUnavailable($owner,$error);
        } finally {
            try {if ($gestio!==null && $gestio->connexio instanceof mysqli) $gestio->desconectarBD();}
            finally {if ($web->connexio instanceof mysqli) $web->desconectarBD();}
        }
    }

    /** List metadata only. Billing identity and concepts are read solely
     * for the separately authorized exact document requested by the operator. */
    public static function selectionSql(bool $document): string
    {
        return 'SELECT f.id, f.tipus, f.num, f.data, f.generada, f.import'
            . ($document?', f.rao, f.cif, f.adreca, f.cp, f.poblacio, f.concepte1, f.concepte2':'')
            . ' FROM factures f WHERE f.factura_relacionada=?';
    }

    /** Fixed diagnostic; no exception text, query, account or data values. */
    public static function sqlDiagnostic(int $errno,string $owner='WEB'): string
    {
        $source=$owner==='GESTIO'?'GESTIÓ':'WEB';
        return match ($errno) {
            1044,1045,1142,1143 => 'Permisos de lectura '.$source.' insuficients.',
            1054,1146 => 'Esquema de factures '.$source.' no disponible o incompatible.',
            2002,2003,2006,2013 => 'Connexió de lectura '.$source.' no disponible.',
            default => 'Consulta SQL '.$source.' no disponible.',
        };
    }

    private static function issued(array $row): bool
    {
        $generated = trim((string)($row['generada']??''));
        return $generated!=='' && $generated!=='0' && !str_starts_with($generated,'0000-00-00')
            && self::previewable($row);
    }

    /** A numbered, dated legacy record is consultable, not proof of issuance. */
    private static function previewable(array $row): bool
    {
        return trim((string)($row['num']??''))!=='' && preg_match('/^\d{4}-\d{2}-\d{2}(?:[ T].*)?$/D',(string)($row['data']??''))===1
            && !str_starts_with((string)$row['data'],'0000-00-00')
            && preg_match('/^-?[0-9]+(?:[.,][0-9]+)?$/D',(string)($row['import']??''))===1;
    }

    public static function project(array $rows): array
    {
        if (count($rows)>50) throw new RuntimeException('Massa documents històrics en el grup WEB; cal revisar-lo.',409);
        $documents=[];
        foreach ($rows as $row) {
            $id=filter_var($row['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);
            if ($id===false || isset($documents[$id])) throw new RuntimeException('Grup WEB ambigu.',409);
            $documents[$id]=['id'=>$id,'reference'=>(string)($row['num']??''),'date'=>(string)($row['data']??''),
                'total'=>(string)($row['import']??''),'rectificative'=>($row['tipus']??null)==='R','copy_available'=>self::issued($row),'preview_available'=>self::previewable($row)];
        }
        return array_values($documents);
    }

    /** Faithful readable copy of the original persisted data and original issuer/template.
     * A blank issued marker allows only explicitly labelled informational HTML; never a fiscal copy. */
    public static function html(array $row, string $logo = '', bool $preview = false): string
    {
        $issued=self::issued($row);
        if (!$issued && !($preview && self::previewable($row))) throw new RuntimeException('No consta una factura emesa.',409);
        $label=$issued?'ÉS CÒPIA':'VISTA INFORMATIVA — NO ÉS UNA FACTURA EMESA';
        $dateLabel=$issued?'Data d’emissió: ':'Data registrada: ';
        $notice=$issued?'':'<p class="copy" role="note">No consta la generació original. Dades històriques de consulta; sense validesa com a factura ni còpia fiscal.</p>';
        $e=static fn($value): string => htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $v=static fn(string $key): string => $e($row[$key]??'');
        $date=substr((string)$row['data'],0,10);
        $date=substr($date,8,2).'/'.substr($date,5,2).'/'.substr($date,0,4);
        $brand=$logo!==''?'<img style="max-width:210px" src="data:image/png;base64,'.$e($logo).'" alt="PrisMa">':'<strong>PrisMa</strong>';
        $previewStyle=$preview?'body{margin:20px auto;max-width:760px;padding:12px;box-sizing:border-box} @media print{body{margin:0;padding:0;max-width:none}}':'';
        return '<!DOCTYPE html><html lang="ca"><head><meta charset="UTF-8">
            <meta http-equiv="Content-Security-Policy" content="default-src &apos;none&apos;; img-src data:; style-src &apos;unsafe-inline&apos;; form-action &apos;none&apos;; base-uri &apos;none&apos;"><style>
            @page{margin:20mm 13mm}body{font-family:DejaVu Sans,Arial,sans-serif;font-size:12px;color:#242424}
            '.$previewStyle.'
            table{width:100%;border-collapse:collapse}td,th{padding:10px;vertical-align:top}
            .border,th{border:1px solid #486aa9}.copy{color:#486aa9;font-weight:bold}
            .concept{height:240px;white-space:pre-wrap}.footer{color:#486aa9;text-align:center;font-size:10px;margin-top:35px}
            </style></head><body>'.$brand.$notice.'<table style="margin-top:24px"><tr>
            <td style="width:40%"><span class="copy">'.$e($label).'</span><br>Número factura: '.$v('num').'<br>'.$e($dateLabel).$e($date).'</td>
            <td class="border"><strong>'.$v('rao').'</strong><br>'.$v('cif').'<br>'.$v('adreca').'<br>'.$v('cp').' '.$v('poblacio').'</td></tr></table>
            <table style="margin-top:23px"><tr><th style="width:80%">CONCEPTE</th><th>IMPORT</th></tr>
            <tr><td class="border concept">'.nl2br($v('concepte1')).'<br><br>'.nl2br($v('concepte2')).'</td>
            <td class="border" style="text-align:center">'.$v('import').' €</td></tr>
            <tr><td></td><th>TOTAL</th></tr><tr><td class="border" style="font-size:9px">Factura exempta d’IVA d’acord amb l’article 20.1.9 de la Llei 37/1992, de 28 de desembre, de l’Impost sobre el Valor Afegit (formació i reciclatge professionals realitzats per entitats privades autoritzades per a l’exercici de les activitats).</td>
            <td class="border" style="text-align:center">'.$v('import').' €</td></tr></table>
            <p class="footer">Associació per al Desenvolupament Infantil i Familiar PrisMa<br>G17881988 · C. Sant Hipòlit, 16, bxs. 2a - 17003 GIRONA · 972 21 75 65 · www.prisma.cat</p></body></html>';
    }

    /** A preflight, not a claim that the hosting renderer has been tested. */
    public static function pdfReadiness(): string
    {
        if (!is_file(dirname(__DIR__).'/vendor/autoload.php')) return 'VENDOR_MISSING';
        if (!is_file(__DIR__.'/assets/legacy-invoice-logo.png')) return 'LOGO_MISSING';
        if (!extension_loaded('dom') || !extension_loaded('mbstring')) return 'PHP_EXTENSIONS_MISSING';
        return 'READY';
    }

    /** For isolated HTML preview and PDF, use precisely the same original data/template. */
    private static function logo(): string
    {
        $path=__DIR__.'/assets/legacy-invoice-logo.png';
        if (!is_readable($path)) return '';
        $bytes=file_get_contents($path);
        return is_string($bytes) && $bytes!=='' ? base64_encode($bytes) : '';
    }

    public static function preview(array $row): string
    {
        return self::html($row,self::logo(),true);
    }

    /** Reject truncated/oversized renderer output before exposing a document. */
    public static function isCompletePdf($bytes): bool
    {
        return is_string($bytes) && strlen($bytes)<=20971520 && str_starts_with($bytes,'%PDF-')
            && preg_match('/%%EOF[ \t\r\n]*$/D',substr($bytes,-128))===1;
    }

    public static function pdf(array $row): string
    {
        if (!self::issued($row)) throw new RuntimeException('No consta una factura emesa.',409);
        if (self::pdfReadiness()!=='READY')
            throw new RuntimeException('Motor PDF històric WEB no disponible.',503);
        require_once dirname(__DIR__).'/vendor/autoload.php';
        if (!class_exists(\Dompdf\Dompdf::class) || !class_exists(\Dompdf\Options::class))
            throw new RuntimeException('Motor PDF històric WEB no disponible.',503);
        $logo=self::logo();
        if ($logo==='') throw new RuntimeException('Marca de la còpia WEB no disponible.',503);
        $options=new \Dompdf\Options();
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $pdf=new \Dompdf\Dompdf($options);
        $pdf->loadHtml(self::html($row,$logo),'UTF-8');
        $pdf->setPaper('A4','portrait');
        $pdf->render();
        $bytes=$pdf->output();
        if (!self::isCompletePdf($bytes)) throw new RuntimeException('Còpia PDF no disponible.',503);
        return $bytes;
    }
}
