<?php
declare(strict_types=1);

/** Read-only, fail-closed preflight for the GROUP responsible's typed document.
 * No ALTER, invoice, email or enrollment is performed by this class. */
final class Uc118GroupContactSchemaGuard
{
    public static function assertReady(mysqli $db): void
    {
        $stmt = $db->prepare(
            "SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, IS_NULLABLE, EXTRA " .
            "FROM information_schema.COLUMNS " .
            "WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='respGrups' " .
            "AND COLUMN_NAME IN ('DNI','TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT')"
        );
        if (!$stmt) throw new RuntimeException('UC118_CONTACT_SCHEMA_PREFLIGHT_UNAVAILABLE');
        try {
            if (!$stmt->execute()) throw new RuntimeException('UC118_CONTACT_SCHEMA_PREFLIGHT_UNAVAILABLE');
            $name=$type=$length=$nullable=$extra=null;
            if (!$stmt->bind_result($name,$type,$length,$nullable,$extra)) {
                throw new RuntimeException('UC118_CONTACT_SCHEMA_PREFLIGHT_UNAVAILABLE');
            }
            $columns=[];
            while (($fetched=$stmt->fetch()) === true) {
                if (!is_string($name) || isset($columns[$name])) {
                    throw new RuntimeException('UC118_CONTACT_SCHEMA_PREFLIGHT_UNAVAILABLE');
                }
                $columns[$name]=[
                    'type'=>strtolower((string)$type),
                    'length'=>is_numeric($length) ? (int)$length : 0,
                    'nullable'=>$nullable,
                    'extra'=>$extra
                ];
            }
            if ($fetched !== null || $stmt->errno !== 0) {
                throw new RuntimeException('UC118_CONTACT_SCHEMA_PREFLIGHT_UNAVAILABLE');
            }
            self::assertColumns($columns);
        } finally {
            $stmt->close();
        }
    }

    /** @param array<string,array{type:string,length:int,nullable:mixed,extra:mixed}> $columns */
    public static function assertColumns(array $columns): void
    {
        $id=$columns['DNI']??null;
        $type=$columns['TIPUS_DOCUMENT']??null;
        $country=$columns['PAIS_EMISSOR_DOCUMENT']??null;
        if (!is_array($id) || !is_array($type) || !is_array($country)
            || $id['type'] !== 'varchar' || $id['length'] < 30
            || $id['nullable'] !== 'NO'
            || $type['type'] !== 'varchar' || $type['length'] < 24
            || $type['nullable'] !== 'YES'
            || !in_array($country['type'],['char','varchar'],true)
            || $country['length'] < 2 || $country['nullable'] !== 'YES'
            || !self::writable($id) || !self::writable($type) || !self::writable($country)) {
            throw new RuntimeException('UC118_CONTACT_SCHEMA_MIGRATION_REQUIRED');
        }
    }

    private static function writable(array $column): bool
    {
        return is_string($column['extra']??null)
            && stripos($column['extra'],'GENERATED')===false;
    }
}
