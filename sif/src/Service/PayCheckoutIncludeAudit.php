<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Read-only dependency audit: never require/execute untrusted checkout PHP.
 * Literal include paths are resolved against plausible legacy CWDs; dynamic
 * includes remain explicitly unresolved and require runtime validation.
 */
final class PayCheckoutIncludeAudit
{
    public static function inspect(string $runtime, ?array $entrypoints = null, array $dynamicImports = []): array
    {
        $root = realpath($runtime);
        if ($root === false || !is_dir($root)) {
            throw new \RuntimeException('PAY_CHECKOUT_RUNTIME_MISSING');
        }
        $root = rtrim($root, DIRECTORY_SEPARATOR);
        $paths = [];
        if ($entrypoints === null) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') $paths[] = $file->getPathname();
            }
        } else {
            foreach ($entrypoints as $relative) {
                $file = realpath(self::sourcePath($root, $relative));
                if (is_string($file) && str_starts_with($file, $root . DIRECTORY_SEPARATOR)
                    && is_file($file) && pathinfo($file, PATHINFO_EXTENSION) === 'php') $paths[] = $file;
            }
        }
        $missing = [];
        $dynamic = 0;
        $operations = 0;
        $visited = [];
        $dynamicSources = [];
        $recognizedDynamic = [];
        for ($cursor = 0; $cursor < count($paths); ++$cursor) {
            $path = realpath($paths[$cursor]);
            if (!is_string($path) || isset($visited[$path])
                || !str_starts_with($path, $root . DIRECTORY_SEPARATOR)) continue;
            $visited[$path] = true;
            $relative = ltrim(substr($path, strlen($root)), DIRECTORY_SEPARATOR);
            $tokens = token_get_all((string) file_get_contents($path));
            $size = count($tokens);
            for ($i = 0; $i < $size; ++$i) {
                $token = $tokens[$i];
                if (!is_array($token)
                    || !in_array($token[0], [T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE], true)) {
                    continue;
                }
                ++$operations;
                $value = self::literalPath($tokens, $i + 1, $path, $root);
                if ($value === null) {
                    $normalizedRelative = self::logicalPath(str_replace('\\', '/', $relative));
                    $declared = $dynamicImports[$normalizedRelative . ':' . ($token[2] ?? 0)] ?? null;
                    $covered = is_array($declared) && isset($declared['sha256'], $declared['targets'])
                        && hash_equals($declared['sha256'], hash_file('sha256', $path))
                        && is_array($declared['targets']) && $declared['targets'] !== [];
                    if ($covered) {
                        foreach ($declared['targets'] as $target => $sha256) {
                            $resolved = realpath(self::sourcePath($root, $target));
                            if ($resolved === false || !is_file($resolved)
                                || !str_starts_with($resolved, $root . DIRECTORY_SEPARATOR)
                                || !hash_equals($sha256, hash_file('sha256', $resolved))) {
                                $covered = false;
                                break;
                            }
                        }
                    }
                    if ($covered) {
                        $recognizedDynamic[] = ['source' => $normalizedRelative, 'line' => $token[2],
                            'scope' => 'pinned_vendor_loader_and_target_inventory_not_runtime_execution'];
                        continue;
                    }
                    ++$dynamic;
                    $dynamicSources[] = ['source' => $relative, 'line' => $token[2] ?? 0];
                    continue;
                }

                $found = false;
                $bases = [dirname($path), $root, $root . '/ajax', $root . '/inc'];
                foreach ($bases as $base) {
                    $candidate = self::isAbsolute($value) ? $value : $base . '/' . $value;
                    $resolved = realpath($candidate);
                    // A dependency outside the private staged runtime is not
                    // an acceptable way to satisfy this release gate.
                    if (is_string($resolved) && is_file($resolved)
                        && str_starts_with($resolved, $root . DIRECTORY_SEPARATOR)) {
                        $found = true;
                        if ($entrypoints !== null && pathinfo($resolved, PATHINFO_EXTENSION) === 'php') {
                            $paths[] = $resolved;
                        }
                        break;
                    }
                }
                if (!$found) $missing[] = [
                    'source' => $relative,
                    'line' => $token[2] ?? 0,
                    'include' => $value,
                ];
            }
        }
        usort($missing, static fn (array $a, array $b): int =>
            strcmp($a['source'] . ':' . $a['line'], $b['source'] . ':' . $b['line']));
        return [
            'ok' => $missing === [],
            'scope' => 'literal_include_statics_only',
            'include_operations' => $operations,
            'dynamic_includes_pending' => $dynamic,
            'dynamic_include_sources' => $dynamicSources,
            'recognized_vendor_dynamic_imports' => $recognizedDynamic,
            'checked_php_files' => count($visited),
            'checked_php_sources' => array_map(static fn (string $file): string =>
                str_replace('\\', '/', substr($file, strlen($root) + 1)), array_keys($visited)),
            'missing_count' => count($missing),
            'missing' => $missing,
            'production_authorized' => false,
        ];
    }

    private static function skipWhitespace(array $tokens, int $index): int
    {
        while (isset($tokens[$index]) && is_array($tokens[$index])
            && $tokens[$index][0] === T_WHITESPACE) ++$index;
        return $index;
    }

    private static function isAbsolute(string $path): bool
    {
        return str_starts_with($path, '/')
            || preg_match('~^[A-Za-z]:[\\\\/]~', $path) === 1;
    }

    /** Map stable manifest IDs to physical sources; generated PAY stays flat. */
    public static function sourcePath(string $root, string $logical): string
    {
        if ($logical === '' || str_contains($logical, "\0") || str_contains($logical, '\\')
            || str_starts_with($logical, '/')
            || preg_match('~(?:^|/)(?:\.|\.\.)(?:/|$)~D', $logical)
            || preg_match('~^[a-z][a-z0-9+.-]*:~i', $logical)) {
            throw new \InvalidArgumentException('Invalid internal WEB file path');
        }
        if (!is_file($root . '/app/PrismaWebLayout.php') || !is_dir($root . '/public')) {
            return $root . '/' . $logical;
        }
        if (preg_match('~^(?:app|public|vendor)/~D', $logical)) return $root . '/' . $logical;
        if (str_starts_with($logical, 'regal/dompdf/')) {
            return $root . '/vendor/dompdf/' . substr($logical, strlen('regal/dompdf/'));
        }
        if (preg_match('~^(?:inc|checkout-support|templates|scripts)(?:/|$)~D', $logical)
            || (!str_contains($logical, '/') && str_ends_with($logical, '.php')
                && !preg_match('~^(?:index|pagina(?:_[^/]+)?|resposta[A-Za-z0-9_-]*|realitzaPagament[A-Za-z0-9_-]*|uc116-acceptar-oferta)\.php$~D', $logical))) {
            return $root . '/app/' . $logical;
        }
        return $root . '/public/' . $logical;
    }

    private static function logicalPath(string $relative): string
    {
        if (str_starts_with($relative, 'vendor/dompdf/')) {
            return 'regal/dompdf/' . substr($relative, strlen('vendor/dompdf/'));
        }
        if (str_starts_with($relative, 'app/')) return substr($relative, 4);
        if (str_starts_with($relative, 'public/')) return substr($relative, 7);
        return $relative;
    }

    /**
     * Parse a deliberately limited internal path expression without eval/require.
     * Any variable, arbitrary function or unsupported expression stays pending.
     */
    private static function literalPath(array $tokens, int $index, string $path, string $root): ?string
    {
        $expression = '';
        for (; isset($tokens[$index]); ++$index) {
            $token = $tokens[$index];
            if ($token === ';') break;
            if (is_array($token)) {
                if (in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) continue;
                $expression .= $token[1];
            } else $expression .= $token;
        }
        return self::pathExpression($expression, $path, $root);
    }

    private static function pathExpression(string $expression, string $path, string $root): ?string
    {
        // Parentheses around the complete expression, never around a fragment.
        while (str_starts_with($expression, '(') && str_ends_with($expression, ')')) {
            $depth = 0; $quote = null; $escaped = false; $whole = true;
            for ($i = 0, $n = strlen($expression); $i < $n; ++$i) {
                $c = $expression[$i];
                if ($quote !== null) {
                    if ($escaped) $escaped = false;
                    elseif ($c === '\\') $escaped = true;
                    elseif ($c === $quote) $quote = null;
                    continue;
                }
                if ($c === "'" || $c === '"') { $quote = $c; continue; }
                if ($c === '(') ++$depth;
                elseif ($c === ')' && --$depth === 0 && $i !== $n - 1) { $whole = false; break; }
            }
            if (!$whole) break;
            $expression = substr($expression, 1, -1);
        }
        $literal = static function (string $value): ?string {
            if (strlen($value) < 2 || !in_array($value[0], ["'", '"'], true)
                || substr($value, -1) !== $value[0]) return null;
            $body = substr($value, 1, -1);
            if (str_contains($body, '$') || str_contains($body, '://') || str_contains($body, "\0")) return null;
            // Literal path strings in this contract contain no expression text.
            if (preg_match('~(?<!\\\\)' . preg_quote($value[0], '~') . '~', $body)) return null;
            return $value[0] === "'" ? str_replace(["\\'", '\\\\'], ["'", '\\'], $body) : stripcslashes($body);
        };
        if (preg_match('~^PrismaWebLayout::path\((.*)\)$~D', $expression, $m)) {
            $logical = $literal($m[1]);
            if ($logical === null) return null;
            try { return self::sourcePath($root, $logical); }
            catch (\InvalidArgumentException) { return null; }
        }
        if (preg_match('~^is_file\((.+)\)\?(.+):(.+)$~D', $expression, $m)) {
            $condition = self::pathExpression($m[1], $path, $root);
            $yes = self::pathExpression($m[2], $path, $root);
            $no = self::pathExpression($m[3], $path, $root);
            if ($condition === null || $yes === null || $no === null || $condition !== $yes) return null;
            return is_file($condition) ? $yes : $no;
        }
        $value = $literal($expression);
        if ($value !== null) return $value;
        if (preg_match('~^(__DIR__|dirname\(__DIR__(?:,([1-8]))?\))\.(.+)$~D', $expression, $m)) {
            $tail = $literal($m[3]);
            if ($tail === null) return null;
            $base = dirname($path);
            if ($m[1] !== '__DIR__') $base = dirname($base, (int) ($m[2] ?: 1));
            return $base . '/' . ltrim($tail, '/');
        }
        return null;
    }
}
