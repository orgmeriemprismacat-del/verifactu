<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\ScriptRunner;
use Prisma\Sif\Tests\Support\TestDatabase;

final class HistoricalInvoicePreflightLegacySourceBindingTest
{
    public function testPreflightBindsCandidatePayloadToLegacySourceBeforeMigration(): void
    {
        $db = TestDatabase::fresh();
        $payloadPath = $this->tempPath('candidate', '.json');
        $badPayloadPath = $this->tempPath('candidate-bad', '.json');
        $evidencePath = $this->tempPath('evidence', '.json');
        $documentRoot = $this->tempPath('documents', '');

        if (!mkdir($documentRoot, 0700, true) && !is_dir($documentRoot)) {
            Assert::fail('Could not create historical preflight document root');
        }

        $this->createLegacyTable($db);

        try {
            $payload = $this->payload('100.00');
            file_put_contents(
                $payloadPath,
                json_encode(
                    $payload,
                    JSON_PRETTY_PRINT
                    | JSON_UNESCAPED_UNICODE
                    | JSON_UNESCAPED_SLASHES
                    | JSON_THROW_ON_ERROR
                )
            );
            @chmod($payloadPath, 0600);

            $environment = $this->environment($documentRoot);
            $good = ScriptRunner::run(
                'scripts/preflight-historical-invoices.php',
                $environment,
                [
                    '--payload-file=' . $payloadPath,
                    '--evidence-file=' . $evidencePath,
                ]
            );

            Assert::same(0, $good['exit_code']);
            Assert::same('', $good['stderr']);
            $json = json_decode($good['stdout'], true, 512, JSON_THROW_ON_ERROR);
            Assert::same(true, $json['ready_for_controlled_migration']);
            Assert::same(true, $json['checks']['candidate_payloads_scope_exact']);
            Assert::same(
                true,
                $json['checks']['candidate_payloads_match_legacy_source']
            );
            Assert::same(true, $json['candidates']['results'][0]['source_match']);
            Assert::same(
                64,
                strlen((string) $json['candidates']['results'][0]['legacy_material_hash'])
            );
            Assert::same(
                hash('sha256', '12345678Z'),
                $json['inventory']['summary']['total'] === 1
                    ? $this->inventoryNifFingerprint($db)
                    : ''
            );
            Assert::same(0, (int) $db->query(
                'SELECT COUNT(*) FROM factura'
            )->fetchColumn());

            $badPayload = $this->payload('120.00');
            file_put_contents(
                $badPayloadPath,
                json_encode(
                    $badPayload,
                    JSON_PRETTY_PRINT
                    | JSON_UNESCAPED_UNICODE
                    | JSON_UNESCAPED_SLASHES
                    | JSON_THROW_ON_ERROR
                )
            );
            @chmod($badPayloadPath, 0600);

            $bad = ScriptRunner::run(
                'scripts/preflight-historical-invoices.php',
                $environment,
                ['--payload-file=' . $badPayloadPath]
            );

            Assert::same(2, $bad['exit_code']);
            $badJson = json_decode($bad['stdout'], true, 512, JSON_THROW_ON_ERROR);
            Assert::same(false, $badJson['ready_for_controlled_migration']);
            Assert::same(
                false,
                $badJson['checks']['candidate_payloads_match_legacy_source']
            );
            Assert::same(false, $badJson['checks']['candidate_payloads_valid']);
            Assert::stringContainsString(
                'does not match its legacy',
                $badJson['candidates']['results'][0]['error']
            );
            Assert::same(0, (int) $db->query(
                'SELECT COUNT(*) FROM factura'
            )->fetchColumn());
        } finally {
            $db->exec('DROP TABLE IF EXISTS factures');
            @unlink($payloadPath);
            @unlink($badPayloadPath);
            @unlink($evidencePath);
            @rmdir($documentRoot);
        }
    }

    private function createLegacyTable(\PDO $db): void
    {
        $db->exec('DROP TABLE IF EXISTS factures');
        $db->exec(
            'CREATE TABLE factures (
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
                id, factura_relacionada, TIPUS, any, ordre, num, data,
                data_pagament, generada, rao, cif, adreca, cp, poblacio,
                concepte1, concepte2, import, entitat, forma_pagament,
                curs, hores, observacions, E_FACT
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            9123,
            700,
            'A',
            2024,
            123,
            'A2024/000123',
            '2024-03-15 10:00:00',
            null,
            null,
            'Client Historic',
            '12345678Z',
            'Carrer Historic 1',
            '08001',
            'Barcelona',
            'Factura historica',
            null,
            '100.00',
            null,
            null,
            null,
            null,
            null,
            0,
        ]);
    }

    private function payload(string $total): array
    {
        return [
            'num_visible' => 'A2024/000123',
            'issue_date' => '2024-03-15 10:00:00',
            'legacy_id' => 9123,
            'factura_relacionada' => 700,
            'issuer' => [
                'nif' => 'G12345678',
                'name' => 'Associacio Prisma',
            ],
            'billing' => [
                'name' => 'Client Historic',
                'nif' => '12345678Z',
                'address' => 'Carrer Historic 1',
                'cp' => '08001',
                'city' => 'Barcelona',
                'country' => 'ES',
            ],
            'totals' => [
                'import_base' => $total,
                'discount' => '0.00',
                'taxable_base' => $total,
                'iva_regim' => 'EXEMPT',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => $total,
            ],
            'lines' => [[
                'concept' => 'Factura historica',
                'quantity' => '1.00',
                'unit_price' => $total,
                'base' => $total,
                'import_base' => $total,
                'discount_amount' => '0.00',
                'taxable_base' => $total,
                'iva_regim' => 'EXEMPT',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => $total,
                'source_type' => 'HISTORIC_WEB_FACTURES',
                'source_id' => 9123,
            ]],
        ];
    }

    private function environment(string $documentRoot): array
    {
        return [
            'SIF_ENV' => 'preproduction',
            'SIF_LEGACY_DB_DSN' => (string) getenv('SIF_DB_DSN'),
            'SIF_LEGACY_DB_USER' => (string) getenv('SIF_DB_USER'),
            'SIF_LEGACY_DB_PASSWORD' => (string) getenv('SIF_DB_PASSWORD'),
            'SIF_HISTORICAL_ISSUER_MODE' => 'single',
            'SIF_HISTORICAL_ISSUER_NIF' => 'G12345678',
            'SIF_DOCUMENT_ROOT' => $documentRoot,
            'SIF_BLOCK_LEGACY_INVOICE_MUTATIONS' => '1',
            'SIF_UC007_QUERY_ENABLED' => '1',
        ];
    }

    private function inventoryNifFingerprint(\PDO $db): string
    {
        $nif = (string) $db->query(
            'SELECT cif FROM factures WHERE id = 9123'
        )->fetchColumn();

        return hash('sha256', strtoupper(trim($nif)));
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
}
