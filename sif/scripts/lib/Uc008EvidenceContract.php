<?php

/**
 * UC-008: additional fail-closed evidence contract; no network, SQL or flags.
 * Source: selective reconciliation of historical PR #236, NOT a PRE attestation.
 */
final class Uc008EvidenceContract
{
    public static function checks(
        array $preproduction,
        array $menu,
        array $manager,
        string $expectedRevision,
        string $maxAgeSetting,
        ?DateTimeImmutable $now = null
    ): array {
        $now ??= new DateTimeImmutable('now');
        $maximumAge = filter_var($maxAgeSetting, FILTER_VALIDATE_INT);
        $maximumAge = $maximumAge === false ? 86400 : max(300, min(604800, $maximumAge));
        $runtime = strtolower(trim((string) ($preproduction['runtime_git_revision'] ?? '')));
        $claimedExpected = strtolower(trim((string) ($preproduction['expected_git_revision'] ?? '')));
        $expectedRevision = strtolower(trim($expectedRevision));
        $bridge = is_array($menu['bridge'] ?? null) ? $menu['bridge'] : [];
        $bridgeChecks = is_array($bridge['checks'] ?? null) ? $bridge['checks'] : [];

        $checks = [
            'expected_revision_configured' => self::sha($expectedRevision),
            'preproduction_revisions_match' => self::sha($runtime)
                && self::sha($claimedExpected)
                && self::sha($expectedRevision)
                && hash_equals($runtime, $claimedExpected)
                && hash_equals($expectedRevision, $runtime),
            'preproduction_runtime_revision_checks' =>
                ($preproduction['checks']['runtime_git_revision_valid'] ?? false) === true
                && ($preproduction['checks']['expected_git_revision_valid'] ?? false) === true
                && ($preproduction['checks']['runtime_git_revision_matches_expected'] ?? false) === true,
            'preproduction_evidence_fresh' => self::fresh($preproduction['executed_at'] ?? null, $now, $maximumAge),
            'menu_evidence_fresh' => self::fresh($menu['checked_at'] ?? null, $now, $maximumAge),
            // Prevent a fresh menu wrapper from laundering old bridge results.
            'menu_bridge_evidence_fresh' => self::fresh($bridge['checked_at'] ?? null, $now, $maximumAge),
            'manager_evidence_fresh' => self::fresh($manager['verified_at'] ?? null, $now, $maximumAge),
            'menu_unique_target_strict' => ($menu['existing_target_count'] ?? null) === 1,
            'menu_bridge_scope_valid' => ($bridge['scope'] ?? null) === 'uc-008-intranet-bridge-contract',
            'menu_bridge_ok' => ($bridge['ok'] ?? null) === true,
            'menu_bridge_preproduction' => ($bridge['environment'] ?? null) === 'preproduction',
            'menu_bridge_hosts_preproduction' => ($bridge['internal_host'] ?? null) === 'pay-pre.prisma.cat'
                && ($bridge['panel_host'] ?? null) === 'pay-pre.prisma.cat',
            'menu_bridge_read_only' => ($bridge['read_only'] ?? null) === true,
            'menu_bridge_no_production_authorization' => ($bridge['production_authorized'] ?? null) === false,
        ];
        foreach ([
            'environment_not_production',
            'internal_url_configured',
            'internal_signed_path_exact',
            'internal_key_id_configured',
            'internal_credential_strength',
            'panel_url_configured',
            'panel_path_exact',
            'panel_key_id_configured',
            'panel_credential_strength',
            'internal_client_contract',
            'panel_launch_contract',
            'same_origin_surface_contract',
        ] as $name) {
            $checks['menu_bridge_' . $name] = ($bridgeChecks[$name] ?? null) === true;
        }

        return $checks;
    }

    private static function sha(string $value): bool
    {
        return preg_match('/^[0-9a-f]{40}$/D', $value) === 1;
    }

    private static function fresh(mixed $value, DateTimeImmutable $now, int $maxAge): bool
    {
        if (!is_string($value)
            || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/D', $value) !== 1) {
            return false;
        }
        try {
            $parsed = new DateTimeImmutable($value);
            // PHP normalizes impossible calendar dates and seconds (e.g. :60)
            // with a warning, without throwing. Those are not valid evidence.
            $errors = DateTimeImmutable::getLastErrors();
            if ($errors !== false
                && (($errors['warning_count'] ?? 0) > 0 || ($errors['error_count'] ?? 0) > 0)) {
                return false;
            }
            $timestamp = $parsed->getTimestamp();
        } catch (Exception) {
            return false;
        }
        $age = $now->getTimestamp() - $timestamp;
        return $age >= -300 && $age <= $maxAge;
    }
}
