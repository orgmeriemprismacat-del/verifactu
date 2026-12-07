<?php
declare(strict_types=1);
/**
 * CLI-only, read-only INTRANET-DEV asset and access-manifest reconciliation.
 * Run privately from htdocs/scripts or another directory outside public/.
 * Usage: php intra_dev_asset_manifest_probe.php [--root=/absolute/htdocs]
 * No DB, network, sessions, credential output, writes or manifest repair.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$badArgs = $argc > 2 || ($argc === 2 && !preg_match('~^--root=/[^\x00\r\n]+$~D', (string)$argv[1]));
if ($badArgs) { fwrite(STDERR, "Usage: php intra_dev_asset_manifest_probe.php [--root=/absolute/htdocs]\n"); exit(2); }
$root = realpath($argc === 2 ? substr($argv[1], 7) : dirname(__DIR__));
if (!is_string($root) || !is_dir($root) || is_link($root)) {
    echo json_encode(['audit'=>'INTRA_DEV_STATIC_PROBE_V1','status'=>'INVALID_ROOT','safe_to_deploy'=>false]), "\n";
    exit(2);
}
$canonical = static function (string $relative) use ($root): ?string {
    if (!preg_match('~^[A-Za-z0-9_.-]+(?:/[A-Za-z0-9_.-]+)*$~D', $relative)
        || str_contains('/'.$relative.'/', '/../') || str_contains('/'.$relative.'/', '/./')) return null;
    $path = $root . '/' . $relative;
    $parts = explode('/', $relative);
    $current = $root;
    foreach ($parts as $part) {
        $current .= '/' . $part;
        if (is_link($current)) return null;
    }
    $real = realpath($path);
    if (!is_string($real) || !str_starts_with($real, $root . '/') || !is_file($real)
        || !is_readable($real)) return null;
    return $real;
};
$gitBlob = static function (string $path): ?string {
    $bytes = file_get_contents($path);
    if (!is_string($bytes)) return null;
    return sha1('blob ' . strlen($bytes) . "\0" . $bytes);
};
$expectedAssets = [
    'css/alumnes-genera-factura-abans-pagar.css'=>['45db1855243ef1369da92be6d0acb2ddfc7fb394'],
    'css/table-responsive.css'=>['134a79937c3438a9557170aae8a2bafaa022d948'],
    'css/alumnes-mostrar-alumne.css'=>['cf430b756bb0d51b049a44f0aad73651521078d4'],
    'js/general.js'=>['b408129d284b89a436e8d0225719833748026236'],
    'js/general_v5.js'=>['13c8859c19590886a65e1e47710e264d3d586268', '2313ec0507b3ee8af8bccc2c789d84c7454ef666'],
    'js/alumnes-mostrar-alumne.js'=>['4f1a8d0b39a7b9be28d895a2dc49ef708d77a0e5','e2c11a4db8b19b3783ac859a46fabe1ea91dec95'],
    'js/alumnes-mostrar-alumne-economica-sif.js'=>['bf3db65d951e4477733a13f21ece7dc29a0b65af'],
    'js/alumnes-canvi-curs-sif.js'=>['c3549ab4262395b801cc4c04f16023514c938b78'],
    'js/alumnes-mostrar-alumne-uc111.js'=>['787605d9fb23257ae432a5a34345f4f819ab978e'],
];
$assets = [];
foreach ($expectedAssets as $relative => $blobs) {
    $file = $canonical('public/' . $relative);
    $state = 'MISSING_OR_UNSAFE';
    if ($file !== null) {
        $digest = $gitBlob($file);
        if ($digest !== null) {
            $index = array_search($digest, $blobs, true);
            $state = $index === false ? 'PRESENT_UNRECOGNIZED' : 'MATCH_ARCHIVED_VARIANT_' . ($index + 1);
        }
    }
    $assets[$relative] = $state;
}
$manifest = ['status'=>'ABSENT_OR_UNSAFE', 'expected_count'=>null, 'present_count'=>0,
    'missing_count'=>0, 'mismatched_count'=>0, 'invalid_count'=>0,
    'unexpected_count'=>0, 'access_pins_validated'=>false];
$accessSource = $canonical('app/IntranetDevAccess.php');
$accessCode = $accessSource !== null ? file_get_contents($accessSource) : false;
$expectedFiles = null;
if (is_string($accessCode) && preg_match('~\$expectedFiles\s*=\s*\[(.*?)\];~s', $accessCode, $match)) {
    preg_match_all("~'([A-Za-z0-9_./-]+)'~", $match[1], $names);
    $remainder = preg_replace("~'([A-Za-z0-9_./-]+)'|\s|,~", '', $match[1]);
    if ($remainder === '' && $names[1] !== [] && count($names[1]) === count(array_unique($names[1]))) {
        $expectedFiles = $names[1];
        $manifest['expected_count'] = count($expectedFiles);
    }
}
if ($expectedFiles === null) {
    $manifest['status'] = 'ACCESS_SOURCE_NOT_VERIFIED';
} else {
    $manifestPath = $canonical('private/config/intra-dev-access.json');
    if ($manifestPath !== null && filesize($manifestPath) <= 32768) {
        try {
            $document = json_decode((string) file_get_contents($manifestPath), true, 32, JSON_THROW_ON_ERROR);
        } catch (Throwable $ignored) { $document = null; }
        if (!is_array($document) || ($document['format']??null) !== 'PRISMA_INTRA_DEV_ACCESS_V2'
            || !is_array($document['files']??null)) {
            $manifest['status'] = 'INVALID_FORMAT';
        } else {
            $pins = $document['files'];
            $manifest['present_count'] = count($pins);
            $manifest['unexpected_count'] = count(array_diff(array_keys($pins), $expectedFiles));
            $manifest['missing_count'] = count(array_diff($expectedFiles, array_keys($pins)));
            foreach ($pins as $relative => $sha) {
                $file = is_string($relative) ? $canonical($relative) : null;
                if (!is_string($sha) || preg_match('~^[a-f0-9]{64}$~D', $sha) !== 1) {
                    ++$manifest['invalid_count'];
                } elseif ($file === null) {
                    // The configured one-time setup file is allowed to be absent after provisioning.
                    if ($relative !== 'public/preparar-acces-dev.php' || file_exists($root.'/'.$relative) || is_link($root.'/'.$relative)) {
                        ++$manifest['missing_count'];
                    }
                } elseif (!hash_equals($sha, (string) hash_file('sha256', $file))) {
                    ++$manifest['mismatched_count'];
                }
            }
            $valid = !$manifest['missing_count'] && !$manifest['mismatched_count'] && !$manifest['invalid_count']
                && !$manifest['unexpected_count'] && count($pins) === count($expectedFiles);
            $manifest['status'] = $valid ? 'PIN_SET_CONSISTENT_CLI_ONLY' : 'PIN_SET_NO_GO';
            $manifest['access_pins_validated'] = $valid;
        }
    }
}
$requiredExtensions = ['json','hash','openssl','session','mysqli','mbstring'];
$missingExtensions = array_values(array_filter($requiredExtensions, static fn (string $x): bool => !extension_loaded($x)));
$allRecognized = !in_array('MISSING_OR_UNSAFE', $assets, true) && !in_array('PRESENT_UNRECOGNIZED', $assets, true);
$ok = $allRecognized && $manifest['access_pins_validated'] && $missingExtensions === [] && PHP_VERSION_ID >= 80400;
$report = ['audit'=>'INTRA_DEV_STATIC_PROBE_V1', 'scope'=>'CLI_STATIC_ONLY',
    'status'=>$ok ? 'CLI_STATIC_OK_HTTP_PENDING' : 'NO_GO_UNVERIFIED_RUNTIME',
    'safe_to_deploy'=>false, 'php_cli'=>PHP_SAPI === 'cli', 'php_version'=>PHP_VERSION,
    'missing_extensions'=>$missingExtensions, 'browser_assets'=>$assets, 'access_manifest'=>$manifest,
    'pending'=>['HTTP_PHP_FPM_PARITY','APACHE_DOCUMENTROOT','AUTH_SESSIONS_ROLES_CSRF','DB_READ_ONLY','MUTATION_GATES','LATEST_SERVER_BYTES'],
    'limits'=>'Matches archived code bytes, not approval; checks V2 file pins only (not account metadata); does not read credential values, call DB/HTTP, change files, approve a manifest, or authorize deployment'];
echo json_encode($report, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR), "\n";
exit($ok ? 0 : 2);
