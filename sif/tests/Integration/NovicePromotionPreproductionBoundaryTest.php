<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\ScriptRunner;
use Prisma\Sif\Tests\Support\TestDatabase;

final class NovicePromotionPreproductionBoundaryTest
{
    public function testPreflightIsReadOnlyAndFailsClosedOutsideTestOrPreproduction(): void
    {
        $source = $this->read('sif/scripts/preflight-novice-promotion.php');

        Assert::stringContainsString(
            "'environment_is_test_or_preproduction' => in_array(\$env, ['test', 'preproduction'], true)",
            $source
        );

        foreach ([
            'INSERT INTO',
            'UPDATE ',
            'DELETE FROM',
            'TRUNCATE ',
            'DROP TABLE',
            'ALTER TABLE',
        ] as $mutation) {
            if (stripos($source, $mutation) !== false) {
                Assert::fail('UC-111 preflight must remain read-only: ' . $mutation);
            }
        }

        Assert::stringContainsString("exit(\$failed === [] ? 0 : 1);", $source);
    }

    public function testPreflightCoversRequiredUc111RuntimeSurfaces(): void
    {
        $source = $this->read('sif/scripts/preflight-novice-promotion.php');

        foreach ([
            'php_mbstring',
            'hash_hmac_available',
            'random_bytes_available',
            'aes_256_gcm_available',
            'wrapping_key_is_64_hex',
            'wrapping_key_version_configured',
            'wrapping_key_version_valid',
            'internal_api_key_id_valid',
            'internal_api_secret_strong',
            'novice_signed_path_configured',
            'novice_manage_roles_configured',
            'novice_signed_path_correct',
            'sif_database_connectivity',
            'legacy_database_connectivity',
            'commercial_operation_table',
            'commercial_operation_party_table',
            'discount_validation_table',
            'commercial_entitlement_table',
            'commercial_entitlement_event_table',
            'novice_promotion_grant_table',
            'novice_promotion_code_outbox_table',
            'novice_promotion_application_table',
            'factura_table',
            'fact_rels_table',
            'payment_transaction_table',
            'payment_allocation_table',
            'internal_api_request_table',
            'legacy_inscripcions_table',
            'legacy_recent_titulat_table',
            'grant_service_present',
            'code_preparation_service_present',
            'student_summary_service_present',
            'secretary_projector_present',
            'internal_api_authenticator_present',
            'internal_api_request_repository_present',
            'api_endpoint_present',
            'local_test_runner_present',
        ] as $check) {
            if (str_ends_with($check, '_table')) {
                $legacy = str_starts_with($check, 'legacy_');
                $table = substr($check, $legacy ? 7 : 0, -6);
                Assert::stringContainsString("'" . $table . "'", $source);
                Assert::stringContainsString($legacy
                    ? "\$checks['legacy_' . \$table . '_table'] = tableExists(\$legacyDb, \$table)"
                    : "\$checks[\$table . '_table'] = tableExists(\$db, \$table)", $source);
            } else {
                Assert::stringContainsString("'" . $check . "'", $source);
            }
        }

        foreach ([
            'SIF_NOVICE_PROMOTION_UI_ENABLED',
            'SIF_APP_ROOT',
            'SIF_INTERNAL_NOVICE_PROMOTION_URL',
            'SIF_NOVICE_PROMO_WRAP_KEY_HEX',
            'SIF_NOVICE_PROMOTION_MANAGE_ROLES',
            'SIF_INTERNAL_API_SECRET',
        ] as $environmentVariable) {
            Assert::stringContainsString("'" . $environmentVariable . "'", $source);
        }
    }

    public function testPreflightExecutableReturnsStructuredRuntimeChecks(): void
    {
        TestDatabase::fresh();

        $result = ScriptRunner::run('scripts/preflight-novice-promotion.php', [
            'SIF_ENV' => 'test',
            'SIF_NOVICE_PROMO_WRAP_KEY_HEX' => str_repeat('b', 64),
            'SIF_NOVICE_PROMO_KEY_VERSION' => 'test-v1',
            'SIF_NOVICE_PROMOTION_MANAGE_ROLES' => 'SECRETARIA',
            'SIF_INTERNAL_API_KEY_ID' => 'uc111-test-key',
            'SIF_INTERNAL_API_SECRET' => str_repeat('s', 32),
            'SIF_INTERNAL_NOVICE_PROMOTION_SIGNED_PATH' => '/api/novice-promotion/manage.php',
        ]);

        Assert::same('', $result['stderr']);
        Assert::same(true, in_array($result['exit_code'], [0, 1], true));

        $json = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        Assert::same('test', $json['environment']);
        Assert::same(true, $json['checks']['sif_database_connectivity']);
        Assert::same(true, $json['checks']['wrapping_key_is_64_hex']);
        Assert::same(true, $json['checks']['wrapping_key_version_valid']);
        Assert::same(true, $json['checks']['internal_api_key_id_valid']);
        Assert::same(true, $json['checks']['internal_api_secret_strong']);
        Assert::same(true, $json['checks']['random_bytes_available']);
        Assert::same(true, $json['checks']['aes_256_gcm_available']);
        Assert::same(true, $json['checks']['commercial_operation_party_table']);
        Assert::same(true, $json['checks']['factura_table']);
        Assert::same(true, $json['checks']['fact_rels_table']);
        Assert::same(true, $json['checks']['payment_transaction_table']);
        Assert::same(true, $json['checks']['payment_allocation_table']);
        Assert::same(true, $json['checks']['internal_api_request_table']);
        Assert::same(true, $json['checks']['internal_api_authenticator_present']);
        Assert::same(true, $json['checks']['internal_api_request_repository_present']);
        Assert::same(false, in_array('SIF_DB_DSN', $json['required_intranet_env'], true));
        Assert::same(false, in_array('SIF_DB_USER', $json['required_intranet_env'], true));
        Assert::same(false, in_array('SIF_DB_PASSWORD', $json['required_intranet_env'], true));
    }

    public function testPreflightFailsClosedWhenRequiredCryptoEnvIsMissingOrWeak(): void
    {
        TestDatabase::fresh();

        $result = ScriptRunner::run('scripts/preflight-novice-promotion.php', [
            'SIF_ENV' => 'test',
            'SIF_NOVICE_PROMO_WRAP_KEY_HEX' => str_repeat('b', 64),
            'SIF_NOVICE_PROMO_KEY_VERSION' => '',
            'SIF_NOVICE_PROMOTION_MANAGE_ROLES' => 'SECRETARIA',
            'SIF_INTERNAL_API_KEY_ID' => str_repeat('k', 81),
            'SIF_INTERNAL_API_SECRET' => 'weak',
            'SIF_INTERNAL_NOVICE_PROMOTION_SIGNED_PATH' => '',
        ]);

        Assert::same(1, $result['exit_code']);
        Assert::same('', $result['stderr']);

        $json = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        Assert::same(false, $json['ok']);
        Assert::same(false, $json['checks']['wrapping_key_version_configured']);
        Assert::same(false, $json['checks']['internal_api_key_id_valid']);
        Assert::same(false, $json['checks']['internal_api_secret_strong']);
        Assert::same(false, $json['checks']['novice_signed_path_configured']);
        Assert::same(true, in_array(
            'wrapping_key_version_configured',
            $json['failed'],
            true
        ));
        Assert::same(true, in_array('internal_api_key_id_valid', $json['failed'], true));
        Assert::same(true, in_array('internal_api_secret_strong', $json['failed'], true));
        Assert::same(true, in_array('novice_signed_path_configured', $json['failed'], true));
    }

    public function testPreflightDoesNotPrintSecretValues(): void
    {
        $source = $this->read('sif/scripts/preflight-novice-promotion.php');

        Assert::same(false, str_contains($source, "'wrapping_key_hex' => \$wrapKey"));
        Assert::same(false, str_contains($source, "'internal_api_secret' =>"));
        Assert::same(false, str_contains($source, "'password' =>"));
        Assert::stringContainsString("'wrapping_key_configured' =>", $source);
        Assert::stringContainsString("'internal_api_secret_configured' =>", $source);
    }

    private function read(string $relativePath): string
    {
        $path = dirname(__DIR__, 3) . '/' . $relativePath;
        $content = file_get_contents($path);
        if ($content === false) {
            Assert::fail('Could not read ' . $relativePath);
        }

        return $content;
    }
}
