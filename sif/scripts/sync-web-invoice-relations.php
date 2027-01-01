<?php
declare(strict_types=1);

/**
 * Post-commit SIF -> WEB fact_rels worker (CLI only).
 *
 * php sif/scripts/sync-web-invoice-relations.php --max=10
 * Requires SIF_WEB_FACT_RELS_WORKER_ENABLED=1, a migrated SIF outbox,
 * WEB_BRIDGE_WRITE_DSN/USER/PASSWORD, and a matching SIF/WEB database pair.
 * Does not issue any invoice, payment or AEAT registration.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\WebInvoiceRelationOutbox;
use Prisma\Sif\Service\WebInvoiceRelationWriter;

try {
    if ($argc === 2 && $argv[1] === '--compat-preview') {
        $config = require dirname(__DIR__) . '/config/sif.php';
        $sif = ConnectionFactory::make($config);
        \Prisma\Sif\Service\TransitionalCronEnvironment::environment($config);
        \Prisma\Sif\Service\TransitionalCronEnvironment::assertConnectedSif($sif);
        echo json_encode(\Prisma\Sif\Service\TransitionalInvoiceCompatCron::preview($sif),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
        exit(0);
    }
    if ($argc === 2 && $argv[1] === '--compat-run') {
        $config = require dirname(__DIR__) . '/config/sif.php';
        $sif = ConnectionFactory::make($config);
        $result = \Prisma\Sif\Service\TransitionalInvoiceCompatCron::runSafely($config, $sif);
        echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
        exit($result['status'] === 'PROCESSED' ? 0 : 2);
    }
    $max = 10;
    if ($argc > 2 || ($argc === 2 && preg_match('/^--max=([1-9][0-9]?)$/D', $argv[1], $m) !== 1)) {
        throw new RuntimeException('INVALID_WORKER_ARGUMENTS');
    }
    if ($argc === 2) $max = min(20, (int) $m[1]);
    // Load private PAY runtime values before evaluating worker flags/WEB bridge credentials.
    // Keep this inside try so invalid/missing secrets fail closed without exposing paths.
    require_once dirname(__DIR__) . '/config/load-runtime-secrets.php';
    if (getenv('SIF_WEB_FACT_RELS_WORKER_ENABLED') !== '1'
        || getenv('SIF_WEB_FACT_RELS_OUTBOX_ENABLED') !== '1') {
        throw new RuntimeException('WORKER_NOT_ENABLED');
    }
    $dsn = trim((string) (getenv('WEB_BRIDGE_WRITE_DSN') ?: ''));
    $user = trim((string) (getenv('WEB_BRIDGE_WRITE_USER') ?: ''));
    $password = getenv('WEB_BRIDGE_WRITE_PASSWORD');
    if (!str_starts_with($dsn, 'mysql:') || $user === ''
        || !is_string($password) || $password === '') {
        throw new RuntimeException('WEB_BRIDGE_WRITE_CREDENTIALS_REQUIRED');
    }
    $config = require dirname(__DIR__) . '/config/sif.php';
    $sif = ConnectionFactory::make($config);
    $web = new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $sif->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pairs = [
        'sif_dev' => 'web_dev',
        'sif_test' => 'web_test',
        'sif_pre' => 'web_pre',
        'factures' => 'web',
    ];
    $sifName = (string) $sif->query('SELECT DATABASE()')->fetchColumn();
    $webName = (string) $web->query('SELECT DATABASE()')->fetchColumn();
    if (!isset($pairs[$sifName]) || $pairs[$sifName] !== $webName) {
        throw new RuntimeException('SIF_WEB_DATABASE_PAIR_MISMATCH');
    }
    // A typo in the environment selector must never reach a different DB pair.
    $sifEnvironment = strtolower(trim((string) ($config['env'] ?? '')));
    $allowed = [
        'sif_dev' => ['dev','development'],
        'sif_test' => ['test','testing'],
        'sif_pre' => ['pre','preproduction'],
        'factures' => ['prod','production'],
    ];
    if (!in_array($sifEnvironment, $allowed[$sifName], true)) {
        throw new RuntimeException('SIF_ENVIRONMENT_PAIR_MISMATCH');
    }
    $web->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $outbox = new WebInvoiceRelationOutbox();
    $writer = new WebInvoiceRelationWriter();
    $counts = ['DONE' => 0, 'RETRY' => 0, 'REVIEW_REQUIRED' => 0, 'SKIPPED' => 0];
    $leaseLost = 0;
    for ($i = 0; $i < $max; $i++) {
        $claim = $outbox->claim($sif);
        if ($claim === null) break;
        $state = 'DONE';
        $code = 'LINK_VERIFIED';
        try {
            $outcome = $writer->sync($sif, $web, $claim['uuid']);
            if ($outcome === 'SKIPPED') {
                $state = 'SKIPPED';
                $code = 'NO_EXPLICIT_ENROLLMENT_ORIGIN';
            }
        } catch (DomainException $error) {
            $state = 'REVIEW_REQUIRED';
            $code = preg_match('/^[A-Z0-9_]{2,80}$/D', $error->getMessage())
                ? $error->getMessage() : 'BUSINESS_CONFLICT';
        } catch (Throwable $error) {
            // Network/SQL outage must not affect the committed SIF invoice.
            error_log('WEB_INVOICE_RELATION_RETRY:' . get_class($error));
            $state = 'RETRY';
            $code = 'WEB_PROJECTION_UNAVAILABLE';
        }
        if (!$outbox->finish($sif, $claim, $state, $code)) {
            // Lease expired: another worker may own this UUID now.
            error_log('WEB_INVOICE_RELATION_LEASE_LOST');
            $leaseLost++;
            continue; // No persisted result belongs to this claim anymore.
        }
        $counts[$state]++;
    }
    echo json_encode(['processed'=>array_sum($counts),'states'=>$counts,'lease_lost'=>$leaseLost],
        JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $error) {
    error_log('WEB_INVOICE_RELATION_WORKER_ABORT:' . get_class($error));
    fwrite(STDERR, "WEB_INVOICE_RELATION_WORKER_ABORT\n");
    exit(2);
}
