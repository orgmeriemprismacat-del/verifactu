<?php
   $textPreu = '';

   if ( !($numeroCursosDiff > 1) ) {
      if ( !$fracc ) {
         $textPreu .= "<p class='dades'>Preu: <span class='dada'>[PAY] euros</span></p>";
      }
      else {
         $textPreu .= "<p>Has triat l'opció de pagament fraccionat (sense recàrrec).</p>
         <p>Els pagaments fraccionats es poden fer abans o després de l'inici del curs.
         Els imports no abonats continuen pendents segons els venciments acordats;
         la data d'inici o de final del curs no genera per si sola cap cobrament.</p>
         <p class='dades'>Preu: <span class='dada'>[PAY] euros</span></p>";
      }
   }

   if ( $preuPagat > 0 ) {
      $textPreu .= "<p class='dades'>S'ha pagat: <span class='dada'>[PREU_PAGAT] euros</span></p>
      <p class='dades'>Falta pagar: <span class='dada'>[FALTA_PAGAR]euros</span></p>";
   }

   $missatge ="<div class='d-flex flex-column'>
      <div class=''>
         <h1 class='mb-4'>[TITOL_PAGE]</h1>
         <p class='dades pt-3'><em>Pack</em>: <span class='dada titol'>[TITOL]</span></p>
         <ul>[TEXT_INFO_PACK]</ul>
         ".$textPreu."
         [VISTA_PAY]
      </div>
   </div>";

?>
