<?php
declare(strict_types=1);
require_once __DIR__.'/ConnexioWeb.php';
require_once __DIR__.'/IntranetStudentIdentityEditor.php';

/** Same visible notes as the original, scoped by exact historical DNI. */
final class IntranetStudentNotesReader
{
    public const SQL='SELECT ID,observacio,data,qui FROM aobservacions
        WHERE DNI=? AND BINARY DNI=BINARY ? AND VISIBLE=1 ORDER BY data DESC,ID DESC LIMIT 1001';
    public static function read(string $dni,bool $editable=true): string
    {
        $web=new ConnexioWeb();
        try {
            $web->connectarBD();
            $db=$web->connexio;
            $scope=IntranetStudentIdentityEditor::rows($db,'SELECT ID FROM inscripcions WHERE DNI=? AND BINARY DNI=BINARY ? LIMIT 1','ss',[$dni,$dni]);
            if (!$scope) throw new RuntimeException('Alumne no trobat',404);
            return self::render(IntranetStudentIdentityEditor::rows($db,self::SQL,'ss',[$dni,$dni]),$editable);
        } finally { $web->desconectarBD(); }
    }
    public static function render(array $rows,bool $editable=true): string
    {
        $esc=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $html='<p class="titol-apartat d-flex">Observacions generals '.($editable?'<button type="button" class="btn btn-outline-primary btn-sm afegir-observacio ms-auto" style="display:none">Afegeix observació</button>':'').'</p><div class="v12-note-list w-100">';
        if (count($rows)>1000) return $html.'<p role="status">Històric massa extens. Cal revisar les observacions.</p></div>';
        if (!$rows) return $html.'<p class="text-muted">No n’hi ha cap.</p></div>';
        foreach ($rows as $row) {
            $id=(string)$row['ID'];
            if (!ctype_digit($id) || (int)$id<1 || (int)$id>2147483647) throw new RuntimeException('Observació no vàlida',503);
            $html.='<div class="v12-note-row"><div><strong>'.$esc($row['qui']).'</strong><small>'.$esc($row['data']).'</small></div><p>'.$esc($row['observacio']) .'</p>'.($editable?'<button type="button" id="amagar-'.$id.'" class="btn btn-outline-secondary btn-sm amagar-observacio" style="display:none">Amaga</button>':'').'</div>';
        }
        return $html.'</div>';
    }
}
