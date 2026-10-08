<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\ScriptRunner;
use Prisma\Sif\Tests\Support\TestDatabase;

final class HistoricalInvoiceProductionCliTest
{
    public function testProductionCliRequiresExactEvidenceGateHmacAndRejectsReplay(): void
    {
        $db = TestDatabase::fresh();

        $payloadPath = $this->tempPath('payload', '.json');
        $evidencePath = $this->tempPath('preflight', '.json');
        $gatePath = $this->tempPath('gate', '.json');

        $issuerNif = 'G12345678';
        $releaseId = 'uc011-release-e2e-20261008';
        $batchId = 'uc011-batch-e2e-20261008';
        $role = 'MIGRATION_OPERATOR';
        $actorId = 'uc011-e2e-operator';
        $keyId = 'uc011-e2e-key';
        $secret = str_repeat('s', 48);
        $signedPath = '/cli/historical-invoice-migration/process';
        $requestId = '123e4567-e89b-42d3-a456-426614174000';
        $timestamp = (string) time();

        try {
            $payload = [
                'num_visible' => 'A2024/000123',
                'issue_date' => '2024-03-15 10:00:00',
                'legacy_id' => 9123,
                'issuer' => [
                    'nif' => $issuerNif,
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
                    'import_base' => '100.00',
                    'discount' => '0.00',
                    'taxable_base' => '100.00',
                    'iva_regim' => 'EXEMPT',
                    'iva_pct' => '0.00',
                    'iva_import' => '0.00',
                    'total' => '100.00',
                ],
                'lines' => [[
                    'concept' => 'Factura historica E2E',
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
            ];
            $rawPayload = json_encode(
                $payload,
                JSON_PRETTY_PRINT
                | JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
                | JSON_THROW_ON_ERROR
            ) . PHP_EOL;
            file_put_contents($payloadPath, $rawPayload);
            @chmod($payloadPath, 0600);

            $payloadHash = hash('sha256', $rawPayload);
            $evidence = [
                'ok' => true,
                'read_only' => true,
                'production_authorized' => false,
                'scope' => 'historical_invoice_preflight',
                'environment' => 'preproduction',
                'ready_for_controlled_migration' => true,
                'checks' => [
                    'source_rows_valid' => true,
                    'existing_imports_unambiguous' => true,
                    'existing_imports_consistent' => true,
                    'candidate_payloads_complete' => true,
                    'candidate_payloads_valid' => true,
                    'single_issuer_mode' => true,
                    'single_issuer_configured' => true,
                    'document_storage_configured' => true,
                    'legacy_mutation_guard_enabled' => true,
                    'uc007_query_enabled' => true,
                ],
                'candidates' => [
                    'results' => [[
                        'ok' => true,
                        'read_only' => true,
                        'legacy_id' => 9123,
                        'num_visible' => 'A2024/000123',
                        'payload_hash' => $payloadHash,
                    ]],
                ],
            ];
            $rawEvidence = json_encode(
                $evidence,
                JSON_PRETTY_PRINT
                | JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
                | JSON_THROW_ON_ERROR
            ) . PHP_EOL;
            file_put_contents($evidencePath, $rawEvidence);
            @chmod($evidencePath, 0600);
            $evidenceHash = hash('sha256', $rawEvidence);

            $gate = [
                'schema' => 'sif-historical-invoice-production-release/v1',
                'approved' => true,
                'environment' => 'production',
                'release_id' => $releaseId,
                'batch_id' => $batchId,
                'issuer_nif' => $issuerNif,
                'payload_hashes' => [$payloadHash],
                'preflight_evidence_hash' => $evidenceHash,
                'authorized_roles' => [$role],
                'approved_by' => 'responsable-fiscal-e2e',
                'approved_at' => (new \DateTimeImmutable('-1 minute'))->format(DATE_ATOM),
                'expires_at' => (new \DateTimeImmutable('+1 hour'))->format(DATE_ATOM),
            ];
            file_put_contents(
                $gatePath,
                json_encode(
                    $gate,
                    JSON_PRETTY_PRINT
                    | JSON_UNESCAPED_UNICODE
                    | JSON_UNESCAPED_SLASHES
                    | JSON_THROW_ON_ERROR
                ) . PHP_EOL
            );
            @chmod($gatePath, 0600);

            $canonical = implode("\n", [
                'POST',
                $signedPath,
                $timestamp,
                strtolower($requestId),
                $actorId,
                $role,
                $payloadHash,
            ]);
            $signature = hash_hmac('sha256', $canonical, $secret);

            $environment = [
                'SIF_ENV' => 'production',
                'SIF_HISTORICAL_ISSUER_MODE' => 'single',
                'SIF_HISTORICAL_ISSUER_NIF' => $issuerNif,
                'SIF_HISTORICAL_PRODUCTION_ENABLED' => '1',
                'SIF_HISTORICAL_RELEASE_ID' => $releaseId,
                'SIF_HISTORICAL_GATE_FILE' => $gatePath,
                'SIF_HISTORICAL_SIGNED_PATH' => $signedPath,
                'SIF_HISTORICAL_PRODUCTION_ROLES' => $role,
                'SIF_INTERNAL_API_KEY_ID' => $keyId,
                'SIF_INTERNAL_API_SECRET' => $secret,
                'SIF_INTERNAL_API_MAX_SKEW' => '300',
            ];
            $arguments = [
                '--payload-file=' . $payloadPath,
                '--batch-id=' . $batchId,
                '--preflight-evidence-file=' . $evidencePath,
                '--auth-key-id=' . $keyId,
                '--auth-timestamp=' . $timestamp,
                '--auth-request-id=' . $requestId,
                '--auth-actor-id=' . $actorId,
                '--auth-roles=' . $role,
                '--auth-signature=' . $signature,
            ];

            $result = ScriptRunner::run(
                'scripts/process-historical-invoice-migration.php',
                $environment,
                $arguments
            );

            Assert::same(0, $result['exit_code']);
            Assert::same('', $result['stderr']);
            $json = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
            Assert::same(true, $json['ok']);
            Assert::same(true, $json['production_authorized']);
            Assert::same($batchId, $json['production_context']['batch_id']);
            Assert::same($payloadHash, $json['production_context']['payload_hash']);
            Assert::same(
                $evidenceHash,
                $json['production_context']['preflight_evidence_hash']
            );
            Assert::same($actorId, $json['production_context']['actor_id']);
            Assert::same($role, $json['production_context']['actor_role']);
            Assert::same(strtolower($requestId), $json['production_context']['request_id']);
            Assert::same(false, $json['verifactu_record_created']);
            Assert::same(false, $json['aeat_queue_created']);

            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            Assert::same(
                1,
                (int) $db->query('SELECT COUNT(*) FROM internal_api_request')->fetchColumn()
            );
            Assert::same(
                1,
                (int) $db->query(
                    'SELECT COUNT(*) FROM historical_invoice_legacy_coverage'
                )->fetchColumn()
            );
            Assert::same(
                0,
                (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn()
            );
            Assert::same(
                0,
                (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn()
            );
            Assert::same(
                0,
                (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn()
            );

            $replay = ScriptRunner::run(
                'scripts/process-historical-invoice-migration.php',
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

            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            Assert::same(
                1,
                (int) $db->query('SELECT COUNT(*) FROM internal_api_request')->fetchColumn()
            );
        } finally {
            @unlink($payloadPath);
            @unlink($evidencePath);
            @unlink($gatePath);
        }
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
