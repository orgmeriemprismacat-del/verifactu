<?php

declare(strict_types=1);

/**
 * UC-002: static, fail-closed verification of the currently disabled Intranet
 * page and payment mutation endpoint. The audit NEVER executes those files,
 * opens a session or accesses databases. It cannot authorize a cutover.
 *
 * Usage:
 *   php intranet/tests/uc002-workspace-disabled-boundaries.php [repo-root]
 *   php intranet/tests/uc002-workspace-disabled-boundaries.php --self-test
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

function uc002HasUnconditionalPreDependency503(string $source): bool
{
    if (!str_starts_with(ltrim($source), '<?php')) {
        return false;
    }

    $prefix = '';
    $returnFound = false;
    $unsafeTokens = [
        T_IF, T_ELSEIF, T_ELSE, T_SWITCH, T_CASE, T_FOR, T_FOREACH,
        T_WHILE, T_DO, T_TRY, T_CATCH, T_FINALLY, T_THROW,
        T_REQUIRE, T_REQUIRE_ONCE, T_INCLUDE, T_INCLUDE_ONCE,
        T_EVAL, T_EXIT, T_GOTO, T_FUNCTION, T_FN, T_CLASS, T_NEW,
        T_VARIABLE,
    ];
    foreach (token_get_all($source) as $token) {
        if (is_array($token)) {
            [$kind, $value] = $token;
            if ($kind === T_RETURN) {
                $returnFound = true;
                break;
            }
            if (in_array($kind, $unsafeTokens, true)) {
                return false;
            }
            if ($kind === T_COMMENT || $kind === T_DOC_COMMENT) {
                $value = ' ';
            }
        } else {
            $value = $token;
        }
        $prefix .= $value;
        if (strlen($prefix) > 1200) {
            return false;
        }
    }

    if (!$returnFound) {
        return false;
    }

    // Only inert HTTP framing, an explicit hard-503 and a JSON response may
    // precede the return. This also rejects unrelated executable calls.
    preg_match_all('/\b([A-Za-z_][A-Za-z_0-9]*)\s*\(/', $prefix, $matches);
    foreach ($matches[1] as $call) {
        if (!in_array(strtolower($call), ['header', 'http_response_code', 'json_encode', 'declare'], true)) {
            return false;
        }
    }

    $statusPosition = strpos($prefix, 'http_response_code');
    $echoPosition = strpos($prefix, 'echo');
    if ($statusPosition === false || $echoPosition === false || $statusPosition >= $echoPosition) {
        return false;
    }

    return preg_match('/\bhttp_response_code\s*\(\s*503\s*\)\s*;/', $prefix) === 1
        && preg_match('/\becho\s+json_encode\s*\(/', $prefix) === 1
        && preg_match('/[\'\"]ok[\'\"]\s*=>\s*false/', $prefix) === 1
        && preg_match('/[\'\"]status[\'\"]\s*=>\s*[\'\"]UNAVAILABLE[\'\"]/', $prefix) === 1;
}

if (($argv[1] ?? '') === '--self-test') {
    $safe = <<<'FIXTURE'
<?php
header('Content-Type: application/json; charset=utf-8');
http_response_code(503);
echo json_encode(['ok' => false, 'status' => 'UNAVAILABLE']);
return;
require 'dangerous-writer.php';
FIXTURE;
    $cases = [
        'normal unconditional 503' => [$safe, true],
        'declare before 503' => [str_replace('<?php', "<?php\ndeclare(strict_types=1);", $safe), true],
        'commented 503 is not a guard' => [str_replace('http_response_code(503);', '// http_response_code(503);', $safe), false],
        'mutator include before guard' => [str_replace('header(', "require 'dangerous-writer.php';\nheader(", $safe), false],
        'conditional hard stop' => [str_replace('http_response_code(503);', 'if ($enabled) { http_response_code(503); }', $safe), false],
        'mismatched HTTP status' => [str_replace('http_response_code(503);', 'http_response_code(200);', $safe), false],
        'missing return before mutation' => [str_replace("return;\nrequire", 'require', $safe), false],
        'unexpected execution before guard' => [str_replace('header(', "touch('/tmp/not-allowed');\nheader(", $safe), false],
        'missing explicit unavailable status' => [str_replace("'UNAVAILABLE'", "'OK'", $safe), false],
    ];
    $passed = 0;
    foreach ($cases as $name => [$source, $expected]) {
        $actual = uc002HasUnconditionalPreDependency503($source);
        $ok = $actual === $expected;
        echo ($ok ? 'PASS' : 'FAIL'), ' ', $name, PHP_EOL;
        $passed += (int) $ok;
    }
    echo "UC-002 hard-503 fixture regression: {$passed}/", count($cases), PHP_EOL;
    exit($passed === count($cases) ? 0 : 1);
}

if (count($argv) > 2) {
    fwrite(STDERR, "Usage: php uc002-workspace-disabled-boundaries.php [repo-root|--self-test]\n");
    exit(2);
}

$root = rtrim((string) ($argv[1] ?? dirname(__DIR__, 2)), DIRECTORY_SEPARATOR);
$targets = [
    'intranet/alumnes-pagaments.php',
    'intranet/ajax/alumnes/efectuarPagament.php',
];
$statuses = [];
foreach ($targets as $path) {
    $raw = @file_get_contents($root . '/' . $path);
    $statuses[$path] = is_string($raw) && uc002HasUnconditionalPreDependency503($raw)
        ? 'PROTECTED_503_STATIC'
        : 'FAIL_NO_UNCONDITIONAL_503';
}
$allProtected = !in_array('FAIL_NO_UNCONDITIONAL_503', $statuses, true);
echo json_encode([
    'uc' => 'UC-002',
    'inspection' => 'static_only_no_execution_of_endpoints',
    'cutover_authorized' => false,
    'runtime_verified' => false,
    'result' => $allProtected ? 'HARD_STOPS_PRESENT_NO_GO' : 'FAIL_HARD_STOP',
    'routes' => $statuses,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
exit($allProtected ? 0 : 1);
