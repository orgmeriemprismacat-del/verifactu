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
 * Parse only a deliberately small literal PHP quarantine program:
 * PHP open tag, optional strict_types declaration, literal 503, safe literal
 * response headers, static JSON failure body, and top-level return.
 * Other executable statements (even apparently harmless ones) fail closed.
 *
 * Static-only: this does not prove real HTTP, authorization or deployment.
 */
function uc111HasEarlyUnconditional503(string $source): bool
{
    $tokens = [];
    foreach (token_get_all($source) as $token) {
        if (is_array($token)) {
            [$type, $value] = $token;
            if (in_array($type, [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $tokens[] = [$type, $value];
        } else {
            $tokens[] = [null, $token];
        }
    }

    $position = 0;
    if (!uc111Take($tokens, $position, T_OPEN_TAG)) {
        return false;
    }
    if (uc111Is($tokens, $position, T_DECLARE)) {
        if (!uc111TakeSequence($tokens, $position, [
            T_DECLARE, '(', 'strict_types', '=', '1', ')', ';',
        ])) {
            return false;
        }
    }

    if (!uc111TakeSequence($tokens, $position, ['http_response_code', '(', '503', ')', ';'])) {
        return false;
    }

    $safeHeaders = [
        'content-type: application/json',
        'content-type: application/json; charset=utf-8',
        'cache-control: private, no-store, max-age=0',
        'cache-control: no-store, private',
        'pragma: no-cache',
        'x-content-type-options: nosniff',
    ];
    while (uc111Is($tokens, $position, 'header')) {
        if (!uc111TakeSequence($tokens, $position, ['header', '('])) {
            return false;
        }
        $header = uc111TakeStringLiteral($tokens, $position);
        if ($header === null || !in_array(strtolower($header), $safeHeaders, true)
            || !uc111TakeSequence($tokens, $position, [')', ';'])
        ) {
            return false;
        }
    }

    if (!uc111TakeSequence($tokens, $position, [T_ECHO, 'json_encode', '(', '['])) {
        return false;
    }
    $hasFailureFlag = false;
    $seenKeys = [];
    while (!uc111Is($tokens, $position, ']')) {
        $key = uc111TakeStringLiteral($tokens, $position);
        if ($key === null || isset($seenKeys[$key]) || !uc111Take($tokens, $position, T_DOUBLE_ARROW)) {
            return false;
        }
        $seenKeys[$key] = true;
        $value = uc111TakeStringLiteral($tokens, $position);
        if ($value === null) {
            $current = $tokens[$position] ?? null;
            if ($current === null || !in_array($current[1], ['true', 'false', 'null'], true)) {
                return false;
            }
            $value = $current[1];
            $position++;
        }
        if ($key === 'ok') {
            // The literal boolean false, not the string "false".
            $hasFailureFlag = $value === 'false'
                && ($tokens[$position - 1][0] ?? null) !== T_CONSTANT_ENCAPSED_STRING;
        }
        if (uc111Take($tokens, $position, ',')) {
            // Trailing commas in a literal data array are harmless.
            continue;
        }
        if (!uc111Is($tokens, $position, ']')) {
            return false;
        }
    }
    if (!$hasFailureFlag || !uc111Take($tokens, $position, ']')) {
        return false;
    }

    if (uc111Take($tokens, $position, ',')) {
        $flags = ['JSON_UNESCAPED_UNICODE', 'JSON_UNESCAPED_SLASHES', 'JSON_THROW_ON_ERROR'];
        $used = [];
        do {
            $current = $tokens[$position][1] ?? '';
            if (!in_array($current, $flags, true) || isset($used[$current])) {
                return false;
            }
            $used[$current] = true;
            $position++;
        } while (uc111Take($tokens, $position, '|'));
    }

    return uc111TakeSequence($tokens, $position, [')', ';', T_RETURN, ';']);
}

/** @param array<int, array{?int, string}> $tokens */
function uc111Is(array $tokens, int $position, int|string $expected): bool
{
    $token = $tokens[$position] ?? null;
    return $token !== null && ($token[0] === $expected || $token[1] === $expected);
}

/** @param array<int, array{?int, string}> $tokens */
function uc111Take(array $tokens, int &$position, int|string $expected): bool
{
    if (!uc111Is($tokens, $position, $expected)) {
        return false;
    }
    $position++;
    return true;
}

/** @param array<int, array{?int, string}> $tokens */
function uc111TakeSequence(array $tokens, int &$position, array $sequence): bool
{
    foreach ($sequence as $expected) {
        if (!uc111Take($tokens, $position, $expected)) {
            return false;
        }
    }
    return true;
}

/** @param array<int, array{?int, string}> $tokens */
function uc111TakeStringLiteral(array $tokens, int &$position): ?string
{
    $token = $tokens[$position] ?? null;
    if ($token === null || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
        return null;
    }
    $literal = $token[1];
    $quote = $literal[0] ?? '';
    if (($quote !== "'" && $quote !== '"')
        || substr($literal, -1) !== $quote
        || str_contains($literal, '\\')
        || str_contains($literal, "\n")
        || str_contains($literal, "\r")
    ) {
        return null;
    }
    $position++;
    return substr($literal, 1, -1);
}
