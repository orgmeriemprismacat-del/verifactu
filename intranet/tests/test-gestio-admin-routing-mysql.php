<?php
declare(strict_types=1);

// Opt-in local lab only. No Mail/SIF services, DROP, TRUNCATE or grants.
require dirname(__DIR__) . '/AdministrativeGestioConnection.php';
require dirname(__DIR__) . '/Intranet.php';

$sources = [dirname(__DIR__) . '/AdministrativeGestioConnection.php', dirname(__DIR__) . '/Intranet.php', __FILE__];
$sourceHashes = [];
foreach ($sources as $source) $sourceHashes[basename($source)] = hash_file('sha256', $source);

$socket = getenv('PRISMA_MIGRATION_DB_SOCKET');
$expectedUuid = getenv('PRISMA_TEST_FOUR_DB_EXPECTED_SERVER_UUID');
if (getenv('PRISMA_ADMIN_LOCAL_LAB_APPROVED') !== 'YES' || !is_string($socket)
    || !str_starts_with($socket, '/') || !is_string($expectedUuid)
    || preg_match('/^[a-f0-9-]{36}$/D', $expectedUuid) !== 1) {
    throw new RuntimeException('Explicit isolated administrative MySQL lab required');
}
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
$admin = new PDO('mysql:unix_socket=' . $socket . ';charset=utf8mb4', 'root', '', $options);
if ($admin->query('SELECT VERSION()')->fetchColumn() !== '8.0.40'
    || $admin->query('SELECT @@server_uuid')->fetchColumn() !== $expectedUuid
    || $admin->query('SELECT DATABASE()')->fetchColumn() !== null) {
    throw new RuntimeException('Isolated MySQL identity mismatch');
}
$schema = 'migration_lab_gestioadmin_' . bin2hex(random_bytes(8));
$shadow = 'migration_lab_webshadow_' . bin2hex(random_bytes(8));
foreach ([$schema, $shadow] as $name) {
    $admin->exec('CREATE DATABASE `' . $name . '` CHARACTER SET utf8mb4');
    $admin->exec('CREATE TABLE `' . $name . '`.aobservacions (
        ID INT NOT NULL AUTO_INCREMENT PRIMARY KEY, dni VARCHAR(10) NOT NULL,
        observacio TEXT NOT NULL, data DATE NOT NULL, qui VARCHAR(60) NOT NULL,
        VISIBLE TINYINT NOT NULL DEFAULT 1) ENGINE=InnoDB');
    $admin->exec('CREATE TABLE `' . $name . '`.mailing_trobades (
        ID INT NOT NULL PRIMARY KEY, EMAIL VARCHAR(100) NOT NULL,
        ID_TROBADA INT NOT NULL, ENVIAT DATETIME NULL) ENGINE=InnoDB');
    $admin->exec("INSERT INTO `" . $name . "`.aobservacions VALUES
        (71,'SYNTHETIC','" . ($name === $schema ? 'GESTIO' : 'WEB') . " retained observation','2020-01-02','synthetic actor',1)");
    $admin->exec("INSERT INTO `" . $name . "`.mailing_trobades VALUES
        (81,'recipient@example.invalid',51,NULL),
        (82,'retained@example.invalid',51,'2020-01-02 03:04:05')");
}
function adminNativeRows(PDO $db, string $schema): array
{
    return [
        'observations' => $db->query('SELECT * FROM `' . $schema . '`.aobservacions ORDER BY ID')->fetchAll(),
        'mailing' => $db->query('SELECT * FROM `' . $schema . '`.mailing_trobades ORDER BY ID')->fetchAll(),
    ];
}
$shadowBefore = adminNativeRows($admin, $shadow);
$original = adminNativeRows($admin, $schema);
$environment = [
    'SIF_ENV' => 'test', 'GESTIO_ADMIN_DB_HOST' => 'localhost', 'GESTIO_ADMIN_DB_NAME' => $schema,
    'GESTIO_ADMIN_DB_USER' => 'root', 'GESTIO_ADMIN_DB_PASSWORD' => '',
    'GESTIO_ADMIN_DB_PORT' => '3306', 'GESTIO_ADMIN_DB_SOCKET' => $socket,
    'WEB_DB_USER' => '', 'SIF_LEGACY_DB_USER' => '', 'SIF_LEGACY_HISTORY_DB_USER' => '', 'SIF_DB_USER' => '',
];
$previous = [];
foreach ($environment as $key => $value) { $previous[$key] = getenv($key); putenv($key . '=' . $value); }
$passed = 0;
function adminNativeCheck(bool $condition, string $label): void
{
    global $passed;
    if (!$condition) throw new RuntimeException('FAIL ' . $label);
    ++$passed;
}
try {
    $intranet = new Intranet(serialize(new stdClass()));
    $html = $intranet->mostrarObservacionsGenerals_resultatCerca('SYNTHETIC');
    adminNativeCheck(str_contains($html, 'GESTIO retained observation'), 'real administrative read');
    adminNativeCheck(!str_contains($html, 'WEB retained observation'), 'same identity in WEB is not consulted');
    $intranet->afegirObservacioGeneral_resultatCerca('new synthetic observation', 'SYNTHETIC', 'new synthetic actor');
    $rows = adminNativeRows($admin, $schema);
    adminNativeCheck(count($rows['observations']) === 2, 'real insert in administrative destination');
    adminNativeCheck($rows['observations'][0] === $original['observations'][0], 'original observation preserved');
    adminNativeCheck($rows['observations'][1]['ID'] === 72 && $rows['observations'][1]['VISIBLE'] === 1,
        'new identity and visibility behavior preserved');
    $intranet->amagarObservacioGeneral_resultatCerca(72);
    $rows = adminNativeRows($admin, $schema);
    adminNativeCheck($rows['observations'][1]['VISIBLE'] === 0, 'real hide targets the inserted observation');
    adminNativeCheck($rows['observations'][0] === $original['observations'][0], 'existing observation remains intact');
    $connection = new AdministrativeGestioConnection();
    try {
        $connection->connectarBD();
        // Inspect only the actual local test connection; no general-query API
        // is added to the administrative runtime connector for this assertion.
        $property = new ReflectionProperty(AdministrativeGestioConnection::class, 'connection');
        $nativeConnection = $property->getValue($connection);
        $modeResult = $nativeConnection->query('SELECT @@SESSION.sql_mode AS sql_mode');
        try { $nativeMode = $modeResult->fetch_assoc()['sql_mode']; }
        finally { $modeResult->free(); }
        adminNativeCheck(count(array_intersect(['STRICT_ALL_TABLES', 'STRICT_TRANS_TABLES'], explode(',', $nativeMode))) > 0,
            'actual administrative connection uses strict SQL mode');
        $statement = $connection->prepareOperation('obtInscTrob');
        $meeting = 51;
        $statement->bind_param('i', $meeting); $statement->execute();
        $statement->bind_result($recipient); $recipients = [];
        while ($statement->fetch()) $recipients[] = $recipient;
        adminNativeCheck($recipients === ['recipient@example.invalid'], 'pending recipient filter preserved');
        $connection->closeStmt();
        $statement = $connection->prepareOperation('updMailTrob');
        $recipient = 'recipient@example.invalid';
        $statement->bind_param('si', $recipient, $meeting); $statement->execute();
        $connection->closeStmt();
    } finally {
        $connection->desconectarBD();
    }
    $rows = adminNativeRows($admin, $schema);
    $now = (string) $admin->query('SELECT CURRENT_DATE')->fetchColumn();
    adminNativeCheck(is_string($rows['mailing'][0]['ENVIAT']) && str_starts_with($rows['mailing'][0]['ENVIAT'], $now),
        'new sent-state has a valid current datetime');
    adminNativeCheck($rows['mailing'][1] === $original['mailing'][1], 'historical sent timestamp preserved');
    adminNativeCheck(adminNativeRows($admin, $shadow) === $shadowBefore, 'all WEB shadow values untouched');
    foreach ($sources as $source) {
        adminNativeCheck(hash_file('sha256', $source) === $sourceHashes[basename($source)], 'runtime/test source preserved during native run');
    }
    $report = [
        'format' => 'PRISMA_GESTIO_ADMIN_ROUTING_NATIVE_V1', 'assertions' => $passed, 'failed' => 0,
        'mysql' => '8.0.40', 'only_new_migration_lab_schemas' => true,
        'actual_administrative_session_sql_mode' => $nativeMode,
        'runtime_test_sha256' => $sourceHashes,
        'named_operations_executed' => 5, 'actual_intranet_observation_methods_executed' => 3,
        'mailing_connection_operations_exercised_without_mail_service' => true,
        'original_administrative_rows_preserved' => true, 'web_shadow_rows_preserved' => true,
        'smtp_or_sif_services_called' => false, 'original_personal_dumps_used' => false,
        'drop_truncate_or_grants_executed' => false, 'real_dev_or_production_sql_executed' => false,
        'application_allowed' => false,
    ];
    $evidence = getenv('PRISMA_ADMIN_LOCAL_EVIDENCE');
    if (is_string($evidence) && $evidence !== '') {
        $file = fopen($evidence, 'x');
        if ($file === false) throw new RuntimeException('New private evidence file required');
        chmod($evidence, 0600);
        fwrite($file, json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
        fclose($file);
    }
    echo json_encode($report, JSON_THROW_ON_ERROR) . "\n";
} finally {
    foreach ($previous as $key => $value) {
        if ($value === false) putenv($key);
        else putenv($key . '=' . $value);
    }
}
