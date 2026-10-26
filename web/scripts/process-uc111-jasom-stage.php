<?php

declare(strict_types=1);

/**
 * UC-111 A111-01: one-shot WEB -> PAY staging outbox entrypoint.
 * Never scheduled or enabled by this commit. No fallback identity or price.
 * Requires two independently reviewed dependencies, currently NOT integrated:
 * #1173 approved identity/fiscal provider factory and #1018 signed PAY client.
 *
 * php web/scripts/process-uc111-jasom-stage.php --execute --limit=10
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

$execute = false;
$limit = 10;
$limitSeen = false;
foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--execute' && !$execute) {
        $execute = true;
        continue;
    }
    if (!$limitSeen && preg_match('/^--limit=([1-9]|1[0-9]|20)$/D', $argument, $match) === 1) {
        $limit = (int) $match[1];
        $limitSeen = true;
        continue;
    }
    fwrite(STDERR, "UC111_STAGE_CLI_INVALID_ARGUMENTS\n");
    exit(2);
}

$env = (string) getenv('SIF_ENV');
if (!$execute
    || !in_array($env, ['development', 'test'], true)
    || getenv('UC111_STAGE_OUTBOX_DISPATCH_ENABLED') !== '1'
    || getenv('SIF_NOVICE_ENROLLMENT_STAGE_ENABLED') !== '1') {
    fwrite(STDERR, "UC111_STAGE_CLI_DISABLED\n");
    exit(3);
}

$root = dirname(__DIR__);
$factoryPath = $root . '/inc/Uc111JasomApprovedSourceFactory.php';
$payClientPath = $root . '/inc/SifNoviceEnrollmentStageClient.php';

// Critical order: neither db config nor a mysqli instance is opened until an
// explicitly reviewed provider (#1173) and signed client (#1018) exist in
// the canonical WEB channel. No fake/synthetic/dynamic environment source.
if (!is_file($factoryPath) || !is_file($payClientPath)) {
    fwrite(STDERR, "UC111_STAGE_CLI_DEPENDENCIES_UNAVAILABLE\n");
    exit(3);
}
try {
    require_once $factoryPath;
    if (!class_exists('Uc111JasomApprovedSourceFactory',false)
        || !Uc111JasomApprovedSourceFactory::isAvailable()) {
        throw new RuntimeException('UC111_STAGE_FISCAL_POLICY_UNAVAILABLE');
    }
} catch (Throwable $ignored) {
    fwrite(STDERR, "UC111_STAGE_CLI_DEPENDENCIES_UNAVAILABLE\n");
    exit(3);
}

$db = null;
$exitStatus = 3;
try {
    require_once $root . '/inc/WebDatabaseConfig.php';
    require_once $root . '/inc/Uc111JasomStageWebDbBoundary.php';
    require_once $root . '/inc/Uc111JasomStageTrustedContextSource.php';
    require_once $root . '/inc/Uc111JasomStageDispatchCoordinator.php';
    require_once $root . '/inc/Uc111JasomStageBatchProcessor.php';
    require_once $factoryPath;
    require_once $payClientPath;

    if (!class_exists('Uc111JasomApprovedSourceFactory', false)
        || !is_callable(['Uc111JasomApprovedSourceFactory', 'create'])
        || !class_exists('SifNoviceEnrollmentStageClient', false)
        || !extension_loaded('mysqli')) {
        throw new RuntimeException('UC111_STAGE_COMPOSITION_UNAVAILABLE');
    }

    $config = WebDatabaseConfig::read();
    // An environment label plus a configured DB name are not sufficient:
    // check an independently constrained WEB DEV/isolated TEST namespace
    // before any mysqli constructor or future PAY staging attempt.
    $expected = Uc111JasomStageWebDbBoundary::expectedSchema($env, $config);

    $db = new mysqli(
        $config['host'], $config['user'], $config['password'],
        $config['name'], (int) $config['port']
    );
    if ($db->connect_errno !== 0 || !$db->set_charset('utf8mb4')) {
        throw new RuntimeException('UC111_STAGE_WEB_CONNECTION_UNAVAILABLE');
    }

    $res = $db->query('SELECT DATABASE() AS selected_schema, @@session.autocommit AS autocommit_enabled');
    if ($res === false) throw new RuntimeException('UC111_STAGE_WEB_SESSION_UNAVAILABLE');
    try {
        $row = $res->fetch_assoc();
        $next = $res->fetch_assoc();
    } finally {
        $res->free();
    }
    if (!is_array($row) || $next !== null) {
        throw new RuntimeException('UC111_STAGE_WEB_SESSION_UNAVAILABLE');
    }
    Uc111JasomStageWebDbBoundary::assertSelectedSession($row, $expected);

    // The factory is required to return a separately approved, fresh
    // authority resolver. An interface/JSON seal alone does not prove it.
    $source = Uc111JasomApprovedSourceFactory::create($db);
    if (!$source instanceof Uc111JasomStageTrustedContextSource) {
        throw new RuntimeException('UC111_STAGE_AUTHORITY_UNAVAILABLE');
    }

    $runner = new Uc111JasomStageBatchProcessor(
        new Uc111JasomStageDispatchCoordinator(
            $source,
            new SifNoviceEnrollmentStageClient()
        )
    );
    $result = $runner->run($db, $limit);
    if (!is_array($result)
        || array_keys($result) !== ['selected', 'acknowledged', 'not_acknowledged']
        || !is_int($result['selected'])
        || !is_int($result['acknowledged'])
        || !is_int($result['not_acknowledged'])
        || $result['selected'] < 0 || $result['selected'] > $limit
        || $result['acknowledged'] < 0 || $result['not_acknowledged'] < 0
        || $result['acknowledged'] + $result['not_acknowledged'] !== $result['selected']) {
        throw new RuntimeException('UC111_STAGE_BATCH_RESULT_UNTRUSTED');
    }
    echo json_encode([
        'ok' => $result['not_acknowledged'] === 0,
        'selected' => $result['selected'],
        'acknowledged' => $result['acknowledged'],
        'not_acknowledged' => $result['not_acknowledged'],
    ], JSON_THROW_ON_ERROR), PHP_EOL;
    $exitStatus = $result['not_acknowledged'] === 0 ? 0 : 4;
} catch (Throwable $ignored) {
    // No credentials, student identity, URLs, tokens, price or SQL exceptions.
    fwrite(STDERR, "UC111_STAGE_CLI_UNAVAILABLE\n");
    $exitStatus = 3;
} finally {
    if ($db instanceof mysqli) {
        $db->close();
    }
}
exit($exitStatus);
