<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/inc/PublicPrismaSummary.php';

// Synthetic, non-personal course; no database, payment, external iframe or SMTP.
$model = [
    'kind' => 'course',
    'code' => 'TEA',
    'title' => "Trastorn de l'Espectre Autista: Intervenció Educativa",
    'descriptionHtml' => '<p>Al llarg dels darrers anys s’ha triplicat el nombre d’alumnes amb diagnòstic de TEA en les aules ordinàries d’ensenyament obligatori. En aquest curs oferim els coneixements, estratègies i recursos necessaris perquè els professionals de l’educació puguin dissenyar respostes educatives especialitzades i individuals que garanteixin als alumnes amb TEA l’accés a una educació inclusiva de qualitat.</p>',
    'url' => '/cursos/curs-exemple',
    'image' => '/img/cursos/resum-fixture.jpg',
    'alt' => 'Caràtula de presentació del curs',
    'videoId' => 'AbCdE_fGh12',
    'hours' => '100 h',
    'levels' => ['Primària (CS)', 'Secundària'],
    'profiles' => ['Diversitat'],
    'enrollmentOpen' => true,
    'subsidized' => false,
    'pendingProfile' => false,
    'priceLabel' => '80–90 €',
    'items' => [],
    'cdd' => '',
];
echo PublicPrismaSummary::renderHtml($model, 'TEA');
