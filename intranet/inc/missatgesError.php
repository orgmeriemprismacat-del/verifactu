<?php

declare(strict_types=1);

/** Legacy echo contract preserved; no remote assets or raw backend error details. */
function missatgeError(mixed $codiError): void
{
    $code = (is_int($codiError) || is_string($codiError))
        && preg_match('/^[0-9]{1,6}$/D', (string) $codiError) === 1
        ? (string) $codiError : '';
    echo '<div class="container no-trobat" role="alert"><h1 class="text-centrat">Error'
        . ($code === '' ? '' : ' ' . $code)
        . '</h1><p class="text-centrat">No es pot completar la consulta. Refresca la pàgina; '
        . 'si l’error continua, comunica el codi al responsable del servei.</p></div>';
}
