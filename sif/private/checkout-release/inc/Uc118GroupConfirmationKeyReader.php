<?php
declare(strict_types=1);

/**
 * UC-118: read the existing WEB confirmation secret BEFORE reserving IDPAG.
 * No key derivation, migration, writes or policy changes; the existing
 * keyEncriptar is still used by the legacy group confirmation envelope.
 */
final class Uc118GroupConfirmationKeyReader
{
    public static function read(mysqli|WebReadOnlySession $db): string
    {
        $stmt = $db->prepare(
            'SELECT VALOR FROM params WHERE TIPUS = ? '
            . 'AND DATAI <= CURRENT_TIMESTAMP '
            . 'AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP) LIMIT 2'
        );
        if (!$stmt) {
            throw new RuntimeException('UC118_GROUP_CONFIRMATION_KEY_UNAVAILABLE');
        }
        try {
            $type = 'keyEncriptar';
            if (!$stmt->bind_param('s', $type)
                || !$stmt->execute()
                || !$stmt->bind_result($key)) {
                throw new RuntimeException('UC118_GROUP_CONFIRMATION_KEY_UNAVAILABLE');
            }
            if ($stmt->fetch() !== true || $stmt->errno !== 0
                || !is_string($key) || $key === '' || strlen($key) > 4096) {
                throw new RuntimeException('UC118_GROUP_CONFIRMATION_KEY_UNAVAILABLE');
            }
            $firstKey = $key;
            // A second active key, partial fetch, or failed EOF cannot mint
            // an enrollment bearer. mysqli_stmt::fetch() returns NULL only
            // for clean EOF; FALSE is a SQL failure even with errno=0.
            if ($stmt->fetch() !== null || $stmt->errno !== 0) {
                throw new RuntimeException('UC118_GROUP_CONFIRMATION_KEY_UNAVAILABLE');
            }
            return $firstKey;
        } finally {
            $stmt->close();
        }
    }
}
