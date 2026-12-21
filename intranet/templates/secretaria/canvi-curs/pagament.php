<?php

$missatge = match ($cas) {
    'resum-pagat' => <<<'HTML'
<p>Actualment hi ha pagats <strong class=prices7>[PAGAT]</strong> del total dels <strong class=prices7>[TOTAL]</strong> corresponents a la inscripció del nou curs.</p>
HTML,
    'resum-exces' => '<p>Import associat a la matrícula de destinació: <strong>[PAGAT]</strong>. Import del nou curs: <strong>[TOTAL]</strong>.</p>',
    'repartiment' => '<p>Import pagat a la matrícula d’origen: <strong>[PAGAT_ORIGEN]</strong>. Import reservat a l’origen: <strong>[RESERVAT_ORIGEN]</strong>.</p>',
    'sense-pendent' => '<p>Actualment no hi ha cap import pendent de pagament.</p>',
    'fraccionat' => <<<'HTML'
<p>Et recordem que, per poder efectuar la resta del pagament, pots realitzar el pagament dels <strong class=prices7>[PENDENT]</strong> escollint una de les opcions següents:</p>
HTML,
    'sense-pagament' => <<<'HTML'
<p>Actualment no hi ha cap pagament realitzat.</p>
<p>Et recordem que per tal de formalitzar la matrícula del nou curs, pots realitzar el pagament dels <strong class=prices7>[PENDENT]</strong> escollint una de les opcions següents:</p>
HTML,
    'reserva' => <<<'HTML'
<p>La diferència de <strong>[EXCES]</strong> es conserva vinculada a la matrícula de destinació. Contacta amb Secretaria si vols valorar un altre canvi.</p>
HTML,
    'devolucio-total' => <<<'HTML'
<p>Hem sol·licitat la devolució de <strong class=prices7>[EXCES]</strong>. El retorn està pendent de tramitació.</p>
HTML,
    'devolucio-parcial' => <<<'HTML'
<p>Hem sol·licitat la devolució de <strong class=prices7>[RETORN]</strong>. El retorn està pendent de tramitació. Els <strong class=prices7>[RESTA]</strong> restants es conserven vinculats a la matrícula de destinació.</p>
HTML,
    'decisio-pendent' => <<<'HTML'
<p>La diferència de <strong class=prices7>[EXCES]</strong> es manté reservada fins que n’acordem el tractament.</p>
HTML,
    default => throw new InvalidArgumentException('CANVI_CURS_TEMPLATE'),
};
