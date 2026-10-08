<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\HistoricalInvoiceMigrationRepository;
use Prisma\Sif\Service\HistoricalInvoiceDocumentCustodyService;
use Prisma\Sif\Service\HistoricalInvoiceInventoryService;
use Prisma\Sif\Service\HistoricalInvoiceMigrationService;
use Prisma\Sif\Service\HistoricalInvoiceMaterialEvidenceVerifier;
use Prisma\Sif\Service\HistoricalInvoicePayloadBuilder;
use Prisma\Sif\Service\PrivateDocumentStore;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class HistoricalInvoiceInventoryServiceTest
{
    public function testInventoryMarksMatchingImportedInvoiceAndAggregatesYearSeries(): void
    {
        $db = $this->fixture();
        $this->import($db);

        $result = (new HistoricalInvoiceInventoryService())->inventory($db, $db);

        Assert::same(true, $result['read_only']);
        Assert::same(1, $result['summary']['total']);
        Assert::same(1, $result['summary']['imported_match']);
        Assert::same(0, $result['summary']['blocking']);
        Assert::same('IMPORTED_MATCH', $result['items'][0]['status']);
        Assert::same([], $result['items'][0]['differences']);
        Assert::same('A', $result['groups'][0]['series']);
        Assert::same(2024, $result['groups'][0]['year']);
        Assert::same('A2024/000123', $result['groups'][0]['first_num_visible']);
        Assert::same('A2024/000123', $result['groups'][0]['last_num_visible']);
        Assert::same('100.00', $result['groups'][0]['legacy_total']);
        Assert::same(true, $result['operationally_reconciled']);
        Assert::same(false, $result['materially_reconciled']);
        Assert::same(false, $result['fully_reconciled']);
        Assert::same(true, $result['groups'][0]['operationally_reconciled']);
        Assert::same(false, $result['groups'][0]['materially_reconciled']);
        Assert::same(false, $result['groups'][0]['reconciled']);
        Assert::same('MATCH', $result['items'][0]['reconciliation']['identity']['status']);
        Assert::same('MATCH', $result['items'][0]['reconciliation']['recipient']['status']);
        Assert::same('MATCH', $result['items'][0]['reconciliation']['economic']['status']);
        Assert::same('MATCH', $result['items'][0]['reconciliation']['relations']['status']);
        Assert::same(
            'NOT_PROVABLE_FROM_LEGACY_FACTURES',
            $result['items'][0]['reconciliation']['fiscal']['status']
        );

        $encoded = json_encode($result, JSON_UNESCAPED_SLASHES);
        Assert::same(false, str_contains((string) $encoded, '12345678Z'));
        Assert::same(hash('sha256', '12345678Z'), $result['items'][0]['billing_nif_fingerprint']);
    }

    public function testInventoryBlocksLegacySeriesMismatchBetweenTipusAndNumber(): void
    {
        $db = $this->fixture();
        $db->exec("UPDATE factures SET TIPUS = 'R' WHERE id = 9123");

        $result = (new HistoricalInvoiceInventoryService())->inventory($db, $db);

        Assert::same('INVALID_LEGACY_INVOICE', $result['items'][0]['status']);
        Assert::same(1, $result['summary']['invalid_legacy']);
        Assert::same(1, $result['summary']['blocking']);
        Assert::same(false, $result['fully_reconciled']);
        Assert::stringContainsString('TIPUS does not match NUM series', $result['items'][0]['reason']);
    }

    public function testInventoryBlocksRectifyingLegacyRowWithoutLineage(): void
    {
        $db = $this->fixture();
        $db->exec(
            "UPDATE factures
             SET TIPUS = 'R',
                 num = 'R2024/000123',
                 factura_relacionada = NULL
             WHERE id = 9123"
        );

        $result = (new HistoricalInvoiceInventoryService())->inventory($db, $db);

        Assert::same('INVALID_LEGACY_INVOICE', $result['items'][0]['status']);
        Assert::same(1, $result['summary']['invalid_legacy']);
        Assert::same(1, $result['summary']['blocking']);
        Assert::stringContainsString(
            'missing factura_relacionada',
            $result['items'][0]['reason']
        );
        Assert::same(false, $result['fully_reconciled']);
    }

    public function testInventoryMarksMissingInvoiceWithoutWritingSif(): void
    {
        $db = $this->fixture();

        $result = (new HistoricalInvoiceInventoryService())->inventory($db, $db);

        Assert::same('NOT_IMPORTED', $result['items'][0]['status']);
        Assert::same(1, $result['summary']['not_imported']);
        Assert::same(false, $result['fully_reconciled']);
        Assert::same(false, $result['groups'][0]['reconciled']);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testInventoryDetectsLostLegacyBeforePaymentSemantics(): void
    {
        $db = $this->fixture();
        $db->exec('UPDATE factures SET E_FACT = 1 WHERE id = 9123');
        $this->import($db);

        $result = (new HistoricalInvoiceInventoryService())->inventory($db, $db);

        Assert::same('IMPORTED_MISMATCH', $result['items'][0]['status']);
        Assert::same('legacy_e_fact', $result['items'][0]['differences'][0]['field']);
        Assert::same('emesa_abans_cobrament', $result['items'][0]['differences'][1]['field']);
        Assert::same(1, $result['summary']['mismatch']);
        Assert::same(false, $result['fully_reconciled']);
    }

    public function testInventoryBlocksClosureWhenLegacyWasRenderedButNoDocumentIsCustodied(): void
    {
        $db = $this->fixture();
        $db->exec("UPDATE factures SET generada = '2024-03-16' WHERE id = 9123");
        $this->import($db);

        $result = (new HistoricalInvoiceInventoryService())->inventory($db, $db);

        Assert::same('IMPORTED_MATCH', $result['items'][0]['status']);
        Assert::same(
            'LEGACY_RENDERED_NO_SIF_DOCUMENT',
            $result['items'][0]['document_evidence']
        );
        Assert::same(1, $result['summary']['document_evidence_missing']);
        Assert::same(1, $result['summary']['blocking']);
        Assert::same(false, $result['fully_reconciled']);
    }

    public function testInventoryDetectsMaterialMismatchWithoutLeakingNif(): void
    {
        $db = $this->fixture();
        $this->import($db);
        $db->exec("UPDATE factures SET import = 120.00, cif = '87654321X' WHERE id = 9123");

        $result = (new HistoricalInvoiceInventoryService())->inventory($db, $db);

        Assert::same('IMPORTED_MISMATCH', $result['items'][0]['status']);
        Assert::same(1, $result['summary']['mismatch']);
        Assert::same(1, $result['summary']['blocking']);
        Assert::same('billing_nif', $result['items'][0]['differences'][0]['field']);
        Assert::same(
            hash('sha256', '87654321X'),
            $result['items'][0]['differences'][0]['legacy_fingerprint']
        );
        Assert::same('total', $result['items'][0]['differences'][1]['field']);

        $encoded = json_encode($result, JSON_UNESCAPED_SLASHES);
        Assert::same(false, str_contains((string) $encoded, '87654321X'));
        Assert::same(false, str_contains((string) $encoded, '12345678Z'));
    }

    public function testInventoryVerifiesDocumentBytesAndDetectsTampering(): void
    {
        $db = $this->fixture();
        $root = sys_get_temp_dir() . '/sif-uc011-doc-' . bin2hex(random_bytes(6));
        if (!mkdir($root, 0700, true) && !is_dir($root)) {
            Assert::fail('Could not create temporary private document root');
        }

        try {
            $bytes = '%PDF-1.4 historical original';
            file_put_contents($root . '/historic.pdf', $bytes);
            $this->import($db, [
                'document' => [
                    'type' => 'PDF',
                    'path' => 'historic.pdf',
                    'hash' => hash('sha256', $bytes),
                ],
            ]);

            $service = new HistoricalInvoiceInventoryService();
            $store = new PrivateDocumentStore($root);

            $verified = $service->inventory($db, $db, 9123, $store);
            Assert::same('VERIFIED', $verified['items'][0]['documents'][0]['verification']);
            Assert::same(1, $verified['summary']['documents_verified']);
            Assert::same(true, $verified['operationally_reconciled']);
            Assert::same(false, $verified['materially_reconciled']);
            Assert::same(false, $verified['fully_reconciled']);
            Assert::same('MATCH', $verified['items'][0]['reconciliation']['documents']['status']);

            file_put_contents($root . '/historic.pdf', $bytes . '-tampered');
            $tampered = $service->inventory($db, $db, 9123, $store);
            Assert::same('HASH_MISMATCH', $tampered['items'][0]['documents'][0]['verification']);
            Assert::same(1, $tampered['summary']['documents_unverified']);
            Assert::same(false, $tampered['fully_reconciled']);
        } finally {
            @unlink($root . '/historic.pdf');
            @rmdir($root);
        }
    }

    public function testInventoryDetectsRecipientAndPaymentDateDifferencesWithoutLeakingValues(): void
    {
        $db = $this->fixture();
        $input = [
            'payment_date' => '2024-03-20 12:00:00',
        ];
        $this->import($db, $input);

        $db->exec(
            "UPDATE factures
             SET rao = 'Nom diferent',
                 adreca = 'Adreca diferent',
                 cp = '99999',
                 poblacio = 'Poblacio diferent',
                 data_pagament = '2024-03-21 12:00:00'
             WHERE id = 9123"
        );

        $result = (new HistoricalInvoiceInventoryService())->inventory($db, $db);
        $fields = array_column($result['items'][0]['differences'], 'field');

        Assert::same('IMPORTED_MISMATCH', $result['items'][0]['status']);
        Assert::same(true, in_array('billing_name', $fields, true));
        Assert::same(true, in_array('billing_address', $fields, true));
        Assert::same(true, in_array('billing_cp', $fields, true));
        Assert::same(true, in_array('billing_city', $fields, true));
        Assert::same(true, in_array('payment_date', $fields, true));
        Assert::same('MISMATCH', $result['items'][0]['reconciliation']['recipient']['status']);
        Assert::same('MISMATCH', $result['items'][0]['reconciliation']['economic']['status']);

        $encoded = json_encode($result, JSON_UNESCAPED_SLASHES);
        Assert::same(false, str_contains((string) $encoded, 'Nom diferent'));
        Assert::same(false, str_contains((string) $encoded, 'Adreca diferent'));
        Assert::same(false, str_contains((string) $encoded, 'Poblacio diferent'));
    }

    public function testInventoryRequiresCanonicalLegacyOriginClaim(): void
    {
        $db = $this->fixture();
        $this->import($db);
        $db->exec('DELETE FROM historical_invoice_legacy_coverage WHERE SOURCE_ID = 9123');

        $result = (new HistoricalInvoiceInventoryService())->inventory($db, $db);

        Assert::same('IMPORTED_MISMATCH', $result['items'][0]['status']);
        Assert::same(
            'legacy_origin_claim',
            $result['items'][0]['differences'][0]['field']
        );
        Assert::same('relations', $result['items'][0]['differences'][0]['dimension']);
        Assert::same('MISMATCH', $result['items'][0]['reconciliation']['relations']['status']);
        Assert::same(false, $result['operationally_reconciled']);
        Assert::same(false, $result['fully_reconciled']);
    }

    public function testInventoryDoesNotClaimFullMaterialReconciliationForUnmappedLegacyFields(): void
    {
        $db = $this->fixture();
        $this->import($db);

        $result = (new HistoricalInvoiceInventoryService())->inventory($db, $db);
        $gaps = $result['items'][0]['reconciliation']['source_material']['unreconciled_fields'];

        Assert::same(true, in_array('concepte1', $gaps, true));
        Assert::same(true, in_array('forma_pagament', $gaps, true));
        Assert::same(true, in_array('curs', $gaps, true));
        Assert::same(true, in_array('hores', $gaps, true));
        Assert::same('INCOMPLETE', $result['items'][0]['reconciliation']['source_material']['status']);
        Assert::same(false, $result['items'][0]['materially_reconciled']);
        Assert::same(false, $result['fully_reconciled']);
    }

    public function testApprovedMaterialEvidenceCanCloseAndInvalidatesOnSifChange(): void
    {
        $db = $this->fixture();
        $storageRoot = sys_get_temp_dir()
            . '/sif-uc011-material-storage-'
            . bin2hex(random_bytes(6));
        $sourcePath = sys_get_temp_dir()
            . '/sif-uc011-material-source-'
            . bin2hex(random_bytes(6))
            . '.pdf';
        if (!mkdir($storageRoot, 0700, true) && !is_dir($storageRoot)) {
            Assert::fail('Could not create temporary historical private storage root');
        }

        $evidencePath = null;
        try {
            $bytes = '%PDF-1.4 historical audited original';
            $documentHash = hash('sha256', $bytes);
            file_put_contents($sourcePath, $bytes);

            $import = $this->import($db);
            $custody = new HistoricalInvoiceDocumentCustodyService(
                new TransactionRunner($db),
                $storageRoot
            );
            $custody->custody(
                (string) $import['uuid_factura'],
                'PDF',
                $sourcePath,
                [
                    'actor_id' => 'uc011-material-review',
                    'actor_role' => 'MIGRATION_OPERATOR',
                    'request_id' => 'req-uc011-material-9123',
                    'correlation_id' => 'corr-uc011-material-9123',
                ]
            );

            $service = new HistoricalInvoiceInventoryService();
            $store = new PrivateDocumentStore($storageRoot);
            $baseline = $service->inventory($db, $db, 9123, $store);
            $materialHash = (string) $baseline['items'][0]['sif_material_hash'];
            $legacyMaterialHash = (string) $baseline['items'][0]['legacy_material_hash'];

            Assert::same(true, $baseline['items'][0]['documents'][0]['private_storage']);
            Assert::same('ARCHIVED', $baseline['items'][0]['documents'][0]['status']);
            Assert::same('VERIFIED', $baseline['items'][0]['documents'][0]['verification']);

            $evidencePath = sys_get_temp_dir()
                . '/uc011-material-evidence-'
                . bin2hex(random_bytes(6))
                . '.json';
            $evidenceDocument = [
                'schema' => 'sif-historical-invoice-material-evidence/v1',
                'approved' => true,
                'environment' => 'preproduction',
                'approved_by' => 'responsable-fiscal',
                'approved_at' => (new \DateTimeImmutable('-1 minute'))->format(DATE_ATOM),
                'items' => [[
                    'legacy_id' => 9123,
                    'num_visible' => 'A2024/000123',
                    'uuid_factura' => $import['uuid_factura'],
                    'source_document_hash' => $documentHash,
                    'legacy_material_hash' => $legacyMaterialHash,
                    'sif_material_hash' => $materialHash,
                    'fiscal_review' => 'MATCH',
                    'source_material_review' => 'MATCH',
                    'review_reference' => 'review-uc011-9123-v1',
                ]],
            ];
            file_put_contents(
                $evidencePath,
                json_encode($evidenceDocument, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)
            );
            @chmod($evidencePath, 0600);

            $evidence = (new HistoricalInvoiceMaterialEvidenceVerifier())->load(
                $evidencePath
            );
            $closed = $service->inventory($db, $db, 9123, $store, $evidence);

            Assert::same(true, $closed['operationally_reconciled']);
            Assert::same(true, $closed['materially_reconciled']);
            Assert::same(true, $closed['fully_reconciled']);
            Assert::same(true, $closed['groups'][0]['materially_reconciled']);
            Assert::same(true, $closed['groups'][0]['reconciled']);
            Assert::same('MATCH', $closed['items'][0]['reconciliation']['fiscal']['status']);
            Assert::same('MATCH', $closed['items'][0]['reconciliation']['source_material']['status']);
            Assert::same(true, $closed['items'][0]['material_evidence']['matches_current_sif']);
            Assert::same(true, $closed['items'][0]['material_evidence']['source_document_verified']);

            $db->exec(
                "UPDATE factura_linia
                 SET DESC_ORIGEN = 'PROMO',
                     DESC_MODE = 'FIXED',
                     DESC_CODI_PROMO = 'UC011-AUDIT'
                 WHERE UUID_FACTURA = " . $db->quote((string) $import['uuid_factura'])
            );
            $discountStale = $service->inventory($db, $db, 9123, $store, $evidence);
            Assert::same(false, $discountStale['materially_reconciled']);
            Assert::same(false, $discountStale['fully_reconciled']);
            Assert::same(
                'EVIDENCE_MISMATCH',
                $discountStale['items'][0]['reconciliation']['fiscal']['status']
            );

            $db->exec(
                "UPDATE factura_linia
                 SET DESC_ORIGEN = NULL,
                     DESC_MODE = NULL,
                     DESC_CODI_PROMO = NULL
                 WHERE UUID_FACTURA = " . $db->quote((string) $import['uuid_factura'])
            );
            $restored = $service->inventory($db, $db, 9123, $store, $evidence);
            Assert::same(true, $restored['fully_reconciled']);

            $db->exec(
                "UPDATE fact_rels
                 SET DS_ORDER = 'UC011-ORDER-CHANGED'
                 WHERE UUID_FACTURA = " . $db->quote((string) $import['uuid_factura'])
            );
            $relationStale = $service->inventory($db, $db, 9123, $store, $evidence);
            Assert::same(false, $relationStale['materially_reconciled']);
            Assert::same(false, $relationStale['fully_reconciled']);

            $db->exec(
                "UPDATE fact_rels
                 SET DS_ORDER = NULL
                 WHERE UUID_FACTURA = " . $db->quote((string) $import['uuid_factura'])
            );
            $restoredAgain = $service->inventory($db, $db, 9123, $store, $evidence);
            Assert::same(true, $restoredAgain['fully_reconciled']);

            $db->exec(
                "UPDATE factures
                 SET concepte1 = 'Concepte llegat modificat'
                 WHERE id = 9123"
            );
            $legacyStale = $service->inventory($db, $db, 9123, $store, $evidence);
            Assert::same(true, $legacyStale['operationally_reconciled']);
            Assert::same(false, $legacyStale['materially_reconciled']);
            Assert::same(false, $legacyStale['fully_reconciled']);
            Assert::same(
                'EVIDENCE_MISMATCH',
                $legacyStale['items'][0]['reconciliation']['source_material']['status']
            );

            $db->exec(
                "UPDATE factures
                 SET concepte1 = 'Factura historica'
                 WHERE id = 9123"
            );
            $legacyRestored = $service->inventory($db, $db, 9123, $store, $evidence);
            Assert::same(true, $legacyRestored['fully_reconciled']);

            $db->exec(
                "UPDATE factura
                 SET IVA_REGIM = 'GENERAL', IVA_PCT = 21.00, IVA_IMPORT = 21.00
                 WHERE UUID_FACTURA = " . $db->quote((string) $import['uuid_factura'])
            );

            $stale = $service->inventory($db, $db, 9123, $store, $evidence);
            Assert::same(true, $stale['operationally_reconciled']);
            Assert::same(false, $stale['materially_reconciled']);
            Assert::same(false, $stale['fully_reconciled']);
            Assert::same(
                'EVIDENCE_MISMATCH',
                $stale['items'][0]['reconciliation']['fiscal']['status']
            );
            Assert::same(false, $stale['items'][0]['material_evidence']['matches_current_sif']);
        } finally {
            if (is_string($evidencePath)) {
                @unlink($evidencePath);
            }
            @unlink($sourcePath);
            $this->removeDirectory($storageRoot);
        }
    }

    public function testInventoryScriptIsReadOnlyAndUsesLegacyConnection(): void
    {
        $root = dirname(__DIR__, 2);
        $source = file_get_contents($root . '/scripts/inventory-historical-invoices.php');
        if (!is_string($source)) {
            Assert::fail('Could not read historical invoice inventory script');
        }

        Assert::stringContainsString('ConnectionFactory::makeLegacy($config)', $source);
        Assert::stringContainsString('HistoricalInvoiceInventoryService', $source);
        Assert::stringContainsString('HistoricalInvoiceMaterialEvidenceVerifier', $source);
        Assert::stringContainsString('--material-evidence-file=', $source);
        Assert::stringContainsString('--evidence-file=', $source);
        Assert::stringContainsString('fully_reconciled=true', $source);
        Assert::stringContainsString('preproduction or production', $source);
        Assert::stringContainsString('writePrivateInventoryEvidenceFile', $source);
        Assert::stringContainsString('--evidence-file=', $source);
        Assert::stringContainsString('sif-historical-invoice-reconciliation-evidence/v1', $source);
        Assert::stringContainsString('writePrivateInventoryEvidenceFile', $source);
        Assert::stringContainsString('Historical reconciliation evidence target already exists', $source);
        Assert::stringContainsString("$result['checked_at']", $source);
        Assert::stringContainsString("'read_only' => true", $source);
        Assert::stringContainsString("\$result['production_authorized'] = false;", $source);

        foreach ([
            'importHistoricalInvoice(',
            'INSERT INTO factura',
            'UPDATE factures',
            'DELETE FROM factures',
        ] as $forbidden) {
            Assert::same(false, str_contains($source, $forbidden));
        }
    }

    private function fixture(): \PDO
    {
        $db = TestDatabase::fresh();
        $db->exec(
            'CREATE TEMPORARY TABLE factures (
                id INT PRIMARY KEY,
                factura_relacionada INT NULL,
                TIPUS CHAR(1) NULL,
                any INT NOT NULL,
                ordre INT NULL,
                num VARCHAR(30) NOT NULL,
                data DATETIME NOT NULL,
                data_pagament DATETIME NULL,
                generada VARCHAR(30) NULL,
                rao VARCHAR(180) NULL,
                cif VARCHAR(20) NULL,
                adreca VARCHAR(180) NULL,
                cp VARCHAR(10) NULL,
                poblacio VARCHAR(120) NULL,
                concepte1 VARCHAR(255) NULL,
                concepte2 VARCHAR(255) NULL,
                import DECIMAL(12,2) NOT NULL,
                entitat VARCHAR(180) NULL,
                forma_pagament VARCHAR(80) NULL,
                curs VARCHAR(80) NULL,
                hores INT NULL,
                observacions TEXT NULL,
                E_FACT TINYINT NULL
            )'
        );
        $db->prepare(
            'INSERT INTO factures (
                id, factura_relacionada, TIPUS, any, ordre, num, data, data_pagament,
                generada, rao, cif, adreca, cp, poblacio, concepte1, concepte2,
                import, entitat, forma_pagament, curs, hores, observacions, E_FACT
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            9123, 700, 'A', 2024, 123, 'A2024/000123', '2024-03-15 10:00:00', null,
            null, 'Client Historic', '12345678Z', 'Carrer Historic 1', '08001',
            'Barcelona', 'Factura historica', null, '100.00', null, 'REDSYS',
            'CURS-TEST', 30, null, 0,
        ]);

        return $db;
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(
                $directory,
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
        @rmdir($directory);
    }

    private function import(\PDO $db, array $overrides = []): array
    {
        $input = array_replace_recursive([
            'num_visible' => 'A2024/000123',
            'issue_date' => '2024-03-15 10:00:00',
            'payment_status' => 'UNKNOWN',
            'legacy_id' => 9123,
            'factura_relacionada' => 700,
            'billing' => [
                'name' => 'Client Historic',
                'nif' => '12345678Z',
                'address' => 'Carrer Historic 1',
                'cp' => '08001',
                'city' => 'Barcelona',
                'country' => 'ES',
            ],
            'totals' => [
                'import_base' => '100.00',
                'discount' => '0.00',
                'taxable_base' => '100.00',
                'iva_regim' => 'EXEMPT',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => '100.00',
            ],
            'lines' => [[
                'concept' => 'Factura historica',
                'quantity' => '1.00',
                'unit_price' => '100.00',
                'base' => '100.00',
                'import_base' => '100.00',
                'taxable_base' => '100.00',
                'iva_regim' => 'EXEMPT',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => '100.00',
                'source_type' => 'HISTORIC_WEB_FACTURES',
                'source_id' => 9123,
            ]],
        ], $overrides);

        return (new HistoricalInvoiceMigrationService(
            new TransactionRunner($db),
            new HistoricalInvoicePayloadBuilder(),
            new HistoricalInvoiceMigrationRepository(new UuidGenerator())
        ))->importHistoricalInvoice($input);
    }
}
