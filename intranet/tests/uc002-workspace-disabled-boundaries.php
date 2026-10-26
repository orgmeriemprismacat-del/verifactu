<?php

declare(strict_types=1);

/**
 * UC-002 — offline fail-closed gate for the two disabled Intranet endpoints.
 *
 * This is intentionally a RESTRICTED token grammar, rather than a substring
 * search: strings, comments, later status overrides and earlier side effects
 * must never be mistaken for a real unconditional hard stop.
 *
 * It does not include, execute, or call either endpoint. A PASS means only
 * that the guarded source still has the reviewed pre-dependency 503 prelude.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

/** @return list<array{0: int|string, 1: string}> */
function uc002LexPreDependency(string $source): array
{
    $tokens = [];
    foreach (token_get_all($source) as $token) {
        $id = is_array($token) ? $token[0] : $token;
        $text = is_array($token) ? $token[1] : $token;
        if (is_int($id) && in_array($id, [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }
        $tokens[] = [$id, $text];
    }
    return $tokens;
}

/** Read-only restricted grammar for all executable statements before return. */
function uc002HasUnconditionalPreDependency503(string $source): bool
{
    if (!str_starts_with(ltrim($source), '<?php')) {
        return false;
    }
    $tokens = uc002LexPreDependency($source);
    $n = count($tokens);
    $i = 0;
    $is = static function (int $offset, string $expected) use (&$tokens, $n): bool {
        return $offset < $n && $tokens[$offset][1] === $expected;
    };
    $idIs = static function (int $offset, int $id) use (&$tokens, $n): bool {
        return $offset < $n && $tokens[$offset][0] === $id;
    };
    $advance = static function (string $expected) use (&$i, $is): bool {
        if (!$is($i, $expected)) {
            return false;
        }
        ++$i;
        return true;
    };
    if (!$idIs($i++, T_OPEN_TAG)) {
        return false;
    }

    // Only an inert strict_types declaration may precede the HTTP framing.
    if ($idIs($i, T_DECLARE)) {
        ++$i;
        foreach (['(', 'strict_types', '=', '1', ')', ';'] as $part) {
            if (!$advance($part)) {
                return false;
            }
        }
    }

    // Only reviewed response headers. No Location/Set-Cookie or executable args.
    while ($idIs($i, T_STRING) && strcasecmp($tokens[$i][1], 'header') === 0) {
        ++$i;
        if (!$advance('(') || !$idIs($i, T_CONSTANT_ENCAPSED_STRING)) {
            return false;
        }
        $literal = $tokens[$i++][1];
        $header = substr($literal, 1, -1);
        if (str_contains($header, '\\') || str_contains($header, "\r") || str_contains($header, "\n")
            || preg_match('/^(?:Content-Type|Cache-Control|Pragma|X-Content-Type-Options)\s*:/i', $header) !== 1) {
            return false;
        }
        if (!$advance(')') || !$advance(';')) {
            return false;
        }
    }

    // Exactly one literal 503 statement at the correct point.
    if (!$idIs($i, T_STRING) || strcasecmp($tokens[$i++][1], 'http_response_code') !== 0
        || !$advance('(') || !$advance('503') || !$advance(')') || !$advance(';')) {
        return false;
    }

    // A literal JSON error must immediately follow. No dynamic expression,
    // duplicate key, arithmetic, function call, interpolation or loose boolean.
    if (!$idIs($i++, T_ECHO)
        || !$idIs($i, T_STRING) || strcasecmp($tokens[$i++][1], 'json_encode') !== 0
        || !$advance('(') || !$advance('[')) {
        return false;
    }
    $fields = [];
    $counter = 0;
    while (!$is($i, ']')) {
        if (++$counter > 16 || !$idIs($i, T_CONSTANT_ENCAPSED_STRING)) {
            return false;
        }
        $rawKey = $tokens[$i++][1];
        $key = substr($rawKey, 1, -1);
        if ($key === '' || isset($fields[$key]) || !$idIs($i++, T_DOUBLE_ARROW) || $i >= $n) {
            return false;
        }
        [$type, $value] = $tokens[$i++];
        if ($type === T_CONSTANT_ENCAPSED_STRING) {
            // Only literal strings; reject escape sequences and interpolation.
            $literalValue = substr($value, 1, -1);
            if (str_contains($literalValue, '\\')) {
                return false;
            }
            $fields[$key] = $literalValue;
        } elseif ($type === T_STRING && in_array(strtolower($value), ['false', 'true', 'null'], true)) {
            $fields[$key] = strtolower($value);
        } elseif ($type === T_LNUMBER) {
            $fields[$key] = $value;
        } else {
            return false;
        }
        if ($is($i, ',')) {
            ++$i;
            continue;
        }
        if (!$is($i, ']')) {
            return false;
        }
    }
    ++$i; // ]
    if (($fields['ok'] ?? null) !== 'false'
        || ($fields['status'] ?? null) !== 'UNAVAILABLE'
        || (isset($fields['mutation_performed']) && $fields['mutation_performed'] !== 'false')) {
        return false;
    }

    // Explicit constant flags are allowed, but runtime flags/calls are not.
    if ($is($i, ',')) {
        ++$i;
        $expectFlag = true;
        do {
            if (!$idIs($i, T_STRING) || !in_array($tokens[$i][1], [
                'JSON_UNESCAPED_UNICODE', 'JSON_UNESCAPED_SLASHES',
            ], true)) {
                return false;
            }
            ++$i;
            $expectFlag = $is($i, '|');
            if ($expectFlag) {
                ++$i;
            }
        } while ($expectFlag);
    }

    // T_RETURN must be at file scope, and no statement may intervene.
    return $advance(')') && $advance(';') && $idIs($i++, T_RETURN) && $advance(';');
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
        'real unconditional 503' => [$safe, true],
        'declare strict_types' => [str_replace('<?php', "<?php\ndeclare(strict_types=1);", $safe), true],
        'extra allowed response header' => [str_replace('http_response_code(503);', "header('X-Content-Type-Options: nosniff');\nhttp_response_code(503);", $safe), true],
        'literal JSON flags' => [str_replace("'UNAVAILABLE']);", "'UNAVAILABLE'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);", $safe), true],
        'comment spoofing' => [str_replace('http_response_code(503);', '// http_response_code(503);', $safe), false],
        'string spoofing' => [str_replace("header('Content-Type: application/json; charset=utf-8');\nhttp_response_code(503);", "header('Content-Type: http_response_code(503);');", $safe), false],
        'status override' => [str_replace('echo json_encode', "http_response_code(200);\necho json_encode", $safe), false],
        'earlier side effect include' => [str_replace('header(', "require 'dangerous-writer.php';\nheader(", $safe), false],
        'conditional hard stop' => [str_replace('http_response_code(503);', 'if ($enabled) http_response_code(503);', $safe), false],
        'incorrect HTTP code' => [str_replace('http_response_code(503);', 'http_response_code(200);', $safe), false],
        'missing return' => [str_replace("return;\nrequire", 'require', $safe), false],
        'unexpected function execution' => [str_replace('header(', "touch('/tmp/not-allowed');\nheader(", $safe), false],
        'different status label' => [str_replace("'UNAVAILABLE'", "'OK'", $safe), false],
        'error response says success' => [str_replace("'ok' => false", "'ok' => true", $safe), false],
        'unsafe Location header' => [str_replace('header(', "header('Location: https://example.invalid');\nheader(", $safe), false],
        'unsafe Set-Cookie header' => [str_replace('header(', "header('Set-Cookie: session=forged');\nheader(", $safe), false],
        'print before stop' => [str_replace('http_response_code(503);', "print('secret');\nhttp_response_code(503);", $safe), false],
        'inline HTML before stop' => [str_replace('<?php', "html\n<?php", $safe), false],
        'duplicate JSON keys' => [str_replace("'status' => 'UNAVAILABLE'", "'status' => 'UNAVAILABLE', 'status' => 'OK'", $safe), false],
        'mutation performed true' => [str_replace("'status' => 'UNAVAILABLE'", "'status' => 'UNAVAILABLE', 'mutation_performed' => true", $safe), false],
        'variable before response' => [str_replace('http_response_code(503);', "$" . "foo = 1;\nhttp_response_code(503);", $safe), false],
        'echo of dynamic response' => [str_replace("'ok' => false", "'ok' => " . '$fromUser', $safe), false],
    ];
    $passed = 0;
    foreach ($cases as $name => [$source, $expected]) {
        $actual = uc002HasUnconditionalPreDependency503($source);
        $ok = $actual === $expected;
        echo ($ok ? 'PASS' : 'FAIL'), ' ', $name, PHP_EOL;
        $passed += (int) $ok;
    }
    echo "UC-002 hard-stop safety fixtures: {$passed}/", count($cases), PHP_EOL;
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
