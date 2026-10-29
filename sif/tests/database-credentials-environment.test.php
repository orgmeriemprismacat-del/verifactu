<?php
declare(strict_types=1);

// Pure PHP, no MySQL, secrets, network or writes. RUN only in tests/CI.
require dirname(__DIR__) . '/config/SifDatabaseCredentialBoundary.php';

function dbConfig(string $env, string $fiscal, string $web, string $intranet): array
{
    return [
        'env' => $env,
        'db' => [
            'dsn' => 'mysql:host=localhost;dbname=' . $fiscal . ';charset=utf8mb4',
            'user' => 'fiscal_test_user',
            'password' => 'synthetic-fiscal-password',
        ],
        'legacy_db' => [
            'dsn' => 'mysql:host=localhost;dbname=' . $web . ';charset=utf8mb4',
            'user' => 'web_reader_test',
            'password' => 'synthetic-web-password',
        ],
        'legacy_intranet_db' => [
            'dsn' => 'mysql:host=localhost;dbname=' . $intranet . ';charset=utf8mb4',
            'user' => 'intra_reader_test',
            'password' => 'synthetic-intranet-password',
        ],
    ];
}
function mustAllow(array $config, string $label): void
{
    SifDatabaseCredentialBoundary::assertSafe($config);
    echo "PASS " . $label . "\n";
}
function mustDeny(array $config, string $message, string $label): void
{
    try {
        SifDatabaseCredentialBoundary::assertSafe($config);
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== $message) {
            throw new RuntimeException('Unexpected rejection code for ' . $label . ': '
                . $exception->getMessage());
        }
        echo "PASS " . $label . "\n";
        return;
    }
    throw new RuntimeException('Expected rejection missing: ' . $label);
}
$dev = dbConfig('development', 'sif_dev', 'web_dev', 'intra_dev');
$pre = dbConfig('preproduction', 'sif_pre', 'web_pre', 'intra_pre');
$prod = dbConfig('production', 'factures', 'gestio', 'intranet_prisma');
mustAllow($dev, 'dev mapping');
mustAllow($pre, 'pre mapping');
mustAllow($prod, 'production historical web mapping');
$prodNew = $prod;
$prodNew['legacy_db']['dsn'] = 'mysql:host=localhost;dbname=web;charset=utf8mb4';
mustAllow($prodNew, 'approved production web DB name remains eligible only for separately controlled cutover');

$bad = $dev;
$bad['db']['dsn'] = 'mysql:host=localhost;dbname=sif_test;charset=utf8mb4';
mustDeny($bad, 'SIF_DB_WRONG_ENVIRONMENT_DB', 'DEV must never use sif_test fallback');
$bad = $pre;
$bad['legacy_db']['dsn'] = 'mysql:host=localhost;dbname=web_dev;charset=utf8mb4';
mustDeny($bad, 'SIF_DB_WRONG_ENVIRONMENT_LEGACY_DB', 'PRE cannot read WEB-DEV');
$bad = $prod;
$bad['legacy_intranet_db']['dsn'] = 'mysql:host=localhost;dbname=intra_dev;charset=utf8mb4';
mustDeny($bad, 'SIF_DB_WRONG_ENVIRONMENT_LEGACY_INTRANET_DB', 'PROD cannot read INTRA-DEV');
$bad = $dev;
$bad['db']['dsn'] = '';
mustDeny($bad, 'SIF_DB_CREDENTIAL_CONFIGURATION_INCOMPLETE_DB', 'mandatory fiscal DSN');
$bad = $dev;
$bad['legacy_db']['password'] = '';
mustDeny($bad, 'SIF_DB_CREDENTIAL_CONFIGURATION_INCOMPLETE_LEGACY_DB', 'WEB read password mandatory if configured');
$bad = $dev;
$bad['legacy_intranet_db']['user'] = '';
mustDeny($bad, 'SIF_DB_CREDENTIAL_CONFIGURATION_INCOMPLETE_LEGACY_INTRANET_DB', 'intranet username mandatory');
$bad = $dev;
$bad['legacy_db']['password'] = $bad['db']['password'];
mustDeny($bad, 'SIF_DB_PASSWORD_REUSED_ACROSS_DATABASES', 'fiscal and WEB have distinct passwords');
$bad = $dev;
$bad['legacy_intranet_db']['password'] = $bad['legacy_db']['password'];
mustDeny($bad, 'SIF_DB_PASSWORD_REUSED_ACROSS_DATABASES', 'WEB and INTRA have distinct passwords');
$bad = $dev;
$bad['db']['dsn'] = 'mysql:host=localhost;dbname=sif_dev;dbname=sif_test';
mustDeny($bad, 'SIF_DB_WRONG_ENVIRONMENT_DB', 'reject ambiguous database DSN');
$bad = $dev;
$bad['db']['dsn'] = 'sqlite::memory:';
mustDeny($bad, 'SIF_DB_CREDENTIAL_CONFIGURATION_INCOMPLETE_DB', 'non-test sqlite not accepted');
$bad = $dev;
$bad['legacy_db'] = ['dsn' => '', 'user' => '', 'password' => ''];
$bad['legacy_intranet_db'] = ['dsn' => '', 'user' => '', 'password' => ''];
mustAllow($bad, 'SIF-only command may omit WEB and INTRA readers');
$bad = $dev;
$bad['legacy_db'] = ['dsn' => '', 'user' => 'stray', 'password' => ''];
mustDeny($bad, 'SIF_DB_CREDENTIAL_CONFIGURATION_INCOMPLETE_LEGACY_DB', 'no partial WEB reader config');
mustDeny(['env' => 'unknown'], 'SIF_DB_ENVIRONMENT_UNKNOWN', 'unknown env cannot bypass policy');
mustAllow(['env' => 'test'], 'isolated TEST fixture allowed');
$testFixture = dbConfig('test', 'sif_test', 'sif_legacy_test', 'sif_legacy_intranet_test');
mustAllow($testFixture, 'dedicated TEST fixture database names');
$wrongTest = $testFixture;
$wrongTest['legacy_db']['dsn'] = 'mysql:host=localhost;dbname=web_dev;charset=utf8mb4';
mustDeny($wrongTest, 'SIF_TEST_DATABASE_TARGET_NOT_ISOLATED', 'TEST must never point to WEB-DEV');
mustAllow(['env' => 'local'], 'local fixture allowed');
echo "SIF credential boundary: 21 cases PASS (no DB access)\n";
