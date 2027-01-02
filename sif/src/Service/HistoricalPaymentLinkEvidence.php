<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Read-only attestation of an exact original legacy link.
 *
 * The old CBC MAC did not cover its IV. Only an independently audited
 * fingerprint of the complete original token may extend disclosure authority.
 * The index is private, operator-provided evidence, not a payment credential.
 * Never learn fingerprints from incoming requests or modify the index here.
 */
final class HistoricalPaymentLinkEvidence
{
    private const CONTEXT = 'PRISMA|PAY|LEGACY-LINK-EVIDENCE|1|';
    private const ROUTES = [
        'CURS' => 'pagament',
        'PACK' => 'pagaments',
        'GRUP' => 'pagaments',
        'REGAL' => 'regal/pagament',
    ];
    private const MAX_SHARD_BYTES = 2_097_152;

    public static function attests(string $route, string $token, array $scope): bool
    {
        return self::matches(dirname(__DIR__, 2) . '/private/historical-payment-link-evidence',
            (string) getenv('SIF_ENV'), $route, $token, $scope);
    }

    /** Independent exact-link evidence may be consulted before reading a matrícula.
     * Never treat an incoming CBC locator as authenticated merely by decrypting it. */
    public static function originalScope(string $route, string $token): ?array
    {
        return self::lookup(dirname(__DIR__, 2) . '/private/historical-payment-link-evidence',
            (string) getenv('SIF_ENV'), $route, $token);
    }

    private static function matches(string $root, string $environment, string $route, string $token, array $scope): bool
    {
        $original = self::lookup($root, $environment, $route, $token);
        return $original !== null && $original['source'] === ($scope['source'] ?? null)
            && $original['idpag'] === ($scope['idpag'] ?? null);
    }

    private static function lookup(string $root, string $environment, string $route, string $token): ?array
    {
        if (!in_array($route, self::ROUTES, true)
            || !in_array($environment, ['development','preproduction','production'], true)
            || !HistoricalPaymentAccess::legacyShape($token)) {
            return null;
        }

        $digest = hash('sha256', self::CONTEXT . $environment . '|' . $route . '|' . $token);
        $directory = $root . '/' . $environment;
        $expected = $directory . '/' . substr($digest, 0, 2) . '.tsv';
        // Fixed private location only. No path, URL, filename or fingerprint
        // is supplied by the browser. Reject redirected/symlinked evidence.
        if (realpath($root) !== $root || realpath($directory) !== $directory
            || realpath($expected) !== $expected || !is_file($expected)) {
            return null;
        }

        $file = @fopen($expected, 'rb');
        if ($file === false) return null;
        try {
            $stat = fstat($file);
            if (!is_array($stat) || ($stat['mode'] & 0170000) !== 0100000
                || $stat['size'] < 1 || $stat['size'] > self::MAX_SHARD_BYTES) {
                return null;
            }
            $data = stream_get_contents($file, self::MAX_SHARD_BYTES + 1);
            if (!is_string($data) || strlen($data) !== $stat['size']
                || strlen($data) > self::MAX_SHARD_BYTES || !str_ends_with($data, "\n")) {
                return null;
            }
            $matched = null;
            $prior = '';
            foreach (explode("\n", substr($data, 0, -1)) as $line) {
                // A sealed shard is strictly sorted and unique. Reject
                // malformed/conflicting evidence rather than partly using it.
                if (preg_match('/^([a-f0-9]{64})\t(CURS|PACK|GRUP|REGAL)\t([1-9][0-9]{0,18})$/D', $line, $m) !== 1
                    || !str_starts_with($m[1], substr($digest, 0, 2))
                    || strcmp($prior, $m[1]) >= 0) {
                    return null;
                }
                $prior = $m[1];
                if (hash_equals($digest, $m[1])) {
                    if ((self::ROUTES[$m[2]] ?? null) !== $route || (string)(int)$m[3] !== $m[3]) return null;
                    $matched = ['source' => $m[2], 'idpag' => (int)$m[3]];
                }
            }
            return $matched;
        } finally {
            fclose($file);
        }
    }
}
