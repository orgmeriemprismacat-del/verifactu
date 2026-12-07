<?php

/*
 * UC-020 / ALUMNE_PRISMA_WEB_LEGACY_V2
 *
 * El preview reprodueix els criteris d'elegibilitat executables de la policy:
 * - pagament positiu sobre una inscripció de pagament;
 * - curs regal reconciliat (UC-018);
 * - GENERAT=1;
 * - exclusió D/M.
 *
 * Una factura només emesa i no cobrada NO acredita Alumne PrisMa.
 */
$consAlumnePrisMa = "SELECT ID FROM inscripcions WHERE DNI=? AND
                     ((A_PAGAR>0 AND PAGAMENT>0) OR
                      (A_PAGAR=0 AND (TIPUS_INSC = 'R' OR OBSERVACIONS LIKE '%CURS REGAL%')) OR
                      (GENERAT=1))
                     AND UPPER(`INSC CURS`)!='D'
                     AND UPPER(`INSC CURS`)!='M' AND (
                    (COALESCE(inscripcions.TIPUS_INSC, '') <> 'R' AND COALESCE(inscripcions.OBSERVACIONS, '') NOT LIKE '%CURS REGAL%')
                    OR (inscripcions.A_PAGAR = 0 AND
                        (SELECT COUNT(*) = 1 AND COALESCE(SUM(CASE WHEN g.USAT = inscripcions.ID
                            AND g.FACT_REL <=> inscripcions.FACTURA_RELACIONADA THEN 1 ELSE 0 END), 0) = 1
                         FROM regal g WHERE BINARY g.CODI = BINARY inscripcions.pag_observacions))
                )";
// La configuració mysqli pot retornar false o llançar mysqli_sql_exception.
// Ambdós errors han de fallar tancats i mai semblar una denegació real.
$stmtPrisMa = null;
try {
   $stmtPrisMa = $connexio->prepare($consAlumnePrisMa);
   if ($stmtPrisMa === false
       || !$stmtPrisMa->bind_param("s", $doc)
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
