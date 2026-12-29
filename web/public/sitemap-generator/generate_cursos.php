<?php

// include("../ConnexioBBDD_PreparedStatment.php");

$baseUrl = "https://www.prisma.cat";
$dir = "../sitemaps/";

$connexio = new ConnexioBBDDSTMT('READ_ONLY');
$connexio->connectarBD();

$xml = [];
$xml[] = '<?xml version="1.0" encoding="UTF-8"?>';
$xml[] = '<urlset ';
$xml[] = 'xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" ';
$xml[] = 'xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"';
$xml[] = 'xmlns:video="http://www.google.com/schemas/sitemap-video/1.1">';

$sql = "
   SELECT
       i.ID, i.TITOL, i.SHORT_DESC, a.URL,
       img.URL, img.ALT,
       v.CODI, v.DURADA,
       thumb.URL, thumb.ALT
   FROM informacio AS i
   LEFT JOIN amigable AS a ON i.ID_AMIGABLE = a.ID
   LEFT JOIN imatges AS img ON i.ID_IMG_LARGE = img.ID
   LEFT JOIN videos AS v ON i.ID_VIDEO = v.ID
   LEFT JOIN imatges AS thumb ON v.CARATULA = thumb.ID
   WHERE i.ESTAT = 1
   ";

   // echo $sql;

$stmt=$connexio->prepare($sql);
$stmt->execute();
$stmt->bind_result($id, $titol, $shortDesc, $path, $imageUrl, $imageAlt, $videoCodi, $videoDurada, $caratulaUrl, $caratulaAlt);

while ( $stmt->fetch() ) {
   // echo "<br />";
   // echo "1";
    $url = $baseUrl . $path;

    $xml[] = "<url>";
    $xml[] = "<loc>" . htmlspecialchars($url, ENT_XML1, 'UTF-8') . "</loc>";
    $xml[] = "<changefreq>monthly</changefreq>";
    $xml[] = "<priority>0.8</priority>";

    // 🖼️ IMATGE
    if (!empty($imageUrl)) {
        $xml[] = "<image:image>";
        $xml[] = "<image:loc>" . $baseUrl . htmlspecialchars($imageUrl, ENT_XML1, 'UTF-8') . "</image:loc>";
        $xml[] = "<image:title>" . htmlspecialchars($imageAlt ?: $titol, ENT_XML1, 'UTF-8') . "</image:title>";
        $xml[] = "</image:image>";
    }

    // 🎥 VIDEO
    if (!empty($row['video_url'])) {
        $xml[] = "<video:video>";
        $xml[] = "<video:thumbnail_loc>" . $baseUrl . htmlspecialchars($caratulaUrl, ENT_XML1, 'UTF-8') . "</video:thumbnail_loc>";
        $xml[] = "<video:title>" . htmlspecialchars($caratulaAlt ?: $titol, ENT_XML1, 'UTF-8') . "</video:title>";
        $xml[] = "<video:description>" . htmlspecialchars($shortDesc, ENT_XML1, 'UTF-8') . "</video:description>";
        $xml[] = "<video:player_loc>" . "https://www.youtube.com/embed/" . htmlspecialchars($videoCodi, ENT_XML1, 'UTF-8') . "</video:player_loc>";
        $xml[] = "<video:duration>" . $videoDurada . "</video:duration>";
        $xml[] = "</video:video>";
    }

    $xml[] = "</url>";
}
$connexio->closeStmt();
$connexio->desconectarBD();

$xml[] = "</urlset>";

// print_r($xml);

// echo implode("\n", $xml);

file_put_contents($dir . "sitemap-cursos.xml", implode("\n", $xml));
