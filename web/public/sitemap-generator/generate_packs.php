<?php
// include("../ConnexioBBDD_PreparedStatment.php");

$baseUrl = "https://www.prisma.cat";
$dir = "../sitemaps/";

$connexio = new ConnexioBBDDSTMT('READ_ONLY');
$connexio->connectarBD();
$connexio2 = new ConnexioBBDDSTMT('READ_ONLY');
$connexio2->connectarBD();

$xml = [];
$xml[] = '<?xml version="1.0" encoding="UTF-8"?>';
$xml[] = '<urlset ';
$xml[] = 'xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" ';
$xml[] = 'xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"';
$xml[] = 'xmlns:video="http://www.google.com/schemas/sitemap-video/1.1">';

$sqlPacks = "
SELECT
    p.ID_PACK, p.TITOL, p.SHORT_DESC, p.IDS_VIDEO,
    a.URL,
    img.URL as image_url, img.ALT as image_alt
FROM info_pack p
LEFT JOIN amigable a ON p.ID_URL = a.ID
LEFT JOIN imatges as img ON p.ID_IMG_LARGE = img.ID
WHERE a.URL IS NOT NULL AND ESTAT = '1'
";
$stmt=$connexio->prepare($sqlPacks);
$stmt->execute();
$stmt->bind_result($idPack, $titol, $shortDesc, $idsVideos, $path, $imageUrl, $imageAlt);

$sqlVideo = "
    SELECT v.CODI, v.DURADA, thumb.URL, thumb.ALT
    FROM videos AS v
    LEFT JOIN imatges AS thumb ON v.CARATULA = thumb.ID
    WHERE v.ID = ?
";
$videoStmt=$connexio2->prepare($sqlVideo);
$videoStmt->bind_param("s", $videoId);

while ( $stmt->fetch() ) {

    $url = $baseUrl . $path;

    $xml[] = "<url>";
    $xml[] = "<loc>" . htmlspecialchars($url, ENT_XML1, 'UTF-8') . "</loc>";
    $xml[] = "<priority>0.7</priority>";

    // 🖼️ imatge pack
    if ( !empty($imageUrl) ) {
        $xml[] = "<image:image>";
        $xml[] = "<image:loc>" . $baseUrl . htmlspecialchars($imageUrl, ENT_XML1, 'UTF-8') . "</image:loc>";
        $xml[] = "<image:title>" . htmlspecialchars($imageAlt ?: $titol, ENT_XML1, 'UTF-8') . "</image:title>";
        $xml[] = "</image:image>";
    }

    // 🎥 vídeos (CSV → array)
    if ( !empty($idsVideos) ) {

        $ids = explode('|', $idsVideos);

        foreach ($ids as $videoId) {
            $videoStmt->execute();
            $videoStmt->bind_result($videoCodi, $videoDurada, $caratulaUrl, $caratulaAlt);
            $video = $videoStmt->fetch();
            if ($video) {
                $xml[] = "<video:video>";
                $xml[] = "<video:thumbnail_loc>" . $baseUrl . htmlspecialchars($caratulaUrl, ENT_XML1, 'UTF-8') . "</video:thumbnail_loc>";
                $xml[] = "<video:title>" . htmlspecialchars($caratulaAlt ?: $titol, ENT_XML1, 'UTF-8') . "</video:title>";
                $xml[] = "<video:description>" . htmlspecialchars($shortDesc, ENT_XML1, 'UTF-8') . "</video:description>";
                $xml[] = "<video:player_loc>" . "https://www.youtube.com/embed/" . htmlspecialchars($videoCodi, ENT_XML1, 'UTF-8') . "</video:player_loc>";
                $xml[] = "<video:duration>" . $videoDurada . "</video:duration>";
                $xml[] = "</video:video>";
            }
        }
    }

    $xml[] = "</url>";
}

$connexio->closeStmt();
$connexio2->closeStmt();
$connexio->desconectarBD();
$connexio2->desconectarBD();

$xml[] = "</urlset>";

$connexio2->desconectarBD();
$connexio->desconectarBD();

file_put_contents( $dir . "sitemap-packs.xml", implode("\n", $xml));
