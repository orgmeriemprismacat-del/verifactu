<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;

/** Optional postcommit consumer. A projection failure never negates a receipt. */
final class Uc002WebPaymentProjectionRuntime
{
    public function __construct(private ?\Closure $connectWeb = null) {}

    public function afterCommit(PDO $sif, array $config, array $payload, array $receipt): array
    {
        $allocations = $payload['allocations'] ?? [];
        if (($receipt['ok'] ?? null) !== true || !is_string($receipt['uuid_payment'] ?? null)
            || ($payload['source_channel'] ?? null) !== 'INTRANET'
            || !is_array($allocations) || !array_is_list($allocations)
            || count($allocations) !== 1 || !is_array($allocations[0])
            || ($allocations[0]['allocation_type'] ?? null) !== 'INVOICE_PAYMENT') {
            return ['status' => 'NOT_APPLICABLE'];
        }
        $invoice = $allocations[0]['uuid_factura'] ?? '';
        $pending = ['status' => 'PENDING', 'uuid_factura' => $invoice, 'retry_payment' => false];
        if (getenv('SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED') !== '1') return $pending;
        try {
            if ($sif->inTransaction()) throw SifException::conflict('Projection called before SIF commit');
            $writerConfig = self::writerConfig($config);
            $web = $this->connectWeb !== null ? ($this->connectWeb)($writerConfig) : ConnectionFactory::makeLegacy($writerConfig);
            $projection = (new OrdinaryEnrollmentPaymentProjection())->sync($sif, $web, $invoice);
            return ['status' => 'PROJECTED', 'uuid_factura' => $invoice, 'retry_payment' => false, 'enrollments' => $projection['enrollments']];
        } catch (\Throwable) {
            // Do not expose PDO errors, DSNs or credentials. The immutable
            // CONFIRMED receipt + its invoice allocation is the recovery source.
            return $pending + ['code' => 'WEB_PROJECTION_PENDING_OR_REVIEW'];
        }
    }

    public static function writerConfig(array $config): array
    {
        if (!in_array($config['env'] ?? null, ['development', 'test', 'preproduction'], true)) {
            throw SifException::conflict('UC002 WEB projection environment is not qualified');
        }
        $writer = ['dsn' => (string) getenv('SIF_UC002_WEB_WRITER_DSN'),
            'user' => (string) getenv('SIF_UC002_WEB_WRITER_USER'), 'password' => (string) getenv('SIF_UC002_WEB_WRITER_PASSWORD')];
        if ($writer['dsn'] === '' || $writer['user'] === '' || $writer['password'] === '') throw SifException::conflict('UC002 WEB writer configuration required');
        // Do not silently upgrade the existing SELECT-only WEB reader account.
        if ($writer['user'] === ($config['legacy_db']['user'] ?? null)) throw SifException::conflict('UC002 WEB writer must use a dedicated account');
        $config['legacy_db'] = $writer;
        require_once dirname(__DIR__, 2) . '/config/SifDatabaseCredentialBoundary.php';
        \SifDatabaseCredentialBoundary::assertSafe($config);
        if (($config['env'] ?? null) === 'test'
            && preg_match('/^mysql:host=(?:127\.0\.0\.1|localhost);(?:port=\d+;)?dbname=sif_test_uc002_projection_web(?:;charset=utf8mb4)?$/D', $writer['dsn']) !== 1) {
            throw SifException::conflict('UC002 test writer requires isolated local WEB fixture');
        }
        return $config;
    }
}
