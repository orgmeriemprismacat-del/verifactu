<?php
declare(strict_types=1);

/** Narrow self-only preference persistence; never a generic SQL writer. */
final class IntranetMenuPreferenceWriter
{
    public static function save(string $username, string $sessionCredential, int $value): void
    {
        if (getenv('INTRA_LEGACY_MENU_WRITE_ENABLED') !== '1'
            || !in_array($value, [0, 1], true)
            || $username === '' || strlen($username) > 120 || $sessionCredential === '') {
            throw new RuntimeException('Menu preference unavailable', 503);
        }
        require_once __DIR__ . '/ConnexioIntranet.php';
        $connection = new ConnexioIntranet();
        $update = null;
        $check = null;
        try {
            $connection->connectarBD();
            $db = $connection->connexio;
            if (!$db instanceof mysqli) throw new RuntimeException('No DB', 503);
            // SELECT-only ConnexioIntranet::prepare is not bypassed generally:
            // this is the single allowlisted UPDATE, bound to the same user
            // AND credential that comprovarSessio.php just revalidated.
            $update = $db->prepare(
                'UPDATE usuaris SET MENU_EXT = ? WHERE USUARI = ? AND PASSWORD = ?'
            );
            if (!$update instanceof mysqli_stmt) throw new RuntimeException('SQL update denied', 503);
            $update->bind_param('iss', $value, $username, $sessionCredential);
            if (!$update->execute()) throw new RuntimeException('SQL update failed', 503);
            $update->close();
            $update = null;
            // A no-op (same value) has affected_rows=0: verify persistence
            // instead of assuming success or relying on response echoes.
            $check = $db->prepare(
                'SELECT MENU_EXT FROM usuaris WHERE USUARI = ? AND PASSWORD = ? LIMIT 2'
            );
            if (!$check instanceof mysqli_stmt) throw new RuntimeException('SQL verification denied', 503);
            $check->bind_param('ss', $username, $sessionCredential);
            $check->execute();
            $check->bind_result($stored);
            $rows = [];
            while ($check->fetch()) $rows[] = (string) $stored;
            if (count($rows) !== 1 || $rows[0] !== (string) $value)
                throw new RuntimeException('Preference not confirmed', 503);
        } catch (Throwable $error) {
            throw new RuntimeException('Preference update unavailable', 503, $error);
        } finally {
            if ($update instanceof mysqli_stmt) $update->close();
            if ($check instanceof mysqli_stmt) $check->close();
            $connection->desconectarBD();
        }
    }
}
