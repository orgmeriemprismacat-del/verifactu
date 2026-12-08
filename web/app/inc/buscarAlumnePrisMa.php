<?php

/*
 * UC-020 / ALUMNE_PRISMA_WEB_LEGACY_V2
 *
 * El preview reprodueix els criteris d'elegibilitat executables de la policy:
 * - pagament positiu sobre una inscripció de pagament;
 * - curs regal;
 * - GENERAT=1;
 * - exclusió D/M.
 *
 * Una factura només emesa i no cobrada NO acredita Alumne PrisMa.
 */
// Preview without a declared classification may only use unambiguous NULL/NULL history.
$historyNumber = strtoupper(trim((string) $doc));
$historyType = null;
$historyIssuer = null;
$consAlumnePrisMa = "SELECT i.ID FROM inscripcions i WHERE BINARY UPPER(TRIM(i.DNI)) = BINARY ?
        AND (
            (BINARY i.TIPUS_DOCUMENT = BINARY ? AND BINARY i.PAIS_EMISSOR_DOCUMENT = BINARY ?)
            OR (i.TIPUS_DOCUMENT IS NULL AND i.PAIS_EMISSOR_DOCUMENT IS NULL
                AND NOT EXISTS (
                    SELECT 1 FROM inscripcions uc087_other
                    WHERE BINARY UPPER(TRIM(uc087_other.DNI)) = BINARY UPPER(TRIM(i.DNI))
                      AND NOT (uc087_other.TIPUS_DOCUMENT IS NULL AND uc087_other.PAIS_EMISSOR_DOCUMENT IS NULL)
                      AND NOT (BINARY uc087_other.TIPUS_DOCUMENT <=> BINARY ?
                               AND BINARY uc087_other.PAIS_EMISSOR_DOCUMENT <=> BINARY ?)
                ))
        ) AND (NOT (UPPER(COALESCE(i.`INSC CURS`, '')) = 'R' OR UPPER(COALESCE(i.TIPUS_INSC, '')) = 'R' OR UPPER(COALESCE(i.OBSERVACIONS, '')) LIKE '%CURS REGAL%') OR (
            i.A_PAGAR = 0 AND
            (SELECT COUNT(*) = 1 AND COALESCE(SUM(CASE WHEN g.USAT = i.ID
                 AND g.FACT_REL <=> i.FACTURA_RELACIONADA THEN 1 ELSE 0 END), 0) = 1
             FROM regal g WHERE BINARY g.CODI = BINARY i.pag_observacions)
        )) AND ((i.A_PAGAR>0 AND i.PAGAMENT>0) OR (i.A_PAGAR=0 AND (UPPER(COALESCE(i.`INSC CURS`, '')) = 'R' OR UPPER(COALESCE(i.TIPUS_INSC, '')) = 'R' OR UPPER(COALESCE(i.OBSERVACIONS, '')) LIKE '%CURS REGAL%')) OR i.GENERAT=1) AND UPPER(i.`INSC CURS`)!='D' AND UPPER(i.`INSC CURS`)!='M'";
// La configuració mysqli pot retornar false o llançar mysqli_sql_exception.
// Ambdós errors han de fallar tancats i mai semblar una denegació real.
$stmtPrisMa = null;
try {
   $stmtPrisMa = $connexio->prepare($consAlumnePrisMa);
   if ($stmtPrisMa === false
       || !$stmtPrisMa->bind_param("sssss", $historyNumber, $historyType, $historyIssuer, $historyType, $historyIssuer)
       || !$stmtPrisMa->execute()
       || !$stmtPrisMa->store_result()) {
      throw new RuntimeException('COURSE_AP_HISTORY_QUERY_FAILED', 503);
   }
   $alumnePrisma = $stmtPrisMa->num_rows > 0;
} catch (mysqli_sql_exception $sqlError) {
   throw new RuntimeException('COURSE_AP_HISTORY_QUERY_FAILED', 503, $sqlError);
} finally {
   if ($stmtPrisMa !== null && $stmtPrisMa !== false) {
      $connexio->closeStmt();
   }
}

?>
