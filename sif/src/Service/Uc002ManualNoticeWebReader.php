<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * Private UC002-only WEB reader: never reuse an unrestricted legacy writer.
 * Uses a separately provisioned SELECT-only database account.
 * No production binding in this staged development adapter.
 */
final class Uc002ManualNoticeWebReader
{
    public static function connect(string $environment, PDO $sif, array $config): PDO
    {
        $expected = match (strtolower(trim($environment))) {
            'development' => ['sif_dev', 'web_dev'],
            'preproduction' => ['sif_pre', 'web_pre'],
            'test' => ['sif_test_uc002_notice', 'sif_test_uc002_notice_web'],
            default => throw SifException::unavailable('UC002 WEB notice reader prohibited in this environment'),
        };

        $dsn = getenv('SIF_UC002_WEB_NOTICE_READER_DSN');
        $user = getenv('SIF_UC002_WEB_NOTICE_READER_USER');
        $password = getenv('SIF_UC002_WEB_NOTICE_READER_PASSWORD');
        if (!is_string($dsn) || trim($dsn) === ''
            || !is_string($user) || trim($user) === ''
            || !is_string($password) || $password === '') {
            throw SifException::unavailable('UC002 WEB notice SELECT-only credentials are not configured');
        }
        if ($dsn === (string) ($config['db']['dsn'] ?? '')
            || $dsn === (string) ($config['legacy_db']['dsn'] ?? '')) {
            throw SifException::conflict('UC002 notice reader cannot reuse the SIF or generic legacy connection');
        }

        $sifSchema = (string) $sif->query('SELECT DATABASE()')->fetchColumn();
        if ($sifSchema !== $expected[0]) {
            throw SifException::conflict('UC002 notice SIF schema is not verified');
        }

        $web = new PDO($dsn, $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $web->exec('SET NAMES utf8mb4');

        $webSchema = (string) $web->query('SELECT DATABASE()')->fetchColumn();
        if ($webSchema !== $expected[1]) {
            throw SifException::conflict('UC002 notice WEB schema is not verified');
        }
        if ($web->inTransaction()) {
            throw SifException::conflict('UC002 notice WEB reader must not inherit an open transaction');
        }
        return $web;
    }
}
