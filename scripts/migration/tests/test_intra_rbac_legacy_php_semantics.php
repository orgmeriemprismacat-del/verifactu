<?php
declare(strict_types=1);

/**
 * Characterization ONLY: preserve and expose the exact legacy authorization
 * behavior before any RBAC cutover. No credentials, database, HTTP or writes.
 *
 * A passing test here does NOT approve the behavior or normalize extra grants.
 * Run: php scripts/migration/tests/test_intra_rbac_legacy_php_semantics.php
 */
require_once dirname(__DIR__, 3) . '/intranet/Usuari.php';

function check(bool $condition, string $label): void
{
    if (!$condition) {
        fwrite(STDERR, 'FAIL:' . $label . PHP_EOL);
        exit(1);
    }
}

$actor = new Usuari();
$actor->replaceRols('1|0|2|1');
$roles = $actor->getRols();
check(is_array($roles) && count($roles) === 3, 'DEDUP_SESSION_ROLES');
check($actor->tePermisVisualitzacio('1') === 1, 'LEGACY_CANONICAL_READ');
check($actor->tePermisVisualitzacio('999') === 0, 'LEGACY_DENY_UNRELATED');
check($actor->tePermisVisualitzacio('01') === 1, 'LEGACY_LOOSE_ALIAS_01');
check($actor->tePermisVisualitzacio('00') === 1, 'LEGACY_LOOSE_ALIAS_00');


// Session refresh must drop old roles instead of accumulating grants.
$actor->replaceRols('2');
check($actor->tePermisVisualitzacio('1') === 0, 'REFRESH_REVOKES_ROLE_1');
check($actor->tePermisVisualitzacio('2') === 1, 'REFRESH_KEEPS_CURRENT_ROLE_2');
$actor->replaceRols('');
check($actor->tePermisVisualitzacio('2') === 0, 'REFRESH_EMPTY_REVOKES_ALL');

$empty = new Usuari();
$empty->replaceRols('');
check($empty->tePermisVisualitzacio('1') === 0, 'LEGACY_EMPTY_SESSION_DENIED');

// These numeric-string aliases are not canonical RBAC role IDs. Characterize
// the disparity rather than granting them, inventing roles or modifying
// runtime authorizers.
echo json_encode([
    'legacy_read_contract_characterized' => true,
    'noncanonical_aliases_can_match_in_legacy' => true,
    'rbac_cutover_authorized' => false,
    'permissions_applied' => false,
    'database_accessed' => false,
    'synthetic_assertions_passed' => 9,
], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
