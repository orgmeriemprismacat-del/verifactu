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
        return self::matchesAlias($root, $alias)
            ? $alias . ($variant !== '' ? '-' . $variant : '') . '-last.json'
            : $legacyName;
    }

    private const FOLDERS = [
        'pagaments' => [
            'pagaments-redsys-processar-cua',
        ],
        'factures' => [
            'factures-generar-pdf',
            'correus-factures-manuals',
        ],
        'correus' => [
            'correus-confirmacio-pagament-curs',
            'correus-confirmacio-pagament-regal',
            'correus-resguards-pack-grup',
            'correus-pagaments-denegats',
            'avisos-interns-curs-preparar-cua',
            'correus-avisos-interns-curs',
            'correus-descomptes-documentals',
            'correus-validacions-usoc',
            'correus-docent-novell',
        ],
        'devolucions' => [
            'devolucions-conciliar-cobraments',
            'devolucions-conciliar-principal-regal',
            'devolucions-acreditar-titularitat',
            'devolucions-preparar-titularitat',
            'devolucions-publicar-peticions',
        ],
        'supervisio' => [
            'alertes-errors-workers',
        ],
        'aeat' => [
            'factures-enviar-registres-aeat',
            'factures-enviar-registres-aeat-lot20',
            'correus-incidencies-aeat',
        ],
        'proves' => [
            'factures-manuals-preflight',
            'factures-manuals-qa-pura',
        ],
    ];

    /** Exact, private, non-symlinked alias; old flat entrypoints remain valid. */
    public static function matchesAlias(string $root, string $alias): bool
    {
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $alias) !== 1) {
            return false;
        }
        $root = realpath($root);
        if ($root === false) return false;
        $entry = $_SERVER['SCRIPT_FILENAME'] ?? null;
        $active = [];
        if (is_string($entry) && $entry !== '' && is_link($entry)) return false;
        if (is_string($entry) && $entry !== '') {
            $active[] = realpath($entry);
        }
        // Some PHP-file schedulers include the selected entrypoint from a
        // launcher. Use only a live PHP call stack, never a request/env path.
        // All actual cron entrypoints enforce CLI independently.
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            $file = $frame['file'] ?? null;
            if (is_string($file) && !is_link($file)) $active[] = realpath($file);
        }
        $candidates = [$root . '/scripts/cron/' . $alias . '.php'];
        foreach (self::FOLDERS as $folder => $aliases) {
            if (in_array($alias, $aliases, true)) {
                $candidates[] = $root . '/scripts/cron/' . $folder . '/' . $alias . '.php';
            }
        }
        foreach ($candidates as $candidate) {
            if (!is_file($candidate) || is_link($candidate)) {
                continue;
            }
            $realAlias = realpath($candidate);
            if ($realAlias !== false && $realAlias === $candidate
                && in_array($realAlias, $active, true)) {
                return true;
            }
        }
        return false;
    }
}
