<?php

declare(strict_types=1);

/**
 * Offline PAY-DEV PHP syntax gate. The release builder supplies a JSON array
 * of repository-relative SIF PHP paths on STDIN.
 *
 * Do not include/execute any release source: token_get_all(TOKEN_PARSE)
 * validates syntax without contacting databases, SMTP, AEAT or the network.
 * Failure output contains only a repo-relative filename and a fixed code.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

try {
    $input = stream_get_contents(STDIN);
    $files = is_string($input)
        ? json_decode($input, true, 512, JSON_THROW_ON_ERROR) : null;
    if (!is_array($files) || !array_is_list($files)
        || $files === [] || count($files) > 10000) {
        throw new RuntimeException('Invalid PHP syntax inventory');
    }
    $root = realpath(dirname(__DIR__, 2));
    if (!is_string($root)) {
        throw new RuntimeException('Repository root unavailable');
    }
    $checked = 0;
    $seen = [];
    foreach ($files as $relative) {
        if (!is_string($relative)
            || preg_match('#^sif/(?:[A-Za-z0-9_.-]+/)*[A-Za-z0-9_.-]+\.php$#D', $relative) !== 1
            || str_contains($relative, '..')
            || isset($seen[$relative])) {
            throw new RuntimeException('Invalid or duplicated PHP source path');
        }
        $seen[$relative] = true;
        $filename = $root . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        $canonical = realpath($filename);
        if (!is_string($canonical)
            || !str_starts_with($canonical, $root . DIRECTORY_SEPARATOR)
            || !is_file($filename) || is_link($filename)) {
            fwrite(STDERR, 'PAY_DEV_PHP_SOURCE_UNAVAILABLE ' . $relative . PHP_EOL);
            exit(1);
        }
        $source = file_get_contents($filename);
        if (!is_string($source)) {
            fwrite(STDERR, 'PAY_DEV_PHP_SOURCE_UNREADABLE ' . $relative . PHP_EOL);
            exit(1);
        }
        try {
            token_get_all($source, TOKEN_PARSE);
        } catch (ParseError) {
            fwrite(STDERR, 'PAY_DEV_PHP_SYNTAX_INVALID ' . $relative . PHP_EOL);
            exit(1);
        }
        ++$checked;
    }
    echo json_encode(['ok' => true, 'checked' => $checked],
        JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
} catch (Throwable) {
    fwrite(STDERR, "PAY_DEV_PHP_SYNTAX_GATE_FAILED\n");
    exit(1);
}
