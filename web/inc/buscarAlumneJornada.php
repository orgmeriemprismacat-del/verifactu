<?php

$consAlumneJornada= "SELECT ID FROM inscripcions WHERE CURS LIKE ? AND DNI=? AND
                     ((A_PAGAR>0 AND PAGAMENT>0) OR (A_PAGAR=0 AND OBSERVACIONS LIKE '%CURS REGAL%'))
                     AND UPPER(`INSC CURS`)!=?";
$stmtJor = $connexio->prepare($consAlumneJornada);
if ($stmtJor === false) {
   // Un error de lectura no és una denegació definitiva de la tarifa Jornada.
   throw new RuntimeException('COURSE_JORNADA_HISTORY_QUERY_FAILED', 503);
}
$cursJor = $codi.'%0%';
$inscurs = 'D';
try {
   if (!$stmtJor->bind_param("sss", $cursJor, $doc, $inscurs)
       || !$stmtJor->execute()
       || !$stmtJor->store_result()) {
      throw new RuntimeException('COURSE_JORNADA_HISTORY_QUERY_FAILED', 503);
   }
   $alumneJornada = $stmtJor->num_rows > 0;
} finally {
   $connexio->closeStmt();
}

?>
