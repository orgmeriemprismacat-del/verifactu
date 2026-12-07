<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Keep legacy cron reports untouched. Only a named, exact, non-symlinked
 * scripts/cron/*.php entrypoint writes a report matching its readable name.
 * No arbitrary filename or path is ever accepted from the environment.
 */
final class CronLogFileNamer
{
    public static function forAlias(
        string $root,
        string $alias,
        string $legacyName,
        string $variant = ''
    ): string {
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $alias) !== 1
            || ($variant !== '' && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $variant) !== 1)) {
            return $legacyName;
        }
        $entry = $_SERVER['SCRIPT_FILENAME'] ?? null;
        if (!is_string($entry) || $entry === '') {
            return $legacyName;
        }
        $candidate = $root . '/scripts/cron/' . $alias . '.php';
        // A renamed alias is a deployment, not a request to redirect any log.
        if (!is_file($candidate) || is_link($candidate)) {
            return $legacyName;
        }
        $realAlias = realpath($candidate);
        $realEntrypoint = realpath($entry);
        if ($realAlias === false || $realEntrypoint === false
            || $realAlias !== $realEntrypoint) {
            return $legacyName;
        }
        return $alias . ($variant !== '' ? '-' . $variant : '') . '-last.json';
    }
}
