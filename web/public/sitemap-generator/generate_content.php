<?php
$urls = [
    ["formacio-bonificada","0.8"],
    ["trobades-en-linia","0.7"],
    ["formacio-colaboradors","0.5"],
    ["tastets","0.7"],
    ["descomptes","0.7"],
    ["regal","0.7"],
    ["descompte-curs-grup","0.7"]
];

$baseUrl = "https://www.prisma.cat/";
$dir = "../sitemaps/";

$xml = [];
$xml[] = '<?xml version="1.0" encoding="UTF-8"?>';
$xml[] = '<urlset ';
$xml[] = 'xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" >';

foreach ( $urls as $elem) {
    $url = $baseUrl . $elem[0];
    $prioty = $elem[1];

    $xml[] = "<url>";
    $xml[] = "<loc>" . htmlspecialchars($url, ENT_XML1, 'UTF-8') . "</loc>";
    $xml[] = "<changefreq>yearly</changefreq>";
    $xml[] = "<priority>".$prioty."</priority>";
    $xml[] = "</url>";
}

$xml[] = "</urlset>";

file_put_contents( $dir . "sitemap-content.xml", implode("\n", $xml));
