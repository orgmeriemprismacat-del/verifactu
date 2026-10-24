<?php

declare(strict_types=1);

/**
 * Read-only UC-009 menu discovery, never a panel activation gate.
 * Adapted from codi-drive/intranet-actual/preflight-sif-registres-aeat-menu.php
 * at 78e6878c15b86092f80fc294c69df74a97a77d6c, blob
 * 8582d4dc05a6ec33b17ec71374003ea950709375. The source remains untouched.
 */
final class SifAeatMenuDiscovery
{
    private const TARGET = '/sif-registres-aeat.php';
    private const COLUMNS = 'ID, ICONA, NOM, NIVELL, URL, ID_NIVELL_PARE, ROLS_VISUALITZAR, ORDRE';

    /**
     * Uses ConnexioIntranet's existing prepared-reader API. An object boundary
     * permits deterministic test doubles without mysqli or a live database.
     * This method owns the connection lifecycle; do not pass a shared connection.
     */
    public static function inspect(object $connection): array
    {
        $result = self::failure();
        // Non-strict driver warnings must not bypass the redacted JSON contract.
        set_error_handler(static function (): never {
            throw new RuntimeException('Menu reader warning');
        });
        try {
            $connection->connectarBD();
            $existing = self::rows($connection,
                'SELECT ' . self::COLUMNS . ' FROM apartats WHERE URL = ? ORDER BY ID',
                's', [self::TARGET]);
            foreach ($existing as $row) {
                if ($row['url'] !== self::TARGET) {
                    throw new RuntimeException('Unexpected menu lookup result');
                }
            }
            $candidates = self::rows($connection,
                'SELECT ' . self::COLUMNS . ' FROM apartats'
                    . ' WHERE NOM LIKE ? OR NOM LIKE ? OR URL LIKE ? OR URL LIKE ?'
                    . ' ORDER BY NIVELL, ID_NIVELL_PARE, ORDRE, ID',
                'ssss', ['%Factur%', '%AEAT%', '%sif%', '%aeat%']);
            $count = count($existing);
            $result = [
                // Historical meaning: discovery succeeded without duplicate targets.
                // An absent target is NOT readiness; see menu_entry_unique/exitCode.
                'ok' => $count <= 1,
                'scope' => 'uc-009-intranet-menu-discovery',
                'read_only' => true,
                'target_url' => self::TARGET,
                'discovery_complete' => true,
                'menu_entry_unique' => $count === 1,
                'ready_to_activate' => false,
                'panel_runtime' => 'UC009_PANEL_PENDING_CUTOVER',
                'existing_target' => $existing,
                'candidates' => $candidates,
                'existing_target_count' => $count,
                'candidate_count' => count($candidates),
                'status' => match (true) {
                    $count === 1 => 'ALREADY_PRESENT',
                    $count > 1 => 'DUPLICATE_TARGET_URL',
                    default => 'CONFIRM_PARENT_ROLES_ORDER_BEFORE_INSERT',
                },
            ];
        } catch (Throwable) {
            // Never emit driver errors, credentials, DSNs, paths or partial results.
            $result = self::failure();
        } finally {
            try {
                $connection->desconectarBD();
            } catch (Throwable) {
                $result = self::failure();
            }
            restore_error_handler();
        }
        return $result;
    }

    public static function failure(): array
    {
        return [
            'ok' => false,
            'scope' => 'uc-009-intranet-menu-discovery',
            'read_only' => true,
            'target_url' => self::TARGET,
            'discovery_complete' => false,
            'menu_entry_unique' => false,
            'ready_to_activate' => false,
            'panel_runtime' => 'UC009_PANEL_PENDING_CUTOVER',
            'existing_target' => [],
            'candidates' => [],
            'existing_target_count' => 0,
            'candidate_count' => 0,
            'status' => 'DISCOVERY_FAILED',
            'error_code' => 'UC009_MENU_DISCOVERY_FAILED',
            'error' => 'AEAT menu discovery failed; check the private read-only configuration and schema.',
        ];
    }

    public static function exitCode(array $result): int
    {
        if (($result['discovery_complete'] ?? false) !== true) return 1;
        return ($result['ok'] ?? false) === true
            && ($result['menu_entry_unique'] ?? false) === true ? 0 : 2;
    }

    private static function rows(object $connection, string $sql, string $types, array $parameters): array
    {
        // Use the canonical reader's SELECT allowlist, not its raw mysqli handle.
        $statement = $connection->prepare($sql);
        if (!is_object($statement)) throw new RuntimeException('Menu statement unavailable');
        try {
            if ($statement->bind_param($types, ...$parameters) !== true
                || $statement->execute() !== true
                || $statement->store_result() !== true
                || $statement->bind_result($id, $icon, $name, $level, $url, $parent, $roles, $order) !== true) {
                throw new RuntimeException('Menu query failed');
            }
            $expectedRows = $statement->num_rows;
            if (!is_int($expectedRows) || $expectedRows < 0) {
                throw new RuntimeException('Menu row count unavailable');
            }
            $rows = [];
            while (true) {
                $fetched = $statement->fetch();
                // mysqli NULL can also mean truncation; verify the buffered count below.
                if ($fetched === null) break;
                if ($fetched !== true) throw new RuntimeException('Menu result failed');
                $row = [
                    'id' => (int) $id, 'icon' => (string) $icon, 'name' => (string) $name,
                    'level' => (int) $level, 'url' => (string) $url, 'parent_id' => (int) $parent,
                    'roles' => (string) $roles, 'order' => (int) $order,
                ];
                if ($row['id'] < 1) throw new RuntimeException('Invalid menu identifier');
                foreach (['icon', 'name', 'url', 'roles'] as $key) {
                    if (preg_match('//u', $row[$key]) !== 1) {
                        throw new RuntimeException('Invalid menu text encoding');
                    }
                }
                $rows[] = $row;
            }
            if (count($rows) !== $expectedRows) {
                throw new RuntimeException('Incomplete menu result');
            }
            return $rows;
        } finally {
            $connection->closeStmt();
        }
    }
}
