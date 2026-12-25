<?php
declare(strict_types=1);
require_once __DIR__.'/ConnexioWeb.php';

/** Domicile province, not fiscal address or nationality. WEB has no stored
 * enrollment province in the original schema. The original population catalog
 * validates CP + city, and its historical catalog links the province by ID. */
final class IntranetStudentProvince
{
    public const SQL = 'SELECT DISTINCT p.provincia FROM poblacions_antic a
        JOIN provincies p ON p.id=a.id_provincia
        WHERE a.codi_postal=? AND a.poblacio=?
        AND EXISTS (SELECT 1 FROM poblacions b WHERE b.CP=? AND b.POBLE=?)
        LIMIT 2';

    public static function eligible(?string $country, ?string $postal, ?string $city): bool
    {
        return ($country===null || $country==='' || $country==='ES')
            && is_string($postal) && preg_match('/^[0-9]{5}$/D',$postal)===1
            && is_string($city) && trim($city)!=='';
    }

    /** Duplicate town names may map to distinct provinces: never choose one. */
    public static function label(array $matches): string
    {
        if (count($matches)!==1 || !is_string($matches[0]) || trim($matches[0])==='') return 'No acreditada';
        return $matches[0].' (catàleg WEB)';
    }

    public static function read(ConnexioWeb $web, ?string $country, ?string $postal, ?string $city): string
    {
        if (!self::eligible($country,$postal,$city)) return 'No acreditada';
        try {
            $stmt=$web->prepareIndependent(self::SQL);
            try {
                if (!$stmt->bind_param('ssss',$postal,$city,$postal,$city) || !$stmt->execute()
                    || !$stmt->store_result() || !$stmt->bind_result($province)) throw new RuntimeException('Lectura de província no disponible',503);
                $matches=[];
                while (($status=$stmt->fetch())===true) $matches[]=$province;
                if ($status===false || count($matches)!==(int)$stmt->num_rows) throw new RuntimeException('Lectura de província incompleta',503);
                return self::label($matches);
            } finally { $stmt->close(); }
        } catch (Throwable $e) {
            error_log('INTRA_STUDENT_PROVINCE_UNAVAILABLE class='.get_class($e)
                .($e instanceof mysqli_sql_exception?' mysql_errno='.(int)$e->getCode().' sqlstate='.$e->getSqlState():''));
            return 'Catàleg de províncies no disponible';
        }
    }

    /** The profile's last enrollment is authoritative; no lookup by DNI alone.
     * Preserve an unrecorded country and reject a changed address snapshot. */
    public static function forProfile(ConnexioWeb $web, int $id, string $dni, ?string $postal, ?string $city): string
    {
        try {
            require_once __DIR__.'/IntranetStudentIdentityEditor.php';
            $db=$web->connexio;
            if (!$db instanceof mysqli) throw new RuntimeException('WEB no disponible',503);
            $columns=IntranetStudentIdentityEditor::rows($db,
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions' AND COLUMN_NAME='PAIS_DOMICILI'",'',[]);
            $country=$columns!==[]?'PAIS_DOMICILI':'NULL AS PAIS_DOMICILI';
            $rows=IntranetStudentIdentityEditor::rows($db,
                'SELECT Codi_Postal,Poblacio,'.$country.' FROM inscripcions WHERE ID=? AND BINARY DNI=BINARY ? LIMIT 2','is',[$id,$dni]);
            if (count($rows)!==1 || $rows[0]['Codi_Postal']!==$postal || $rows[0]['Poblacio']!==$city)
                return 'No acreditada';
            return self::read($web,$rows[0]['PAIS_DOMICILI'],$postal,$city);
        } catch (Throwable $e) {
            error_log('INTRA_STUDENT_PROVINCE_PROFILE_UNAVAILABLE class='.get_class($e));
            return 'Catàleg de províncies no disponible';
        }
    }
}
