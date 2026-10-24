<?php

$consAlumneJornada= "SELECT ID FROM inscripcions WHERE CURS LIKE ? AND DNI=? AND
                     ((A_PAGAR>0 AND PAGAMENT>0) OR (A_PAGAR=0 AND OBSERVACIONS LIKE '%CURS REGAL%'))
                     AND UPPER(`INSC CURS`)!=?";
$cursJor = $codi.'%0%';
$inscurs = 'D';
// Un error mysqli (false o excepció) no és una denegació de la tarifa Jornada.
$stmtJor = null;
try {
   $stmtJor = $connexio->prepare($consAlumneJornada);
   if ($stmtJor === false
       || !$stmtJor->bind_param("sss", $cursJor, $doc, $inscurs)
       || !$stmtJor->execute()
       || !$stmtJor->store_result()) {
      throw new RuntimeException('COURSE_JORNADA_HISTORY_QUERY_FAILED', 503);
   }
   $alumneJornada = $stmtJor->num_rows > 0;
} catch (mysqli_sql_exception $sqlError) {
   throw new RuntimeException('COURSE_JORNADA_HISTORY_QUERY_FAILED', 503, $sqlError);
} finally {
   if ($stmtJor !== null && $stmtJor !== false) {
      $connexio->closeStmt();
   }
}

?>
