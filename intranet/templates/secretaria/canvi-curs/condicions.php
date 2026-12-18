<?php

$missatge = match ($cas) {
    'primer-canvi' => '<p>T’informem que aquest canvi es pot fer una vegada sense que hi hagi cap recàrrec.</p>',
    'despeses' => <<<'HTML'
<p>Et recordem que aquest canvi té un cost afegit de <strong class=prices7>[DESPESES]</strong> en concepte de despeses de gestió.</p>
HTML,
    'darrer-canvi' => <<<'HTML'
<p>T’informem que aquest és l’últim canvi que pots fer sense cap recàrrec.</p>
HTML,
    default => throw new InvalidArgumentException('CANVI_CURS_TEMPLATE'),
};
