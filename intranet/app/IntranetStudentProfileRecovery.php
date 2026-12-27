<?php
declare(strict_types=1);
require_once __DIR__.'/ConnexioWeb.php';
require_once __DIR__.'/IntranetStudentIdentityEditor.php';
require_once __DIR__.'/IntranetStudentProvince.php';
require_once __DIR__.'/IntranetStudentProfileDetails.php';
require_once __DIR__.'/IntranetStudentNotesReader.php';
require_once __DIR__.'/IntranetConsultaInformacioFields.php';

/** Recovery view for the already authorized Consulta alumne READ action.
 * The legacy HTML is never returned unsanitized. Only exact, fresh WEB rows
 * are used, with native escaped markup and an explicit partial-read warning. */
final class IntranetStudentProfileRecovery
{
    public const PROFILE_SQL='SELECT ID,DNI,NOM,COGNOMS,CORREU,TELEFON,ADRECA,Codi_Postal,Poblacio,PERFIL,Titulacio
        FROM inscripcions WHERE DNI=? AND BINARY DNI=BINARY ? ORDER BY DATA_INSC DESC,ID DESC LIMIT 1';
    public const ENROLLMENTS_SQL='SELECT ID,ANY,MES,CURS,Grup,`INSC CURS` AS INSCRIT FROM inscripcions
        WHERE DNI=? AND BINARY DNI=BINARY ? ORDER BY DATA_INSC DESC,ID DESC LIMIT 2001';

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
                $rows=IntranetStudentIdentityEditor::rows($db,self::ENROLLMENTS_SQL,'ss',[$dni,$dni]);
                if (count($rows)>2000) $rows=null;
            } catch (Throwable $e) {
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
            .'<section id="prisma-recovered-profile" class="v12-recovery-card"><header><h3>Dades personals</h3><span>Última matrícula</span></header>'
            .'<div class="v12-recovery-body"><h4 class="v12-profile-name">'.$esc($p['NOM']??'').' '.$esc($p['COGNOMS']??'').'</h4><dl class="v12-recovery-grid">';
        foreach (['NOM'=>'Nom','COGNOMS'=>'Cognoms','TIPUS_DOCUMENT'=>'Tipus de document','DNI'=>'NIF/NIE','PAIS_EMISSOR_DOCUMENT'=>'País emissor','CORREU'=>'Email','TELEFON'=>'Telèfon','ADRECA'=>'Adreça',
            'Codi_Postal'=>'Codi postal','Poblacio'=>'Població','PROVINCIA'=>'Província','PAIS_DOMICILI'=>'País','PERFIL'=>'Treballa a','Titulacio'=>'Titulació'] as $name=>$title) {
            $html.='<div><dt class="v12-field-label">'.$esc($title).'</dt><dd>'.$esc($p[$name]??'No consta').'</dd></div>';
        }
        $html.='</dl></div></section><section class="v12-recovery-card"><header><h3>Inscripcions WEB</h3></header><div class="v12-recovery-body">';
        $noteSection='<section class="v12-recovery-card v12-recovery-body" aria-label="Observacions generals">'.($notes??'<h3>Observacions generals</h3><p role="status">No s’han pogut consultar les observacions.</p>').'</section>';
        if ($rows===null) return $html.'<p role="status">No s’ha pogut recuperar el conjunt complet de matrícules.</p></div></section>'.$noteSection.'</div>';
        $html.='<div class="v12-recovery-table"><table class="table table-striped"><thead><tr><th>Edició</th><th>Curs</th><th>Aula</th><th>Estat WEB</th><th>Consulta</th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $id=(string)($r['ID']??'');
            $html.='<tr><td>'.$esc($r['ANY']??'').'/'.$esc($r['MES']??'').'</td><td>'.$esc($r['CURS']??'')
                .'</td><td>'.$esc($r['Grup']??'').'</td><td>'.$esc(IntranetConsultaInformacioFields::label('INSCRIT',$r['INSCRIT']??null)).'</td><td>';
            if (preg_match('/^[1-9][0-9]{0,9}$/D',$id)===1 && (int)$id<=2147483647) {
                $html.='<button type="button" class="material-icons btn p-0 border-0 cns-academic-enrollment" id="info-academic-'.$id.'" aria-label="Consulta informació">info</button>';
            }
            $html.='</td></tr>';
        }
        return $html.'</tbody></table></div></div></section>'.$noteSection.'</div>';
    }
}
