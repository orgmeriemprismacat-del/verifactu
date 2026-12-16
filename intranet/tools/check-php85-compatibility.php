<?php
// CLI only: focused static review, not a PHPCompatibility replacement.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = realpath($argv[1] ?? dirname(__DIR__));
if ($root === false || !is_dir($root)) { fwrite(STDERR, "Invalid source directory\n"); exit(2); }
$functions = ['curl_close', 'curl_share_close', 'finfo_close', 'imagedestroy', 'mysqli_execute', 'socket_set_timeout', 'xml_parser_free'];
$files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
    static fn (SplFileInfo $file): bool => !$file->isLink() && (!$file->isDir() || !in_array($file->getFilename(), ['vendor', 'tests', '.git'], true))
));
$scanned = 0;
$findings = 0;
foreach ($files as $file) {
    if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') continue;
    $path = $file->getPathname();
    $source = file_get_contents($path);
    if ($source === false) { fwrite(STDERR, "Cannot read: $path\n"); exit(2); }
    ++$scanned;
    $tokens = array_values(array_filter(token_get_all($source), static fn ($token) => !is_array($token) || !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
    foreach ($tokens as $i => $token) {
        if ($token === '`') {
            ++$findings;
            $previous = $tokens[$i - 1] ?? null;
            $following = $tokens[$i + 1] ?? null;
            $line = is_array($following) ? $following[2] : (is_array($previous) ? $previous[2] : 1);
            printf("%s:%d: review backtick shell operator\n", substr($path, strlen($root) + 1), $line);
        }
        if (!is_array($token)) continue;
        [$id, $value, $line] = $token;
        $name = strtolower(ltrim($value, '\\'));
        $prev = $tokens[$i - 1] ?? null;
        $next = $tokens[$i + 1] ?? null;
        $arg = $tokens[$i + 2] ?? null;
        $member = is_array($prev) && in_array($prev[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true);
        $rule = null;
        if (in_array($id, [T_STRING, T_NAME_FULLY_QUALIFIED], true) && !$member && $next === '(') {
            if (in_array($name, $functions, true)) $rule = $name . '()';
            elseif ($name === 'finfo_buffer') $rule = 'review finfo_buffer() context argument';
            elseif (in_array($name, ['fgetcsv', 'fputcsv', 'str_getcsv'], true)) $rule = 'review explicit CSV escape argument (PHP 8.4+)';
            elseif ($name === 'array_key_exists' && is_array($arg) && strtolower($arg[1]) === 'null') $rule = 'array_key_exists(null, ...)';
        }
        if ($id === T_STRING && $name === 'null' && $prev === '[' && $next === ']') {
            $receiver = $tokens[$i - 2] ?? null;
            $operator = $tokens[$i - 3] ?? null;
            // Do not mistake [null] as a list literal for an offset.
            if ($receiver === ']' ||
                (is_array($receiver) && $receiver[0] === T_VARIABLE) ||
                (is_array($receiver) && $receiver[0] === T_STRING &&
                    is_array($operator) && in_array($operator[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON], true))) {
                $rule = 'null array offset';
            }
        }
        if ($id === T_STRING && $name === 'rfc7231' && is_array($prev) && $prev[0] === T_DOUBLE_COLON) {
            $receiver = $tokens[$i - 2] ?? null;
            if (is_array($receiver) && in_array(strtolower(ltrim($receiver[1], '\\')), ['datetime', 'datetimeimmutable', 'datetimeinterface'], true)) $rule = 'deprecated DateTime RFC7231 constant';
        }
        if ($id === T_STRING && in_array($name, ['__sleep', '__wakeup', '__debuginfo'], true) && is_array($prev) && $prev[0] === T_FUNCTION) $rule = 'review magic method ' . $value;
        if ($id === T_VARIABLE && $value === '$http_response_header') $rule = '$http_response_header';
        if (in_array($id, [T_INT_CAST, T_DOUBLE_CAST, T_BOOL_CAST, T_STRING_CAST], true) && preg_match('/^\(\s*(integer|double|boolean|binary)\s*\)$/i', $value)) $rule = 'non-canonical cast';
        if (in_array($id, [T_STRING, T_NAME_FULLY_QUALIFIED], true) && !$member && ($name === 'date_rfc7231' || str_starts_with($name, 'mhash_'))) $rule = 'deprecated constant';
        if (in_array($id, [T_STRING, T_NAME_FULLY_QUALIFIED], true) && $name === 'pdo' && is_array($next) && $next[0] === T_DOUBLE_COLON && is_array($arg) && preg_match('/^(MYSQL_ATTR_|PGSQL_ATTR_|PGSQL_TRANSACTION_|SQLITE_|ODBC_ATTR_|DBLIB_ATTR_|FB_ATTR_)/', $arg[1])) $rule = 'PDO driver constant';
        if ($id === T_STRING && $name === 'setaccessible' && $member && $next === '(') $rule = 'review setAccessible() receiver';
        if ($id === T_CONSTANT_ENCAPSED_STRING && preg_match('~(?:PHPMailerAutoload|class\.phpmailer|class\.smtp)\.php~i', $value)) $rule = 'review legacy mail loader reference';
        if ($rule !== null) {
            ++$findings;
            printf("%s:%d: %s\n", substr($path, strlen($root) + 1), $line, $rule);
        }
    }
}
if ($scanned === 0) { fwrite(STDERR, "No PHP files scanned\n"); exit(2); }
printf("PHP files scanned: %d; review findings: %d\n", $scanned, $findings);
exit($findings === 0 ? 0 : 1);
