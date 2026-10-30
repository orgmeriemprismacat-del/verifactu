<?php
declare(strict_types=1);

/** Restricted WEB-side read/lock contract; no payment, discounts or enrollment writes. */
final class Uc111PortalEvidenceAdmission
{
    public static function assertInnoDb(mysqli $db): void
    {
        $stmt=$db->prepare(
            "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES " .
            "WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN " .
            "('inscripcions','recent_titulat')"
        );
        if ($stmt===false) throw new RuntimeException('UC111_EVIDENCE_SCHEMA_UNAVAILABLE',503);
        try {
            if (!$stmt->execute() || !$stmt->store_result()
                || !$stmt->bind_result($table,$engine)) {
                throw new RuntimeException('UC111_EVIDENCE_SCHEMA_UNAVAILABLE',503);
            }
            $found=[];
            while ($stmt->fetch()===true) $found[(string)$table]=strtoupper((string)$engine);
            // DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02:
            // Moodle.username matches inscripcions.USUARI automatically; no manual VERIFIED table.
            if (count($found)!==2 || array_filter($found,static fn(string $e):bool=>$e==='INNODB')!==$found) {
                throw new RuntimeException('UC111_EVIDENCE_SCHEMA_UNAVAILABLE',503);
            }
        } finally { $stmt->close(); }
    }

    /** Must be called inside the same WEB transaction as the UC106 FOR UPDATE. */
    public static function assertPendingJasom(mysqli $db, string $id): void
    {
        if (preg_match('/^[1-9][0-9]*$/D',$id)!==1
            || filter_var($id,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false) {
            throw new RuntimeException('UC111_EVIDENCE_NOT_AVAILABLE',409);
        }
        $stmt=$db->prepare(
            "SELECT i.CURS,r.VALIDAT FROM inscripcions i " .
            "JOIN recent_titulat r ON r.ID_INSC=i.ID " .
            "WHERE i.ID=? AND i.CURS='JASOM' LIMIT 2 FOR UPDATE"
        );
        if ($stmt===false) throw new RuntimeException('UC111_EVIDENCE_DB_UNAVAILABLE',503);
        try {
            if (!$stmt->bind_param('s',$id) || !$stmt->execute() || !$stmt->store_result()) {
                throw new RuntimeException('UC111_EVIDENCE_DB_UNAVAILABLE',503);
            }
            if ($stmt->num_rows!==1 || !$stmt->bind_result($code,$state)
                || !$stmt->fetch() || (string)$code!=='JASOM'
                || !in_array($state,[0,'0'],true)) {
                throw new RuntimeException('UC111_EVIDENCE_NOT_AVAILABLE',409);
            }
        } finally { $stmt->close(); }
    }
}
