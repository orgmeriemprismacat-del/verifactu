<?php
// Text pla. Només s'hi passen les dades del responsable i el curs.
$missatge=<<<TEXT
Bon dia, {$nom},

Us fem arribar l’enllaç per efectuar el pagament del curs {$curs}.

Import pendent de pagament · {$pendent}

Accediu al pagament des d’aquest enllaç
{$enllac}

Per accedir-hi, us enviarem un codi de verificació a aquest mateix correu electrònic.

Moltes gràcies,

Secretaria de PrisMa
TEXT;
