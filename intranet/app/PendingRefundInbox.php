<?php
declare(strict_types=1);

/** FAC-044. Read-only contract. Never infer ownership or reservations from WEB. */
final class PendingRefundInbox
{
    public static function read(string $actor): array
    {
        require_once __DIR__ . '/ConnexioIntranet.php';
        $db = new ConnexioIntranet();
        try {
            $db->connectarBD();
            // The private projection must apply case and document grants before serialization.
            $stmt = $db->prepare(
                'SELECT case_json FROM v_pending_refund_inbox_2178 WHERE BINARY actor_id = BINARY ? LIMIT 1001'
            );
            $stmt->bind_param('s', $actor);
            if (!$stmt->execute() || !$stmt->bind_result($json)) {
                throw new RuntimeException('Inbox unavailable');
            }
            $rows = [];
            while (($ok = $stmt->fetch()) === true) {
                if (count($rows) >= 1000 || !is_string($json)) {
                    throw new RuntimeException('Incomplete inbox');
                }
                $rows[] = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
            }
            if ($ok === false) throw new RuntimeException('Incomplete inbox');
            return $rows;
        } finally {
            try { $db->closeStmt(); } finally { $db->desconectarBD(); }
        }
    }
}
