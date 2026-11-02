<?php
require_once __DIR__ . '/../../PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');

$missatge =("<div class='container' id='notfound'>
   <div class='col-md-12'>
      <div class='page-error-content text-center mt-5'>
         <img src='" . PrismaPayUrls::webBase() . "/img/error-pagament.png' alt='Error en el pagament amb targeta' class='mt-3'/>
         <h2>Pagament no disponible</h1>
         <p class='mb-4'>Hi ha hagut un error. Contacta amb nosaltres al telèfon 972 21 75 65
         o a <span class='font-weight-bold email'>secretaria@prisma.cat</span>. </p>
      </div>
   </div>
</div>");

?>
