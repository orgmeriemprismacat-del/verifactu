<?php
declare(strict_types=1);

/**
 * WEB Contacte only. Read the existing params authentication row without
 * exposing credentials through source code, the response, or logs.
 * Legacy WEB convention: VALOR = username|password|display-name.
 */
final class PublicContactSmtpCredentials
{
    private const TYPE = 'authNoReplyFormacio';

    /** @return array{username:string,password:string} */
    public static function read(mysqli $db): array
    {
        $stmt = $db->prepare(
            'SELECT VALOR FROM params WHERE TIPUS = ? '
            . 'AND DATAI <= CURRENT_TIMESTAMP '
            . 'AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP) LIMIT 2'
        );
        if (!$stmt) {
            throw new RuntimeException('WEB_CONTACT_SMTP_CONFIG_UNAVAILABLE');
        }
        try {
            $type = self::TYPE;
            if (!$stmt->bind_param('s', $type)
                || !$stmt->execute()
                || !$stmt->bind_result($raw)) {
                throw new RuntimeException('WEB_CONTACT_SMTP_CONFIG_UNAVAILABLE');
            }
            if ($stmt->fetch() !== true || !is_string($raw)) {
                throw new RuntimeException('WEB_CONTACT_SMTP_CONFIG_UNAVAILABLE');
            }
            $credentials = self::parse($raw);
            if ($stmt->fetch() !== null || $stmt->errno !== 0) {
                throw new RuntimeException('WEB_CONTACT_SMTP_CONFIG_UNAVAILABLE');
            }
            return $credentials;
        } finally {
            $stmt->close();
        }
    }

    /** @return array{username:string,password:string} */
    public static function parse(string $raw): array
    {
        $parts = explode('|', $raw);
        if (count($parts) !== 3
            || $parts[0] === '' || trim($parts[0]) !== $parts[0]
            || $parts[1] === '' || trim($parts[2]) === ''
            || strlen($parts[0]) > 190 || strlen($parts[1]) > 512
            || strlen($parts[2]) > 240
            || preg_match('/[\\x00-\\x1f\\x7f]/', implode('', $parts)) !== 0) {
            throw new RuntimeException('WEB_CONTACT_SMTP_CONFIG_UNAVAILABLE');
        }
        return ['username' => $parts[0], 'password' => $parts[1]];
    }
}
