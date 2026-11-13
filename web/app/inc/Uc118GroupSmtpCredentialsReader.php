<?php
declare(strict_types=1);

/**
 * UC-118: fail-closed read of the two EXISTING WEB group-mail accounts.
 * One pre-IDPAG read replaces a reused, unchecked legacy prepared statement.
 * Never changes recipients, template, SMTP transport or delivery policy.
 */
final class Uc118GroupSmtpCredentialsReader
{
    private const TYPES = [
        'autentificacioInscripcioCopiaInscripcionsFormacio',
        'autentificacioInscripcio',
    ];

    /** @return array<string, array{0:string,1:string,2:string}> */
    public static function read(mysqli $db): array
    {
        $stmt = $db->prepare(
            'SELECT TIPUS, VALOR FROM params WHERE TIPUS IN (?, ?) '
            . 'AND DATAI <= CURRENT_TIMESTAMP '
            . 'AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP) LIMIT 3'
        );
        if (!$stmt) {
            throw new RuntimeException('UC118_GROUP_SMTP_CONFIG_UNAVAILABLE');
        }
        try {
            $copyType = self::TYPES[0];
            $generalType = self::TYPES[1];
            if (!$stmt->bind_param('ss', $copyType, $generalType)
                || !$stmt->execute()
                || !$stmt->bind_result($type, $raw)) {
                throw new RuntimeException('UC118_GROUP_SMTP_CONFIG_UNAVAILABLE');
            }
            $accounts = [];
            while (($fetched = $stmt->fetch()) === true) {
                if (!is_string($type) || !in_array($type, self::TYPES, true)
                    || isset($accounts[$type]) || !is_string($raw)) {
                    throw new RuntimeException('UC118_GROUP_SMTP_CONFIG_UNAVAILABLE');
                }
                // Preserve the original legacy three-field mapping. Values
                // after the third separator were ignored by the old reader.
                $parts = explode('|', $raw);
                if (count($parts) < 3 || $parts[0] === ''
                    || $parts[1] === '' || $parts[2] === '') {
                    throw new RuntimeException('UC118_GROUP_SMTP_CONFIG_UNAVAILABLE');
                }
                $accounts[$type] = [$parts[0], $parts[1], $parts[2]];
            }
            // A connection error (false), even with errno 0, isn't EOF.
            if ($fetched !== null || $stmt->errno !== 0
                || count($accounts) !== count(self::TYPES)) {
                throw new RuntimeException('UC118_GROUP_SMTP_CONFIG_UNAVAILABLE');
            }
            return $accounts;
        } finally {
            $stmt->close();
        }
    }
}
