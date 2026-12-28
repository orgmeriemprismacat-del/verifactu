<?php
declare(strict_types=1);
require_once __DIR__.'/ConnexioWeb.php';
require_once __DIR__.'/IntranetStudentIdentityEditor.php';
require_once __DIR__.'/IntranetStudentProvince.php';
require_once __DIR__.'/IntranetStudentProfileDetails.php';
require_once __DIR__.'/IntranetStudentNotesReader.php';
require_once __DIR__.'/IntranetStudentEnrollmentScope.php';

/** Recovery view for the already authorized Consulta alumne READ action.
 * The legacy HTML is never returned unsanitized. Only exact, fresh WEB rows
 * are used, with native escaped markup and an explicit partial-read warning. */
final class IntranetStudentProfileRecovery
{
    public const PROFILE_SQL='SELECT ID,DNI,NOM,COGNOMS,CORREU,TELEFON,ADRECA,Codi_Postal,Poblacio,PERFIL,Titulacio
        FROM inscripcions WHERE DNI=? AND BINARY DNI=BINARY ? ORDER BY DATA_INSC DESC,ID DESC LIMIT 1';
    // Keep recovery independent of the debtor and edition queries. Apply the
    // same original visibility predicate, without reading economic fields.
    public const ENROLLMENTS_SQL='SELECT ID,DNI,ANY,MES,CURS,Grup,TIPUS_INSC,FACTURA_RELACIONADA,`INSC CURS` AS INSCRIT,
        CASE WHEN `INSC CURS`!=\'D\' THEN 1 ELSE 0 END AS VISIBLE_ORIGINAL
        FROM inscripcions WHERE DNI=? AND BINARY DNI=BINARY ? ORDER BY DATA_INSC DESC,ID DESC LIMIT 2001';

    /** Same exact WEB membership/visibility as the primary profile. No
     * course catalog, monetary disposition, or mutation eligibility follows
     * from this snapshot. Verify the anchor before dropping duplicate states. */
    public static function visibleEnrollments(array $rows,string $dni,int $anchorId): array
    {
        if (count($rows)>2000) throw new RuntimeException('Llistat de matrícules massa extens',503);
        if (!$rows || (string)($rows[0]['ID']??'')!==(string)$anchorId)
            throw new RuntimeException('La fitxa ha canviat. Torna a cercar.',409);
        $seen=[];$visible=[];
        foreach ($rows as $row) {
            $id=(string)($row['ID']??'');
            if (!preg_match('/^[1-9][0-9]{0,9}$/D',$id) || (int)$id>2147483647
                || ($row['DNI']??null)!==$dni || isset($seen[$id])
                || !in_array($row['VISIBLE_ORIGINAL']??null,[0,1,'0','1'],true))
                throw new RuntimeException('Àmbit de matrícula incoherent',503);
            $seen[$id]=true;
            if ((int)$row['VISIBLE_ORIGINAL']===1) $visible[]=$row;
        }
        return $visible;
    }

    public static function read(string $dni,string $label): string
    {
        $web=new ConnexioWeb();
        try {
            $web->connectarBD();
            $db=$web->connexio;
            if (!$db instanceof mysqli) throw new RuntimeException('WEB no disponible',503);
            $profile=IntranetStudentIdentityEditor::rows($db,self::PROFILE_SQL,'ss',[$dni,$dni]);
            if (count($profile)!==1 || $profile[0]['DNI']!==$dni) throw new RuntimeException('Alumne no trobat',404);
            $p=$profile[0];
            $p['PROVINCIA']=IntranetStudentProvince::forProfile($web,(int)$p['ID'],$dni,$p['Codi_Postal'],$p['Poblacio']);
            // Optional WEB fields and native visible notes remain independently
            // available when the legacy profile renderer or DOM fails.
            try {
                $detail=IntranetStudentProfileDetails::read((int)$p['ID'],$dni);
                foreach (IntranetStudentProfileDetails::LABELS as $field=>$label) $p[$field]=$detail[$field]??'No consta';
            } catch (Throwable $e) {
                foreach (IntranetStudentProfileDetails::LABELS as $field=>$label) $p[$field]='No disponible';
                error_log('INTRA_DEV_STUDENT_RECOVERY_DETAILS_UNAVAILABLE class='.get_class($e));
            }
            $notes=null;
            try { $notes=IntranetStudentNotesReader::read($dni,false); }
            catch (Throwable $e) { error_log('INTRA_DEV_STUDENT_RECOVERY_NOTES_UNAVAILABLE class='.get_class($e)); }
            $rows=null;
            try {
                $rows=self::visibleEnrollments(IntranetStudentIdentityEditor::rows($db,self::ENROLLMENTS_SQL,'ss',[$dni,$dni]),$dni,(int)$p['ID']);
            } catch (Throwable $e) {
                if (!$e instanceof mysqli_sql_exception && $e->getCode()===409) throw $e;
                $rows=null;
                error_log('INTRA_DEV_STUDENT_RECOVERY_ENROLLMENTS_UNAVAILABLE class='.get_class($e)
                    .($e instanceof mysqli_sql_exception?' mysql_errno='.(int)$e->getCode().' sqlstate='.$e->getSqlState():''));
            }
            // Do not display a stale profile after concurrent identity changes.
            $fresh=IntranetStudentIdentityEditor::rows($db,self::PROFILE_SQL,'ss',[$dni,$dni]);
            if (count($fresh)!==1 || $fresh[0]!==$profile[0]) throw new RuntimeException('La fitxa ha canviat. Torna a cercar.',409);
            return self::render($p,$rows,$label,$notes);
        } finally { $web->desconectarBD(); }
    }

    public static function render(array $p,?array $rows,string $label,?string $notes=null): string
    {
        $esc=static fn(mixed $v):string=>htmlspecialchars((string)($v??''),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $html='<div class="card-body"><p class="title">'.$esc($label).'</p>'
            .'<p role="status" class="alert alert-warning">Fitxa parcial: la visualització completa no està disponible. '
            .'Dades històriques WEB verificades; no s’acrediten pagaments, certificats ni morositat en aquesta vista. '
            .'<button type="button" class="btn btn-outline-primary btn-sm v12-retry-profile">Torna a consultar la fitxa</button></p>'
            .'<section id="prisma-recovered-profile" class="v12-recovery-card" data-v12-anchor-id="'.$esc($p['ID']??'').'"><header><h3>Dades personals</h3><span>Última matrícula</span></header>'
            .'<div class="v12-recovery-body"><h4 class="v12-profile-name">'.$esc($p['NOM']??'').' '.$esc($p['COGNOMS']??'').'</h4><dl class="v12-recovery-grid">';
        foreach (['NOM'=>'Nom','COGNOMS'=>'Cognoms','TIPUS_DOCUMENT'=>'Tipus de document','DNI'=>'NIF/NIE','PAIS_EMISSOR_DOCUMENT'=>'País emissor','CORREU'=>'Email','TELEFON'=>'Telèfon','ADRECA'=>'Adreça',
            'Codi_Postal'=>'Codi postal','Poblacio'=>'Població','PROVINCIA'=>'Província','PAIS_DOMICILI'=>'País','PERFIL'=>'Treballa a','Titulacio'=>'Titulació'] as $name=>$title) {
            $html.='<div><dt class="v12-field-label">'.$esc($title).'</dt><dd'.($name==='DNI'?' id="v12-recovered-dni"':'').'>'.$esc($p[$name]??'No consta').'</dd></div>';
        }
        $html.='</dl></div></section><section class="v12-recovery-card"><header><h3>Inscripcions WEB</h3>'
            .($rows!==null?'<span>'.count($rows).' registres</span>':'').'</header><div class="v12-recovery-body">';
        $noteSection='<section id="observacions-generals" class="v12-recovery-card v12-recovered-notes" data-v12-notes-readonly="1" aria-label="Observacions generals">'.($notes??IntranetStudentNotesReader::unavailable()).'</section>';
        if ($rows===null) return $html.'<p role="status">No s’ha pogut recuperar el conjunt complet de matrícules.</p></div></section>'.$noteSection.'</div>';
        if ($rows===[]) return $html.'<p role="status">No hi ha inscripcions consultables.</p></div></section>'.$noteSection.'</div>';
        $html.='<div class="v12-recovery-table v3-rows"><table class="table table-striped v12-enrollment-table v12-recovery-enrollment-table"><thead><tr>';
        foreach (['Tipus','Any','Mes','Curs','Inscrit','Aula','Accions'] as $heading) $html.='<th scope="col">'.$heading.'</th>';
        $html.='</tr></thead><tbody>';
        $types=['I'=>['Individual','lightBlue'],'R'=>['REGAL','lightGreen'],'P'=>['PACK','lightPurple'],'G'=>['GRUP','lightOrange']];
        $states=['1'=>['INSCRIT','green'],'0'=>['NO INSCRIT','amber'],'X'=>['BAIXA','red'],'C'=>['CANVI','purple'],'M'=>['MORÒS','red']];
        foreach ($rows as $r) {
            $id=(string)($r['ID']??'');
            $kind=(string)($r['TIPUS_INSC']??'');$state=(string)($r['INSCRIT']??'');
            [$kindLabel,$kindClass]=$types[$kind]??[$kind!==''?$kind:'No consta',''];
            [$stateLabel,$stateClass]=$states[$state]??[$state!==''?$state:'No consta','grey'];
            $html.='<tr data-v12-incomplete="1" data-v12-invoice-linked="'.(IntranetStudentEnrollmentScope::hasInvoiceReference($r['FACTURA_RELACIONADA']??null)?'1':'0').'"><td><span class="v12-scope-kind '.$kindClass.'">'.$esc($kindLabel).'</span></td>'
                .'<td>'.$esc($r['ANY']??'').'</td><td>'.$esc($r['MES']??'').'</td><td>'.$esc($r['CURS']??'').'</td>'
                .'<td><span class="v3-state v3-'.$stateClass.'">'.$esc($stateLabel).'</span></td><td>'.$esc($r['Grup']??'').'</td><td>';
            if (preg_match('/^[1-9][0-9]{0,9}$/D',$id)===1 && (int)$id<=2147483647) {
                $html.='<div class="v12-action-strip"><button type="button" class="material-icons btn p-0 border-0 v12-scoped-info" id="scope-info-'.$id.'" data-enrollment-id="'.$id.'" title="Consulta informació" aria-label="Consulta informació de la matrícula">info</button></div>';
            }
            $html.='</td></tr>';
        }
        return $html.'</tbody></table></div></div></section>'.$noteSection.'</div>';
    }
}
