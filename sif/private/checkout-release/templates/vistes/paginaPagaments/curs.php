<?php
   $textPreu = '';
   if ($fracc) {
      $textPreu .= "<p>Has triat l'opció de pagament fraccionat (sense recàrrec).</p>
      <p>Pots triar les quantitats i el termini del pagament sempre que facis un
      primer pagament abans de l’inici del curs i que hagis abonat l’import complet
      com a màxim una setmana després de la finalització del curs.</p>";
   }
   // La mateixa informació econòmica és útil amb pagament complet o fraccionat.
   $textPreu .= "<section class='prisma-installment-summary' data-prisma-payment-ui='uc014-20261116e' aria-label='Estat del pagament'>
      <h3>Estat del pagament</h3>
      <div class='prisma-installment-figures'>
       <div><span>Preu del curs</span><strong>[PAY] €</strong></div>
       <div><span>Pagat</span><strong>[PRICE_PAY] €</strong></div>
       <div><span>Pendent</span><strong>[FALTA_PAY] €</strong></div>
      </div>
      <div class='prisma-installment-track' role='progressbar' aria-label='Percentatge abonat' aria-valuemin='0' aria-valuemax='100' aria-valuenow='[PERCENT_PAID]'><span style='width:[PERCENT_PAID]%'></span></div>
      <div class='prisma-installment-caption'><span>[PERCENT_PAID]% abonat</span><span>[PERCENT_PENDING]% pendent</span></div>
   </section>";

   $missatge ="<div class='d-flex flex-column prisma-course-payment-page'>
      <div class=''>
         <h1 class='mb-4'>[TITOL_PAGE]</h1>
         <p class='dades pt-3'>Curs: <span class='dada titol'>[TITOL]</span></p>
         <p class='dades'>Dates: <span class='dada'>[DATAI_FATAF]</span></p>
         <p class='dades'>Durada: <span class='dada'>[DURADA] hores</span></p>
         ".$textPreu."
      </div>
      [VISTA_PAY]
   </div>";
?>
