<?php
declare(strict_types=1);

/**
 * CLI-only, read-only discovery of the existing intranet menu entry for UC-081.
 * Does not import the original writer, update `apartats`, or enable the panel.
 * Usage in an explicitly configured DEV CLI: php intranet/scripts/uc081-menu-preflight.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/SifIncidentMenuPreflight.php';

$environment = (string) (getenv('SIF_ENV') ?: 'unknown');
$result = [
    'ok' => false,
    'scope' => 'uc081-uc008-intranet-menu-inventory',
    'read_only' => true,
    'environment' => $environment,
    'status' => 'ENVIRONMENT_BLOCKED',
    'error_code' => 'UC081_MENU_ENVIRONMENT_BLOCKED',
    'menu_ready' => false,
    'runtime_verified' => false,
    'activation_authorized' => false,
    'production_authorized' => false,
];

if (!SifIncidentMenuPreflight::permitsEnvironment($environment)) {
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(2);
}

$connection = null;
try {
    if (!extension_loaded('mysqli')) {
        throw new RuntimeException('Missing mysqli extension');
    }
    // Canonical restricted reader: requires SIF_ENV=development and intra_dev DSN.
    // Use its SELECT-only prepare(), not the raw mysqli connection.
    require_once dirname(__DIR__) . '/ConnexioIntranet.php';
    $connection = new ConnexioIntranet();
    $connection->connectarBD();

    $targetUrl = SifIncidentMenuPreflight::TARGET_URL;
    $stmt = $connection->prepare('SELECT COUNT(*) FROM apartats WHERE URL = ?');
    $stmt->bind_param('s', $targetUrl);
    $stmt->execute();
    $stmt->bind_result($exactCount);
    if ($stmt->fetch() !== true) {
        throw new RuntimeException('Menu count unavailable');
    }
    $connection->closeStmt();

    $stmt = $connection->prepare(
        'SELECT ID, ICONA, NOM, NIVELL, URL, ID_NIVELL_PARE, ROLS_VISUALITZAR, ORDRE '
        . 'FROM apartats WHERE URL = ? ORDER BY ID LIMIT 3'
    );
    $stmt->bind_param('s', $targetUrl);
    $stmt->execute();
    $targets = uc081ReadMenuRows($stmt);
    $connection->closeStmt();

    $namePattern = '%Factur%';
    $urlPattern = '%factur%';
    $sifPattern = '%sif%';
    $stmt = $connection->prepare(
        'SELECT ID, ICONA, NOM, NIVELL, URL, ID_NIVELL_PARE, ROLS_VISUALITZAR, ORDRE '
        . 'FROM apartats WHERE NOM LIKE ? OR URL LIKE ? OR URL LIKE ? '
        . 'ORDER BY NIVELL, ID_NIVELL_PARE, ORDRE, ID LIMIT 101'
    );
    $stmt->bind_param('sss', $namePattern, $urlPattern, $sifPattern);
    $stmt->execute();
    $candidates = uc081ReadMenuRows($stmt);
    $truncated = count($candidates) > SifIncidentMenuPreflight::MAX_CANDIDATES;
    if ($truncated) {
        array_pop($candidates);
    }
    $connection->closeStmt();

    $result = SifIncidentMenuPreflight::report((int) $exactCount, $targets, $candidates, $truncated);
    $result['environment'] = $environment;
    unset($result['error_code']);
} catch (Throwable $exception) {
    // Do not expose MySQL/connection diagnostics or credentials in CLI output.
    $result['status'] = 'QUERY_FAILED';
    $result['error_code'] = 'UC081_MENU_READ_FAILED';
} finally {
    if ($connection instanceof ConnexioIntranet) {
        try {
            $connection->desconectarBD();
        } catch (Throwable $ignored) {
        }
    }
}

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit(($result['ok'] ?? false) === true ? 0 : 2);

/** @return array<int, array<string, int|string|null>> */
function uc081ReadMenuRows(mysqli_stmt $stmt): array
{
    $stmt->bind_result($id, $icon, $name, $level, $url, $parent, $roles, $order);
    $rows = [];
    while ($stmt->fetch()) {
        $rows[] = [
            'id' => (int) $id,
            'icon' => (string) $icon,
            'name' => (string) $name,
            'level' => (int) $level,
            'url' => (string) $url,
            'parent_id' => $parent === null ? null : (int) $parent,
            'roles' => (string) $roles,
            'order' => (int) $order,
        ];
    }
    return $rows;
}
