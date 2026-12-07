<?php
require_once __DIR__ . '/../../PrismaWebLayout.php';


/* ######################################################################### */
/* #################      Preu, idpag, url pagament       ################## */
/* ######################## ################################################# */
$textSubv = '';
$textPagament = '';
if ( $tipusCurs == 'S' )
   $textSubv = "<p><strong>Preu:</strong> Subvencionat</p>";
else if (!isset($mostrarEnllacPagament) || $mostrarEnllacPagament) {
   $textPagament = "
      <p><strong>IDPAG:</strong> [IDPAG_PAY]</p>
      <p><strong>URL pagament:</strong> [URL_PAGAMENT]</p>
   ";
}

/* ######################################################################### */
/* #################      Preparem el text de novell       ################## */
/* ######################## ################################################# */
$textNovell = '';
if ( $codiCurs == 'JASOM' )
   $textNovell = "<p><strong>Novell:</strong> [TEXT_NOVELL]</p>";

/* ######################################################################### */
/* ################# Preparem el text del Codi descompte  ################## */
$textPromocioTobada = '';
$textPromocio = '';
require_once PrismaWebLayout::path('inc/CoursePromotionMailDescription.php');

if (isset($promocioATrobadaplicada) && $promocioATrobadaplicada !== '') {
   if (!is_string($promocioATrobadaplicada)) {
      throw new RuntimeException('COURSE_MEETING_PROMOTION_EMAIL_INVALID');
   }
   $textPromocioTobada = CoursePromotionMailDescription::meeting($promocioATrobadaplicada);
}

/* ################# Preparem el text del Codi promocional ################# */
if (isset($promocioAplicada) && $promocioAplicada !== '') {
   if (!is_string($promocioAplicada)) {
      throw new RuntimeException('COURSE_PROMOTION_EMAIL_INVALID');
   }
   // Third canonical component is calculation MODE 0/1/2, not amount.
   // FIXED means final price, not the euro value of a discount.
   $textPromocio = CoursePromotionMailDescription::unique($promocioAplicada);
}

/* ######################################################################### */
/* #################     Preparem el text del miailing     ################## */
/* ######################## ################################################# */
if ($mailing=='Registred') $textMailing = 'Ja està subscrit';
else if ($mailing=='Yes') $textMailing = 'Sí';
else $textMailing = 'No';

/* ######################################################################### */
/* ################ Preparem el text del tipus de descompte ################# */
/* ######################## ################################################# */
$textTipusDescompte = '';
if ($tipusDescompte==2) $textTipusDescompte = '<p>Carnet Jove</p>';
else if ($tipusDescompte==4) $textTipusDescompte = '<p>Carnet USOC</p>';
else if ($tipusDescompte==5) $textTipusDescompte = '<p>Carnet de discapacitat</p>';
else if ($tipusDescompte==6) $textTipusDescompte = '<p>Carnet de familia nombrosa</p>';
else if ($tipusDescompte==7) $textTipusDescompte = '<p>Carnet de familia monoparental</p>';

/* ######################################################################### */
/* ############### Preparem el text del pagament fraccionat  ################ */
/* ######################## ################################################# */
$textPagFracc = '';
if ( $tipusCurs != 'S' && $pagFrac == 'Yes' )
   $textPagFracc = "<p>Pagament fraccionat</p>";

   /* ######################################################################### */
   /* ###################   Preparem el text del mailing   #################### */
   /* ######################################################################### */
$missatge = "
   <p><strong>Nom:</strong> [NOM_ALUMNE] [COG_ALUMNE]</p>
   <p><strong>Document:</strong> [DNI_ALUMNE]</p>
   <p><strong>Email:</strong> [EMAIL_ALUMNE]</p>
   <p><strong>Telèfon:</strong> [TEL_ALUMNE]</p>
   <p><strong>Adreça:</strong> [ADRECA_ALUMNE]</p>
   <p><strong>CP:</strong> [CP_ALUMNE]</p>
   <p><strong>Població:</strong> [POBLACIO_ALUMNE]</p>
   <p><strong>Estic treballant a:</strong> [PERFIL_ALUMNE]</p>
   <p><strong>Titulació / especialitat:</strong> [TITULACIO_ALUMNE]</p>
   <p><strong>Curs:</strong> [TITOL]</p>
   <p><strong>Data:</strong> [DATAI_DATAF]</p>
   <p><strong>Com has conegut aquest curs?:</strong> [CONEGUT_ALUMNE]</p>
   ".$textSubv."
   ".$textNovell."
   <p><strong>Preu:</strong> [PAY_DESC_ALUMNE] euros</p>
   ".$textPromocioTobada."
   ".$textPromocio."
   ".$textPagament."
   <p><strong>Consentiment mailing:</strong> ".$textMailing."</p>
   <p><strong>Comentaris:</strong> [COMENTARIS_ALUMNE]</p>
   ".$textTipusDescompte."
   ".$textPagFracc."
";

?>
