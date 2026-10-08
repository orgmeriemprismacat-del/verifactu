<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class AeatIntranetUiContractTest
{
    public function testPanelUsesAuthenticatedServerSideBoundaryAndCsrfForReconciliation(): void
    {
        $root = dirname(__DIR__, 3);
        $page = $this->read($root . '/codi-drive/intranet-actual/sif-registres-aeat.php');
        $js = $this->read($root . '/codi-drive/intranet-actual/js/sif-registres-aeat.js');
        $generalJs = $this->read($root . '/codi-drive/intranet-actual/js/general_v5.js');
        $bridge = $this->read($root . '/codi-drive/intranet-actual/ajax/sif/sifAeat.php');
        $client = $this->read($root . '/codi-drive/intranet-actual/SifInternalAeatClient.php');
        $api = $this->read($root . '/sif/public/api/aeat/operations.php');
        $config = $this->read($root . '/sif/config/sif.php');

        Assert::stringContainsString("getenv('SIF_AEAT_READ_ROLES')", $page);
        Assert::stringContainsString('array_intersect($sessionRoles, $aeatReadRoles)', $page);
        Assert::stringContainsString('http_response_code(403)', $page);
        Assert::stringContainsString('sif_aeat_csrf', $page);
        Assert::stringContainsString('random_bytes(32)', $page);
        Assert::stringContainsString('sif-registres-aeat.js', $page);
        Assert::stringContainsString(
            'sha512-v2CJ7UaYy4JwqLDIrZUI/4hqeoQieOmAZNXBeQyjo21dadnwR+8ZaIJVT8EE2iyI61OV8e6M8PP2/4hpQINQ/g==',
            $page
        );
        if (str_contains($page, 'kit.fontawesome.com')) {
            Assert::fail('UC-009 fiscal panel must not load the dynamic Font Awesome kit.');
        }
        Assert::stringContainsString('Control de remissió AEAT', $page);

        Assert::stringContainsString("const endpoint = '/ajax/sif/sifAeat.php';", $js);
        Assert::stringContainsString("method: 'POST'", $js);
        foreach ([
            "action: 'summary'",
            "action: 'list'",
            "action: 'detail'",
            "action: 'preflight'",
            "action: 'reconcile'",
            "action: 'reconcile_evidence'"
        ] as $action) {
            Assert::stringContainsString($action, $js);
        }
        Assert::stringContainsString('csrf_token: csrf', $js);
        Assert::stringContainsString('Conciliar resultat guardat', $js);
        Assert::stringContainsString('Validar evidència i conciliar', $js);
        Assert::stringContainsString('EVIDENCE_RECONCILABLE', $js);
        Assert::stringContainsString(
            'const canReconcile = response.capabilities?.reconcile === true;',
            $js
        );
        Assert::stringContainsString("get('queue_id')", $js);
        Assert::stringContainsString('loadDetail(Number(deepQueueId))', $js);

        Assert::stringContainsString("REQUEST_METHOD", $bridge);
        Assert::stringContainsString("!== 'POST'", $bridge);
        Assert::stringContainsString('comprovarSessio.php', $bridge);
        Assert::stringContainsString('hash_equals', $bridge);
        Assert::stringContainsString('SifInternalAeatClient', $bridge);
        Assert::stringContainsString(
            "in_array(\$action, ['reconcile', 'reconcile_evidence'], true)",
            $bridge
        );
        Assert::stringContainsString('Cache-Control: private, no-store', $bridge);

        Assert::stringContainsString("hash_hmac('sha256'", $client);
        Assert::stringContainsString('X-SIF-Signature', $client);
        Assert::stringContainsString('X-SIF-Request-Id', $client);
        Assert::stringContainsString('SIF AEAT internal API requires HTTPS', $client);
        Assert::stringContainsString('CURLOPT_FOLLOWLOCATION => false', $client);

        Assert::stringContainsString('InternalApiAuthenticator', $api);
        Assert::stringContainsString("['aeat']['read_roles']", $api);
        Assert::stringContainsString("['aeat']['reconcile_roles']", $api);
        Assert::stringContainsString('AeatReviewReconciliationService', $api);
        Assert::stringContainsString('AeatEvidenceReconciliationService', $api);
        Assert::stringContainsString('$hasReadRole', $api);
        Assert::stringContainsString('$hasReconcileRole', $api);
        Assert::stringContainsString('$canReconcile = $hasReadRole && $hasReconcileRole;', $api);
        Assert::stringContainsString("'reconcile' => $canReconcile", $api);
        Assert::stringContainsString('AeatPreflight', $api);
        Assert::stringContainsString('MigrationRunner', $api);
        Assert::stringContainsString('InvoiceTypeCoverageAuditService', $api);
        Assert::stringContainsString("'schema_ready'", $api);
        Assert::stringContainsString("'declared_invoice_scope_valid'", $api);
        Assert::stringContainsString("'required_checks' => \$requiredChecks", $api);
        Assert::stringContainsString("&& \$schemaReady", $api);
        Assert::stringContainsString("&& \$scopeReady", $api);
        Assert::stringContainsString('catch (SifException $exception)', $api);
        Assert::stringContainsString("'SIF AEAT operation failed'", $api);
        Assert::stringContainsString('requiredChecks.has(key)', $js);
        Assert::stringContainsString("'N/A'", $js);
        Assert::stringContainsString("'evidence_directory' => getenv('SIF_AEAT_EVIDENCE_DIR')", $config);

        foreach ([$page, $js, $generalJs] as $browserSource) {
            if (str_contains($browserSource, 'https://intranet.prisma.cat/')) {
                Assert::fail('UC-009 browser assets and AJAX must remain same-origin for preproduction.');
            }
        }

        if (str_contains($js, 'X-SIF-Signature') || str_contains($js, 'SIF_INTERNAL_API_SECRET')) {
            Assert::fail('AEAT browser code must never contain HMAC signing material.');
        }
    }

    public function testPanelKeepsTransportAndRemoteFiscalStatusesSeparateAndExposesNoProtectedPayload(): void
    {
        $root = dirname(__DIR__, 3);
        $page = $this->read($root . '/codi-drive/intranet-actual/sif-registres-aeat.php');
        $js = $this->read($root . '/codi-drive/intranet-actual/js/sif-registres-aeat.js');
        $repository = $this->read($root . '/sif/src/Repository/AeatOperationsReadRepository.php');

        foreach (['SENT', 'ACCEPTED', 'ACCEPTED_WITH_ERRORS', 'REJECTED', 'REVIEW', 'DEAD_LETTER'] as $status) {
            Assert::stringContainsString($status, $js);
        }

        Assert::stringContainsString('ESTAT_AEAT', $js);
        Assert::stringContainsString('FISCAL_ORDER', $js);
        Assert::stringContainsString('UUID_ATTEMPT', $js);
        Assert::stringContainsString('ENVIRONMENT', $js);
        Assert::stringContainsString('RELEASE_ID', $js);
        Assert::stringContainsString('Entorn AEAT', $page);
        Assert::stringContainsString('Release', $page);
        Assert::stringContainsString('RELEASE_ID', $repository);

        foreach (['XML_PAYLOAD', 'PAYLOAD_JSON', 'request.xml', 'response.xml', 'RELEASE_GATE_FILE'] as $protected) {
            if (str_contains($repository, "SELECT {$protected}") || str_contains($js, $protected)) {
                Assert::fail('AEAT operational panel must not expose protected fiscal payload: ' . $protected);
            }
        }
    }

    public function testReconciliationUiNeverOffersASecondSoapSubmission(): void
    {
        $root = dirname(__DIR__, 3);
        $js = $this->read($root . '/codi-drive/intranet-actual/js/sif-registres-aeat.js');
        $api = $this->read($root . '/sif/public/api/aeat/operations.php');
        $service = $this->read($root . '/sif/src/Service/AeatReviewReconciliationService.php');
        $evidenceService = $this->read(
            $root . '/sif/src/Service/AeatEvidenceReconciliationService.php'
        );

        Assert::stringContainsString('reconciled_without_resend', $service);
        Assert::stringContainsString('REQUEST_HASH', $service);
        Assert::stringContainsString('Only the latest AEAT submission attempt', $service);
        Assert::stringContainsString('AeatReviewReconciliationService', $api);
        Assert::stringContainsString('reconciled_without_resend', $evidenceService);
        Assert::stringContainsString('readVerifiedPair', $evidenceService);
        Assert::stringContainsString('ResponseParser', $evidenceService);

        foreach (['SoapTransport', 'run-aeat-worker.php', '--send-test'] as $forbidden) {
            if (str_contains($js, $forbidden)
                || str_contains($api, $forbidden)
                || str_contains($service, $forbidden)
                || str_contains($evidenceService, $forbidden)
            ) {
                Assert::fail('REVIEW reconciliation must not expose or invoke a second AEAT transport: ' . $forbidden);
            }
        }
    }

    private function read(string $path): string
    {
        $source = file_get_contents($path);
        if ($source === false) {
            Assert::fail('Could not read UC-009 contract source: ' . $path);
        }
        return $source;
    }
}
