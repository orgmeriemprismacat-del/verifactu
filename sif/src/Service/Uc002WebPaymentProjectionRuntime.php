<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Domain\ExactSqlDecimal;
use Prisma\Sif\Domain\StrictMoneyCents;

/** Optional postcommit consumer. A projection failure never negates a receipt. */
final class Uc002WebPaymentProjectionRuntime
{
    public function __construct(private ?\Closure $connectWeb = null) {}

    public function afterCommit(PDO $sif, array $config, array $payload, array $receipt): array
    {
        $allocations = $payload['allocations'] ?? [];
        if (($payload['source_channel'] ?? null) !== 'INTRANET'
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
            // The invoice-wide projection can include older receipts, but this
            // callback must first prove that its ACK is the SAME durable CHARGE.
            // Never trust the HTTP result or uncommitted request allocation alone.
            // A contradictory/missing typed ACK is pending for reconciliation,
            // not NOT_APPLICABLE or an excuse to repeat a CHARGE. This pure
            // check must precede even the SELECT-only committed identity lookup.
            Uc002PostcommitAckGuard::assertCoherent($receipt);
            Uc002PostcommitReceiptSourceGuard::assertPayload($payload);
            self::assertCommittedReceiptIdentity($sif, $payload, $receipt, $invoice);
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

    /**
     * Read-only postcommit guard. One receipt, one invoice allocation, one
     * command identity; a mismatch is REVIEW, never another payment attempt.
     */
    private static function assertCommittedReceiptIdentity(
        PDO $sif, array $payload, array $receipt, mixed $invoice
    ): void {
        $uuid = $receipt['uuid_payment'] ?? null;
        // An ACK cannot contradict the command's invoice even when the SIF
        // payment allocation itself is valid. Keep cross-result drift in REVIEW.
        if (!is_bool($receipt['idempotency_reused'] ?? null)
            || (array_key_exists('uuid_factura', $receipt)
                && (!is_string($receipt['uuid_factura'])
                    || !is_string($invoice)
                    || strtolower($receipt['uuid_factura']) !== strtolower($invoice)))) {
            throw SifException::conflict('UC002 projection ACK fiscal identity is contradictory');
        }
        $key = $payload['idempotency_key'] ?? null;
        $allocation = $payload['allocations'][0] ?? null;
        if (!is_string($invoice)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $invoice) !== 1
            || !is_string($uuid)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $uuid) !== 1
            || !is_string($key) || $key === ''
            || !is_array($allocation)
        ) {
            throw SifException::conflict('UC002 projection lacks a verified receipt identity');
        }
        $expected = StrictMoneyCents::parse(ExactSqlDecimal::normalize($payload['amount'] ?? null));
        $allocated = StrictMoneyCents::parse(ExactSqlDecimal::normalize($allocation['amount'] ?? null));
        if ($expected <= 0 || $expected !== $allocated) {
            throw SifException::conflict('UC002 projection request/amount mismatch');
        }
        $stmt = $sif->prepare(
            'SELECT pa.UUID_FACTURA, pa.IMPORT_ASSIGNAT, pa.TIPUS_ASSIGNACIO, pt.IDEMPOTENCY_KEY, '
            . 'pt.TIPUS_MOVIMENT, pt.ESTAT, pt.SOURCE_CHANNEL, pt.IMPORT, '
            . 'pt.METODE, pt.REFERENCIA_BANCARIA, pt.BANK_NAME '
            . 'FROM payment_allocation pa '
            . 'JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT '
            . 'WHERE pt.UUID_PAYMENT = ?'
        );
        if (!$stmt || $stmt->execute([$uuid]) !== true) {
            throw SifException::unavailable('UC002 projection receipt lookup failed');
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) !== 1) {
            throw SifException::conflict('UC002 projection receipt is missing or shared');
        }
        $row = $rows[0];
        if (!is_array($row)
            || !is_string($row['UUID_FACTURA'] ?? null)
            || strtolower($row['UUID_FACTURA']) !== strtolower($invoice)
            || ($row['IDEMPOTENCY_KEY'] ?? null) !== $key
            // An INSTALLMENT_PAYMENT or shared/lifecycle allocation may not
            // be laundered into this ordinary INVOICE_PAYMENT projector.
            || ($row['TIPUS_ASSIGNACIO'] ?? null) !== 'INVOICE_PAYMENT'
            || ($row['TIPUS_MOVIMENT'] ?? null) !== 'CHARGE'
            || ($row['ESTAT'] ?? null) !== 'CONFIRMED'
            || ($row['SOURCE_CHANNEL'] ?? null) !== 'INTRANET'
            || StrictMoneyCents::parse(ExactSqlDecimal::normalize($row['IMPORT'] ?? null)) !== $expected
            || StrictMoneyCents::parse(ExactSqlDecimal::normalize($row['IMPORT_ASSIGNAT'] ?? null)) !== $expected
        ) {
            throw SifException::conflict('UC002 projection ACK does not match committed CHARGE');
        }
        // The CHARGE may be economically correct yet belong to a different
        // bank receipt or origin. Never publish WEB against mismatched provenance.
        Uc002PostcommitReceiptSourceGuard::assertPersisted($row, $payload);
    }

    public static function writerConfig(array $config): array
    {
        if (!in_array($config['env'] ?? null, ['development', 'test', 'preproduction'], true) && !ManualLinkedRuntime::active(null,true)) {
            throw SifException::conflict('UC002 WEB projection environment is not qualified');
        }
        $writer = ['dsn' => (string) getenv('SIF_UC002_WEB_WRITER_DSN'),
            'user' => (string) getenv('SIF_UC002_WEB_WRITER_USER'), 'password' => (string) getenv('SIF_UC002_WEB_WRITER_PASSWORD')];
        if ($writer['dsn'] === '' || $writer['user'] === '' || $writer['password'] === '') throw SifException::conflict('UC002 WEB writer configuration required');
        // Do not silently upgrade the existing SELECT-only WEB reader account.
        if ($writer['user'] === ($config['legacy_db']['user'] ?? null)) throw SifException::conflict('UC002 WEB writer must use a dedicated account');
        if (($config['env']??null)==='production') {
            require_once dirname(__DIR__,2).'/config/SifDatabaseCredentialBoundary.php';
            \SifDatabaseCredentialBoundary::configuredDatabase($config,'legacy_db');
            if ($writer['dsn'] !== ($config['legacy_db']['dsn'] ?? null)) throw SifException::conflict('Production WEB writer target mismatch');
        }
        ManualLinkedRuntime::assertCoherentFence();
        if(ManualLinkedRuntime::fenceEnabled()){
            ConnectionFactory::assertDedicatedWebWriter($config,$writer);
            $config['legacy_db_profile']='payment_projection';
        }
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
