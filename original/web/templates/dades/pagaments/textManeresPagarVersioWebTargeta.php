<?php

$textImportAPagar = "<p>L'import a pagar és de <span class='font-weight-bold'>
<span class='preu'>[PAY_FALTA]</span> euros</span>.</p>";

/* ######################################################################### */
/* ###################   Preparem el text introductori   #################### */
/* ######################################################################### */
if ($vista==2) {
   $textIntro = "<p>Per tal de poder realitzar el <span class='font-weight-bold'>
   pagament amb targeta</span>, cal que tinguis activat el codi
   de compra segura facilitat per la teva entitat bancària.</p>";
   $textImportAPagar = "";
   $msgPagar = "Vull pagar ara";
}
else {
   $textIntro = "<h3>Pagament amb targeta</h3>
   <p>Per tal de poder realitzar el pagament amb targeta, cal que tinguis activat
   el <span class='font-weight-bold'>codi de compra segura</span> facilitat per
   la teva entitat bancària.</p>";
   $msgPagar = "Efectua el pagament";
}

$inputsHidden = "[INPUTS_HIDDEN]";
if ( $potsFracc && !$fracc ) {
   $inputsHidden .= "<input type='hidden' id='importPagare' name='importPagare' value='[PAY_FALTA]'>";
   $inputsHidden .= "<input type='hidden' id='frac' name='frac' value='0'>";
   $vistaImportAPagar = $textImportAPagar;
}
else if ( $potsFracc && $fracc ) {
   $inputsHidden .= "<input type='hidden' id='frac' name='frac' value='1'>";
   $vistaImportAPagar = "[INPUT_FRACC]";
}
else {
   if ( $vista == 2 )
      $vistaImportAPagar = "";
   else
      $vistaImportAPagar = $textImportAPagar;
}

$inputsHidden .= "
   <input type='hidden' id='import' name='import' value='[PAY_ORIG]'>
   <input type='hidden' id='importPagat' name='importPagat' value='[PAY_PAGAT]'>";

/* ######################################################################### */
/* ###################   Preparem el missatge a enviar   #################### */
/* ######################################################################### */

$missatge = "
<div class='form-dades'>
   ".$textIntro."
   <div class='d-flex flex-column algin-items-center justify-content-center'>
      <form id='frm' name='frm' action='[URL_PAY]' method='post'>
         [FORM_NOM]
         [FORM_DNI]
         ".$vistaImportAPagar."
         ".$inputsHidden."
         <div class='d-flex cnt_enviar_dades border-0 justify-content-center'>
            <a id='form_enviar_dades' role='button' class='boto-blau
            position-relative text-white text-center border-0
            border-radius-2 w-px-4 py-2 my-2'>".$msgPagar."
            </a>
         </div>
      </form>
   </div>
</div>";
?>
