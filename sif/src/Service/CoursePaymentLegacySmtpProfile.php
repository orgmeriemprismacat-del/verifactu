<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Legacy PrisMa CURS payment SMTP credentials, from WEB.params.
 *
 * Original: original/web/realitzaPagamentAutomatic.php, TIPUS
 * 'autentificacioPagament' between DATAI and DATAF, VALOR
 * containing "smtp-email|password|display-name".
 *
 * This class only reads the original WEB database. Never reveal the raw
 * VALOR, credential fields, query, PDO exception or actual sender in an
 * HTTP/CLI preflight result. Sending and DEV recipient redirection remain
 * the responsibility of the canonical private UC-058 worker.
 */
final class CoursePaymentLegacySmtpProfile
{
    public const SOURCE = 'WEB_PARAMS_AUTENTIFICACIO_PAGAMENT';

    /**
     * First rollout is DEV-only. Do not silently change PRE/PROD source.
     *
     * @return array{host:string,port:int,security:string,username:string,password:string,from_email:string,from_name:string,reply_to:string}
     */
    public function resolve(\PDO $web, string $environment): array
    {
        if ($environment !== 'development'
            || $web->inTransaction()
            || $web->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
            throw SifException::conflict('Legacy course SMTP source requires independent DEV read');
        }

        // Verify the connection points to web_dev, not another WEB schema
        // with a possibly valid but production-sensitive params table.
        $db = $web->query('SELECT DATABASE()');
        if (!$db instanceof \PDOStatement || $db->fetchColumn() !== 'web_dev') {
            throw SifException::conflict('Legacy course SMTP WEB database target invalid');
        }
        $stmt = $web->prepare(
            "SELECT VALOR FROM params
             WHERE TIPUS = ? AND DATAI <= CURRENT_TIMESTAMP
               AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)
             LIMIT 2"
        );
        if (!$stmt instanceof \PDOStatement || $stmt->execute(['autentificacioPagament']) !== true) {
            throw SifException::unavailable('Legacy course SMTP profile cannot be read');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) !== 1
            || !in_array($stmt->errorCode(), ['00000', '02000'], true)) {
            throw SifException::conflict('Legacy course SMTP profile missing or overlapping');
        }
        $raw = $rows[0]['VALOR'] ?? null;
        if (!is_string($raw) || strlen($raw) > 1024) {
            throw SifException::conflict('Legacy course SMTP profile malformed');
        }
        $parts = explode('|', $raw);
        if (count($parts) !== 3) {
            throw SifException::conflict('Legacy course SMTP profile malformed');
        }
        $username = strtolower(trim($parts[0]));
        $password = $parts[1];
        $senderName = trim($parts[2]);
        if (filter_var($username, FILTER_VALIDATE_EMAIL) === false
            || strlen($username) > 190
            || $password === '' || strlen($password) > 512
            || trim($password) === ''
            || $senderName === '' || strlen($senderName) > 255
            || strpbrk($raw, "\r\n\0") !== false) {
            throw SifException::conflict('Legacy course SMTP profile credentials invalid');
        }

        return [
            // Original Comvive SMTP transport (MailSMTPComvive.php):
            // host/port/TLS are transport settings, NOT secret credentials.
            'host' => 'prisma.cat',
            'port' => 587,
            'security' => 'tls',
            'username' => $username,
            'password' => $password,
            'from_email' => $username,
            'from_name' => $senderName,
            'reply_to' => $username,
        ];
    }

    /**
     * Safe, read-only diagnostics. Never return the credentials, mailbox or
     * VALOR. A readiness PASS does not prove SMTP connect/send acceptance.
     *
     * @return array{source:string,ready:bool,transport_verified:bool}
     */
    public function inspect(\PDO $web, string $environment): array
    {
        try {
            $this->resolve($web, $environment);
            $ready = true;
        } catch (\Throwable) {
            $ready = false;
        }
        return [
            'source' => self::SOURCE,
            'ready' => $ready,
            'transport_verified' => false,
        ];
    }
}
