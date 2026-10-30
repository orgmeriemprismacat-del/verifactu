<?php
declare(strict_types=1);

/**
 * Compile a canonical WEB PHP entrypoint as real PHP under htdocs/public.
 * Read original PHP bytes from STDIN, output transformed PHP to STDOUT.
 * No evaluation, database, network, secrets, file writes or side effects.
 *
 * Usage: php web/tools/compile-web-public-entry.php index.php < web/index.php
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 2) {
    fwrite(STDERR, "WEB_PUBLIC_COMPILER_BAD_ARGS\n");
    exit(2);
}
$relativePath = $argv[1];
if (strlen($relativePath) > 180
    || preg_match('~^(?:(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+\\.php)$~D', $relativePath) !== 1
    || str_contains($relativePath, '..')) {
    fwrite(STDERR, "WEB_PUBLIC_COMPILER_INVALID_PATH\n");
    exit(2);
}
$original = stream_get_contents(STDIN);
if (!is_string($original) || $original === '' || strlen($original) > 4 * 1024 * 1024) {
    fwrite(STDERR, "WEB_PUBLIC_COMPILER_INVALID_SOURCE\n");
    exit(2);
}
$tokens = token_get_all($original);
$firstPhp = null;
foreach ($tokens as $index => $token) {
    if (is_array($token) && ($token[0] === T_OPEN_TAG || $token[0] === T_OPEN_TAG_WITH_ECHO)) {
        $firstPhp = $index;
        break;
    }
}
if ($firstPhp === null) {
    fwrite(STDERR, "WEB_PUBLIC_COMPILER_NOT_PHP\n");
    exit(2);
}
$upLevels = count(explode('/', $relativePath));
$bootstrap = "\nrequire_once dirname(__DIR__, {$upLevels}) . '/app/WebPublicBootstrap.php';\n"
    . 'prismaWebPublicBootstrap(' . var_export($relativePath, true) . ");\n";
$insertAt = $firstPhp + 1;
if (is_array($tokens[$firstPhp]) && $tokens[$firstPhp][0] === T_OPEN_TAG) {
    $look = $firstPhp + 1;
    // A strict_types declaration must remain the first PHP statement.
    while (isset($tokens[$look]) && is_array($tokens[$look])
        && in_array($tokens[$look][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
        $look++;
    }
    if (isset($tokens[$look]) && is_array($tokens[$look]) && $tokens[$look][0] === T_NAMESPACE) {
        fwrite(STDERR, "WEB_PUBLIC_COMPILER_NAMESPACE_UNSUPPORTED\n");
        exit(2);
    }
    while (isset($tokens[$look]) && is_array($tokens[$look]) && $tokens[$look][0] === T_DECLARE) {
        $look++;
        $depth = 0;
        $foundSemicolon = false;
        while (isset($tokens[$look])) {
            $item = $tokens[$look];
            $word = is_array($item) ? $item[1] : $item;
            if ($word === '(') $depth++;
            if ($word === ')') $depth--;
            if ($word === ';' && $depth === 0) {
                $foundSemicolon = true;
                $look++;
                break;
            }
            if ($word === ':' || $depth < 0) break;
            $look++;
        }
        if (!$foundSemicolon) {
            fwrite(STDERR, "WEB_PUBLIC_COMPILER_DECLARE_UNSUPPORTED\n");
            exit(2);
        }
        while (isset($tokens[$look]) && is_array($tokens[$look])
            && in_array($tokens[$look][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            $look++;
        }
    }
    if (isset($tokens[$look]) && is_array($tokens[$look]) && $tokens[$look][0] === T_NAMESPACE) {
        fwrite(STDERR, "WEB_PUBLIC_COMPILER_NAMESPACE_UNSUPPORTED\n");
        exit(2);
    }
    if ($look > $firstPhp + 1) $insertAt = $look;
}
$out = '';
$inlinePrefix = '';
for ($i = 0; $i < $firstPhp; $i++) {
    $piece = is_array($tokens[$i]) ? $tokens[$i][1] : $tokens[$i];
    $inlinePrefix .= $piece;
}
if (trim($inlinePrefix) !== ''
    || is_array($tokens[$firstPhp]) && $tokens[$firstPhp][0] === T_OPEN_TAG_WITH_ECHO) {
    $out = '<?php ' . trim($bootstrap) . ' ?>' . "\n";
    $insertAt = -1;
}
foreach ($tokens as $i => $token) {
    if ($i === $insertAt) $out .= $bootstrap;
    if (is_array($token)) {
        if ($token[0] === T_DIR) $out .= '(WEB_PRIVATE_SOURCE_DIR)';
        else if ($token[0] === T_FILE) $out .= '(WEB_PRIVATE_SOURCE_FILE)';
        else $out .= $token[1];
    } else {
        $out .= $token;
    }
}
if ($insertAt === count($tokens)) $out .= $bootstrap;
if (trim($out) === '') {
    fwrite(STDERR, "WEB_PUBLIC_COMPILER_EMPTY_OUTPUT\n");
    exit(2);
}
fwrite(STDOUT, $out);
