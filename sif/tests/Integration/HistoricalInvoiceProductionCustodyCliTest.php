<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\HistoricalInvoiceMigrationRepository;
use Prisma\Sif\Service\HistoricalInvoiceMigrationService;
use Prisma\Sif\Service\HistoricalInvoicePayloadBuilder;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\ScriptRunner;
use Prisma\Sif\Tests\Support\TestDatabase;

final class HistoricalInvoiceProductionCustodyCliTest
{
    public function testProductionCustodyRequiresGateHmacIssuerAndRejectsReplay(): void
    {
        $db = TestDatabase::fresh();
        $invoice = (new HistoricalInvoiceMigrationService(
            new TransactionRunner($db),
            new HistoricalInvoicePayloadBuilder(),
            new HistoricalInvoiceMigrationRepository(new UuidGenerator())
        ))->importHistoricalInvoice($this->payload());

        $source = $this->tempPath('original', '.pdf');
        $gate = $this->tempPath('custody-gate', '.json');
        $root = $this->tempPath('storage', '');
        mkdir($root, 0700, true);

        $bytes = '%PDF-1.4 production historical original';
        file_put_contents($source, $bytes);
        @chmod($source, 0600);
        $documentHash = hash('sha256', $bytes);

        $issuerNif = 'G12345678';
        $releaseId = 'uc011-release-custody-e2e';
        $batchId = 'uc011-batch-custody-e2e';
        $role = 'MIGRATION_OPERATOR';
        $actorId = 'uc011-custody-operator';
        $keyId = 'uc011-custody-key';
        $secret = str_repeat('s', 48);
        $signedPath = '/cli/historical-invoice-document/custody';
        $requestId = '123e4567-e89b-42d3-b456-426614174001';
        $timestamp = (string) time();

        $gateDocument = [
            'schema' => 'sif-historical-invoice-custody-release/v1',
            'approved' => true,
            'environment' => 'production',
            'release_id' => $releaseId,
            'batch_id' => $batchId,
            'issuer_nif' => $issuerNif,
            'uuid_factura' => $invoice['uuid_factura'],
            'document_type' => 'PDF',
            'document_hash' => $documentHash,
            'authorized_roles' => [$role],
            'approved_by' => 'responsable-fiscal-e2e',
            'approved_at' => (new \DateTimeImmutable('-1 minute'))->format(DATE_ATOM),
            'expires_at' => (new \DateTimeImmutable('+1 hour'))->format(DATE_ATOM),
        ];
        file_put_contents(
            $gate,
            json_encode($gateDocument, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)
        );
        @chmod($gate, 0600);

        $canonical = implode("\n", [
            'POST',
            $signedPath,
            $timestamp,
            strtolower($requestId),
            $actorId,
            $role,
            $documentHash,
        ]);
        $signature = hash_hmac('sha256', $canonical, $secret);

        $environment = [
            'SIF_ENV' => 'production',
            'SIF_HISTORICAL_ISSUER_MODE' => 'single',
            'SIF_HISTORICAL_ISSUER_NIF' => $issuerNif,
            'SIF_HISTORICAL_RELEASE_ID' => $releaseId,
            'SIF_HISTORICAL_CUSTODY_PRODUCTION_ENABLED' => '1',
            'SIF_HISTORICAL_CUSTODY_GATE_FILE' => $gate,
            'SIF_HISTORICAL_CUSTODY_SIGNED_PATH' => $signedPath,
            'SIF_HISTORICAL_CUSTODY_ROLES' => $role,
            'SIF_INTERNAL_API_KEY_ID' => $keyId,
            'SIF_INTERNAL_API_SECRET' => $secret,
            'SIF_INTERNAL_API_MAX_SKEW' => '300',
            'SIF_DOCUMENT_ROOT' => $root,
        ];
        $arguments = [
            '--uuid=' . $invoice['uuid_factura'],
            '--type=PDF',
            '--source-file=' . $source,
            '--batch-id=' . $batchId,
            '--auth-key-id=' . $keyId,
            '--auth-timestamp=' . $timestamp,
            '--auth-request-id=' . $requestId,
            '--auth-actor-id=' . $actorId,
            '--auth-roles=' . $role,
            '--auth-signature=' . $signature,
        ];

        try {
            $result = ScriptRunner::run(
                'scripts/custody-historical-invoice-document.php',
                $environment,
                $arguments
            );
            Assert::same(0, $result['exit_code']);
            Assert::same('', $result['stderr']);

            $json = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
            Assert::same(true, $json['ok']);
            Assert::same(true, $json['production_authorized']);
            Assert::same(
                strtolower((string) $invoice['uuid_factura']),
                $json['production_context']['uuid_factura']
            );
            Assert::same($documentHash, $json['production_context']['document_hash']);
            Assert::same('PDF', $json['production_context']['document_type']);
            Assert::same($actorId, $json['production_context']['actor_id']);
            Assert::same($role, $json['production_context']['actor_role']);

            $row = $db->query(
                'SELECT ESTAT, HASH_FITXER, STORAGE_REF FROM factura_documents LIMIT 1'
            )->fetch(\PDO::FETCH_ASSOC);
            Assert::same('ARCHIVED', $row['ESTAT']);
            Assert::same($documentHash, $row['HASH_FITXER']);
            Assert::same(true, trim((string) $row['STORAGE_REF']) !== '');
            Assert::same(1, (int) $db->query(
                "SELECT COUNT(*) FROM operational_event
                 WHERE OPERATION_TYPE='HISTORICAL_DOCUMENT_CUSTODY'"
            )->fetchColumn());
            Assert::same(1, (int) $db->query(
                "SELECT COUNT(*) FROM sif_audit_event
                 WHERE ACTION='CUSTODY_HISTORICAL_DOCUMENT'"
            )->fetchColumn());
            Assert::same(1, (int) $db->query(
                'SELECT COUNT(*) FROM internal_api_request'
            )->fetchColumn());

            $replay = ScriptRunner::run(
                'scripts/custody-historical-invoice-document.php',
                $environment,
                $arguments
            );
            Assert::same(1, $replay['exit_code']);
            $replayJson = json_decode(
                $replay['stdout'],
                true,
                512,
                JSON_THROW_ON_ERROR
            );
            Assert::same(false, $replayJson['ok']);
            Assert::same(false, $replayJson['production_authorized']);
            Assert::same(409, $replayJson['code']);
            Assert::stringContainsString('replay', strtolower($replayJson['error']));
            Assert::same(1, (int) $db->query(
                'SELECT COUNT(*) FROM factura_documents'
            )->fetchColumn());
        } finally {
            @unlink($source);
            @unlink($gate);
            $this->removeDirectory($root);
        }
    }

    private function payload(): array
    {
        return [
            'num_visible' => 'A2024/000123',
            'issue_date' => '2024-03-15 10:00:00',
            'legacy_id' => 9123,
            'issuer' => [
                'nif' => 'G12345678',
                'name' => 'Associacio Prisma',
            ],
            'billing' => [
                'name' => 'Client Historic',
                'nif' => '12345678Z',
            ],
            'totals' => [
                'import_base' => '100.00',
                'taxable_base' => '100.00',
                'total' => '100.00',
            ],
            'lines' => [[
                'concept' => 'Factura historica',
                'quantity' => '1.00',
                'unit_price' => '100.00',
                'base' => '100.00',
                'import_base' => '100.00',
                'taxable_base' => '100.00',
                'total' => '100.00',
                'source_type' => 'HISTORIC_WEB_FACTURES',
                'source_id' => 9123,
            ]],
        ];
    }

    private function tempPath(string $kind, string $suffix): string
    {
        return sys_get_temp_dir()
            . '/uc011-'
            . $kind
            . '-'
            . bin2hex(random_bytes(6))
            . $suffix;
    }

    private function removeDirectory(string $root): void
    {
        if (!is_dir($root)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(
                $root,
                \FilesystemIterator::SKIP_DOTS
            ),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($root);
    }
}
