<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class IncidentPanelUiContractTest
{
    public function testListAndDetailExposeRequiredReadSurface(): void
    {
        $index = $this->read('public/sif/incidencies/index.php');
        $app = $this->read('public/sif/incidencies/app.js');

        foreach (['filter-status', 'filter-severity', 'filter-type', 'filter-assignee'] as $filter) {
            Assert::stringContainsString($filter, $index);
        }

        Assert::stringContainsString("action: 'list'", $app);
        Assert::stringContainsString("assignee_id: document.getElementById('filter-assignee')", $app);
        Assert::stringContainsString("action: 'view'", $app);
        Assert::stringContainsString('RESOURCE_TYPE', $app);
        Assert::stringContainsString('RESOURCE_ID', $app);
        Assert::stringContainsString('CORRELATION_ID', $app);
        Assert::stringContainsString('CLOSURE_CRITERIA', $app);
        Assert::stringContainsString('RESOLUTION_NOTES', $app);
    }

    public function testTimelineIsRenderedFromAppendOnlyActionHistory(): void
    {
        $app = $this->read('public/sif/incidencies/app.js');
        $repository = $this->read('src/Repository/IncidentActionRepository.php');

        Assert::stringContainsString('EVIDENCE_JSON', $app);
        Assert::stringContainsString('ACTION_TYPE', $app);
        Assert::stringContainsString('CREATED_AT', $app);
        Assert::stringContainsString('ORDER BY CREATED_AT ASC, ID ASC', $repository);
        Assert::stringContainsString('INSERT INTO sif_incident_action', $repository);

        foreach (['UPDATE sif_incident_action', 'DELETE FROM sif_incident_action'] as $mutation) {
            if (str_contains($repository, $mutation)) {
                Assert::fail('Incident action history must remain append-only: ' . $mutation);
            }
        }
    }

    public function testResolvedRequiresEvidenceInUiAndBackend(): void
    {
        $app = $this->read('public/sif/incidencies/app.js');
        $service = $this->read('src/Service/IncidentLifecycleService.php');

        Assert::stringContainsString("action === 'resolve' && !evidenceRef", $app);
        Assert::stringContainsString('RESOLVED exigeix evidència de verificació', $app);
        Assert::stringContainsString('$targetStatus === \'RESOLVED\'', $service);
        Assert::stringContainsString('Resolution evidence is required', $service);
    }

    public function testDismissRequiresClosureJustificationAndUiShowsResolution(): void
    {
        $index = $this->read('public/sif/incidencies/index.php');
        $app = $this->read('public/sif/incidencies/app.js');
        $service = $this->read('src/Service/IncidentLifecycleService.php');

        Assert::stringContainsString('value="dismiss">DISMISSED', $index);
        Assert::stringContainsString('name="closure_criteria" required', $index);
        Assert::stringContainsString('name="resolution_notes" required', $index);
        Assert::stringContainsString('Criteri tancament', $app);
        Assert::stringContainsString('Resolució', $app);
        Assert::stringContainsString("return \$this->close(\$actor, \$incidentId, \$payload, 'DISMISSED', 'DISMISS');", $service);
    }

    public function testRepairLinksTargetExistingIntranetSurfaces(): void
    {
        $index = $this->read('public/sif/incidencies/index.php');
        $app = $this->read('public/sif/incidencies/app.js');
        $invoiceJs = $this->read('../codi-drive/intranet-actual/js/alumnes-factura.js');
        $aeatJs = $this->read('../codi-drive/intranet-actual/js/sif-registres-aeat.js');

        Assert::stringContainsString('repair-links', $index);
        Assert::stringContainsString('alumnes-factura.php?uuid_factura=', $app);
        Assert::stringContainsString('sif-registres-aeat.php?queue_id=', $app);
        Assert::stringContainsString("RESOURCE_TYPE || '').toUpperCase()", $app);
        Assert::stringContainsString("resourceType === 'FISCAL_QUEUE'", $app);
        Assert::stringContainsString('noopener noreferrer', $app);

        Assert::stringContainsString("get('uuid_factura')", $invoiceJs);
        Assert::stringContainsString('window.uc007SifSearch({', $invoiceJs);
        Assert::stringContainsString('uuid: decodeURIComponent(hashUrl)', $invoiceJs);
        Assert::stringContainsString("get('queue_id')", $aeatJs);
        Assert::stringContainsString('loadDetail(Number(deepQueueId))', $aeatJs);

        foreach ([$invoiceJs, $aeatJs] as $target) {
            foreach (["action: 'resolve'", "action: 'dismiss'", "action: 'assign'"] as $forbidden) {
                if (str_contains($target, $forbidden)) {
                    Assert::fail('Repair deep-link target must not auto-run incident mutation: ' . $forbidden);
                }
            }
        }
    }

    public function testPanelUsesConfiguredIntranetBaseForReturnAndRepairLinks(): void
    {
        $index = $this->read('public/sif/incidencies/index.php');
        $app = $this->read('public/sif/incidencies/app.js');
        $config = $this->read('config/sif.php');

        Assert::stringContainsString('data-intranet-base=', $index);
        Assert::stringContainsString('intranet_base_url', $index);
        Assert::stringContainsString('SIF_INTRANET_BASE_URL', $config);
        Assert::stringContainsString('SIF_PANEL_SESSION_MAX_AGE', $config);
        Assert::stringContainsString('incident_session_ttl_seconds', $index);
        Assert::stringContainsString("'preproduction' => 'https://intranet-pre.prisma.cat'", $config);
        Assert::stringContainsString("'preproduction' => 'intranet-pre.prisma.cat'", $index);
        Assert::stringContainsString("'test' => 'intranet-test.prisma.cat'", $index);
        Assert::stringContainsString("'development', 'dev' => 'intranet-dev.prisma.cat'", $index);
        Assert::stringContainsString("'preproduction' => 'intranet-pre.prisma.cat'", $index);
        Assert::stringContainsString('intranetUrl(\'/alumnes-factura.php?uuid_factura=\'', $app);
        Assert::stringContainsString('intranetUrl(\'/sif-registres-aeat.php?queue_id=\'', $app);
        Assert::stringContainsString("intranetUrl('/sif-verifactu.php')", $app);

        foreach ([$index, $app] as $source) {
            if (str_contains($source, 'https://intranet.prisma.cat/')) {
                Assert::fail('SIF incident panel must not hard-code production intranet URLs.');
            }
        }
    }

    public function testIncidentRuntimeDefaultsFailClosedAndUseConfiguredQueryCap(): void
    {
        $config = $this->read('config/sif.php');

        Assert::stringContainsString(
            "'max_results' => (int) (getenv('SIF_INCIDENT_QUERY_MAX_RESULTS') ?: 100)",
            $config
        );
        Assert::stringContainsString("default => ''", $config);

        if (str_contains(
            $config,
            "default => 'https://intranet-test.prisma.cat'"
        )) {
            Assert::fail('Unknown/local SIF environment must not receive a remote intranet fallback.');
        }
    }

    public function testLifecycleMutationsSurfaceBackendErrorsToTheOperator(): void
    {
        $app = $this->read('public/sif/incidencies/app.js');

        Assert::stringContainsString('async function runMutation(', $app);
        Assert::stringContainsString("showAlert(error instanceof Error ? error.message : 'Operació SIF fallida.')", $app);
        Assert::stringContainsString("await runMutation(", $app);
        Assert::stringContainsString("'Assignació registrada.'", $app);
        Assert::stringContainsString("'Expedient tancat.'", $app);
        Assert::stringContainsString("'Incidència reoberta.'", $app);
    }

    public function testPanelHasNoBulkRetryAction(): void
    {
        $index = strtolower($this->read('public/sif/incidencies/index.php'));
        $app = strtolower($this->read('public/sif/incidencies/app.js'));

        foreach (['retry all', 'reintentar tot', 'reintenta-ho tot'] as $forbidden) {
            if (str_contains($index, $forbidden) || str_contains($app, $forbidden)) {
                Assert::fail('Incident panel must not expose bulk retry: ' . $forbidden);
            }
        }
    }

    private function read(string $relativePath): string
    {
        $path = dirname(__DIR__, 2) . '/' . $relativePath;
        $source = file_get_contents($path);
        if ($source === false) {
            Assert::fail('Could not read SIF source: ' . $relativePath);
        }

        return $source;
    }
}
