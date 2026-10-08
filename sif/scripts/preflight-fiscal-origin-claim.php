<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\CrossChannelOriginCoverageAuditService;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    $env = (string) ($config['env'] ?? 'local');

    if ($env === 'production') {
        fwrite(STDERR, "Refusing fiscal-origin claim readiness preflight with SIF_ENV=production.\n");
        exit(1);
    }

    $db = ConnectionFactory::make($config);
    $audit = (new CrossChannelOriginCoverageAuditService())->audit($db);

    $counts = is_array($audit['classification_counts'] ?? null)
        ? $audit['classification_counts']
        : [];

    $fractionCandidates = (int) ($counts['REDSYS_COURSE_FRACTION_CANDIDATE'] ?? 0);
    $multiBilling = (int) ($counts['MULTI_BILLING_ORIGIN_REVIEW'] ?? 0);
    $uc004Duplicates = (int) ($counts['UC004_DUPLICATE_OR_HISTORICAL_REVIEW'] ?? 0);
    $genericMulti = (int) ($counts['MULTI_INVOICE_ORIGIN_REVIEW'] ?? 0);

    $known = [
        'REDSYS_COURSE_FRACTION_CANDIDATE',
        'MULTI_BILLING_ORIGIN_REVIEW',
        'UC004_DUPLICATE_OR_HISTORICAL_REVIEW',
        'MULTI_INVOICE_ORIGIN_REVIEW',
    ];
    $unknown = [];
    foreach ($counts as $classification => $count) {
        if (!in_array((string) $classification, $known, true) && (int) $count > 0) {
            $unknown[(string) $classification] = (int) $count;
        }
    }

    $blockingCount = $multiBilling + $uc004Duplicates + $genericMulti + array_sum($unknown);
    $semanticModelReady = $blockingCount === 0;
    $capacityReviewRequired = $fractionCandidates > 0;
    $claimImplementationReady = $semanticModelReady && !$capacityReviewRequired;

    $result = [
        'ok' => true,
        'environment' => $env,
        'scope' => 'FISCAL_ORIGIN_CLAIM_READINESS',
        'semantic_model_ready' => $semanticModelReady,
        'capacity_review_required' => $capacityReviewRequired,
        'claim_model_ready' => $claimImplementationReady,
        'production_authorized' => false,
        'origin_count' => (int) ($audit['origin_count'] ?? 0),
        'multi_invoice_origin_count' => (int) ($audit['multi_invoice_origin_count'] ?? 0),
        'classification_counts' => $counts,
        'fraction_candidates_requiring_capacity_audit' => $fractionCandidates,
        'blocking_review_count' => $blockingCount,
        'blocking' => [
            'multi_billing_origin_review' => $multiBilling,
            'uc004_duplicate_or_historical_review' => $uc004Duplicates,
            'generic_multi_invoice_origin_review' => $genericMulti,
            'unknown_classifications' => $unknown,
        ],
        'next_steps' => [
            'run_fraction_capacity_audit' => $fractionCandidates > 0,
            'resolve_multi_billing_before_claim' => $multiBilling > 0,
            'resolve_uc004_duplicates_before_claim' => $uc004Duplicates > 0,
            'resolve_generic_multi_invoice_before_claim' => $genericMulti > 0 || $unknown !== [],
        ],
    ];

    if (!$semanticModelReady) {
        $result['decision'] = 'NOT_READY_FOR_SHARED_CLAIM';
    } elseif ($capacityReviewRequired) {
        $result['decision'] = 'READY_AFTER_FRACTION_CAPACITY_REVIEW';
    } else {
        $result['decision'] = 'READY_FOR_EXCLUSIVE_SHARED_CLAIM_BASELINE';
    }

    echo json_encode(
        $result,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    ), PHP_EOL;

    exit($claimImplementationReady ? 0 : 2);
} catch (Throwable $exception) {
    echo json_encode([
        'ok' => false,
        'error' => $exception->getMessage(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(1);
}
