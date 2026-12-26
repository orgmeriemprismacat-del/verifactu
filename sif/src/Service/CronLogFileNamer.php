<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Keep legacy cron reports untouched. Only a named, exact, non-symlinked
 * scripts/cron entrypoint (including fixed, allowlisted folders) writes a report
 * matching its readable name.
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
        $candidates = [$root . '/scripts/cron/' . $alias . '.php'];
        // Only the relocated AEAT jobs and manual QA jobs may use their fixed folders.
        // Old flat deployments retain the same name until FTP is reconciled.
        if (in_array($alias, ['factures-manuals-preflight', 'factures-manuals-qa-pura'], true)) {
            $candidates[] = $root . '/scripts/cron/proves/' . $alias . '.php';
        }
        if (in_array($alias, [
            'factures-enviar-registres-aeat',
            'factures-enviar-registres-aeat-lot20',
            'correus-incidencies-aeat',
        ], true)) {
            $candidates[] = $root . '/scripts/cron/aeat/' . $alias . '.php';
        }
        $realEntrypoint = realpath($entry);
        if ($realEntrypoint === false || is_link($entry)) {
            return $legacyName;
        }
        foreach ($candidates as $candidate) {
            if (!is_file($candidate) || is_link($candidate)) {
                continue;
            }
            $realAlias = realpath($candidate);
            if ($realAlias !== false && $realAlias === $candidate
                && $realAlias === $realEntrypoint) {
                return $alias . ($variant !== '' ? '-' . $variant : '') . '-last.json';
            }
        }
        return $legacyName;
    }
}
