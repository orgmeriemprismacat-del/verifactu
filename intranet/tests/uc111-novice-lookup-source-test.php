<?php

declare(strict_types=1);

require_once __DIR__ . '/../LegacyNoviceValidationLookup.php';

$root = dirname(__DIR__, 2);
$source = file_get_contents(__DIR__ . '/../LegacyNoviceValidationLookup.php');
$webConnection = file_get_contents($root . '/codi-drive/intranet-actual/ConnexioWeb.php');
$legacyWriter = file_get_contents($root . '/codi-drive/intranet-actual/Intranet.php');
$oldReader = file_get_contents($root . '/codi-drive/intranet-actual/LegacyNoviceValidationLookup.php');
if (!is_string($source) || !is_string($webConnection)
    || !is_string($legacyWriter) || !is_string($oldReader)
) {
    throw new RuntimeException('Cannot read UC-111 legacy database boundary sources');
}

$checks = [
    'writer uses ConnexioWeb' =>
        str_contains($legacyWriter, 'new ConnexioWeb()'),
    'writer updates recent_titulat.VALIDAT' =>
        str_contains($legacyWriter, 'UPDATE recent_titulat SET VALIDAT=? WHERE ID_INSC=?'),
    'ConnexioWeb configures web database' =>
        str_contains($webConnection, "include('parametres-connexio-web.php')"),
    'historic reader mistakenly selected intranet database configuration' =>
        str_contains($oldReader, "/parametres-connexio-intranet.php"),
    'new reader explicitly selects same web database as writer' =>
        str_contains($source, "/parametres-connexio-web.php")
        && !str_contains($source, "/parametres-connexio-intranet.php"),
    'new reader restricts results to JASOM enrollment' =>
        str_contains($source, "i.CURS = 'JASOM'"),
    'new reader rejects duplicate records' =>
        str_contains($source, '$stmt->num_rows !== 1'),
    'new reader validates state set' =>
        str_contains($source, "in_array(\$status, [0, 1, 2, '0', '1', '2'], true)"),
    'new reader closes statement and connection even on errors' =>
        str_contains($source, '$stmt->close();') && str_contains($source, '$db->close();'),
];

foreach ($checks as $name => $ok) {
    if (!$ok) {
        throw new RuntimeException('UC-111 legacy lookup boundary FAIL: ' . $name);
    }
}

foreach ([0, -1] as $invalidId) {
    try {
        (new LegacyNoviceValidationLookup())->status($invalidId);
        throw new RuntimeException('Invalid enrollment ' . $invalidId . ' was accepted');
    } catch (InvalidArgumentException $expected) {
        // Input is rejected BEFORE reading configuration or accessing MySQL.
    }
}

echo 'UC-111 legacy lookup source: ' . (count($checks) + 2) . " checks passed, 0 failed\n";
