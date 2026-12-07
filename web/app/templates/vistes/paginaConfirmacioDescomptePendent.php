<?php
declare(strict_types=1);

// Content-only template loaded by WEB's existing Template.php API.
// A pending-document confirmation must not expose checkout or SMTP diagnostics.
if ($confirmed) {
    $missatge = <<<'HTML'
<h1 id="prisma-uc020b-title" class="mb-4">Confirmació de la inscripció</h1>
<p>Hem rebut la teva sol·licitud d'inscripció i el document acreditatiu, que hem desat en custòdia privada. Des de PrisMa revisarem la documentació per validar el descompte sol·licitat.</p>
<p>Un cop confirmat, acabarem el procés de reserva de la plaça i t'enviarem les dades per fer el pagament amb el descompte.</p>
<p>De moment no has de fer cap pagament.</p>
<p class="prisma-uc020b-reference">Referència de la sol·licitud: <strong>[REFERENCIA]</strong></p>
HTML;
    $missatge = str_replace('[REFERENCIA]', htmlspecialchars($reference, ENT_QUOTES, 'UTF-8'), $missatge);
} else {
    $missatge = <<<'HTML'
<h1 id="prisma-uc020b-title" class="mb-4">Confirmació no disponible</h1>
<p>No podem recuperar aquesta confirmació. Si ja has enviat la documentació, no tornis a iniciar la inscripció: contacta amb Secretaria perquè en comprovi l'estat.</p>
HTML;
}
