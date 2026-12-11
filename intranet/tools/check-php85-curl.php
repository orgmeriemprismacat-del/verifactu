<?php
// CLI only: detect direct calls to deprecated curl_close in first-party PHP.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
$root = realpath($argv[1] ?? dirname(__DIR__));
if ($root === false || !is_dir($root)) {
    fwrite(STDERR, "Invalid source directory\n");
    exit(2);
}
$files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
    static function (SplFileInfo $file): bool {
        return !$file->isLink() && (!$file->isDir() || !in_array($file->getFilename(), ['vendor', 'tests', '.git'], true));
    }
));
$scanned = 0;
$violations = 0;
foreach ($files as $file) {
    if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
        continue;
    }
    $path = $file->getPathname();
    $source = file_get_contents($path);
    if ($source === false) {
        fwrite(STDERR, "Cannot read: $path\n");
        exit(2);
    }
    ++$scanned;
    $tokens = array_values(array_filter(token_get_all($source), static fn ($token) => !is_array($token) || !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
    foreach ($tokens as $i => $token) {
        if (!is_array($token) || !in_array($token[0], [T_STRING, T_NAME_FULLY_QUALIFIED], true) || strtolower(ltrim($token[1], '\\')) !== 'curl_close' || ($tokens[$i + 1] ?? null) !== '(') {
            continue;
        }
        $previous = $tokens[$i - 1] ?? null;
        if (is_array($previous) && in_array($previous[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true)) {
            continue;
        }
        ++$violations;
        printf("%s:%d: deprecated curl_close()\n", substr($path, strlen($root) + 1), $token[2]);
    }
}
if ($scanned === 0) {
    fwrite(STDERR, "No PHP files scanned\n");
    exit(2);
}
printf("PHP files scanned: %d; deprecated direct calls: %d\n", $scanned, $violations);
exit($violations === 0 ? 0 : 1);
