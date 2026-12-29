<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');


// Discount preview contains a personal document: do not cache it or allow
// referrer propagation. The read-only legacy GET contract is retained only
// for older callers; the maintained enrollment UI uses POST.
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
$previewMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($previewMethod, ['GET', 'POST'], true)) {
   header('Allow: GET, POST');
   http_response_code(405);
   echo 'Mètode no permès.';
   return;
}
$previewInput = $previewMethod === 'POST' ? $_POST : $_GET;

include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
// UC-020 price preview is side-effect-free: do not include the legacy
// HTML/SMTP error handler in this AJAX request.
include PrismaWebLayout::path('Numero.php');

try {
   $codi = $previewInput['codi'];
   $hores = $previewInput['hores'];
   $idPreu = $previewInput['idPreu'];
   $edicio = $previewInput['edicio'];
   $checkCarnet = $previewInput['checkCarnet']; //si ha marcat carnet jove, buscquem si té carnet jove
   $checkUSOC = $previewInput['checkUSOC']; //si ha marcat carnet de discapacitat del 33%, buscquem si té carnet de discapacitat del 33%
   $checkDiscapacitat = $previewInput['checkDiscapacitat']; //si ha marcat carnet de discapacitat del 33%, buscquem si té carnet de discapacitat del 33%
   $checkFamNum = $previewInput['checkFamNum']; //si ha marcat carnet família numerosa, buscquem si té carnet família numerosa
   $checkFamMono = $previewInput['checkFamMono']; //si ha marcat carnet família monoparental, preparem el preu del carnet de família monoparental
   $checkVictViolencia = $previewInput['checkVictViolencia']; //si ha marcat carnet família monoparental, preparem el preu del carnet de família monoparental
   $doc = $previewInput['doc']; //buscquem si és alumne prisma

   $connexio = new ConnexioBBDDSTMT('READ_ONLY');
   $connexio->connectarBD();

   //Busco el preu car
   $cnsPreu = "SELECT IMPORT FROM preu WHERE ID=? AND DATAI<=CURRENT_TIMESTAMP AND
               (CURRENT_TIMESTAMP<=DATAF OR DATAF IS NULL)";
   $stmtPreu = $connexio->prepare($cnsPreu);
   if ($stmtPreu === false
       || !$stmtPreu->bind_param("d", $idPreu)
       || !$stmtPreu->execute()
       || !$stmtPreu->bind_result($preuC)
       || !$stmtPreu->fetch()) {
      throw new RuntimeException('COURSE_PREVIEW_BASE_QUERY_FAILED', 503);
   }
   $connexio->closeStmt();

   //Busco els descomptes que poden tenir
   $descomptes = [];
   $i = 0;
   $consDesc = "SELECT TIPUS, MSG_INSC, MSG_INSC_MODAL, PREU
   				FROM descomptes WHERE DATAI<=CURRENT_TIMESTAMP AND
   				(CURRENT_TIMESTAMP<=DATAF OR DATAF IS NULL) AND ID_PREU=? AND
   				(CURS=? OR CURS=? OR CURS='TOTS') AND
               (MES='TOTS' OR MES=?) AND TIPUS!=0 ORDER BY TIPUS DESC";
   $stmtDesc = $connexio->prepare($consDesc);
   if ($stmtDesc === false
       || !$stmtDesc->bind_param("dsss", $idPreu, $codi, $hores, $edicio)
       || !$stmtDesc->execute()
       || !$stmtDesc->store_result()) {
      throw new RuntimeException('COURSE_PREVIEW_DISCOUNT_QUERY_FAILED', 503);
   }
   if ($stmtDesc->num_rows > 0) {
      if (!$stmtDesc->bind_result($tipus, $msgInsc, $msgInscModal, $preu)) {
         throw new RuntimeException('COURSE_PREVIEW_DISCOUNT_QUERY_FAILED', 503);
      }
      while ($stmtDesc->fetch()) {
         $descomptes[$i]=[$tipus, $msgInsc, $msgInscModal, $preu];
         $i++;
      }
      if ($stmtDesc->errno !== 0) {
         throw new RuntimeException('COURSE_PREVIEW_DISCOUNT_QUERY_FAILED', 503);
      }
   }
   $connexio->closeStmt();

   // UI-only provenance: a definitive SOAP false must remain visible even
   // if the independently checked Alumne PrisMa offer wins the price.
   // Never set this on a timeout, configuration error or unknown response.
   $carnetJoveNoAssociat = false;
   $trobat=false; $pos=0; $posApl=0;
   while ($pos<$i && !$trobat) {
      if ( $descomptes[$pos][0]>10 && $descomptes[$pos][0] != 15 ) {
         $trobat=true;
         $posApl = $pos;
      }
      if ( $descomptes[$pos][0] == 15 && !($checkFamNum == 1 || $checkDiscapacitat == 1 || $checkFamMono == 1 || $checkUSOC == 1 || $checkVictViolencia == 1 ) ) {
         $trobat=true;
         $posApl = $pos;
      }
      else {
         if ($descomptes[$pos][0]==3) {
            //calculo si el dni és exalumne i d'una jornada
            include PrismaWebLayout::path('inc/buscarAlumneJornada.php');
            if ($alumneJornada) { $trobat=true; $posApl=$pos; }
            else $pos++;
         }
         else if ($checkVictViolencia==1 && $descomptes[$pos][0]==8) {
            $vectMissInsc = explode("|", $descomptes[$pos][1]);
            $vectMissInscModal = explode("|", $descomptes[$pos][2]);
            $descomptes[$pos][1] = $vectMissInsc[0];
            $descomptes[$pos][2] = $vectMissInscModal[0];
            $posApl=$pos;
            $trobat=true;
         }
         else if ($checkFamMono==1 && $descomptes[$pos][0]==7) {
            $vectMissInsc = explode("|", $descomptes[$pos][1]);
            $vectMissInscModal = explode("|", $descomptes[$pos][2]);
            $descomptes[$pos][1] = $vectMissInsc[0];
            $descomptes[$pos][2] = $vectMissInscModal[0];
            $posApl=$pos;
            $trobat=true;
         }
         else if ($checkFamNum==1 && $descomptes[$pos][0]==6) {
            $vectMissInsc = explode("|", $descomptes[$pos][1]);
            $vectMissInscModal = explode("|", $descomptes[$pos][2]);
            $descomptes[$pos][1] = $vectMissInsc[0];
            $descomptes[$pos][2] = $vectMissInscModal[0];
            $posApl=$pos;
            $trobat=true;
         }
         else if ($checkDiscapacitat==1 && $descomptes[$pos][0]==5) {
            $vectMissInsc = explode("|", $descomptes[$pos][1]);
            $vectMissInscModal = explode("|", $descomptes[$pos][2]);
            $descomptes[$pos][1] = $vectMissInsc[0];
            $descomptes[$pos][2] = $vectMissInscModal[0];
            $posApl=$pos;
            $trobat=true;
         }
         else if ($checkUSOC==1 && $descomptes[$pos][0]==4) {
            $vectMissInsc = explode("|", $descomptes[$pos][1]);
            $vectMissInscModal = explode("|", $descomptes[$pos][2]);
            $descomptes[$pos][1] = $vectMissInsc[0];
            $descomptes[$pos][2] = $vectMissInscModal[0];
            $posApl=$pos;
            $trobat=true;
         }
         else if ($checkCarnet==1 && $descomptes[$pos][0]==2) {
            // Una verificació no disponible NO és una denegació: bloquegem
            // el preview fins que es pugui distingir d'un dret inexistent.
            if (!filter_var(getenv('WEB_CARNET_JOVE_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)) {
               throw new RuntimeException('CARNET_JOVE_NOT_VERIFIED', 503);
            }
            //calculo si el dni té descompte de carnet jove
            include PrismaWebLayout::path('inc/buscarAlumneCarnetJove.php');
            $vectMissInsc = explode("|", $descomptes[$pos][1]);
            $vectMissInscModal = explode("|", $descomptes[$pos][2]);
            if ($carnetJove) {
               $descomptes[$pos][1] = $vectMissInsc[0];
               $descomptes[$pos][2] = $vectMissInscModal[0];
               $posApl=$pos;
               $trobat=true;
            }
            else {
               // Only an explicit provider "false" reaches this branch.
               $carnetJoveNoAssociat = true;
               $descomptes[$pos][1] = $vectMissInsc[1];
               $descomptes[$pos][2] = $vectMissInscModal[1];
               // UC-020: el Carnet Jove denegat no tanca la cerca.
               // Continuem fins a TIPUS=1 (Alumne PrisMa); només si tampoc
               // s'acredita aquest dret es pot mostrar la tarifa ordinària.
               // No confondre una fallada SOAP (excepció) amb una denegació.
               $pos++;
            }
         }
         else if ($descomptes[$pos][0]==1) {
            //calculo si el dni és exalumne
            include PrismaWebLayout::path('inc/buscarAlumnePrisMa.php');
            if ($alumnePrisma) { $trobat=true; $posApl=$pos; }
            else $pos++;
         }
         else
            $pos++;
      }

   }

   $connexio->desconectarBD();

   if (!$trobat)
      $mostrar = '0|0|0|0';
   else {
      $objPreu = new Numero( $descomptes[$posApl][0] );
      $preuFormatCorrecte = $objPreu->mostrarNumeroDecimalsSense0();

      $mostrar = $preuFormatCorrecte."|";
      $mostrar .= $descomptes[$posApl][3]."|";
      $mostrar .= $descomptes[$posApl][1]."|";
      $mostrar .= $descomptes[$posApl][2];
   }

   // Fifth field is optional and carries no document or other sensitive data.
   // The first four pricing fields retain their legacy meaning and amounts.
   if ($carnetJoveNoAssociat) $mostrar .= '|CJ_NOT_ASSOCIATED';

   echo $mostrar;

}
catch(Throwable $e) {
   if ($e instanceof mysqli_sql_exception || in_array($e->getMessage(), [
      'COURSE_PREVIEW_BASE_QUERY_FAILED',
      'COURSE_PREVIEW_DISCOUNT_QUERY_FAILED',
   ], true)) {
      http_response_code(503);
      echo 'No s\'ha pogut verificar el preu del curs. Torna-ho a provar abans de confirmar la inscripció.';
      return;
   }
   if ($e->getMessage() === 'CARNET_JOVE_NOT_VERIFIED'
       || $e->getMessage() === 'CARNET_JOVE_CONFIGURATION_INVALID'
       || $e->getMessage() === 'CARNET_JOVE_RESPONSE_INVALID'
       || $e instanceof SoapFault) {
      http_response_code(503);
      echo 'No s\'ha pogut verificar el Carnet Jove. Torna-ho a provar abans de confirmar la inscripció.';
      return;
   }
   // The AP/Jornada history readers distinguish SQL errors from an actual
   // ineligible student. Propagate temporary unavailability over HTTP so
   // clients cannot treat a failed discount lookup as an ordinary tariff.
   if (in_array($e->getMessage(), [
       'COURSE_AP_HISTORY_QUERY_FAILED',
       'COURSE_JORNADA_HISTORY_QUERY_FAILED',
   ], true)) {
      http_response_code(503);
      echo 'No s\'ha pogut verificar el dret al descompte. Torna-ho a provar abans de confirmar la inscripció.';
      return;
   }
   if ($e->getCode() === 404) {
      http_response_code(404);
      echo mostrarPagina404();
      return;
   }
   // Unclassified runtime failures and PHP Errors are not commercial
   // denials. Avoid the legacy HTML/SMTP/log handler and suppress details
   // (which can otherwise include the submitted personal document).
   http_response_code(503);
   echo 'No s\'ha pogut verificar el preu del curs. Torna-ho a provar abans de confirmar la inscripció.';
}

?>
