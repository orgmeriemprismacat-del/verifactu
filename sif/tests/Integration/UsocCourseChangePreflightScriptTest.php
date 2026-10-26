<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class UsocCourseChangePreflightScriptTest
{
    public function testActualPreflightFailsClosedWithGatesOffAndRedactsConnectionErrors(): void
    {
        $env = [
            'SIF_ENV' => 'test',
            'SIF_DB_DSN' => 'mysql:host=127.0.0.1;port=1;dbname=sif_test_preflight',
            'SIF_DB_USER' => 'synthetic-private-user',
            'SIF_DB_PASSWORD' => 'synthetic-private-password',
            'SIF_INTERNAL_API_KEY_ID' => 'test-key',
            'SIF_INTERNAL_API_SECRET' => 'synthetic-private-hmac',
            'SIF_LEGACY_DB_DSN' => '', 'SIF_LEGACY_INTRANET_DB_DSN' => '',
        ];
        $process = proc_open([PHP_BINARY, dirname(__DIR__, 3) . '/sif/scripts/preflight-usoc-course-change.php'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
        if (!is_resource($process)) throw new \RuntimeException('Could not run SIF preflight');
        $output = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        Assert::same(1, proc_close($process));
        Assert::same('', $error);
        $report = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        Assert::same(false, $report['ok']);
        Assert::same(false, $report['checks']['course_change_execution_enabled']);
        Assert::same(false, $report['checks']['uc005_rectification_enabled']);
        Assert::same(false, $report['checks']['course_change_write_roles']);
        Assert::same(true, $report['checks']['central_fiscal_payload_pipeline']);
        foreach ($report['checks'] as $name => $ok) {
            if (str_ends_with($name, '_file')) Assert::same(true, $ok);
        }
        foreach (['synthetic-private-user', 'synthetic-private-password', 'synthetic-private-hmac'] as $secret) {
            Assert::same(false, str_contains($output, $secret));
        }
    }

    public function testPreflightChecksCourseChangeRuntimeWithoutExecutingEffects(): void
    {
        $root = dirname(__DIR__, 3);
        $script = file_get_contents(
            $root . '/sif/scripts/preflight-usoc-course-change.php'
        );

        if ($script === false) {
            Assert::fail('Could not read USOC course change preflight script');
        }

        Assert::stringContainsString("PHP_SAPI !== 'cli'", $script);
        Assert::stringContainsString('environment_not_production', $script);

        foreach ([
            'sif_database_connectivity',
            'usoc_financing_case_table',
            'usoc_lifecycle_execution_table',
            'usoc_lifecycle_execution_allows_course_change',
            'usoc_lifecycle_active_course_change_unique',
            'enrollment_fund_movement_table',
            'factura_table',
            'factura_rectificacio_table',
            'payment_transaction_table',
            'payment_allocation_table',
            'operational_event_table',
            'notification_outbox_table',
            'fiscal_chain_state_seeded',
            'legacy_web_database_connectivity',
            'legacy_inscripcions_table',
            'legacy_curs_table',
            'legacy_jornades_table',
            'legacy_preu_table',
            'legacy_descomptes_table',
            'legacy_intranet_database_connectivity',
            'legacy_params_table',
            'internal_api_key_id',
            'internal_api_secret',
            'internal_api_usoc_signed_path',
            'usoc_manage_roles',
            'course_change_execution_enabled',
            'course_change_write_roles',
            'uc005_rectification_enabled',
            'uc005_write_roles',
            'uc074_policy_version',
            'scoped_fund_transfer_columns',
            'target_resolver_service',
            'fund_plan_service',
            'preview_service',
            'preparation_service',
            'destination_binding_service',
            'legacy_handoff_service',
            'execution_service',
            'intranet_usoc_proxy_file',
            'authoritative_pricing_reader_file',
            'intranet_course_change_ui_file',
            'intranet_runtime_preflight_file',
            'central_fiscal_payload_pipeline',
            'aeat_installation_id',
            'aeat_system_version',
            'aeat_system_id',
            'aeat_system_name',
            'issuer_name',
            'issuer_nif_non_placeholder',
            'usoc_aeat_exemption_reason',
            'preflight_evidence_comparator_file',
        ] as $check) {
            Assert::stringContainsString("'" . $check . "'", $script);
        }

        Assert::stringContainsString(
            'ConnectionFactory::makeLegacy($config)',
            $script
        );
        Assert::stringContainsString(
            'ConnectionFactory::makeLegacyIntranet($config)',
            $script
        );
        Assert::stringContainsString(
            "columnDefinitionContains(",
            $script
        );
        Assert::stringContainsString(
            "indexExists(",
            $script
        );
        Assert::stringContainsString(
            "'uq_usoc_lifecycle_active_course_change'",
            $script
        );
        Assert::stringContainsString(
            "'COURSE_CHANGE'",
            $script
        );
        Assert::stringContainsString(
            'compare-usoc-preflight-evidence.php',
            $script
        );
        Assert::stringContainsString(
            "'required_evidence_comparator'",
            $script
        );

        foreach ([
            'SIF_INTERNAL_USOC_URL',
            'SIF_INTERNAL_USOC_EXPECTED_HOST',
            'SIF_INTERNAL_USOC_SIGNED_PATH',
            'SIF_INTERNAL_API_KEY_ID',
            'SIF_INTERNAL_API_SECRET',
            'SIF_USOC_UI_ENABLED',
            'SIF_USOC_MANAGE_ROLES',
            'SIF_USOC_COURSE_CHANGE_EXECUTION_ENABLED',
            'SIF_USOC_COURSE_CHANGE_WRITE_ROLES',
            'SIF_UC005_RECTIFICATION_ENABLED',
            'SIF_RECTIFICATION_WRITE_ROLES',
            'SIF_UC074_POLICY_VERSION',
            'SIF_USOC_AEAT_EXEMPTION_REASON',
            'SIF_ISSUER_NIF',
            'SIF_ISSUER_NAME',
            'SIF_AEAT_SYSTEM_NAME',
            'SIF_AEAT_SYSTEM_ID',
            'SIF_AEAT_SYSTEM_VERSION',
            'SIF_AEAT_INSTALLATION_ID',
            'SIF_LEGACY_DB_DSN',
            'SIF_LEGACY_INTRANET_DB_DSN',
        ] as $env) {
            Assert::stringContainsString("'" . $env . "'", $script);
        }

        foreach ([
            'new UsocCourseChangeExecutionService(',
            'OfficialAeatInvoicePayloadPolicy::class',
            '->executeCourseChange(',
            '->issueInvoice(',
            '->registerPayment(',
            'realitzarCanviCurs_modalCanviCurs(',
        ] as $mutation) {
            if (str_contains($script, $mutation)) {
                Assert::fail(
                    'USOC course change preflight must stay read-only: ' . $mutation
                );
            }
        }
    }
}
