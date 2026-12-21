<?php
// Template.php / INTRA private template. Plain text, escaped once for HTML.
$moment=$stage==='FIRST'?"Data d’inici del curs: {$date}.":"Data de finalització del curs: {$date}.";
$enllac=$url??'Enllaç disponible només després de confirmar l’avís.';
$avis=$thirdPayer
    ? 'Si ja heu efectuat el pagament o necessiteu aclarir l’import, poseu-vos en contacte amb Gestió.'
    : 'Si ja has fet una transferència, envia’ns el justificant o indica’ns la data de l’ingrés i el banc perquè puguem validar-lo. Si encara no has pagat, et demanem que ho facis com més aviat millor.';
$missatge=<<<TEXT
Bon dia, {$name},

Et recordem que hi ha un import pendent de pagament del curs {$course}.
{$moment}
Import pendent: {$amount}.

{$avis}

Enllaç per efectuar el pagament:
{$enllac}

Per a qualsevol consulta, contacta amb el Departament de Gestió a gestio@prisma.cat o al 972 21 75 65.

Atentament,
Departament de Gestió de PrisMa
TEXT;
