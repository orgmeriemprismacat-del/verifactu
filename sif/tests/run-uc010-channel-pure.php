<?php
declare(strict_types=1);

// UC-010 canonical-channel checks. No application bootstrap, DB, HTTP or DDL.
// Synthetic token creation is local; no token is sent and no flag is enabled.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

// The PDO regression classes use Prisma\Sif repositories and TransactionRunner.
// This runner must load the real SIF namespace autoloader even without MySQL.
require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/Assert.php';
require __DIR__ . '/Integration/VersionPanelUiContractTest.php';
require __DIR__ . '/Unit/Uc010PersistenceAckTest.php';
require __DIR__ . '/Unit/Uc010EvidenceSnapshotGuardTest.php';
require __DIR__ . '/Unit/IncidentIntranetUrlTest.php';
require dirname(__DIR__, 2) . '/intranet/SifPanelLaunchToken.php';
require dirname(__DIR__, 2) . '/intranet/SifIncidentPanelRuntimeGate.php';

use Prisma\Sif\Tests\Integration\VersionPanelUiContractTest;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Unit\Uc010PersistenceAckTest;
use Prisma\Sif\Tests\Unit\Uc010EvidenceSnapshotGuardTest;
use Prisma\Sif\Tests\Unit\IncidentIntranetUrlTest;

$environment = [];
foreach (['SIF_ENV', 'SIF_INTRANET_INCIDENT_PANEL_ENABLED'] as $key) {
    $environment[$key] = getenv($key);
}
putenv('SIF_ENV=development');
putenv('SIF_INTRANET_INCIDENT_PANEL_ENABLED');

$secret = str_repeat('synthetic-uc010-', 3);
$url = 'https://pay-dev.prisma.cat/sif/versions/';
$path = '/sif/versions/';
$token = static fn (): SifPanelLaunchToken => new SifPanelLaunchToken($url, $path, 'synthetic-key', $secret);
$cases = [
    'canonical_ui_contract' => static function (): void {
        (new VersionPanelUiContractTest())->testIntranetLaunchIsAllowlistedForVersions();
    },
    'pure_runner_sif_autoload_contract' => static function (): void {
        (new VersionPanelUiContractTest())->testPureChannelRunnerBootstrapsRealSifRepositories();
    },
    'canonical_intranet_lint_contract' => static function (): void {
        (new VersionPanelUiContractTest())->testUc010WorkflowLintsCanonicalIntranetConsumer();
    },
    'panel_return_environment_contract' => static function (): void {
        (new VersionPanelUiContractTest())->testPanelReturnUsesExistingEnvironmentBoundIntranetOrigin();
    },
    'intranet_independent_root_domains_contract' => static function (): void {
        (new VersionPanelUiContractTest())->testIndependentIntranetHostsUseRootRelativeAssets();
    },
    'mutation_replay_ack_ui_contract' => static function (): void {
        (new VersionPanelUiContractTest())->testMutationRetriesRequireAnUnchangedPayloadAndOneActiveRequest();
    },
    'read_only_runtime_blockers_contract' => static function (): void {
        (new VersionPanelUiContractTest())->testRuntimeInspectorFailuresAreShownReadOnlyWithoutAuthorizingDDL();
    },
    'preflight_candidate_and_backup_binding' => static function (): void {
        (new VersionPanelUiContractTest())->testPreflightGoIsBoundToSelectedVersionAndBackupEvidence();
    },
    'backend_mutable_evidence_recheck' => static function (): void {
        (new VersionPanelUiContractTest())->testBackendRechecksMutableEvidenceWithinVersionTransactions();
    },
    'transaction_final_evidence_rechecks' => static function (): void {
        (new VersionPanelUiContractTest())->testRegistrationAndActivationRecheckPhysicalEvidenceAfterAudit();
    },
    'locked_backup_activation_contract' => static function (): void {
        (new VersionPanelUiContractTest())->testActivationUsesLockedBackupEvidenceAndRechecksItBeforeCommit();
    },
    'disabled_launcher_returns_503_before_session_bootstrap' => static function (): void {
        ob_start();
        try {
            require dirname(__DIR__, 2) . '/intranet/public/ajax/sif/sifPanelLaunch.php';
            $body = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
        Assert::same(503, http_response_code());
        $json = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        Assert::same(false, $json['ok']);
        Assert::same('UC008_PANEL_NOT_ENABLED', $json['error_code']);
        http_response_code(200);
    },
    'versions_signature_binds_path_actor_and_normalized_roles' => static function () use ($token, $secret, $url, $path): void {
        $launch = $token()->create(' synthetic-actor ', ['sif_admin', 'SIF_ADMIN', 'sif_read']);
        $fields = $launch['fields'];
        Assert::same($url, $launch['url']);
        Assert::same('synthetic-actor', $fields['actor_id']);
        Assert::same('SIF_ADMIN,SIF_READ', $fields['roles']);
        $canonical = implode("\n", ['SIF_PANEL_LAUNCH', 'POST', $path,
            $fields['timestamp'], $fields['request_id'], $fields['actor_id'], $fields['roles']]);
        Assert::same(hash_hmac('sha256', $canonical, $secret), $fields['signature']);
        Assert::notSame(hash_hmac('sha256', str_replace($path, '/sif/incidencies/', $canonical), $secret), $fields['signature']);
    },
    'tokens_have_unique_uuid_v4_request_ids' => static function () use ($token): void {
        $first = $token()->create('synthetic-actor', ['SIF_ADMIN'])['fields']['request_id'];
        $second = $token()->create('synthetic-actor', ['SIF_ADMIN'])['fields']['request_id'];
        Assert::matchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $first);
        Assert::notSame($first, $second);
    },
    'dev_rejects_production_host' => static function () use ($path, $secret): void {
        Assert::throws(RuntimeException::class, static fn () => new SifPanelLaunchToken(
            'https://pay.prisma.cat/sif/versions/', $path, 'synthetic-key', $secret));
    },
    'http_is_rejected' => static function () use ($path, $secret): void {
        Assert::throws(RuntimeException::class, static fn () => new SifPanelLaunchToken(
            'http://pay-dev.prisma.cat/sif/versions/', $path, 'synthetic-key', $secret));
    },
    'unsigned_url_components_are_rejected' => static function () use ($path, $secret, $url): void {
        foreach ([$url . '?next=other', $url . '#fragment',
            'https://user@pay-dev.prisma.cat/sif/versions/',
            'https://pay-dev.prisma.cat:444/sif/versions/'] as $invalidUrl) {
            Assert::throws(RuntimeException::class, static fn () => new SifPanelLaunchToken(
                $invalidUrl, $path, 'synthetic-key', $secret));
        }
    },
    'signed_path_mismatch_is_rejected' => static function () use ($url, $secret): void {
        Assert::throws(RuntimeException::class, static fn () => new SifPanelLaunchToken(
            $url, '/sif/incidencies/', 'synthetic-key', $secret));
    },
    'weak_secret_is_rejected' => static function () use ($url, $path): void {
        Assert::throws(RuntimeException::class, static fn () => new SifPanelLaunchToken(
            $url, $path, 'synthetic-key', 'short'));
    },
    'empty_actor_is_rejected' => static function () use ($token): void {
        Assert::throws(InvalidArgumentException::class, static fn () => $token()->create('', ['SIF_ADMIN']));
    },
    'empty_roles_are_rejected' => static function () use ($token): void {
        Assert::throws(InvalidArgumentException::class, static fn () => $token()->create('synthetic-actor', []));
    },
    'unknown_environment_is_rejected' => static function () use ($token): void {
        putenv('SIF_ENV=local');
        try {
            Assert::throws(RuntimeException::class, $token);
        } finally {
            putenv('SIF_ENV=development');
        }
    },
];
// Run the immutable runtime/private-declaration evidence checks without MySQL.
foreach ((new ReflectionClass(Uc010EvidenceSnapshotGuardTest::class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (str_starts_with($method->getName(), 'test')) {
        $cases['snapshot_guard_' . $method->getName()] = static function () use ($method): void {
            $method->invoke(new Uc010EvidenceSnapshotGuardTest());
        };
    }
}

// Register every pure PDO ACK regression in the existing no-DB channel gate.
foreach ((new ReflectionClass(Uc010PersistenceAckTest::class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (str_starts_with($method->getName(), 'test')) {
        $cases['pdo_ack_' . $method->getName()] = static function () use ($method): void {
            $method->invoke(new Uc010PersistenceAckTest());
        };
    }
}

// Test real resolver behavior for DEV/PRE under one HTTPS host.
foreach ((new ReflectionClass(IncidentIntranetUrlTest::class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (str_starts_with($method->getName(), 'test')) {
        $cases['intranet_url_' . $method->getName()] = static function () use ($method): void {
            $method->invoke(new IncidentIntranetUrlTest());
        };
    }
}

$passed = 0;
$failed = 0;
$lines = [];
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
try {
    foreach ($cases as $name => $case) {
        try {
            $case();
            $lines[] = '[PASS] ' . $name;
            $passed++;
        } catch (Throwable $exception) {
            $lines[] = '[FAIL] ' . $name . ': ' . $exception->getMessage();
            $failed++;
        }
    }
} finally {
    restore_error_handler();
    foreach ($environment as $key => $value) {
        putenv($value === false ? $key : $key . '=' . $value);
    }
}
echo implode(PHP_EOL, $lines) . PHP_EOL;
echo "UC-010 canonical channel: {$passed} passed, {$failed} failed; no DB/HTTP/DDL.\n";
exit($failed === 0 && $passed === count($cases) ? 0 : 1);
