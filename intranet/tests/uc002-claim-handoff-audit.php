<?php

declare(strict_types=1);

/** Read-only UC-002/UC-024 preflight. Never grants production approval. */
function uc002EvaluateClaimHandoff(array $observed, string $controller, string $client, string $javascript, string $claimApi): array
{
    $blockers = [];
    $scenarios = ['explicit_claim', 'claim_invoice_context'];
    foreach ($scenarios as $scenario) {
        $decision = $observed[$scenario]['decision'] ?? [];
        $payload = $observed[$scenario]['payload'] ?? [];
        $type = strtoupper(trim((string) ($payload['allocations'][0]['allocation_type'] ?? '')));
        if (($decision['route'] ?? null) !== 'UC-24'
            || ($decision['action'] ?? null) !== 'REGISTER_PAYMENT'
            || $type !== 'CLAIM_PAYMENT') {
            $blockers[] = 'CLAIM_DECISION_NOT_RECONCILED:' . $scenario;
        }
    }

    // A displayed route string alone does not perform a dedicated HTTP handoff.
    if (!str_contains($controller, 'registerClaimPayment(')
        || !str_contains($client, 'function registerClaimPayment(')) {
        $blockers[] = 'UC024_DEDICATED_HANDOFF_NOT_WIRED';
    }
    foreach (['claim_case_id', 'source_inscription_id', 'external_receipt_type', 'external_receipt_id'] as $field) {
        if (!str_contains($controller, $field)) {
            $blockers[] = 'UC024_CONTROLLER_CONTEXT_MISSING:' . $field;
        }
        if (!str_contains($claimApi, "['" . $field . "']")
            && !str_contains($claimApi, "'" . $field . "'")) {
            $blockers[] = 'UC024_ENDPOINT_CONTRACT_NOT_SEEN:' . $field;
        }
    }
    if (!str_contains($javascript, 'claim_case_id')
        || !str_contains($javascript, 'source_inscription_id')) {
        $blockers[] = 'UC024_FRONTEND_CONTEXT_NOT_PROVIDED';
    }
    // The result is only static readiness: HTTP, role, CSRF, authorization and MySQL remain untested.
    return [
        'uc' => 'UC-002/UC-024',
        'status' => $blockers === [] ? 'STATIC_CANDIDATE_REQUIRES_RUNTIME' : 'NO_GO',
        'blockers' => $blockers,
        'scenarios' => $scenarios,
        'production_verified' => false,
        'runtime_acceptance_required' => true,
    ];
}

function auditUc002ClaimHandoff(string $repositoryRoot): array
{
    $root = rtrim($repositoryRoot, '/');
    $paths = [
        'workspace' => $root . '/codi-drive/intranet-actual/SifPaymentWorkspace.php',
        'controller' => $root . '/codi-drive/intranet-actual/ajax/alumnes/efectuarPagament.php',
        'client' => $root . '/codi-drive/intranet-actual/SifInternalApiClient.php',
        'javascript' => $root . '/codi-drive/intranet-actual/js/alumnes-pagaments.js',
        'claim_api' => $root . '/sif/public/api/claim-payments/register.php',
    ];
    $sources = [];
    foreach ($paths as $name => $path) {
        $source = is_file($path) ? file_get_contents($path) : false;
        if (!is_string($source)) {
            return [
                'uc' => 'UC-002/UC-024',
                'status' => 'NO_GO',
                'blockers' => ['SOURCE_NOT_AVAILABLE:' . $name],
                'production_verified' => false,
                'runtime_acceptance_required' => true,
            ];
        }
        $sources[$name] = $source;
    }

    require_once $paths['workspace'];
    $invoice = ['uuid_factura' => '11111111-1111-4111-8111-111111111111'];
    $input = [
        'amount' => '10.00',
        'method' => 'MANUAL',
        'reference' => 'UC002-STATIC-FIXTURE',
        'movement_date' => '2026-01-01',
        'command_id' => '22222222-2222-4222-8222-222222222222',
    ];
    $observed = [];
    foreach ([
        'explicit_claim' => ['variant' => 'CURS', 'is_claim' => true],
        'claim_invoice_context' => ['variant' => 'RECLAMACIO', 'is_claim' => false],
    ] as $name => $case) {
        $context = [
            'invoice' => $invoice,
            'financial' => ['outstanding' => '100.00'],
            'flow_variant' => $case['variant'],
        ];
        $data = $input + ['is_claim' => $case['is_claim']];
        $observed[$name] = [
            'decision' => SifPaymentWorkspace::decide($context, $data),
            'payload' => SifPaymentWorkspace::buildPaymentPayload($context, $data, 'audit-fixture'),
        ];
    }
    return uc002EvaluateClaimHandoff(
        $observed,
        $sources['controller'],
        $sources['client'],
        $sources['javascript'],
        $sources['claim_api']
    );
}

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string) $_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
    try {
        $result = auditUc002ClaimHandoff((string) ($argv[1] ?? dirname(__DIR__, 2)));
    } catch (Throwable $error) {
        $result = [
            'uc' => 'UC-002/UC-024',
            'status' => 'NO_GO',
            'blockers' => ['INSPECTION_ERROR:' . get_class($error)],
            'production_verified' => false,
            'runtime_acceptance_required' => true,
        ];
    }
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
    exit($result['status'] === 'NO_GO' ? 2 : 3);
}
