<?php
declare(strict_types=1);
require_once __DIR__ . '/InvoiceReadDatabaseConnection.php';

/** DEV-only first credential for the reviewed existing account. No role writer. */
final class IntranetDevCredentialWriter extends InvoiceReadDatabaseConnection
{
    protected function configurationPrefix(): string { return 'SIF_LEGACY_INTRANET_DB'; }
    protected function developmentDatabase(): string { return 'intra_dev'; }
    protected function testDatabase(): string { return 'sif_test_uc001_identity_intra'; }

    public function initialize(array $scope, string $credential): string
    {
        if (getenv('SIF_ENV') !== 'development' || strlen($credential) > 200 || $credential === '') {
            throw new RuntimeException('DEV_ACCOUNT_WRITE_NOT_ALLOWED');
        }
        try {
            // Reuse the canonical DSN parser/connection. This class deliberately
            // exposes one bounded write, not a general SQL execution interface.
            $this->connectarBD();
            $db = $this->connexio;
            $identity = $db->query('SELECT DATABASE(),@@server_uuid');
            $row = $identity->fetch_row();$identity->free();
            if ($row !== ['intra_dev', $scope['server_uuid']]) throw new RuntimeException('DEV_ACCOUNT_DATABASE_IDENTITY_MISMATCH');
            $engine = $db->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='usuaris'");
            $row = $engine->fetch_row();$engine->free();
            if ($row !== ['InnoDB']) throw new RuntimeException('DEV_ACCOUNT_TRANSACTIONAL_TABLE_REQUIRED');
            $visible = false;$grants = $db->query('SHOW GRANTS');
            while ($grant = $grants->fetch_row()) {
                if (preg_match('/^GRANT (.+) ON (?:\*\.\*|`intra_dev`\.\*|`intra_dev`\.`usuaris`) TO /', $grant[0], $match)
                    && (str_contains($match[1], 'ALL PRIVILEGES') || preg_match('/\bTRIGGER\b/', $match[1]))) $visible = true;
            }
            $grants->free();
            if (!$visible) throw new RuntimeException('DEV_ACCOUNT_METADATA_VISIBILITY_NOT_VERIFIED');
            $db->begin_transaction();
            $query = $db->prepare('SELECT ID,USUARI,PASSWORD FROM usuaris WHERE USUARI=? FOR UPDATE');
            $username = $scope['username'];$query->bind_param('s', $username);$query->execute();$query->store_result();
            if ($query->num_rows !== 1) throw new RuntimeException('DEV_ACCOUNT_NOT_UNIQUE');
            $query->bind_result($id, $actualUsername, $current);$query->fetch();$query->close();
            if ((int) $id !== $scope['account_id'] || $actualUsername !== $username) throw new RuntimeException('DEV_ACCOUNT_SELECTION_MISMATCH');
            // The locking read holds the table metadata lock until commit;
            // concurrent CREATE TRIGGER/ALTER cannot pass this verification.
            $metadata = $db->query("SELECT @@partial_revokes,(SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE EVENT_OBJECT_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE='usuaris')");
            $row = $metadata->fetch_row();$metadata->free();
            if ((int) $row[0] !== 0 || (int) $row[1] !== 0) throw new RuntimeException('DEV_ACCOUNT_METADATA_OR_TRIGGERS_BLOCKED');
            if ($current !== '') {
                $db->rollback();return 'ALREADY_CONFIGURED';
            }
            // Keep ANTIBUG and every other field unchanged. Never replace an
            // existing credential, assign roles or create an account implicitly.
            $query = $db->prepare('UPDATE usuaris SET PASSWORD=?,ANTIBUG=ANTIBUG WHERE ID=? AND BINARY USUARI=BINARY ? AND PASSWORD=\'\'');
            $accountId = $scope['account_id'];$query->bind_param('sis', $credential, $accountId, $username);$query->execute();
            $changed = $query->affected_rows;$query->close();
            if ($changed !== 1) throw new RuntimeException('DEV_ACCOUNT_EXACT_WRITE_COUNT_FAILED');
            $db->commit();return 'PREPARED_DEV_ACCOUNT';
        } catch (Throwable $error) {
            if ($this->connexio !== null) { try { $this->connexio->rollback(); } catch (Throwable $ignored) {} }
            throw $error;
        } finally { $this->desconectarBD(); }
    }
}
