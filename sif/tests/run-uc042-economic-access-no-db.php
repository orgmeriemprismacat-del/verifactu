<?php

declare(strict_types=1);

// CLI-only, no database, no deployment secrets.
if (PHP_SAPI !== 'cli') { exit(1); }
putenv('SIF_RUNTIME_SECRETS_FILE=' . __DIR__ . '/nonexistent-2140-test-runtime.ini');
putenv('SIF_ENV=test');
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InternalStudentEconomicScopeResolver;

function requireCondition(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function economicConfig(): array
{
    $config = require __DIR__ . '/../config/sif.php';
    return $config['student_economics'];
}

foreach (['SIF_UC042_ECONOMIC_UI_ENABLED', 'SIF_STUDENT_ECONOMIC_READ_ENABLED',
          'SIF_STUDENT_ECONOMIC_FULL_READ_ROLES', 'SIF_STUDENT_ECONOMIC_MINIMAL_READ_ROLES'] as $name) {
    putenv($name);
}
putenv('SIF_INVOICE_FULL_READ_ROLES=INVOICE_ONLY');
putenv('SIF_INVOICE_MINIMAL_READ_ROLES=INVOICE_SUPPORT');

foreach ([[null, null, false], ['1', '0', false], ['0', '1', false],
          ['1', 'invalid', false], ['1', '1', true]] as [$ui, $read, $expected]) {
    putenv($ui === null ? 'SIF_UC042_ECONOMIC_UI_ENABLED' : 'SIF_UC042_ECONOMIC_UI_ENABLED=' . $ui);
    putenv($read === null ? 'SIF_STUDENT_ECONOMIC_READ_ENABLED' : 'SIF_STUDENT_ECONOMIC_READ_ENABLED=' . $read);
    $config = economicConfig();
    requireCondition($config['enabled'] === $expected, 'Incorrect flag gate');
    requireCondition($config['full_read_roles'] === [] && $config['minimal_read_roles'] === [], 'Invoice role fallback');
}

putenv('SIF_STUDENT_ECONOMIC_FULL_READ_ROLES= FACTURACIO ');
putenv('SIF_STUDENT_ECONOMIC_MINIMAL_READ_ROLES= SUPORT ');
$config = economicConfig();
$resolver = new InternalStudentEconomicScopeResolver($config['full_read_roles'], $config['minimal_read_roles']);
foreach (['INVOICE_ONLY', 'INVOICE_SUPPORT', 'UNKNOWN'] as $role) {
    try {
        $resolver->resolve(['actor_id' => 'test', 'roles' => [$role]]);
        throw new RuntimeException('Unexpected economic access');
    } catch (SifException $exception) {
        requireCondition($exception->getCode() === 403, 'Wrong rejection status');
    }
}
foreach (['FACTURACIO' => 'FULL', 'SUPORT' => 'MINIMAL'] as $role => $projection) {
    $actor = $resolver->resolve(['actor_id' => 'test', 'roles' => [$role]]);
    requireCondition($actor['student_economic_scope']['projection'] === $projection, 'Wrong projection');
    requireCondition($actor['student_scope']['write'] === false, 'Unexpected write access');
}

echo "UC042 economic flag and role checks passed\n";
