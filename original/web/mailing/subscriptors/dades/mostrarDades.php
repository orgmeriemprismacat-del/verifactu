<?php

require('./ConnexioGraella.php');

$connexio = new ConnexioGraella();
$connexio->connectarBD();


$connexio2 = new ConnexioGraella();
$connexio2->connectarBD();

$consulta = "SELECT DNI, COUNT(DNI) AS CURSOS FROM inscripcions WHERE (ANY>=2017 AND ANY<2023) AND `INSC CURS`='1' GROUP BY DNI HAVING CURSOS>1 ORDER BY CURSOS DESC";
$consulta2 = "SELECT NOM, COGNOMS, CORREU FROM inscripcions WHERE DNI = ? ORDER BY ID DESC LIMIT 1";  

$stmt = $connexio->prepare($consulta);
$stmt2 = $connexio->prepare($consulta2);
$stmt2->bind_param("s", $dni_actual);

$stmt->execute();
$stmt->store_result();
if ($stmt->num_rows() > 0) { 
    $stmt->bind_result($dni, $cursos);
  
    while ($stmt->fetch()) {
        $dni_actual = $dni;
    
        $stmt2->execute();
        $stmt2->store_result();
        if ($stmt2->num_rows() > 0) {
            $stmt2->bind_result($nom, $cognoms, $mail);
            $stmt2->fetch();

            echo ($nom.";".$cognoms.";".$mail.";".$dni.";".$cursos.";<br />"); 
        } 
    }
}
else {
  $slideshow = "<p class='text-center'>Actualment no hi ha cap alumne que compleixi aquesta condició.</p>";
}
$connexio->closeStmt();

?>
