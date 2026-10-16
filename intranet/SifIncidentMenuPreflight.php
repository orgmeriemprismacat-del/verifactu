<?php
declare(strict_types=1);

/**
 * UC-081/008: pure classification of a read-only intranet menu inventory.
 * A successful inventory NEVER authorizes menu DML, flag activation or deployment.
 */
final class SifIncidentMenuPreflight
{
    public const TARGET_URL = '/sif-verifactu.php';
    public const MAX_TARGET_DETAILS = 3;
    public const MAX_CANDIDATES = 100;

    public static function permitsEnvironment(string $environment): bool
    {
        return $environment === 'development';
    }

    /**
     * @param array<int, array<string, mixed>> $targets Up to 3 exact matches
     * @param array<int, array<string, mixed>> $candidates Up to 100 menu candidates
     * @return array<string, mixed>
     */
    public static function report(
        int $exactCount,
        array $targets,
        array $candidates,
        bool $truncated
    ): array {
        $expectedDetails = min($exactCount, self::MAX_TARGET_DETAILS);
        if ($exactCount < 0 || count($targets) !== $expectedDetails
            || count($candidates) > self::MAX_CANDIDATES
            || ($truncated && count($candidates) !== self::MAX_CANDIDATES)) {
            throw new InvalidArgumentException('Inconsistent menu inventory');
        }

        $status = match (true) {
            $exactCount > 1 => 'DUPLICATE_TARGET_URL',
            $truncated => 'CANDIDATES_TRUNCATED',
            $exactCount === 0 => 'TARGET_ABSENT',
            default => 'TARGET_PRESENT_PENDING_MENU_AND_SESSION_VALIDATION',
        };

        return [
            'ok' => true, // The *read-only diagnostic* completed, not the UC.
            'scope' => 'uc081-uc008-intranet-menu-inventory',
            'read_only' => true,
            'target_url' => self::TARGET_URL,
            'exact_target_count' => $exactCount,
            'exact_target_details' => $targets,
            'candidate_count_returned' => count($candidates),
            'candidates_truncated' => $truncated,
            'candidates' => $candidates,
            'status' => $status,
            'menu_ready' => false,
            'runtime_verified' => false,
            'activation_authorized' => false,
            'production_authorized' => false,
        ];
    }
}
