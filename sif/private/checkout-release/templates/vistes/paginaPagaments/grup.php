<?php
   $textPreu = '';

   if ( $numeroCursosDiff > 1 ) {
      $textPreu .= "<h3 class='mb-4'>Preu total: <span class='tatxat'
      style='text-decoration: line-through;color: #b2b2b2;;'>[PAY_TOTAL_ORIG] euros</span>
      <span class='dada'>[PAY_TOTAL_DESC] euros</span></h3>";
   }
   else {
      $textPreu .= "<p class='dades pt-3'>Curs: <span class='dada titol'>[TITOL]</span></p>
      <p class='dades'>Dates: <span class='dada'>[DATAI_FATAF]</span></p>
      <p class='dades'>Durada: <span class='dada'>[DURADA] hores</span></p>";

      if ( $fracc ) {
         $textPreu .= "<p>Has triat l'opció de pagament fraccionat (sense recàrrec).</p>
         <p>Els pagaments fraccionats es poden fer abans o després de l'inici del curs.
         Els imports no abonats continuen pendents segons els venciments acordats;
         la data d'inici o de final del curs no genera per si sola cap cobrament.</p>";
      }
   }

   // Read-only totals; the signed checkout and SIF still validate the charge.
   $textPreu .= "<section class='prisma-installment-summary prisma-group-summary'
      data-prisma-payment-ui='uc118-group-summary-20261209' aria-label='Estat del pagament'>
      <h3>Estat del pagament</h3>
      <div class='prisma-installment-figures'>
         <div><span>Preu del grup</span><strong>[PAY] €</strong></div>
         <div><span>Pagat</span><strong>[PRICE_PAY] €</strong></div>
         <div><span>Pendent</span><strong>[FALTA_PAY] €</strong></div>
      </div>
      <div class='prisma-installment-track' role='progressbar'
         aria-label='Percentatge abonat' aria-valuemin='0' aria-valuemax='100'
         aria-valuenow='[PERCENT_PAID]'><span style='width:[PERCENT_PAID]%'></span></div>
      <div class='prisma-installment-caption'>
         <span>[PERCENT_PAID]% abonat</span><span>[PERCENT_PENDING]% pendent</span>
      </div>
   </section>";

   $missatge ="<div class='d-flex flex-column'>
      <div class=''>
      <h1 class='mb-4'>[TITOL_PAGE]</h1>
      [DADES]
      ".$textPreu."
      [VISTA_PAY]
      </div>
   </div>";

?>
