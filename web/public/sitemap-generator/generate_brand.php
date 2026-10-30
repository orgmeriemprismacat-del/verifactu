<?php
$urls = [
    ["qui-som","0.9"],
    ["metodologia","0.9"],
    ["docents","0.6"],
    ["autors","0.6"],
    ["reconeixements-certificacio","0.8"],
    ["competencia-digital","0.7"],
    ["activitats-formacio-interes-serveis-socials","0.5"],
    ["perfils-professionals","0.7"],
];

$baseUrl = "https://www.prisma.cat/";
$dir = "../sitemaps/";

$xml = [];
$xml[] = '<?xml version="1.0" encoding="UTF-8"?>';
$xml[] = '<urlset ';
$xml[] = 'xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" >';

foreach ( $urls as $elem) {

    $url = $baseUrl . $elem[0];
    $priority = $elem[1];

    $xml[] = "<url>";
    $xml[] = "<loc>" . htmlspecialchars($url, ENT_XML1, 'UTF-8') . "</loc>";
    $xml[] = "<changefreq>yearly</changefreq>";
    $xml[] = "<priority>".$priority."</priority>";
    $xml[] = "</url>";
}

$xml[] = "</urlset>";

file_put_contents( $dir . "sitemap-brand.xml", implode("\n", $xml));
