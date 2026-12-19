<?php

$missatge = match ($cas) {
    'resum-pagat' => <<<'HTML'
<p>Actualment hi ha pagats <strong class=prices7>[PAGAT]</strong> del total dels <strong class=prices7>[TOTAL]</strong> corresponents a la inscripció del nou curs.</p>
HTML,
    'fraccionat' => <<<'HTML'
<p>Et recordem que, per poder efectuar la resta del pagament, pots realitzar el pagament dels <strong class=prices7>[PENDENT]</strong> escollint una de les opcions següents:</p>
HTML,
    'sense-pagament' => <<<'HTML'
<p>Actualment no hi ha cap pagament realitzat.</p>
<p>Et recordem que per tal de formalitzar la matrícula del nou curs, pots realitzar el pagament dels <strong class=prices7>[PENDENT]</strong> escollint una de les opcions següents:</p>
HTML,
    'reserva' => <<<'HTML'
<p>La diferència dels imports es manté vinculada a la inscripció del nou curs.</p>
HTML,
    'devolucio-total' => <<<'HTML'
<p>Hem sol·licitat la devolució de <strong class=prices7>[EXCES]</strong>. T’avisarem quan sigui efectiva.</p>
HTML,
    'devolucio-parcial' => <<<'HTML'
<p>Hem sol·licitat la devolució de <strong class=prices7>[RETORN]</strong>. T’avisarem quan sigui efectiva. Els <strong class=prices7>[RESTA]</strong> restants es mantenen vinculats a la inscripció del nou curs.</p>
HTML,
    'decisio-pendent' => <<<'HTML'
<p>La diferència de <strong class=prices7>[EXCES]</strong> es manté reservada a la inscripció d’origen fins que se’n determini el tractament.</p>
HTML,
    default => throw new InvalidArgumentException('CANVI_CURS_TEMPLATE'),
};
