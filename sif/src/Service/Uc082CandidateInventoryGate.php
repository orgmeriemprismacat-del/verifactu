<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Offline inventory of the UC-082 candidate's code dependencies.
 * No database, secret, HTTP, configuration or production readiness check.
 */
final class Uc082CandidateInventoryGate
{
    private const REQUIRED = [
        '#926' => [
            'sif/tools/uc082/RunIdentity.php',
        ],
        '#918' => [
            'sif/src/Service/LegacyDivergenceSnapshotInspector.php',
            'sif/src/Service/SifLegacyReconciliationService.php',
            'sif/src/Repository/PdoLegacyDivergenceStore.php',
        ],
        '#992' => [
            'sif/src/Service/LegacyReconciliationSnapshotCapture.php',
            'sif/src/Service/LegacyReconciliationBatchPlan.php',
            'sif/src/Service/LegacyReconciliationBatchService.php',
            'sif/src/Service/LegacyReconciliationQueryService.php',
            'sif/src/Contract/LegacyReconciliationStore.php',
            'sif/src/Repository/LegacyReconciliationRunRepository.php',
            'sif/src/Http/LegacyReconciliationReadController.php',
            'sif/scripts/reconcile-sif-legacy-batch.php',
            'sif/public/api/reconciliation/legacy-batch.php',
            'sif/public/sif/reconciliacio/index.php',
            'sif/public/sif/reconciliacio/actions.php',
            'sif/public/sif/reconciliacio/app.js',
        ],
        'main' => [
            'sif/src/Repository/IncidentRepository.php',
            'sif/src/Service/LegacySyncService.php',
            'sif/src/Service/WebInvoiceRelationWriter.php',
            'sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql',
        ],
    ];

    public static function requiredPaths(): array
    {
        return self::REQUIRED;
    }

    public static function inspect(string $repositoryRoot): array
    {
        $root = realpath($repositoryRoot);
        if (!is_string($root) || !is_dir($root)) {
            throw new \InvalidArgumentException('UC082_INVALID_REPOSITORY_ROOT');
        }
        $items = [];
        $missing = 0;
        $unsafe = 0;
        foreach (self::REQUIRED as $owner => $paths) {
            foreach ($paths as $path) {
                $filename = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
                // Refuse symlinks anywhere in the relative path: a fixture or
                // candidate must not make this scanner follow a private tree.
                $parts = explode('/', $path);
                $cursor = $root;
                $linked = false;
                foreach ($parts as $part) {
                    $cursor .= DIRECTORY_SEPARATOR . $part;
                    if (is_link($cursor)) { $linked = true; break; }
                }
                $state = 'MISSING';
                $digest = null;
                if ($linked || (file_exists($filename) && (!is_file($filename) || filesize($filename) === 0))) {
                    $state = 'UNSAFE_OR_EMPTY';
                    $unsafe++;
                } elseif (is_file($filename)) {
                    $digest = hash_file('sha256', $filename);
                    if (!is_string($digest)) {
                        $state = 'UNREADABLE';
                        $unsafe++;
                    } else {
                        $state = 'PRESENT';
                    }
                } else {
                    $missing++;
                }
                $items[] = ['owner_pr' => $owner, 'path' => $path,
                    'state' => $state, 'sha256' => $digest];
            }
        }
        return [
            'uc' => 'UC-082',
            'assessment' => ($missing === 0 && $unsafe === 0)
                ? 'FILES_PRESENT_ONLY' : 'CODE_DEPENDENCIES_INCOMPLETE',
            'required_count' => count($items),
            'missing_count' => $missing,
            'unsafe_count' => $unsafe,
            'files' => $items,
            'code_integrated_verified' => false,
            'runtime_tested' => false,
            'environment_verified' => false,
            'economic_scope_verified' => false,
            'uc082_complete' => false,
            'go' => false,
            'remaining_contracts' => [
                '#903 / #918: individual economic and transformed/shared-family coverage',
                '#946: postcommit summary recovery and its authorization',
                '#920 / UC-081: incident lifecycle and notification handoff',
                'MySQL, two independent sources, concurrent retries, signed HTTP and panel',
            ],
        ];
    }
}
