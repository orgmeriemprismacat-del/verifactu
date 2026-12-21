<?php

$missatge = <<<'HTML'
<p>Benvolgut/da [NOM],</p>
<p>Et confirmem que hem traspassat la teva inscripció de l’edició del curs <strong>[ORIGEN]</strong> que es realitza <b class=dates7>[DATES_ORIGEN]</b> per l’edició del curs <strong>[DESTI]</strong> que es realitza <b class=dates7>[DATES_DESTI]</b> amb les dades personals següents:</p>
<div style="background-color:#e8ecf5;border:1px solid #d7deee;border-radius:2px;padding:5px 25px;margin-bottom:20px">
  <p><strong>Nom:</strong> [NOM] [COGNOMS]</p>
  <p><strong>NIF/NIE/passaport:</strong> [DOCUMENT]</p>
  <p><strong>Correu electrònic:</strong> [CORREU]</p>
  <p><strong>Telèfon de contacte:</strong> [TELEFON]</p>
</div>
[CONDICIONS]
[PAGAMENT]
<p>Salutacions ben cordials,</p>
HTML;
