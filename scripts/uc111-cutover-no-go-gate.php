<?php

declare(strict_types=1);

/**
 * UC-111 temporary cutover sentinel. Read-only source inspection; NOT an E2E test.
 *
 * Usage:
 *   php scripts/uc111-cutover-no-go-gate.php [--root=/path/to/checkout]
 *
 * The current no-go policy requires the two legacy HTTP handlers to return a
 * literal, unconditional 503 before any include, I/O or side effect. When an
 * authorised functional cutover replaces that policy, supersede this sentinel
 * with HTTP/security/E2E coverage in the same change.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(405);
    exit(1);
}

$root = dirname(__DIR__);
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--help') {
        fwrite(STDOUT, "Usage: php scripts/uc111-cutover-no-go-gate.php [--root=/path/to/checkout]\n");
        exit(0);
    }
    if (str_starts_with($arg, '--root=') && substr($arg, 7) !== '') {
        $root = substr($arg, 7);
        continue;
    }
    fwrite(STDERR, "Unrecognised argument.\n");
    exit(1);
}

$paths = [
    'web_legacy_evidence_upload' => 'web/ajax/enviarImatgeSocRecentTitulat.php',
    'intranet_secretary_decision' => 'intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php',
];

$result = [
    'uc' => 'UC-111',
    'policy' => 'TEMPORARY_UNCONDITIONAL_503',
    'scope' => 'repository_sources_only',
    'safe_to_activate' => false,
    'checks' => [],
];

foreach ($paths as $name => $relativePath) {
    $filename = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR
        . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
    $source = is_file($filename) ? file_get_contents($filename) : false;
    if ($source === false) {
        $result['checks'][$name] = [
            'path' => $relativePath,
            'status' => 'MISSING',
            'git_blob_sha' => null,
        ];
        continue;
    }

    $result['checks'][$name] = [
        'path' => $relativePath,
        'status' => uc111HasEarlyUnconditional503($source) ? 'QUARANTINED_STATIC' : 'NO_GO_UNSAFE_OR_UNPROVEN',
        'git_blob_sha' => sha1('blob ' . strlen($source) . "\0" . $source),
    ];
}

$result['ok'] = array_reduce(
    $result['checks'],
    static fn (bool $ok, array $check): bool => $ok && $check['status'] === 'QUARANTINED_STATIC',
    true
);

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
exit($result['ok'] ? 0 : 2);

/**
 * Deliberately conservative. Rejects any conditional, include, file/DB/HTTP
 * mutation, or dynamic status before the first TOP-LEVEL return. An early 503
 * cannot be established merely because its text occurs inside a comment.
 */
function uc111HasEarlyUnconditional503(string $source): bool
{
    $depth = 0;
    $prefix = '';
    $http503 = false;
    $riskyTokens = [
        T_INCLUDE => true, T_INCLUDE_ONCE => true,
        T_REQUIRE => true, T_REQUIRE_ONCE => true,
        T_IF => true, T_ELSE => true, T_ELSEIF => true,
        T_SWITCH => true, T_MATCH => true, T_FOR => true,
        T_FOREACH => true, T_WHILE => true, T_DO => true,
        T_TRY => true, T_CATCH => true, T_FUNCTION => true,
        T_CLASS => true, T_NEW => true, T_EVAL => true,
        T_EXIT => true, T_OBJECT_OPERATOR => true, T_DOUBLE_COLON => true,
        T_INLINE_HTML => true, T_OPEN_TAG_WITH_ECHO => true,
    ];
    $allowedCalls = ['http_response_code', 'header', 'json_encode'];
    $tokens = array_values(array_filter(
        token_get_all($source),
        static fn (mixed $token): bool => !is_array($token) || !in_array(
            $token[0], [T_OPEN_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true
        )
    ));

    foreach ($tokens as $index => $token) {
        if (is_array($token)) {
            [$id, $text] = $token;
            if ($id === T_RETURN && $depth === 0) {
                return $http503;
            }
            if (isset($riskyTokens[$id]) || $id === T_VARIABLE
                || (in_array($id, [T_ECHO, T_PRINT], true) && !$http503)) {
                return false;
            }
            if (
                in_array($id, [T_STRING, T_NAME_FULLY_QUALIFIED, T_NAME_QUALIFIED, T_VARIABLE], true)
                && ($tokens[$index + 1] ?? null) === '('
                && ($id !== T_STRING || !in_array(strtolower($text), $allowedCalls, true))
            ) {
                return false;
            }
            // A literal string mentioning http_response_code(503) proves nothing.
            if (!in_array($id, [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
                $prefix .= $text;
            }
        } else {
            if ($token === '`') {
                return false;
            }
            $prefix .= $token;
            if ($token === '{') {
                $depth++;
            } elseif ($token === '}') {
                $depth--;
            }
            if ($depth < 0) {
                return false;
            }
        }
        $http503 = (bool) preg_match('/\bhttp_response_code\s*\(\s*503\s*\)/', $prefix);
    }
    return false;
}
