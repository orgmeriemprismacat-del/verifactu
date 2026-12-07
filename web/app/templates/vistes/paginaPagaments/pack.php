<?php
   $textPreu = '';
   if ($fracc) {
      $textPreu .= "<p>Has triat l'opció de pagament fraccionat (sense recàrrec).
         Pots fer diversos pagaments fins a completar l'import pendent.</p>";
   }

   // The PACK summary is display only; PAY/SIF authorize the actual charge.
   $textPreu .= "<section class='prisma-installment-summary prisma-pack-summary'
      data-prisma-payment-ui='uc015-pack-20261116b' aria-label='Estat del pagament'>
      <h3>Estat del pagament</h3>
      <div class='prisma-installment-figures'>
         <div><span>Preu del pack</span><strong>[PAY] €</strong></div>
         <div><span>Pagat</span><strong>[PREU_PAGAT] €</strong></div>
         <div><span>Pendent</span><strong>[FALTA_PAGAR] €</strong></div>
      </div>
      <div class='prisma-installment-track' role='progressbar'
         aria-label='Percentatge abonat' aria-valuemin='0' aria-valuemax='100'
         aria-valuenow='[PERCENT_PAID]'><span style='width:[PERCENT_PAID]%'></span></div>
      <div class='prisma-installment-caption'>
         <span>[PERCENT_PAID]% abonat</span><span>[PERCENT_PENDING]% pendent</span>
      </div>
   </section>";

   $missatge = "<div class='d-flex flex-column prisma-pack-checkout'>
      <div>
         <h1 class='mb-4'>[TITOL_PAGE]</h1>
         <p class='dades pt-3'><em>Pack</em>: <span class='dada titol'>[TITOL]</span></p>
         <ul>[TEXT_INFO_PACK]</ul>
         ".$textPreu."
         [VISTA_PAY]
      </div>
   </div>";
?>
