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
                $j = $i + 1;
                while ($j < $size && (
                    (is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE)
                    || $tokens[$j] === '('
                )) ++$j;
                if ($j >= $size || !is_array($tokens[$j])
                    || $tokens[$j][0] !== T_CONSTANT_ENCAPSED_STRING) {
                    ++$dynamic;
                    continue;
                }
                $raw = $tokens[$j][1];
                $value = substr($raw, 1, -1);
                if ($value === '' || str_contains($value, '$')
                    || str_contains($value, '://') || str_contains($value, "\0")) {
                    ++$dynamic;
                    continue;
                }
                $next = $j + 1;
                while ($next < $size && is_array($tokens[$next])
                    && $tokens[$next][0] === T_WHITESPACE) ++$next;
                if ($next < $size && !in_array($tokens[$next], [')',';'], true)) {
                    ++$dynamic;
                    continue;
                }
                $found = false;
                foreach ([dirname($path), $root, $root . '/ajax', $root . '/inc'] as $base) {
                    if (is_file($base . '/' . $value)) {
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
}
