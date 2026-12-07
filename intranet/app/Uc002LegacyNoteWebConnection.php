<?php

declare(strict_types=1);

/**
 * Independent, tightly pinned WEB account for UC-002 payment notes.
 * ConnexioWeb is SELECT-only and MUST NOT be converted into a writer.
 *
 * Only after deployment DBA verifies minimum MySQL grants:
 *   SELECT(ID,pag_observacions,forma_pagament), UPDATE(pag_observacions,forma_pagament)
 *     on WEB.inscripcions;
 *   SELECT, INSERT on uc002_payment_note_command;
 *   SELECT, INSERT and UPDATE(STATUS) on uc002_payment_note_outbox.
 * The UPDATE privilege is used ONLY to cancel stale or duplicate HOLD_POLICY
 * intents inside the same enrollment-locked WEB transaction.
 * The connection itself is not proof of grants or live schema readiness.
 */
final class Uc002LegacyNoteWebConnection
{
    public static function connect(): PDO
    {
        $environment = strtolower(trim((string) (getenv('SIF_ENV') ?: '')));
        $expected = match ($environment) {
            'development' => 'web_dev',
            'preproduction' => 'web_pre',
            'test' => 'sif_test_uc002_note_web',
            default => throw new RuntimeException('UC002 notes WEB writer prohibited in this environment', 503),
        };

        $dsn = getenv('SIF_UC002_WEB_NOTE_WRITER_DSN');
        $username = getenv('SIF_UC002_WEB_NOTE_WRITER_USER');
        $password = getenv('SIF_UC002_WEB_NOTE_WRITER_PASSWORD');
        if (!is_string($dsn) || !str_starts_with($dsn, 'mysql:')
            || !is_string($username) || trim($username) === ''
            || !is_string($password) || $password === '') {
            throw new RuntimeException('UC002 notes WEB writer credentials unavailable', 503);
        }
        foreach ([
            'SIF_LEGACY_DB_USER',
            'SIF_DB_USER',
            'SIF_UC002_WEB_NOTICE_READER_USER',
        ] as $other) {
            $candidate = getenv($other);
            if (is_string($candidate) && $candidate !== ''
                && strcasecmp($username, $candidate) === 0) {
                throw new RuntimeException('UC002 notes cannot reuse a generic/fiscal reader or writer', 503);
            }
        }
        // The database name is not a browser-controlled hint or app default.
        $segments = explode(';', substr($dsn, 6));
        $settings = [];
        foreach ($segments as $segment) {
            if ($segment === '' || !str_contains($segment, '=')) {
                throw new RuntimeException('UC002 notes DSN is not explicit', 503);
            }
            [$key, $value] = array_map('trim', explode('=', $segment, 2));
            if (!in_array($key, ['host', 'port', 'dbname', 'charset'], true)
                || $value === '' || isset($settings[$key])) {
                throw new RuntimeException('UC002 notes DSN option rejected', 503);
            }
            $settings[$key] = $value;
        }
        if (($settings['dbname'] ?? '') !== $expected
            || ($settings['charset'] ?? '') !== 'utf8mb4'
            || !isset($settings['host'])
            || ($environment === 'test'
                && !in_array($settings['host'], ['127.0.0.1', 'localhost', '::1'], true))) {
            throw new RuntimeException('UC002 notes WEB schema mismatch', 503);
        }
        if (isset($settings['port']) && (!ctype_digit($settings['port'])
            || (int) $settings['port'] < 1 || (int) $settings['port'] > 65535)) {
            throw new RuntimeException('UC002 notes port invalid', 503);
        }

        try {
            $web = new PDO($dsn, $username, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            if ((string) $web->query('SELECT DATABASE()')->fetchColumn() !== $expected) {
                throw new RuntimeException('UC002 notes actual WEB database differs from pinned schema', 503);
            }
            return $web;
        } catch (PDOException $error) {
            throw new RuntimeException('UC002 notes WEB writer connection rejected', 503, $error);
        }
    }
}
