<?php

declare(strict_types=1);

/**
 * Regression: existing WEB keyEncriptar is a legacy PHP AES/HMAC credential
 * (six-byte value in web_dev as documented 2026-11-17), not the strong secret
 * required by new, independent GP2/OTP/grant authentication formats.
 *
 * Scan all active PHP sources, not just one caller, so future new consumers
 * cannot introduce an arbitrary >=8-byte gate while checkout readers accept
 * the historic key. Immutable original/ and codi-drive/ are NOT executable
 * release sources; vendor code and tests are excluded from the scan.
 *
 * The test never opens MySQL, sends SMTP or reads actual credentials.
 */
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) exit(2);

$repo = dirname(__DIR__, 2);
$roots = [
    'sif/src', 'sif/scripts', 'sif/private/checkout-release',
    'web/app', 'web/public', 'intranet/app', 'intranet/public',
    'intranet-alumne', 'intranet-tutor', 'gestio',
];
$excludedNames = ['vendor', 'tests', 'test', '.git', 'node_modules', 'original', 'codi-drive'];
$scanned = 0;
$withLegacyReferences = 0;
$violations = [];
$pattern = <<<'REGEX'
~(?:
    strlen\s*\(\s*(?:\(string\)\s*)?
      (?:\$key(?:Encr|Encriptar|Encryption)?|\$rows\s*\[\s*0\s*\]\s*\[\s*['"]VALOR['"]\s*\])
    \s*\)\s*(?:<\s*8\b|<=\s*7\b)
  |
    8\s*>\s*strlen\s*\(\s*(?:\$key(?:Encr|Encriptar|Encryption)?|\$rows\s*\[\s*0\s*\]\s*\[\s*['"]VALOR['"]\s*\])\s*\)
)~ix
REGEX;

foreach ($roots as $relative) {
    $root = $repo . '/' . $relative;
    if (!is_dir($root) || is_link($root)) continue;
    $iter = new \RecursiveIteratorIterator(
        new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            static function (\SplFileInfo $entry) use ($excludedNames): bool {
                if ($entry->isLink()) return false;
                return !$entry->isDir() || !in_array($entry->getFilename(), $excludedNames, true);
            }
        )
    );
    foreach ($iter as $entry) {
        if (!$entry->isFile() || $entry->getExtension() !== 'php') continue;
        $source = file_get_contents($entry->getPathname());
        if (!is_string($source)) throw new \RuntimeException('Unreadable PHP source');
        ++$scanned;
        if (stripos($source, 'keyEncriptar') === false
            && stripos($source, '$keyEncr') === false) continue;
        ++$withLegacyReferences;
        if (preg_match_all($pattern, $source, $matches, PREG_OFFSET_CAPTURE) === false) {
            throw new \RuntimeException('Unable to inspect legacy key policy');
        }
        foreach ($matches[0] as $match) {
            $line = substr_count(substr($source, 0, $match[1]), "\n") + 1;
            $violations[] = [
                'path' => substr($entry->getPathname(), strlen($repo) + 1),
                'line' => $line,
            ];
        }
    }
}

$required = [
    'sif/src/Service/RedsysDeniedPaymentRetryLink.php' => [
        "trim(\$rows[0]['VALOR']) === ''",
        "strlen(\$rows[0]['VALOR']) > 512",
        "strlen(\$key) < 32", // GP2 only, must not loosen.
    ],
    'sif/src/Service/CoursePaymentContinuationLink.php' => [
        "trim(\$key) === ''",
        "strlen(\$key) > 512",
    ],
    'web/app/inc/LegacyPaymentToken.php' => [
        "final class LegacyPaymentToken",
        "if (\$decoded === false)",
    ],
    'sif/private/checkout-release/inc/LegacyPaymentToken.php' => [
        "final class LegacyPaymentToken",
        "if (\$decoded === false)",
    ],
    'web/app/inc/GroupedPaymentAccessToken.php' => [
        'strlen($keyEncr) < 32',
    ],
    'sif/private/checkout-release/inc/GroupedPaymentAccessToken.php' => [
        'strlen($keyEncr) < 32',
    ],
    'web/app/inc/PackConfirmationToken.php' => [
        'if ($idInscripcio === false || $keyEncr === \'\')',
    ],
    'sif/private/checkout-release/inc/PackConfirmationToken.php' => [
        'if ($idInscripcio === false || $keyEncr === \'\')',
    ],
];
foreach ($required as $file => $needles) {
    $source = file_get_contents($repo . '/' . $file);
    if (!is_string($source)) {
        $violations[] = ['path' => $file, 'reason' => 'MISSING'];
        continue;
    }
    foreach ($needles as $needle) {
        if (!str_contains($source, $needle)) {
            $violations[] = ['path' => $file, 'reason' => 'CONTRACT_CHANGED'];
        }
    }
}

sort($violations);
echo json_encode([
    'status' => $violations === [] ? 'PASS' : 'FAIL',
    'scanned_active_php' => $scanned,
    'files_referencing_legacy_key' => $withLegacyReferences,
    'legacy_min8_violations' => $violations,
    'gp2_32_byte_guard_preserved' => $violations === [],
    'no_database_or_smtp' => true,
], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
exit($violations === [] ? 0 : 1);
