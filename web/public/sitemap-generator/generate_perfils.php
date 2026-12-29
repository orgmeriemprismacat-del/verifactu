<?php
// include("../ConnexioBBDD_PreparedStatment.php");

$connexio = new ConnexioBBDDSTMT('READ_ONLY');
$connexio->connectarBD();

$baseUrl = "https://www.prisma.cat/perfils-professionals/";
$dir = "../sitemaps/";

$xml = [];
$xml[] = '<?xml version="1.0" encoding="UTF-8"?>';
$xml[] = '<urlset ';
$xml[] = 'xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';

$sql = "
   SELECT DISTINCT a.URL, ID_PERFILS_PENDENT
   FROM informacio AS i
   INNER JOIN amigable AS a ON i.ID_AMIGABLE = a.ID
   INNER JOIN perfils_list on perfils_list.ID = i.ID_PERFILS_PENDENT
   WHERE a.URL IS NOT NULL AND i.ESTAT = 1
";

$stmt=$connexio->prepare($sql);
$stmt->execute();
$stmt->bind_result($urlCourse, $idsPerfils);

while ( $stmt->fetch() ) {

    if ( !empty($idsPerfils) ) {

      $elemLink=explode('/',$urlCourse);
      $pathPerfils=$elemLink[count($elemLink)-1];

      $url = $baseUrl . $pathPerfils;

      $xml[] = "<url>";
      $xml[] = "<loc>" . htmlspecialchars($url, ENT_XML1, 'UTF-8') . "</loc>";
      $xml[] = "<changefreq>yearly</changefreq>";
      $xml[] = "<priority>0.7</priority>";
      $xml[] = "</url>";
    }
}

$xml[] = "</urlset>";

$connexio->closeStmt();

$connexio->desconectarBD();

file_put_contents( $dir . "sitemap-perfils.xml", implode("\n", $xml));
