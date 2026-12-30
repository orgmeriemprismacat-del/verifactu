<?php

declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/WebRuntimeSecrets.php');


/** Read only, DEV-only. Does not activate any UC-020b endpoint or flag. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
if (count($argv) !== 1) { fwrite(STDERR, "Usage: php preflight-uc020b-pending-readonly.php\n"); exit(2); }

$result = [
    'scope' => 'UC020B_WEB_DEV_METADATA_ONLY',
    'ok' => false,
    'authorization' => [
        'migrate' => false,
        'activate_flags' => false,
        'create_enrollment' => false,
        'pay_or_invoice' => false,
        'deploy' => false,
    ],
];
try {
    if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true) || WebRuntimeSecrets::databaseValue('WEB_DB_NAME') !== (getenv('SIF_ENV') === 'preproduction' ? 'web_pre' : 'web_dev')) {
        throw new RuntimeException('UC020B_SCHEMA_DEV_ONLY');
    }
    require_once PrismaWebLayout::path('inc/WebDatabaseConfig.php');
    require_once PrismaWebLayout::path('inc/UC020bPendingSchemaReadiness.php');
    $config = WebDatabaseConfig::read();
    if ($config['name'] !== (getenv('SIF_ENV') === 'preproduction' ? 'web_pre' : 'web_dev') || str_starts_with($config['host'],'p:')) {
        throw new RuntimeException('UC020B_SCHEMA_DB_UNSAFE');
    }
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $config['host'],$config['port'],$config['name']);
    $db = new PDO($dsn,$config['user'],$config['password'],[
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES=>false,
        PDO::ATTR_PERSISTENT=>false,
        PDO::ATTR_TIMEOUT=>5,
    ]);
    unset($dsn,$config);
    $result['metadata'] = (new UC020bPendingSchemaReadiness($db))->inspect();
    $result['ok'] = $result['metadata']['gates']['pending_schema_ready_for_deferred_tests'] === true
        && $result['metadata']['gates']['projection_schema_ready_for_deferred_tests'] === true;
    if (!$result['ok']) {
        $result['warning'] = 'WEB schema is not ready for deferred UC020b transactional tests.';
    }
} catch (Throwable) {
    $result['warning'] = 'Read-only metadata preflight unavailable or wrong DEV binding.';
}

echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
exit($result['ok']?0:1);
