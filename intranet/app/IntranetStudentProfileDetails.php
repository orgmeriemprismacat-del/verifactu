<?php
declare(strict_types=1);
require_once __DIR__.'/ConnexioWeb.php';
require_once __DIR__.'/IntranetStudentIdentityEditor.php';

/** Read the optional V12 fields for the exact displayed historical enrollment.
 * Missing columns are not inferred from document format, address or nationality. */
final class IntranetStudentProfileDetails
{
    public const LABELS=['TIPUS_DOCUMENT'=>'TIPUS DE DOCUMENT','PAIS_EMISSOR_DOCUMENT'=>'PAÍS EMISSOR','PAIS_DOMICILI'=>'PAÍS'];
    public static function read(int $id,string $dni): array
    {
        $web=new ConnexioWeb();
        try {
            $web->connectarBD();
            $db=$web->connexio;
            $columns=IntranetStudentIdentityEditor::rows($db,"SELECT COLUMN_NAME FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'
                AND COLUMN_NAME IN ('TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT','PAIS_DOMICILI')",'',[]);
            $known=array_column($columns,'COLUMN_NAME');
            $fields=[];
            foreach (self::LABELS as $field=>$label) $fields[]=in_array($field,$known,true)?$field:'NULL AS '.$field;
            $rows=IntranetStudentIdentityEditor::rows($db,'SELECT ID,DNI,'.implode(',',$fields)
                .' FROM inscripcions WHERE ID=? AND BINARY DNI=BINARY ? LIMIT 2','is',[$id,$dni]);
            if (count($rows)!==1 || $rows[0]['DNI']!==$dni) throw new RuntimeException('Fitxa modificada',409);
            return $rows[0];
        } finally { $web->desconectarBD(); }
    }

    /** Enrich only the already sanitized fragment; never splice unescaped values. */
    public static function enrich(string $html,string $dni): string
    {
        $dom=new DOMDocument('1.0','UTF-8');
        $prior=libxml_use_internal_errors(true);
        try {
            if (!$dom->loadHTML('<!doctype html><html><head><meta charset="utf-8"></head><body><div id="v12-root">'.$html.'</div></body></html>',LIBXML_NONET)) return $html;
            $xp=new DOMXPath($dom);
            $id=$xp->query('//*[@id="dades-personals"]//*[@id="id-cercat"]');
            $target=$xp->query('//*[@id="dades-personals"]//*[contains(concat(" ",normalize-space(@class)," ")," apartat ")]');
            if ($id->length!==1 || $target->length!==1 || !ctype_digit(trim($id->item(0)->textContent))) return $html;
            try { $row=self::read((int)trim($id->item(0)->textContent),$dni); }
            catch (Throwable $e) {
                error_log('INTRA_STUDENT_PROFILE_DETAILS_UNAVAILABLE class='.get_class($e)
                    .($e instanceof mysqli_sql_exception?' mysql_errno='.(int)$e->getCode().' sqlstate='.$e->getSqlState():''));
                $row=[];
            }
            foreach (self::LABELS as $field=>$label) {
                $wrap=$dom->createElement('div');
                $wrap->setAttribute('class','field-wrap v12-profile-extra');
                $wrap->setAttribute('data-profile-field',$field);
                $name=$dom->createElement('label');
                $name->appendChild($dom->createTextNode($label));
                $value=$dom->createElement('div');
                $value->setAttribute('class','form-control no-edit');
                $value->appendChild($dom->createTextNode($row[$field]??($row===[]?'No disponible':'No consta')));
                $wrap->appendChild($name); $wrap->appendChild($value); $target->item(0)->appendChild($wrap);
            }
            // The original renderer may use a case-insensitive DNI lookup.
            // Replace its notes with the exact native read, even when it succeeded.
            $notes=$xp->query('//*[@id="observacions-generals"]');
            if ($notes->length===1) {
                require_once __DIR__.'/IntranetStudentNotesReader.php';
                try { $noteHtml=IntranetStudentNotesReader::read($dni); }
                catch (Throwable $e) {
                    error_log('INTRA_STUDENT_NOTES_UNAVAILABLE class='.get_class($e)
                        .($e instanceof mysqli_sql_exception?' mysql_errno='.(int)$e->getCode().' sqlstate='.$e->getSqlState():''));
                    $noteHtml='<p class="titol-apartat">Observacions generals</p><p class="alert alert-warning w-100" role="status">No s’han pogut consultar les observacions. <button type="button" class="btn btn-outline-primary btn-sm v12-retry-notes">Torna-ho a provar</button></p>';
                }
                $section=$notes->item(0);
                $fragment=$dom->createDocumentFragment();
                if ($fragment->appendXML($noteHtml)) {
                    while ($section->firstChild) $section->removeChild($section->firstChild);
                    $section->appendChild($fragment);
                } else {
                    // Discard the less restrictive legacy read on parse failure.
                    while ($section->firstChild) $section->removeChild($section->firstChild);
                    $section->appendChild($dom->createTextNode('Observacions no disponibles.'));
                }
            }
            $root=$xp->query('//*[@id="v12-root"]')->item(0);
            $out='';
            foreach ($root->childNodes as $child) $out.=$dom->saveHTML($child);
            return $out;
        } finally { libxml_clear_errors(); libxml_use_internal_errors($prior); }
    }
}
