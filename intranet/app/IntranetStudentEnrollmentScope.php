<?php
declare(strict_types=1);

require_once __DIR__.'/ConnexioWeb.php';
require_once __DIR__.'/IntranetStudentIdentityEditor.php';

/**
 * Authoritative, exact WEB membership for the main student screen.
 * Legacy course/jornada joins are presentation evidence, not proof of
 * ownership or completeness. No fiscal or academic mutation is performed.
 */
final class IntranetStudentEnrollmentScope
{
    // Preserve the original non-duplicate visibility and debtor predicate,
    // evaluated under WEB's existing column collation. Only DNI is compared
    // byte-for-byte, as in the other native student readers.
    public const SQL='SELECT ID,DNI,ANY,MES,CURS,Grup,TIPUS_INSC,FACTURA_RELACIONADA,`INSC CURS` AS INSCRIT,
        CASE WHEN `INSC CURS`!=\'D\' THEN 1 ELSE 0 END AS VISIBLE_ORIGINAL,
        CASE WHEN `INSC CURS`=\'M\' AND ENTITAT!=\'\' AND ENTITAT IS NOT NULL THEN 1 ELSE 0 END AS DEUTOR
        FROM inscripcions WHERE DNI=? AND BINARY DNI=BINARY ?
        ORDER BY DATA_INSC DESC,ID DESC LIMIT 2001';

    public static function read(string $html,string $dni): string
    {
        $web=new ConnexioWeb();
        try {
            $web->connectarBD();
            $rows=IntranetStudentIdentityEditor::rows($web->connexio,self::SQL,'ss',[$dni,$dni]);
            return self::reconcile($html,$dni,$rows);
        } finally { $web->desconectarBD(); }
    }

    private static function id(mixed $value): ?string
    {
        $id=(string)$value;
        return preg_match('/^[1-9][0-9]{0,9}$/D',$id)===1 && (int)$id<=2147483647?$id:null;
    }

    /** Original WEB reference, not inferred from payment, course or person. */
    public static function hasInvoiceReference(mixed $value): bool
    {
        return self::id($value)!==null;
    }

    private static function element(DOMDocument $dom,string $tag,string $text='',array $attrs=[]): DOMElement
    {
        $element=$dom->createElement($tag);
        foreach ($attrs as $name=>$value) $element->setAttribute($name,$value);
        if ($text!=='') $element->appendChild($dom->createTextNode($text));
        return $element;
    }

    private static function state(mixed $code): string
    {
        return ['1'=>'INSCRIT','0'=>'NO INSCRIT','X'=>'BAIXA','C'=>'CANVI','D'=>'DUPLICAT','M'=>'MORÒS'][(string)$code]
            ?? ((string)$code!==''?(string)$code:'No consta');
    }

    // Only the historical, exact WEB fields; no inferred title, payment
    // status, certificate availability or mutation controls.
    private static function partialRow(DOMDocument $dom,array $row): DOMElement
    {
        $id=(string)$row['ID'];
        $kind=(string)($row['TIPUS_INSC']??'');
        $types=['I'=>['Individual','lightBlue'],'R'=>['REGAL','lightGreen'],'P'=>['PACK','lightPurple'],'G'=>['GRUP','lightOrange']];
        [$label,$style]=$types[$kind]??[$kind!==''?$kind:'No consta',''];
        $tr=self::element($dom,'tr','',['data-v12-incomplete'=>'1','data-v12-invoice-linked'=>self::hasInvoiceReference($row['FACTURA_RELACIONADA']??null)?'1':'0']);
        $cell=self::element($dom,'td');
        $cell->appendChild(self::element($dom,'span',$label,['class'=>'v12-scope-kind '.$style]));
        $tr->appendChild($cell);
        foreach (['ANY','MES','CURS'] as $name) $tr->appendChild(self::element($dom,'td',(string)($row[$name]??'')));
        $cell=self::element($dom,'td');
        $cell->appendChild(self::element($dom,'span',self::state($row['INSCRIT']??null)));
        $tr->appendChild($cell);
        $tr->appendChild(self::element($dom,'td','Dades de l’edició no verificades · matrícula '.$id,['class'=>'v12-scope-partial-title']));
        $cell=self::element($dom,'td');
        $cell->appendChild(self::element($dom,'button','info',[
            // Deliberately separate from .cns-academic-enrollment: other
            // modules enumerate that class for economic destinations. A
            // partial catalog record is not additional economic eligibility.
            'type'=>'button','class'=>'material-icons btn p-0 border-0 v12-scoped-info',
            'id'=>'scope-info-'.$id,'data-enrollment-id'=>$id,'title'=>'Consulta informació','aria-label'=>'Consulta informació de la matrícula'
        ]));
        $tr->appendChild($cell);
        $tr->appendChild(self::element($dom,'td',$kind,['class'=>'d-none']));
        return $tr;
    }

    private static function enrollmentId(DOMXPath $xp,DOMElement $row): ?string
    {
        $items=$xp->query('.//*[contains(concat(" ",normalize-space(@class)," ")," cns-academic-enrollment ")]',$row);
        if ($items->length!==1 || !preg_match('/^info-academic-([1-9][0-9]{0,9})$/D',$items->item(0)->getAttribute('id'),$m)) return null;
        return self::id($m[1]);
    }

    /**
     * Pure DOM reconciliation, also exercised without DB. Primary profile
     * anchor and each displayed enrollment must belong to the exact snapshot.
     * Rows omitted by the old catalog joins remain visible using WEB evidence.
     */
    public static function reconcile(string $html,string $dni,array $rows): string
    {
        if (!$rows) throw new RuntimeException('Alumne no trobat',404);
        if (count($rows)>2000) throw new RuntimeException('Llistat de matrícules massa extens',503);
        $expected=[];$seen=[];$debtor=false;
        foreach ($rows as $row) {
            $id=self::id($row['ID']??null);
            if ($id===null || ($row['DNI']??null)!==$dni || isset($seen[$id])) throw new RuntimeException('Àmbit de matrícula incoherent',503);
            $seen[$id]=true;
            if ((int)($row['VISIBLE_ORIGINAL']??0)===1) $expected[$id]=$row;
            if ((int)($row['DEUTOR']??0)===1) $debtor=true;
        }
        $dom=new DOMDocument('1.0','UTF-8');
        $prior=libxml_use_internal_errors(true);
        try {
            if (!$dom->loadHTML('<!doctype html><html><head><meta charset="utf-8"></head><body><div id="v12-scope-root">'.$html.'</div></body></html>',LIBXML_NONET))
                throw new RuntimeException('Fitxa no disponible',503);
            $xp=new DOMXPath($dom);
            $profile=$xp->query('//*[@id="dades-personals"]');
            $anchor=$xp->query('//*[@id="dades-personals"]//*[@id="id-cercat"]');
            if ($profile->length!==1 || $anchor->length!==1) throw new RuntimeException('Fitxa no verificable',503);
            if (self::id(trim($anchor->item(0)->textContent))!==self::id($rows[0]['ID']))
                throw new RuntimeException('La fitxa ha canviat. Torna a cercar.',409);
            $groups=[];
            foreach (['tots-cursos','cursos-pendents','cursos-actius','cursos-acabats','cursos-congelats'] as $name) {
                $nodes=$xp->query('//*[@id="'.$name.'"]');
                if ($nodes->length!==1) throw new RuntimeException('Grup de matrícules no verificable',503);
                $groups[$name]=$nodes->item(0);
            }

            // Do not attribute data from a collation-equivalent other DNI.
            // Ambiguous catalog joins are reduced to a native partial row.
            $ambiguous=[];$groupRows=[];
            foreach ($groups as $name=>$group) {
                $groupRows[$name]=[];
                foreach (iterator_to_array($xp->query('.//tbody/tr',$group)) as $tr) {
                    $id=self::enrollmentId($xp,$tr);
                    if ($id===null || !isset($expected[$id])) {
                        $tr->parentNode?->removeChild($tr);
                        continue;
                    }
                    $tr->setAttribute('data-v12-invoice-linked',self::hasInvoiceReference($expected[$id]['FACTURA_RELACIONADA']??null)?'1':'0');
                    if (isset($groupRows[$name][$id])) {
                        if ($dom->saveHTML($groupRows[$name][$id])!==$dom->saveHTML($tr)) $ambiguous[$id]=true;
                        $tr->parentNode?->removeChild($tr);
                        continue;
                    }
                    $groupRows[$name][$id]=$tr;
                }
            }

            // A course finishing today was returned by both of the original
            // inclusive date queries. Preserve its active state until tomorrow.
            // Each enrollment is shown in only one grouped section.
            $assigned=[];
            foreach ($groupRows as $name=>$sectionRows) {
                foreach ($sectionRows as $id=>$tr) {
                    if (isset($ambiguous[$id]) || ($name!=='tots-cursos' && isset($assigned[$id]))) {
                        $tr->parentNode?->removeChild($tr);
                        unset($groupRows[$name][$id]);
                    } elseif ($name!=='tots-cursos') {
                        $assigned[$id]=true;
                    }
                }
            }

            $all=$groups['tots-cursos'];
            $all->setAttribute('data-v12-verified-count',(string)count($expected));
            $missing=array_diff_key($expected,$groupRows['tots-cursos']);
            if ($missing) {
                $tbody=$xp->query('.//table/tbody',$all)->item(0);
                if (!$tbody instanceof DOMElement) {
                    if (!$xp->query('./*[contains(concat(" ",normalize-space(@class)," ")," titol-apartat ")]',$all)->length)
                        $all->appendChild(self::element($dom,'p','Totes les inscripcions',['class'=>'titol-apartat']));
                    $table=self::element($dom,'table','',['class'=>'table table-striped table-hover text-center']);
                    $head=self::element($dom,'thead');$tr=self::element($dom,'tr');
                    foreach (['TIPUS','ANY','MES','CURS','INSCRIT','TÍTOL','ACCIONS'] as $label)
                        $tr->appendChild(self::element($dom,'th',$label,['scope'=>'col']));
                    $head->appendChild($tr);$table->appendChild($head);
                    $tbody=self::element($dom,'tbody');$table->appendChild($tbody);$all->appendChild($table);
                }
                foreach ($missing as $row) $tbody->appendChild(self::partialRow($dom,$row));
                $all->insertBefore(self::element($dom,'p','Algunes matrícules tenen dades de l’edició no verificades. Es mostren les referències WEB exactes, sense donar per disponibles les altres accions.',['class'=>'v12-scope-notice','role'=>'status']),$all->firstChild);
            }
            // Remove the former collation-sensitive debtor badge and replace
            // it with the original predicate on the exact native membership.
            foreach (iterator_to_array($xp->query('//*[@id="moros"] | //p[normalize-space(.)="Estat de morositat no disponible."]')) as $node)
                $node->parentNode?->removeChild($node);
            if ($debtor) {
                $badge=self::element($dom,'p','DEUTOR',['id'=>'moros','class'=>'badge text-center bg-danger v12-scope-debtor']);
                $profile->item(0)->parentNode->insertBefore($badge,$profile->item(0)->nextSibling);
            }
            if (!$expected) {
                $message=self::element($dom,'p','No hi ha inscripcions consultables.',['class'=>'v12-scope-empty','role'=>'status']);
                $profile->item(0)->parentNode->insertBefore($message,$profile->item(0)->nextSibling);
            }
            $root=$xp->query('//*[@id="v12-scope-root"]')->item(0);
            $out='';
            foreach ($root->childNodes as $child) $out.=$dom->saveHTML($child);
            return $out;
        } finally {libxml_clear_errors();libxml_use_internal_errors($prior);}
    }
}
