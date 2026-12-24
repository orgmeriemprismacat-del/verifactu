<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class VersionPanelUiContractTest
{
    public function testPanelDoesNotAcceptEditableRuntimeHashes(): void
    {
        $index = $this->read('public/sif/versions/index.php');
        $app = $this->read('public/sif/versions/app.js');

        Assert::stringContainsString('Registrar candidata des del runtime actual', $index);
        Assert::stringContainsString('Els hashes no són editables', $index);
        Assert::stringContainsString("action: 'register_current'", $app);
        Assert::stringContainsString("['Git manifest', manifest.git_revision", $app);

        foreach (['name="git_revision"', 'name="artifact_hash"', 'name="config_hash"', 'name="database_version"'] as $forbidden) {
            if (str_contains($index, $forbidden)) {
                Assert::fail('Runtime evidence must not be editable from the browser: ' . $forbidden);
            }
        }
    }

    public function testPanelHasExplicitDeclarationPreflightAndActivationSteps(): void
    {
        $index = $this->read('public/sif/versions/index.php');
        $app = $this->read('public/sif/versions/app.js');
        $actions = $this->read('public/sif/versions/actions.php');

        foreach (['declaration-form', 'preflight-form', 'activate-form'] as $id) {
            Assert::stringContainsString($id, $index);
        }
        foreach (['attach_declaration', 'preflight', 'activate'] as $action) {
            Assert::stringContainsString($action, $app);
            Assert::stringContainsString($action, $actions);
        }
        Assert::stringContainsString('X-CSRF-Token', $app);
        Assert::stringContainsString('assertCsrf', $actions);
        Assert::stringContainsString("Cache-Control: private, no-store", $actions);
        Assert::stringContainsString("header('Allow: POST')", $actions);
        Assert::stringContainsString('$exception instanceof SifException', $actions);
        Assert::stringContainsString('Internal SIF version governance error', $actions);
        Assert::stringContainsString('window.confirm', $app);
        Assert::stringContainsString('dataset.operationId', $app);
    }

    public function testTechnicalPreflightRequiresPanelSecurityAndExternalStorage(): void
    {
        $script = $this->read('scripts/preflight-version-governance.php');

        Assert::stringContainsString('panel_launch_key_id_configured', $script);
        Assert::stringContainsString('panel_launch_secret_configured', $script);
        Assert::stringContainsString('version_session_ttl_valid', $script);
        Assert::stringContainsString("declarationRootConfig === ''", $script);
        Assert::stringContainsString('outsideRelease', $script);
        Assert::stringContainsString("'production_authorized' => false", $script);
    }

    public function testEvidenceCliIsReadOnlyAndProductionGuarded(): void
    {
        $script = $this->read('scripts/verify-version-governance-evidence.php');
        $verifier = $this->read('src/Service/SifVersionEvidenceVerifier.php');

        Assert::stringContainsString('SIF_UC010_EVIDENCE_ALLOW_PRODUCTION', $script);
        Assert::stringContainsString("'production_authorized' => false", $script);
        Assert::stringContainsString("'production_authorized' => false", $verifier);
        Assert::stringContainsString("SELECT COUNT(*) FROM sif_version WHERE STATUS = 'ACTIVE'", $verifier);

        foreach (['INSERT INTO', 'UPDATE sif_version', 'DELETE FROM'] as $forbidden) {
            if (str_contains($verifier, $forbidden)) {
                Assert::fail('UC-010 evidence verifier must remain read-only: ' . $forbidden);
            }
        }
    }

    public function testPreproductionVerifierIsReadOnlyAndEnvironmentGuarded(): void
    {
        $script = $this->read('scripts/verify-version-governance-preproduction.php');

        Assert::stringContainsString("'uc-010-preproduction-verification-read-only'", $script);
        Assert::stringContainsString("['test', 'preproduction']", $script);
        Assert::stringContainsString("'production_authorized' => false", $script);
        Assert::stringContainsString('preflight-version-governance.php', $script);
        Assert::stringContainsString('verify-version-governance-evidence.php', $script);
        Assert::stringContainsString('e2e-version-panel.php', $script);
        Assert::stringContainsString('panel_e2e_ok', $script);
        Assert::stringContainsString('uuid_version_valid', $script);

        foreach (['INSERT INTO', 'UPDATE sif_version', 'DELETE FROM sif_version'] as $forbidden) {
            if (str_contains($script, $forbidden)) {
                Assert::fail('UC-010 preproduction verifier must remain read-only: ' . $forbidden);
            }
        }
    }

    public function testVersionPanelE2eIsStrictlyReadOnly(): void
    {
        $script = $this->read('scripts/e2e-version-panel.php');

        Assert::stringContainsString("'uc-010-version-panel-e2e-read-only'", $script);
        Assert::stringContainsString("['test', 'preproduction']", $script);
        Assert::stringContainsString("'production_authorized' => false", $script);
        Assert::stringContainsString("['action' => 'runtime']", $script);
        Assert::stringContainsString("'action' => 'list'", $script);
        Assert::stringContainsString("['action' => 'logout']", $script);
        Assert::stringContainsString('session_invalid_after_logout', $script);
        Assert::stringContainsString('panel_expected_host_configured', $script);
        Assert::stringContainsString('panel_host_matches_expected', $script);
        Assert::stringContainsString('panel_host_not_production', $script);

        foreach (['register_current', 'attach_declaration', "'action' => 'activate'"] as $forbidden) {
            if (str_contains($script, $forbidden)) {
                Assert::fail('UC-010 panel E2E must remain read-only: ' . $forbidden);
            }
        }
    }

    public function testControlledPreproductionE2eHasExplicitTargetMutationGuards(): void
    {
        $script = $this->read('scripts/e2e-version-governance-preproduction.php');

        Assert::stringContainsString("'uc-010-version-governance-e2e-controlled'", $script);
        Assert::stringContainsString("['test', 'preproduction']", $script);
        Assert::stringContainsString("in_array('--execute', \$args, true)", $script);
        Assert::stringContainsString('SIF_UC010_E2E_MUTATION_ENABLED', $script);
        Assert::stringContainsString('SIF_UC010_E2E_EXPECTED_DB', $script);
        Assert::stringContainsString('SIF_UC010_E2E_PRODUCTION_DB', $script);
        Assert::stringContainsString('SELECT DATABASE()', $script);
        Assert::stringContainsString('database_matches_expected', $script);
        Assert::stringContainsString('production_database_configured', $script);
        Assert::stringContainsString('expected_database_not_production', $script);
        Assert::stringContainsString('database_not_production', $script);
        Assert::stringContainsString('test_database_name_safe', $script);
        Assert::stringContainsString("'production_authorized' => false", $script);
        Assert::stringContainsString("'dry-run'", $script);
        Assert::stringContainsString('activation_replay_reused', $script);
        Assert::stringContainsString('SifVersionEvidenceVerifier', $script);
    }

    public function testIntranetLaunchIsAllowlistedForVersions(): void
    {
        // Canonical consumer, never the frozen codi-drive comparison snapshot.
        $page = $this->read('../intranet/sif-verifactu.php');
        $js = $this->read('../intranet/js/sif-verifactu.js');
        $launcher = $this->read('../intranet/app/ajax/sif/sifPanelLaunch.php');

        Assert::stringContainsString('SifIncidentPanelRuntimeGate::allowRequest', $page);
        Assert::stringContainsString('SifIncidentPanelRuntimeGate::allowRequest', $launcher);
        Assert::stringContainsString('sif-open-versions', $page);
        Assert::stringContainsString("launchPanel('versions')", $js);
        Assert::stringContainsString("['incidents', 'versions']", $launcher);
        Assert::stringContainsString("SIF_PANEL_VERSIONS_URL", $launcher);
        Assert::stringContainsString("SIF_PANEL_VERSIONS_PATH", $launcher);
        Assert::stringContainsString('SIF versions panel URL is not configured', $launcher);
        Assert::stringContainsString("pay(?:-(?:dev|test|pre))?", $this->read('../intranet/SifPanelLaunchToken.php'));
    }

    public function testPanelReturnUsesExistingEnvironmentBoundIntranetOrigin(): void
    {
        $index = $this->read('public/sif/versions/index.php');
        $app = $this->read('public/sif/versions/app.js');

        Assert::stringContainsString('IncidentIntranetUrl::forEnvironment(', $index);
        Assert::stringContainsString('data-intranet-base=', $index);
        Assert::stringContainsString('$returnToIntranetUrl', $index);
        Assert::stringContainsString("intranetBaseUrl + '/sif-verifactu.php'", $app);
        Assert::stringContainsString('getRandomValues', $app);
        if (str_contains($app, 'Math.random')
            || str_contains($app, 'https://intranet.prisma.cat/sif-verifactu.php')
            || str_contains($index, 'href="https://intranet.prisma.cat/sif-verifactu.php"')
        ) {
            Assert::fail('Unsafe fallback or hardcoded production intranet return');
        }
    }

    public function testMutationRetriesRequireAnUnchangedPayloadAndOneActiveRequest(): void
    {
        $app = $this->read('public/sif/versions/app.js');
        Assert::stringContainsString('pendingPayloads.get(form)', $app);
        Assert::stringContainsString('pendingPayloads.set(form, encoded)', $app);
        Assert::stringContainsString('activeMutations.has(form)', $app);
        Assert::stringContainsString('clearOperationId(form)', $app);
        Assert::stringContainsString('assertSamePayload(form, buildPayload())', $app);
        Assert::stringContainsString('if (request !== detailRequest) return', $app);
        Assert::stringContainsString('Object.values(p.checks).every(value => value === true)', $app);
        Assert::stringContainsString('assertMutationAck(await call(payload), payload)', $app);
        Assert::stringContainsString('confirmedWithoutRefresh.add(form)', $app);
    }

    public function testRuntimeInspectorFailuresAreShownReadOnlyWithoutAuthorizingDDL(): void
    {
        $app = $this->read('public/sif/versions/app.js');
        Assert::stringContainsString('migrationIssues', $app);
        Assert::stringContainsString("key.startsWith('uc010_')", $app);
        Assert::stringContainsString('Versió BD requerida pel codi', $app);
        Assert::stringContainsString('Esquema físic verificat', $app);
        Assert::stringContainsString('No disponible', $app);
        if (str_contains($app, 'DROP TRIGGER') || str_contains($app, 'MigrationRunner::migrate')) {
            Assert::fail('UC-010 panel is read-only regarding schema migration');
        }
    }

    public function testReadResponsesMustBeFreshBeforeUnlockingConfirmedMutation(): void
    {
        $app = $this->read('public/sif/versions/app.js');
        Assert::stringContainsString('let refreshRequest = 0', $app);
        Assert::stringContainsString('freshRuntime !== true || freshList !== true', $app);
        Assert::stringContainsString('generation !== refreshRequest', $app);
        Assert::stringContainsString('return loadDetail(version)', $app);
        Assert::stringContainsString("!Array.isArray(response.versions)", $app);
        Assert::stringContainsString("!Array.isArray(response.activations)", $app);
    }

    public function testPreflightGoIsBoundToSelectedVersionAndBackupEvidence(): void
    {
        $app = $this->read('public/sif/versions/app.js');
        Assert::stringContainsString('requestedBackup', $app);
        Assert::stringContainsString('identity(p.version.UUID_VERSION) === identity(version)', $app);
        Assert::stringContainsString('identity(p.declaration.UUID_VERSION) === identity(version)', $app);
        Assert::stringContainsString('identity(p.backup.UUID_EVIDENCE) === identity(requestedBackup)', $app);
        Assert::stringContainsString("p.runtime.complete === true", $app);
        Assert::stringContainsString("p.runtime.schema_verified === true", $app);
    }

    public function testBackendRechecksMutableEvidenceWithinVersionTransactions(): void
    {
        $source = $this->read('src/Service/SifVersionService.php');
        $registerAt = strpos($source, 'public function registerCurrentRuntime(');
        $declarationAt = strpos($source, 'public function attachDeclaration(');
        $preflightAt = strpos($source, 'public function preflight(');
        Assert::same(true, is_int($registerAt) && is_int($declarationAt)
            && is_int($preflightAt) && $registerAt < $declarationAt && $declarationAt < $preflightAt);

        $register = substr($source, $registerAt, $declarationAt - $registerAt);
        $declaration = substr($source, $declarationAt, $preflightAt - $declarationAt);
        $committedReplay = strpos($register, '$committedReplay = $this->versions->findByIdempotencyKey(');
        $runtimeCheck = strpos($register, '$snapshotGuard->assertRuntimeUnchanged(');
        $runtimeInsert = strpos($register, '$this->versions->registerCandidate($db, [');
        Assert::same(true, is_int($committedReplay) && is_int($runtimeCheck)
            && is_int($runtimeInsert) && $committedReplay < $runtimeCheck
            && $runtimeCheck < $runtimeInsert);
        Assert::stringContainsString('$this->runtimeInspector->inspect($db, $this->config)', $register);

        $declarationCheck = strpos($declaration, '$snapshotGuard->assertDeclarationUnchanged(');
        $declarationInsert = strpos($declaration, '$this->declarations->appendApproved($db, [');
        $lastCheck = strrpos($declaration, '$snapshotGuard->assertDeclarationUnchanged(');
        Assert::same(true, is_int($declarationCheck) && is_int($declarationInsert)
            && is_int($lastCheck) && $declarationCheck < $declarationInsert
            && $declarationInsert < $lastCheck);
        Assert::stringContainsString('$this->inspectDeclarationFile($storageKey)', $declaration);
    }


    public function testRegistrationAndActivationRecheckPhysicalEvidenceAfterAudit(): void
    {
        $service = $this->read('src/Service/SifVersionService.php');
        $register = substr(
            $service,
            strpos($service, 'public function registerCurrentRuntime('),
            strpos($service, 'public function attachDeclaration(') - strpos($service, 'public function registerCurrentRuntime(')
        );
        $activation = substr(
            $service,
            strpos($service, 'public function activate('),
            strpos($service, 'private function buildPreflight(') - strpos($service, 'public function activate(')
        );

        $registerInsert = strpos($register, '$this->versions->registerCandidate($db, [');
        $registerFirstGuard = strpos($register, '$snapshotGuard->assertRuntimeUnchanged(');
        $registerFinalGuard = strrpos($register, '$snapshotGuard->assertRuntimeUnchanged(');
        Assert::same(true, is_int($registerInsert) && is_int($registerFirstGuard)
            && is_int($registerFinalGuard) && $registerFirstGuard < $registerInsert
            && $registerInsert < $registerFinalGuard);

        $activationWrite = strpos($activation, '$this->versions->activate($db, $uuidVersion)');
        $approvalHashGuard = strpos($activation, '$snapshotGuard->assertApprovedDeclarationHash(');
        $audit = strpos($activation, "'VERSION_ACTIVATED'");
        $finalRuntime = strrpos($activation, '$snapshotGuard->assertRuntimeUnchanged(');
        $finalDocument = strrpos($activation, '$snapshotGuard->assertDeclarationUnchanged(');
        Assert::same(true, is_int($activationWrite) && is_int($approvalHashGuard)
            && is_int($audit) && is_int($finalRuntime) && is_int($finalDocument)
            && $approvalHashGuard < $activationWrite && $activationWrite < $audit
            && $audit < $finalRuntime && $audit < $finalDocument);
        Assert::stringContainsString('$this->runtimeInspector->inspect($db, $this->config)', $activation);
        Assert::stringContainsString('$this->inspectDeclarationFile(', $activation);
    }


    public function testActivationUsesLockedBackupEvidenceAndRechecksItBeforeCommit(): void
    {
        $service = $this->read('src/Service/SifVersionService.php');
        $repo = $this->read('src/Repository/BackupRestoreEvidenceRepository.php');
        $guard = $this->read('src/Service/Uc010EvidenceSnapshotGuard.php');
        $start = strpos($service, 'public function activate(');
        $end = strpos($service, 'private function buildPreflight(');
        Assert::same(true, is_int($start) && is_int($end) && $start < $end);
        $activation = substr($service, $start, $end - $start);

        $firstLock = strpos($activation, '$lockedBackup = $this->backupEvidence->findByUuid($db, $backupUuid, true)');
        $write = strpos($activation, '$this->versions->activate($db, $uuidVersion)');
        $finalLock = strpos($activation, '$finalBackup = $this->backupEvidence->findByUuid($db, $backupUuid, true)');
        $audit = strpos($activation, "'VERSION_ACTIVATED'");
        Assert::same(true, is_int($firstLock) && is_int($write)
            && is_int($finalLock) && is_int($audit)
            && $firstLock < $write && $audit < $finalLock);
        Assert::stringContainsString('if ($forUpdate)', $repo);
        Assert::stringContainsString('FOR UPDATE', $repo);
        Assert::stringContainsString('assertBackupUnchanged(', $guard);
        Assert::stringContainsString('assertBackupUnchanged(', $activation);
        Assert::stringContainsString('isAcceptable(', $activation);
    }


    public function testPureChannelRunnerBootstrapsRealSifRepositories(): void
    {
        $runner = $this->read('tests/run-uc010-channel-pure.php');
        Assert::stringContainsString(
            "require dirname(__DIR__) . '/src/autoload.php';", $runner
        );
        Assert::stringContainsString('new Uc010PersistenceAckTest()', $runner);
        Assert::stringContainsString('new Uc010EvidenceSnapshotGuardTest()', $runner);
    }


    public function testUc010WorkflowLintsCanonicalIntranetConsumer(): void
    {
        $workflow = $this->read('../.github/workflows/uc010-sif-checks.yml');
        foreach ([
            'php -l intranet/app/SifPanelLaunchToken.php',
            'php -l intranet/app/SifIncidentPanelRuntimeGate.php',
            'php -l intranet/app/ajax/sif/sifPanelLaunch.php',
            'php -l intranet/app/pages/sif-verifactu.php',
            'node --check intranet/public/js/sif-verifactu.js',
            'php intranet/tests/test-dev-pre-domain-session-asset-contract.php',
        ] as $command) {
            Assert::stringContainsString($command, $workflow);
        }
    }

    public function testIndependentIntranetHostsUseRootRelativeAssets(): void
    {
        $config = $this->read('config/sif.php');
        $resolver = $this->read('src/Http/IncidentIntranetUrl.php');
        $gateway = $this->read('../intranet/public/sif-verifactu.php');
        $page = $this->read('../intranet/app/pages/sif-verifactu.php');
        $script = $this->read('../intranet/public/js/sif-verifactu.js');
        $htaccess = $this->read('../intranet/public/.htaccess');
        $versions = $this->read('public/sif/versions/app.js');
        $incidents = $this->read('public/sif/incidencies/app.js');

        Assert::stringContainsString("'development', 'dev' => 'https://intranet-dev.prisma.cat'", $config);
        Assert::stringContainsString("'preproduction' => 'https://intranet-pre.prisma.cat'", $config);
        Assert::stringContainsString("'development', 'dev' => ['intranet-dev.prisma.cat', '']", $resolver);
        Assert::stringContainsString("'preproduction' => ['intranet-pre.prisma.cat', '']", $resolver);
        Assert::stringContainsString('in_array($path, $allowedPaths, true)', $resolver);
        Assert::stringContainsString('IntranetPublicBoundary::enforce(__FILE__);', $gateway);
        Assert::stringContainsString('/app/pages/sif-verifactu.php', $gateway);
        Assert::stringContainsString('RewriteBase /', $htaccess);

        foreach ([
            '/css/general.min.css', '/assets/css/general_v5.min.css',
            '/css/sif-verifactu.css', '/js/general_v5.js',
            '/js/sif-verifactu.js', './sif-registres-aeat.php',
        ] as $asset) {
            Assert::stringContainsString($asset, $page);
        }
        Assert::stringContainsString("'/ajax/sif/sifPanelLaunch.php'", $script);
        Assert::stringContainsString("'/ajax/sif/sifIncidents.php'", $script);
        Assert::stringContainsString("intranetBaseUrl + '/sif-verifactu.php'", $versions);
        Assert::stringContainsString('intranetUrl(', $incidents);
        foreach (['/intranet-dev/', '/intranet-pre/'] as $legacyPrefix) {
            if (str_contains($page, $legacyPrefix) || str_contains($script, $legacyPrefix)) {
                Assert::fail('Intranet page or AJAX contains an obsolete shared-host prefix');
            }
        }
    }

    private function read(string $relativePath): string
    {
        $path = dirname(__DIR__, 2) . '/' . $relativePath;
        $source = file_get_contents($path);
        if ($source === false) {
            Assert::fail('Could not read UC-010 source: ' . $relativePath);
        }
        return $source;
    }
}
