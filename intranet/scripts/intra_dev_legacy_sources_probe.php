<?php
declare(strict_types=1);

/**
 * Read-only private CLI inventory of current legacy JS, menu AJAX and
 * inscription templates. Install outside DocumentRoot. No DB/HTTP/writes.
 * Paths are a fixed allowlist; do not add arbitrary user-supplied paths.
 * Output is evidence only; it never authorizes publish, hash repins or GO.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
$root = realpath(dirname(__DIR__));
if (!is_string($root) || !is_dir($root) || is_link(dirname(__DIR__))) {
    fwrite(STDERR, "NO_GO_RUNTIME_ROOT\n");
    exit(2);
}
$javascript = [
    'general.js' => ['b408129d284b89a436e8d0225719833748026236'],
    'general_v5.js' => ['2313ec0507b3ee8af8bccc2c789d84c7454ef666', '13c8859c19590886a65e1e47710e264d3d586268'],
    'alumnes-mostrar-alumne.js' => ['e2c11a4db8b19b3783ac859a46fabe1ea91dec95', '4f1a8d0b39a7b9be28d895a2dc49ef708d77a0e5'],
    'alumnes-mostrar-alumne-economica-sif.js' => ['bf3db65d951e4477733a13f21ece7dc29a0b65af'],
    'alumnes-canvi-curs-sif.js' => ['c3549ab4262395b801cc4c04f16023514c938b78'],
    'alumnes-mostrar-alumne-uc111.js' => ['787605d9fb23257ae432a5a34345f4f819ab978e'],
];
$menuAjax = [
    'mostrarSideBar.php' => '56ce7f2f2a4a9fd8f9b95bdb00f3ee78883b901e',
    'mostrarSideBarUser.php' => 'ae31b94fe54552bab847549cc59ab5b10fa5a12a',
    'actualitzarDesplegableMenu.php' => 'fd69ff7c87f4164e2f21209d93f0c1f057eb6a8e',
    'mostrarSideBarMenu.php' => 'f0bab8c4debd336c8b6b204c3dab8f7fb82503a9',
    'mostrarSideBarMenu_v5.php' => '41ceb3564a87dbf467d76bfe5412202722a6e8a2',
    'consultaMenuLateralDesplegat.php' => '6b693398791ac1a8d8463f2824814ef6755c25df',
    'consultaRolsEdicio.php' => '4b67a9c2aca79c800f93c6486db4e32c81368ad4',
    'consultaRolsUsuari.php' => '0470e91f47e7feec7cd2c75b282e513b271f95a8',
];
$templates = [
    'templates/inscripcions/dades/dadesNecesariesVerificacioDescompte.php',
    'templates/inscripcions/enviaments/inscripcio.php',
    'templates/inscripcions/enviaments/novell_usoc.php',
];
$items = [];
foreach ($javascript as $name => $blobs) {
    $items['js/' . $name] = [
        'versions' => ['public/js/' . $name, 'js/' . $name],
        'known_blobs' => $blobs,
    ];
}
foreach ($menuAjax as $name => $blob) {
    $items['ajax/' . $name] = [
        'versions' => ['app/ajax/' . $name, 'public/ajax/' . $name, 'ajax/' . $name],
        'known_blobs' => [$blob],
    ];
}
foreach ($templates as $name) {
    $items[$name] = ['versions' => [$name], 'known_blobs' => []];
}
$inspect = static function (string $relative) use ($root): array {
    $current = $root;
    foreach (explode('/', $relative) as $part) {
        if ($part === '' || $part === '.' || $part === '..') {
            return ['status' => 'INVALID_ALLOWLIST_PATH'];
        }
        $current .= DIRECTORY_SEPARATOR . $part;
        if (is_link($current)) return ['status' => 'SYMLINK_REJECTED'];
    }
    $real = realpath($current);
    if ($real === false) return ['status' => 'MISSING'];
    if (!str_starts_with($real, $root . DIRECTORY_SEPARATOR)
        || !is_file($real) || !is_readable($real)) {
        return ['status' => 'OUTSIDE_ROOT_OR_UNREADABLE'];
    }
    $size = filesize($real);
    if (!is_int($size) || $size > 4194304 || $size < 1) {
        return ['status' => 'UNSAFE_SIZE'];
    }
    $bytes = file_get_contents($real);
    if (!is_string($bytes)) return ['status' => 'UNREADABLE'];
    return [
        'status' => 'PRESENT',
        'bytes' => strlen($bytes),
        'git_blob_sha1' => sha1('blob ' . strlen($bytes) . "\0" . $bytes),
        'sha256' => hash('sha256', $bytes),
    ];
};
$out = [];
$present = 0;
foreach ($items as $key => $item) {
    $sources = [];
    foreach ($item['versions'] as $relative) {
        $check = $inspect($relative);
        if ($check['status'] === 'PRESENT') {
            ++$present;
            $check['matches_historical_git_blob'] =
                in_array($check['git_blob_sha1'], $item['known_blobs'], true);
        }
        $sources[$relative] = $check;
    }
    $out[$key] = $sources;
}
echo json_encode([
    'audit' => 'INTRA_DEV_LEGACY_SOURCE_RUNTIME_INVENTORY_V1',
    'status' => 'EVIDENCE_ONLY_NO_GO',
    'safe_to_deploy' => false,
    'count_fixed_sources' => count($items),
    'versions_present' => $present,
    'sources' => $out,
    'limits' => 'Read-only hashes of allowlisted files. A matching historical Git blob is not a secure migrated endpoint. Live Apache, RBAC, CSRF, PHP-FPM and V2 manifest not tested.',
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
    | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
exit(2);
