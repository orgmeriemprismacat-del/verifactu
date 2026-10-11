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
    public static function inspect(string $runtime): array
    {
        $root = realpath($runtime);
        if ($root === false || !is_dir($root)) {
            throw new \RuntimeException('PAY_CHECKOUT_RUNTIME_MISSING');
        }
        $root = rtrim($root, DIRECTORY_SEPARATOR);
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );
        $missing = [];
        $dynamic = 0;
        $operations = 0;
        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') continue;
            $path = $file->getPathname();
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
                $value = self::literalPath($tokens, $i + 1, $path);
                if ($value === null) {
                    ++$dynamic;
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

    /**
     * Resolve only literal include paths:
     *   require 'foo.php';
     *   require __DIR__ . '/foo.php';
     *   require dirname(__DIR__) . '/foo.php';
     * Any other expression stays explicitly pending.
     */
    private static function literalPath(array $tokens, int $index, string $path): ?string
    {
        $index = self::skipWhitespace($tokens, $index);
        $wrapped = ($tokens[$index] ?? null) === '(';
        if ($wrapped) $index = self::skipWhitespace($tokens, $index + 1);

        $base = '';
        $token = $tokens[$index] ?? null;
        if (is_array($token) && $token[0] === T_DIR) {
            $base = dirname($path);
            $index = self::skipWhitespace($tokens, $index + 1);
        } elseif (is_array($token) && $token[0] === T_STRING
            && strtolower($token[1]) === 'dirname') {
            $index = self::skipWhitespace($tokens, $index + 1);
            if (($tokens[$index] ?? null) !== '(') return null;
            $index = self::skipWhitespace($tokens, $index + 1);
            if (!is_array($tokens[$index] ?? null)
                || $tokens[$index][0] !== T_DIR) return null;
            $index = self::skipWhitespace($tokens, $index + 1);
            if (($tokens[$index] ?? null) !== ')') return null;
            $base = dirname(dirname($path));
            $index = self::skipWhitespace($tokens, $index + 1);
        }
        if ($base !== '') {
            if (($tokens[$index] ?? null) !== '.') return null;
            $index = self::skipWhitespace($tokens, $index + 1);
        }
        $token = $tokens[$index] ?? null;
        if (!is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
            return null;
        }
        $quote = $token[1];
        $value = substr($quote, 1, -1);
        if ($value === '' || str_contains($value, '$')
            || str_contains($value, '://') || str_contains($value, "\0")) {
            return null;
        }

        $next = self::skipWhitespace($tokens, $index + 1);
        if ($wrapped) {
            if (($tokens[$next] ?? null) !== ')') return null;
            $next = self::skipWhitespace($tokens, $next + 1);
        }
        if (($tokens[$next] ?? null) !== ';') return null;
        return $base === '' ? $value : $base . '/' . ltrim($value, '/');
    }

}
