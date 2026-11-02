<?php

$files = [
 "sitemap-cursos.xml",
 "sitemap-packs.xml",
 "sitemap-perfils.xml",
 "sitemap-brand.xml",
 "sitemap-content.xml"
];

$baseUrl = "https://www.prisma.cat/sitemaps/";
$dir = "../sitemaps/";

$xml = [];
$xml[] = '<?xml version="1.0" encoding="UTF-8"?>';
$xml[] = '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';

foreach ( $files as $f ) {
    $xml[] = "<sitemap><loc>" . $baseUrl . $f . "</loc></sitemap>";
}

$xml[] = '</sitemapindex>';

file_put_contents( $dir . "sitemap.xml", implode("\n", $xml));
?>
