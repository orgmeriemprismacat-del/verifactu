<?php
declare(strict_types=1);

/**
 * Read-only SIF incident snapshot -> INTRANET operational notification inbox.
 *
 * The caller MUST obtain each page from the signed SIF internal API. This class
 * cannot receive source data from an unauthenticated browser endpoint.
 * SIF remains the sole owner of incident state; INTRANET only stores a projection.
 */
final class SifIncidentNotificationProjection
{
    /** @var list<int> */
    private array $allowedRoleIds;

    public function __construct(private PDO $db, array $allowedRoleIds)
    {
        $roles = [];
        foreach ($allowedRoleIds as $role) {
            $value = filter_var($role, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($value === false) {
                throw new InvalidArgumentException('Invalid authorized role ID');
            }
            $roles[$value] = $value;
        }
        if ($roles === []) {
            throw new InvalidArgumentException('Recipient role allowlist must not be empty');
        }
        $this->allowedRoleIds = array_values($roles);
    }

    /**
     * Project a redacted, HMAC-authenticated SIF page.
     * @return array{processed:int,skipped:int,assigned:int}
     */
    public function applyPage(array $payload): array
    {
        if (($payload['ok'] ?? false) !== true || !is_array($payload['incidents'] ?? null)) {
            throw new DomainException('Untrusted or failed SIF incident response');
        }
        if ($this->db->inTransaction()) {
            throw new LogicException('Notification projection requires an owned transaction');
        }

        $processed = 0;
        $skipped = 0;
        $assigned = 0;
        $this->db->beginTransaction();
        try {
            foreach ($payload['incidents'] as $raw) {
                if (!is_array($raw)) {
                    throw new DomainException('Invalid incident item');
                }
                $incident = self::normalize($raw);
                $stmt = $this->db->prepare(
                    "INSERT INTO notificacions
                       (UUID_NOTIFICACIO, ORIGEN_SISTEMA, ID_EVENT_ORIGEN,
                        UUID_INCIDENCIA_SIF, CORRELATION_ID, CATEGORIA, CODI,
                        SEVERITAT, ESTAT_ORIGEN, TITOL, MISSATGE, RECURS_TIPUS,
                        RECURS_ID, URL_DESTI, ACCIO_REQUERIDA, OCCURRED_AT, SYNCED_AT)
                     VALUES (?, 'SIF', ?, ?, ?, 'SIF_INCIDENT', ?, ?, ?,
                             'Incidència operativa SIF',
                             'Consulta el panell d incidències del SIF per gestionar aquesta incidència.',
                             'SIF_INCIDENT', ?, NULL, ?, ?, NOW(6))
                     ON DUPLICATE KEY UPDATE
                         UUID_INCIDENCIA_SIF = VALUES(UUID_INCIDENCIA_SIF),
                         SEVERITAT = VALUES(SEVERITAT),
                         ESTAT_ORIGEN = VALUES(ESTAT_ORIGEN),
                         CODI = VALUES(CODI),
                         CORRELATION_ID = VALUES(CORRELATION_ID),
                         ACCIO_REQUERIDA = VALUES(ACCIO_REQUERIDA),
                         SYNCED_AT = NOW(6)"
                );
                $stmt->execute([
                    self::uuidV4(),
                    $incident['origin_id'],
                    $incident['uuid'],
                    $incident['correlation'],
                    $incident['type'],
                    $incident['severity'],
                    $incident['status'],
                    $incident['origin_id'],
                    $incident['requires_action'],
                    $incident['occurred_at'],
                ]);
                $idStmt = $this->db->prepare(
                    'SELECT ID FROM notificacions WHERE ORIGEN_SISTEMA = ? AND ID_EVENT_ORIGEN = ? FOR UPDATE'
                );
                $idStmt->execute(['SIF', $incident['origin_id']]);
                $id = $idStmt->fetchColumn();
                if ($id === false) {
                    throw new RuntimeException('Notification deduplication lookup failed');
                }

                // Explicit allowlisted role membership. No user ids come from SIF.
                $slots = implode(',', array_fill(0, count($this->allowedRoleIds), '?'));
                $assignment = $this->db->prepare(
                    "INSERT IGNORE INTO notificacions_usuaris (NOTIFICACIO_ID, USUARI_ID)
                     SELECT DISTINCT ?, u.ID
                     FROM usuaris u
                     INNER JOIN intra_user_role r ON r.USUARI_ID = u.ID
                     WHERE r.ROL_ID IN ($slots)"
                );
                $assignment->execute(array_merge([(int) $id], $this->allowedRoleIds));
                $assigned += $assignment->rowCount();
                ++$processed;
            }
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }

        return ['processed' => $processed, 'skipped' => $skipped, 'assigned' => $assigned];
    }

    /**
     * Current-role gate is mandatory: assignment is NOT permanent authorization.
     * @return array<int,array<string,mixed>>
     */
    public function inbox(int $actorId, int $limit = 50): array
    {
        if ($actorId < 1 || $limit < 1 || $limit > 100) {
            throw new InvalidArgumentException('Invalid inbox query');
        }
        $slots = implode(',', array_fill(0, count($this->allowedRoleIds), '?'));
        $sql = "SELECT n.ID, n.UUID_NOTIFICACIO, n.ORIGEN_SISTEMA,
                       n.UUID_INCIDENCIA_SIF, n.CATEGORIA, n.CODI, n.SEVERITAT,
                       n.ESTAT_ORIGEN, n.TITOL, n.MISSATGE, n.ACCIO_REQUERIDA,
                       n.CREATED_AT, nu.VISTA_AT, nu.LLEGIDA_AT,
                       nu.DESCARTADA_AT, nu.CONFIRMADA_AT
                FROM notificacions_usuaris nu
                INNER JOIN notificacions n ON n.ID = nu.NOTIFICACIO_ID
                WHERE nu.USUARI_ID = ?
                  AND EXISTS (
                    SELECT 1 FROM intra_user_role ur
                    WHERE ur.USUARI_ID = nu.USUARI_ID AND ur.ROL_ID IN ($slots)
                  )
                ORDER BY n.CREATED_AT DESC, n.ID DESC LIMIT " . (int) $limit;
        $stmt = $this->db->prepare($sql);
        $stmt->execute(array_merge([$actorId], $this->allowedRoleIds));
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Idempotent mark-as-read by current authorized recipient only. */
    public function markRead(int $actorId, int $notificationId): bool
    {
        if ($actorId < 1 || $notificationId < 1) {
            throw new InvalidArgumentException('Invalid inbox read command');
        }
        $slots = implode(',', array_fill(0, count($this->allowedRoleIds), '?'));
        $stmt = $this->db->prepare(
            "UPDATE notificacions_usuaris nu
             SET nu.VISTA_AT = COALESCE(nu.VISTA_AT, NOW(6)),
                 nu.LLEGIDA_AT = COALESCE(nu.LLEGIDA_AT, NOW(6))
             WHERE nu.NOTIFICACIO_ID = ? AND nu.USUARI_ID = ?
               AND EXISTS (
                 SELECT 1 FROM intra_user_role ur
                 WHERE ur.USUARI_ID = nu.USUARI_ID AND ur.ROL_ID IN ($slots)
               )"
        );
        $params = array_merge([$notificationId, $actorId], $this->allowedRoleIds);
        $stmt->execute($params);
        if ($stmt->rowCount() > 0) {
            return true;
        }
        // Repeat mark-read must succeed for an already-read, still authorized
        // user; SQL affected-rows=0 does not distinguish that from forbidden.
        $check = $this->db->prepare(
            "SELECT 1 FROM notificacions_usuaris nu
             WHERE nu.NOTIFICACIO_ID = ? AND nu.USUARI_ID = ?
               AND EXISTS (
                 SELECT 1 FROM intra_user_role ur
                 WHERE ur.USUARI_ID = nu.USUARI_ID AND ur.ROL_ID IN ($slots)
               ) LIMIT 1"
        );
        $check->execute($params);
        return $check->fetchColumn() !== false;
    }

    /** No free-form details, resource ids, addresses or URLs enter the inbox. */
    public static function normalize(array $row): array
    {
        $id = filter_var($row['ID'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new DomainException('Invalid SIF incident primary key');
        }
        $uuid = strtolower(trim((string) ($row['UUID_INCIDENT'] ?? '')));
        if ($uuid !== '' && preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $uuid) !== 1) {
            throw new DomainException('Invalid incident UUID');
        }
        $status = strtoupper(trim((string) ($row['ESTAT'] ?? '')));
        if (!in_array($status, ['OPEN', 'IN_PROGRESS', 'RESOLVED', 'DISMISSED'], true)) {
            throw new DomainException('Unexpected incident state');
        }
        $severity = strtoupper(trim((string) ($row['SEVERITY'] ?? '')));
        if (!in_array($severity, ['LOW', 'MEDIUM', 'HIGH', 'CRITICAL'], true)) {
            throw new DomainException('Unexpected incident severity');
        }
        $type = strtoupper(trim((string) ($row['TIPUS_INCIDENCIA'] ?? '')));
        if ($type === '' || strlen($type) > 50 || !preg_match('/^[A-Z0-9_.:-]+$/D', $type)) {
            throw new DomainException('Invalid incident type');
        }
        $occurred = (string) ($row['CREATED_AT'] ?? '');
        if (preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/D', $occurred) !== 1) {
            throw new DomainException('Invalid incident timestamp');
        }
        $correlation = trim((string) ($row['CORRELATION_ID'] ?? ''));
        if (strlen($correlation) > 120) {
            throw new DomainException('Incident correlation is too long');
        }
        return [
            'origin_id' => 'INCIDENT:' . $id,
            'uuid' => $uuid === '' ? null : $uuid,
            'status' => $status,
            'severity' => $severity,
            'type' => $type,
            'occurred_at' => $occurred,
            'correlation' => $correlation === '' ? null : $correlation,
            'requires_action' => in_array($status, ['OPEN', 'IN_PROGRESS'], true) ? 1 : 0,
        ];
    }

    private static function uuidV4(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        $hex = bin2hex($b);
        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-'
             . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
    }
}
