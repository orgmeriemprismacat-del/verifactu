<?php
declare(strict_types=1);
require_once __DIR__.'/ConnexioWeb.php';
require_once __DIR__.'/ConnexioGestio.php';
require_once __DIR__.'/IntranetStudentIdentityEditor.php';

/** Same visible notes as the original, scoped by exact historical DNI. */
final class IntranetStudentNotesReader
{
    public const SQL='SELECT ID,observacio,data,qui FROM aobservacions
        WHERE DNI=? AND BINARY DNI=BINARY ? AND VISIBLE=1 ORDER BY data DESC,ID DESC LIMIT 1001';
    public const IDENTITY_LOCK = 'prisma:academic-identity-projection';

    /** WEB proves the historical DNI; GESTIO owns the observation journal. */
    public static function withStudent(string $dni, callable $work, bool $write=false): mixed
    {
        $web=new ConnexioWeb();
        $locked=false;
        try {
            $web->connectarBD();
            $db=$web->connexio;
            if ($write) {
                if (getenv('SIF_ENV')!=='development') throw new RuntimeException('Observacions no disponibles',503);
                // Same WEB authority and lock as the direct identity writer.
                $primary=$db->query("SELECT DATABASE(),@@GLOBAL.read_only,@@GLOBAL.super_read_only")->fetch_row();
                if (($primary[0]??null)!=='web_dev' || (int)($primary[1]??1)!==0 || (int)($primary[2]??1)!==0)
                    throw new RuntimeException('Autoritat WEB no disponible',503);
                $row=$db->query("SELECT GET_LOCK('".self::IDENTITY_LOCK."',3)")->fetch_row();
                if ((int)($row[0]??0)!==1) throw new RuntimeException('Revisa la fitxa abans de tornar-ho a provar',409);
                $locked=true;
            }
            $scope=IntranetStudentIdentityEditor::rows($db,'SELECT ID FROM inscripcions WHERE DNI=? AND BINARY DNI=BINARY ? LIMIT 1','ss',[$dni,$dni]);
            if (!$scope) throw new RuntimeException('Alumne no trobat',404);
            return $work();
        } finally {
            if ($locked) {
                try { $web->connexio->query("SELECT RELEASE_LOCK('".self::IDENTITY_LOCK."')"); } catch (Throwable) {}
            }
            $web->desconectarBD();
        }
    }

    public static function read(string $dni,bool $editable=true): string
    {
        return self::withStudent($dni,static function() use($dni,$editable):string {
            $gestio=new ConnexioGestio();
            try {
                $gestio->connectarBD();
                return self::render(IntranetStudentIdentityEditor::rows($gestio->connexio,self::SQL,'ss',[$dni,$dni]),$editable);
            } finally { $gestio->desconectarBD(); }
        });
    }

    /** The caller holds the academic identity lock. Never read or move notes via WEB. */
    public static function hasHistoricalReferences(string $old,string $new): bool
    {
        $gestio=new ConnexioGestio();
        try {
            $gestio->connectarBD();
            $db=$gestio->connexio;
            $primary=$db->query("SELECT DATABASE(),@@GLOBAL.read_only,@@GLOBAL.super_read_only")->fetch_row();
            if (($primary[0]??null)!=='gestio_dev' || (int)($primary[1]??1)!==0 || (int)($primary[2]??1)!==0)
                throw new RuntimeException('Autoritat GESTIÓ no disponible',503);
            return IntranetStudentIdentityEditor::rows($db,'SELECT ID FROM aobservacions WHERE DNI IN (?,?) LIMIT 1','ss',[$old,$new])!==[];
        } finally { $gestio->desconectarBD(); }
    }
    /** Keep initial errors, excessive histories and verified empty results distinct. */
    public static function unavailable(): string
    {
        return self::status('unavailable','No s’han pogut consultar les observacions.');
    }

    private static function status(string $state,string $message): string
    {
        return '<p class="titol-apartat d-flex">Observacions generals</p>'
            .'<div class="v12-note-list w-100" data-v12-notes-state="'.$state.'">'
            .'<p class="v12-notes-status" role="status">'.htmlspecialchars($message,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</p>'
            .'<button type="button" class="btn btn-outline-primary btn-sm v12-retry-notes">Torna a consultar</button></div>';
    }

    public static function render(array $rows,bool $editable=true): string
    {
        if (count($rows)>1000) return self::status('limit','Històric massa extens. Cal revisar les observacions abans d’editar.');
        $esc=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $html='<p class="titol-apartat d-flex">Observacions generals '.($editable?'<button type="button" class="btn btn-outline-primary btn-sm afegir-observacio ms-auto" style="display:none">Afegeix observació</button>':'').'</p><div class="v12-note-list w-100" data-v12-notes-state="ready">';
        if (!$rows) return $html.'<p class="text-muted">No n’hi ha cap.</p></div>';
        foreach ($rows as $row) {
            $id=(string)$row['ID'];
            if (!ctype_digit($id) || (int)$id<1 || (int)$id>2147483647) throw new RuntimeException('Observació no vàlida',503);
            $html.='<div class="v12-note-row"><div><strong>'.$esc($row['qui']).'</strong><small>'.$esc($row['data']).'</small></div><p>'.$esc($row['observacio']) .'</p>'.($editable?'<button type="button" id="amagar-'.$id.'" class="btn btn-outline-secondary btn-sm amagar-observacio" style="display:none">Amaga</button>':'').'</div>';
        }
        return $html.'</div>';
    }
}
