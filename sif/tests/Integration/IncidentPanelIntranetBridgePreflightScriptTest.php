<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\ScriptRunner;

final class IncidentPanelIntranetBridgePreflightScriptTest
{
    public function testPreproductionBridgePreflightAcceptsOnlyPreproductionTargets(): void
    {
        $result = ScriptRunner::run(
            '../codi-drive/intranet-actual/preflight-sif-verifactu-bridge.php',
            $this->validPreproductionEnvironment()
        );

        Assert::same(0, $result['exit_code']);
        Assert::same('', $result['stderr']);

        $json = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        Assert::same(true, $json['ok']);
        Assert::same('uc-008-intranet-bridge-preflight', $json['scope']);
        Assert::same('preproduction', $json['environment']);
        Assert::same(true, $json['read_only']);
        Assert::same(false, $json['production_authorized']);
        Assert::same(true, $json['checks']['internal_client_contract']);
        Assert::same(true, $json['checks']['panel_launch_contract']);
        Assert::same(true, $json['checks']['same_origin_surface_contract']);
    }

    public function testPreproductionBridgePreflightRejectsProductionApiTarget(): void
    {
        $environment = $this->validPreproductionEnvironment();
        $environment['SIF_INTERNAL_INCIDENTS_URL'] = 'https://pay.prisma.cat/api/incidents/manage.php';

        $result = ScriptRunner::run(
            '../codi-drive/intranet-actual/preflight-sif-verifactu-bridge.php',
            $environment
        );

        Assert::same(1, $result['exit_code']);
        $json = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        Assert::same(false, $json['checks']['internal_client_contract']);
    }

    public function testPreproductionBridgePreflightRejectsProductionPanelTarget(): void
    {
        $environment = $this->validPreproductionEnvironment();
        $environment['SIF_PANEL_INCIDENTS_URL'] = 'https://pay.prisma.cat/sif/incidencies/';

        $result = ScriptRunner::run(
            '../codi-drive/intranet-actual/preflight-sif-verifactu-bridge.php',
            $environment
        );

        Assert::same(1, $result['exit_code']);
        $json = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        Assert::same(false, $json['checks']['panel_launch_contract']);
    }

    public function testBridgePreflightRejectsMismatchedSignedPathAndWeakSecrets(): void
    {
        $environment = $this->validPreproductionEnvironment();
        $environment['SIF_INTERNAL_INCIDENT_SIGNED_PATH'] = '/api/incidents/other.php';
        $environment['SIF_INTERNAL_API_SECRET'] = 'short';
        $environment['SIF_PANEL_LAUNCH_SECRET'] = 'short';

        $result = ScriptRunner::run(
            '../codi-drive/intranet-actual/preflight-sif-verifactu-bridge.php',
            $environment
        );

        Assert::same(1, $result['exit_code']);
        $json = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        Assert::same(false, $json['checks']['internal_signed_path_exact']);
        Assert::same(false, $json['checks']['internal_secret_strong']);
        Assert::same(false, $json['checks']['panel_secret_strong']);
    }

    public function testBridgePreflightSourceIsReadOnlyAndDoesNotExposeSecrets(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 3) . '/codi-drive/intranet-actual/preflight-sif-verifactu-bridge.php'
        );
        if ($source === false) {
            Assert::fail('Could not read UC-008 intranet bridge preflight');
        }

        Assert::stringContainsString('uc-008-intranet-bridge-preflight', $source);
        Assert::stringContainsString('internal_client_contract', $source);
        Assert::stringContainsString('panel_launch_contract', $source);
        Assert::stringContainsString('same_origin_surface_contract', $source);

        foreach ([
            'curl_init(',
            '->request(',
            'INSERT INTO',
            'UPDATE ',
            'DELETE FROM',
            "'secret' =>",
            "'signature' =>",
        ] as $forbidden) {
            if (str_contains($source, $forbidden)) {
                Assert::fail('Bridge preflight must remain read-only and secret-free: ' . $forbidden);
            }
        }
    }

    private function validPreproductionEnvironment(): array
    {
        return [
            'SIF_ENV' => 'preproduction',
            'SIF_INTERNAL_INCIDENTS_URL' => 'https://pay-pre.prisma.cat/api/incidents/manage.php',
            'SIF_INTERNAL_INCIDENT_SIGNED_PATH' => '/api/incidents/manage.php',
            'SIF_INTERNAL_API_KEY_ID' => 'internal-pre-key',
            'SIF_INTERNAL_API_SECRET' => str_repeat('a', 40),
            'SIF_PANEL_INCIDENTS_URL' => 'https://pay-pre.prisma.cat/sif/incidencies/',
            'SIF_PANEL_INCIDENTS_PATH' => '/sif/incidencies/',
            'SIF_PANEL_LAUNCH_KEY_ID' => 'panel-pre-key',
            'SIF_PANEL_LAUNCH_SECRET' => str_repeat('b', 40),
        ];
    }
}
