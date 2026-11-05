<?php

declare(strict_types=1);

// This suite reads private reviewed inputs, reports anonymous cases only and
// never instantiates PDO or TransactionRunner. It does not prove writer admission.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\HistoricalInvoiceMigrationRepository;
use Prisma\Sif\Service\HistoricalInvoiceFiniteArchivePermit as Permit;
use Prisma\Sif\Service\HistoricalInvoiceMigrationService;
use Prisma\Sif\Service\HistoricalInvoicePayloadBuilder;
use Prisma\Sif\Service\PayloadIdempotencyValidator;

$passed = $failed = 0;
$check = static function (string $label, callable $run) use (&$passed, &$failed): void {
    try { $run(); $passed++; echo '[PASS] ' . $label . PHP_EOL; }
    catch (\Throwable $error) { $failed++; echo '[FAIL] ' . $label . ': ' . get_class($error) . PHP_EOL; }
};
$assert = static function (bool $ok): void { if (!$ok) throw new \RuntimeException('Pure permit assertion failed'); };
$reject = static function (callable $run) use ($assert): void {
    try { $run(); }
    catch (SifException $error) { $assert(in_array($error->getCode(), [409, 422], true)); return; }
    throw new \RuntimeException('Expected finite contract rejection');
};
$json = static fn (array $v): string => json_encode($v,
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);

try {
    $options = [];
    foreach (array_slice($argv, 1) as $arg) {
        if (preg_match('/^--(fixtures-private|fixtures-sha256)=(.+)$/D', $arg, $m) !== 1
            || isset($options[$m[1]])) throw new \RuntimeException('Explicit private fixture and digest required');
        $options[$m[1]] = $m[2];
    }
    if (count($options) !== 2 || !isset($options['fixtures-private'], $options['fixtures-sha256'])) {
        throw new \RuntimeException('Missing private fixture arguments');
    }
    $fixtureBytes = file_get_contents($options['fixtures-private']);
    if (!is_string($fixtureBytes) || preg_match('/^[0-9a-f]{64}$/D', $options['fixtures-sha256']) !== 1
        || !hash_equals($options['fixtures-sha256'], hash('sha256', $fixtureBytes))) {
        throw new \RuntimeException('Private fixture digest mismatch');
    }
    $fixtures = json_decode($fixtureBytes, true, 32, JSON_THROW_ON_ERROR);
    if (($fixtures['format'] ?? null) !== 'PRISMA_UC011_FINITE_ARCHIVE8_FIXTURES_PRIVATE_V1'
        || !is_array($fixtures['cases'] ?? null) || count($fixtures['cases']) !== 8) {
        throw new \RuntimeException('Wrong private fixture contract');
    }
    $permitBytes = file_get_contents($fixtures['permit_file']);
    if (!is_string($permitBytes)) throw new \RuntimeException('Private permit unavailable');
    $document = json_decode($permitBytes, true, 32, JSON_THROW_ON_ERROR);
    $permit = Permit::fromJson($permitBytes, $fixtures['permit_sha256']);
    $builder = new HistoricalInvoicePayloadBuilder();
    $repository = new HistoricalInvoiceMigrationRepository(new UuidGenerator());
    $hasher = new PayloadIdempotencyValidator();
    $load = static function (array $d) use ($json): Permit {
        $bytes = $json($d);
        return Permit::fromJson($bytes, hash('sha256', $bytes));
    };
    $check('pure-runtime-has-no-database-extension', static function () use ($assert): void {
        $assert(!extension_loaded('PDO') && !extension_loaded('mysqli'));
    });
    $check('constructor-preserves-three-required-arguments-and-default-null-capability', static function () use ($assert): void {
        $c = (new \ReflectionClass(HistoricalInvoiceMigrationService::class))->getConstructor();
        $parameters = $c->getParameters();
        $last = $parameters[count($parameters) - 1];
        $assert($c->getNumberOfRequiredParameters() === 3 && $last->getName() === 'finiteArchivePermit'
            && $last->isDefaultValueAvailable() && $last->getDefaultValue() === null);
    });
    $check('artifact-policy-source-and-cohort-provenance-pinned', static function () use ($permit, $assert, $fixtures): void {
        $b = $permit->auditBinding();
        $assert($b['policy_sha256'] === Permit::POLICY_SHA256
            && $b['bindings_sha256'] === Permit::BINDINGS_SHA256
            && $b['reviewed_sources_sha256'] === Permit::REVIEWED_SOURCES_SHA256
            && $b['artifact_sha256'] === $fixtures['permit_sha256']
            && $b['operational_before_payment_coverage_created'] === false);
    });
    $payloads = [];
    foreach ($fixtures['cases'] as $i => $case) {
        $payload = $builder->build($case['input']);
        $material = $repository->historicalMaterial($payload);
        $payloads[] = $payload;
        $check('reviewed-case-' . ($i + 1), static function () use ($permit, $payload, $material, $case, $hasher, $assert): void {
            $assert($hasher->calculateHash($material) === $case['expected_material_sha256']);
            $permit->assertAllows($payload, $material);
            $assert($payload['emesa_abans_cobrament'] === 1 && $payload['payment_status'] === 'UNKNOWN'
                && count($payload['relations']) === 1 && $payload['relations'][0]['relation_type'] === 'HISTORIC_LINK');
        });
        $check('pure-repeat-case-' . ($i + 1), static function () use ($permit, $payload, $material): void {
            $permit->assertAllows($payload, $material);
            $permit->assertAllows($payload, $material);
        });
        $check('changed-material-case-' . ($i + 1), static function () use ($payload, $repository, $permit, $reject): void {
            $p = $payload; $p['billing']['name'] .= ' modified';
            $reject(static fn () => $permit->assertAllows($p, $repository->historicalMaterial($p)));
        });
    }
    $p = $payloads[0];
    $check('external-digest-required-for-exact-artifact-bytes', static function () use ($permitBytes, $fixtures, $reject): void {
        $reject(static fn () => Permit::fromJson($permitBytes . "\n", $fixtures['permit_sha256']));
    });
    $check('reformatted-identical-artifact-rejected-even-with-recomputed-digest', static function () use ($document, $json, $reject): void {
        $bytes = $json($document);
        $reject(static fn () => Permit::fromJson($bytes, hash('sha256', $bytes)));
    });
    foreach (['{', 'null', '[]', 'true', '"synthetic"'] as $i => $bytes) {
        $check('invalid-json-shape-' . $i, static function () use ($bytes, $reject): void {
            $reject(static fn () => Permit::fromJson($bytes, hash('sha256', $bytes)));
        });
    }
    foreach (['format', 'decision_id', 'policy_version', 'policy_sha256', 'bindings_sha256', 'reviewed_sources_sha256'] as $field) {
        $check('rebound-artifact-cannot-change-' . $field, static function () use ($document, $field, $load, $reject): void {
            $d = $document; $d[$field] = str_repeat('0', 64); $reject(static fn () => $load($d));
        });
    }
    foreach (['legacy_id', 'num_visible', 'idempotency_key', 'source_row_sha256', 'material_sha256'] as $field) {
        $check('rebound-cohort-cannot-change-' . $field, static function () use ($document, $field, $hasher, $load, $reject): void {
            $d = $document;
            $d['invoices'][0][$field] = $field === 'legacy_id' ? 1 : str_repeat('f', 64);
            $d['bindings_sha256'] = $hasher->calculateHash($d['invoices']);
            $reject(static fn () => $load($d));
        });
    }
    foreach (['remove', 'append', 'reverse', 'duplicate', 'extra-field'] as $mutation) {
        $check('cohort-shape-' . $mutation, static function () use ($document, $mutation, $load, $reject): void {
            $d = $document;
            if ($mutation === 'remove') array_pop($d['invoices']);
            if ($mutation === 'append') $d['invoices'][] = $d['invoices'][0];
            if ($mutation === 'reverse') $d['invoices'] = array_reverse($d['invoices']);
            if ($mutation === 'duplicate') $d['invoices'][1] = $d['invoices'][0];
            if ($mutation === 'extra-field') $d['invoices'][0]['approved'] = true;
            $reject(static fn () => $load($d));
        });
    }
    $mutations = [
        'unknown-source' => static function (array $p): array { $p['legacy_id'] = 1; return $p; },
        'flag-cleared' => static function (array $p): array { $p['emesa_abans_cobrament'] = 0; return $p; },
        'paid-claim' => static function (array $p): array { $p['payment_status'] = 'PAID'; return $p; },
        'live-status' => static function (array $p): array { $p['invoice_status'] = 'ISSUED'; return $p; },
        'fiscal-status' => static function (array $p): array { $p['aeat_status'] = 'PENDING'; return $p; },
        'channel' => static function (array $p): array { $p['source_channel'] = 'INTRANET'; return $p; },
        'actor' => static function (array $p): array { $p['actor_type'] = 'HUMAN'; return $p; },
        'source-flag-conflict' => static function (array $p): array { $p['E_FACT'] = 1 - $p['legacy_e_fact']; return $p; },
        'visible' => static function (array $p): array { $p['relations'][0]['visible_alumne'] = 1; return $p; },
        'idpag' => static function (array $p): array { $p['relations'][0]['idpag'] = 1; return $p; },
        'ds-order' => static function (array $p): array { $p['relations'][0]['ds_order'] = 'synthetic'; return $p; },
        'invented-origin' => static function (array $p): array { $p['relations'][] = ['source_type' => 'INSCRIPCIO', 'source_id' => 1, 'relation_type' => 'ORIGIN']; return $p; },
        'changed-source-relation' => static function (array $p): array { $p['relations'][0]['source_id'] = 1; return $p; },
        'extra-relation-field' => static function (array $p): array { $p['relations'][0]['operational_origin'] = true; return $p; },
        'issue-date' => static function (array $p): array { $p['issue_date'] = '2000-01-01 00:00:00'; return $p; },
        'payment-date' => static function (array $p): array { $p['payment_date'] = '2000-01-02 00:00:00'; return $p; },
        'header-amount' => static function (array $p): array { $p['totals']['total'] = '999.00'; return $p; },
        'line-amount' => static function (array $p): array { $p['lines'][0]['total'] = '999.00'; return $p; },
        'original-group' => static function (array $p): array { $p['relations'][0]['factura_relacionada'] = 1; return $p; },
        'unknown-selector' => static function (array $p): array { $p['skip_coverage'] = true; return $p; },
    ];
    foreach (['payment', 'payments', 'allocations', 'rectification', 'document',
        'uc004_invoice_before_payment', 'create_entitlement', 'activate_fiscal'] as $field) {
        $mutations[$field] = static function (array $p) use ($field): array { $p[$field] = true; return $p; };
    }
    foreach ($mutations as $name => $mutate) {
        $check('payload-rejects-' . $name, static function () use ($p, $mutate, $permit, $repository, $reject): void {
            $changed = $mutate($p);
            $reject(static fn () => $permit->assertAllows($changed, $repository->historicalMaterial($changed)));
        });
    }
} catch (\Throwable $error) {
    $failed++; echo '[FAIL] private-fixture-or-runtime-precondition: ' . get_class($error) . PHP_EOL;
}
echo json_encode(['format' => 'PRISMA_UC011_FINITE_ARCHIVE8_PURE_TEST_RESULT_V1',
    'passed' => $passed, 'failed' => $failed, 'source_case_count' => 8,
    'database_connections' => 0, 'SQL_executed' => false,
    'writer_admission_tested' => false, 'stored_idempotent_replay_tested' => false], JSON_THROW_ON_ERROR), PHP_EOL;
exit($failed === 0 ? 0 : 1);
