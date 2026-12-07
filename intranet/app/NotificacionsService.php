<?php
declare(strict_types=1);

/**
 * Safata d'avisos administrativa. NO substitueix errors_verifactu ni l'outbox SMTP.
 * Capa preparada per integrar amb endpoints autenticats; cap endpoint nou s'activa aquí.
 * Requereix les dues taules de la migració 2026_10_11_000003 a intra_dev.
 */
final class NotificacionsService
{
    /** @return array<string, mixed> */
    public static function normalize(array $event): array
    {
        $origin = strtoupper(self::required($event, 'origin', 30));
        if (!in_array($origin, ['INTRANET', 'WEB', 'SIF'], true)) {
            throw new DomainException('Unknown notification origin');
        }

        $eventId = self::required($event, 'event_id', 140);
        $category = strtoupper(self::required($event, 'category', 60));
        $code = self::optional($event, 'code', 80);
        $severity = strtoupper(self::required($event, 'severity', 20));
        if (!in_array($severity, ['LOW', 'MEDIUM', 'HIGH', 'CRITICAL'], true)) {
            throw new DomainException('Invalid notification severity');
        }
        $status = strtoupper(self::required($event, 'status', 32));
        $incidentUuid = self::optional($event, 'sif_incident_uuid', 36);
        if ($origin === 'SIF') {
            if ($incidentUuid === null
                || !self::isUuid($incidentUuid)
                || !hash_equals(strtolower($eventId), strtolower($incidentUuid))
                || !in_array($status, ['OPEN', 'IN_PROGRESS', 'RESOLVED', 'DISMISSED'], true)) {
                throw new DomainException('Invalid SIF incident projection');
            }
            $incidentUuid = strtolower($incidentUuid);
            $eventId = $incidentUuid;
        } elseif ($incidentUuid !== null) {
            throw new DomainException('Only SIF events may reference a SIF incident');
        }

        $when = self::validateDateTime(self::required($event, 'occurred_at', 26));
        $updated = self::optional($event, 'updated_at', 26);
        if ($origin === 'SIF' && $updated === null) {
            throw new DomainException('Missing SIF incident version');
        }
        $updated = $updated === null ? null : self::validateDateTime($updated);
        $title = self::required($event, 'title', 200);
        $message = self::required($event, 'message', 4000);
        $correlation = self::optional($event, 'correlation_id', 120);
        return [
            'origin' => $origin,
            'event_id' => $eventId,
            'sif_incident_uuid' => $incidentUuid,
            'correlation_id' => $correlation,
            'category' => $category,
            'code' => $code,
            'severity' => $severity,
            'status' => $status,
            'title' => $title,
            'message' => $message,
            'action_required' => in_array($status, ['OPEN', 'IN_PROGRESS', 'FAILED', 'REVIEW_REQUIRED'], true) ? 1 : 0,
            'occurred_at' => $when,
            'updated_at' => $updated,
        ];
    }

    /**
     * Projecta un incident que JA ha estat llegit de l'API SIF amb permisos.
     * El detall fiscal original i les evidències MAI es copien a intra_dev.
     */
    public static function fromSifIncident(array $row): array
    {
        $uuid = strtolower(trim((string) ($row['UUID_INCIDENT'] ?? '')));
        if (!self::isUuid($uuid)) {
            throw new DomainException('SIF incident without a usable UUID');
        }
        $code = strtoupper(trim((string) ($row['TIPUS_INCIDENCIA'] ?? '')));
        if ($code === '' || strlen($code) > 80) {
            throw new DomainException('Invalid SIF incident type');
        }
        $status = strtoupper(trim((string) ($row['ESTAT'] ?? '')));
        return self::normalize([
            'origin' => 'SIF',
            'event_id' => $uuid,
            'sif_incident_uuid' => $uuid,
            'correlation_id' => $row['CORRELATION_ID'] ?? null,
            'category' => 'SIF_INCIDENCIA',
            'code' => $code,
            'severity' => $row['SEVERITY'] ?? 'MEDIUM',
            'status' => $status,
            'title' => 'SIF: ' . $code,
            'message' => 'Incidència registrada al SIF. Estat: ' . $status . '. Consulteu el panell SIF autoritzat.',
            'occurred_at' => $row['CREATED_AT'] ?? '',
            'updated_at' => $row['UPDATED_AT'] ?? null,
        ]);
    }

    /**
     * Idempotència per (ORIGEN_SISTEMA, ID_EVENT_ORIGEN).
     * Retorna la mateixa ID per reintents; una reobertura torna a avisar destinataris.
     * Les autoritzacions d'origen i destinataris les ha de verificar el caller.
     */
    public static function upsert(mysqli $db, array $event, array $recipientIds = []): int
    {
        $data = self::normalize($event);
        $recipients = self::normalizeRecipients($recipientIds);
        if (!$db->set_charset('utf8mb4')) {
            throw new RuntimeException('Cannot select utf8mb4');
        }
        $uuid = self::uuidV4();
        $origin = $data['origin'];
        $eventId = $data['event_id'];
        $incident = $data['sif_incident_uuid'];
        $correlation = $data['correlation_id'];
        $category = $data['category'];
        $code = $data['code'];
        $severity = $data['severity'];
        $status = $data['status'];
        $title = $data['title'];
        $message = $data['message'];
        $required = $data['action_required'];
        $when = $data['occurred_at'];
        $updated = $data['updated_at'];

        $db->begin_transaction();
        try {
            $stmt = $db->prepare(
                'INSERT INTO notificacions
                    (UUID_NOTIFICACIO, ORIGEN_SISTEMA, ID_EVENT_ORIGEN,
                     UUID_INCIDENCIA_SIF, CORRELATION_ID, CATEGORIA, CODI,
                     SEVERITAT, ESTAT_ORIGEN, TITOL, MISSATGE,
                     ACCIO_REQUERIDA, OCCURRED_AT, ORIGEN_UPDATED_AT)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE ID = LAST_INSERT_ID(ID)'
            );
            $stmt->bind_param('sssssssssssiss', $uuid, $origin, $eventId, $incident,
                $correlation, $category, $code, $severity, $status, $title, $message, $required, $when, $updated);
            $stmt->execute();
            $stmt->close();

            $stmt = $db->prepare(
                'SELECT ID, UUID_INCIDENCIA_SIF, CATEGORIA, CODI, ESTAT_ORIGEN, ORIGEN_UPDATED_AT
                 FROM notificacions WHERE ORIGEN_SISTEMA = ? AND ID_EVENT_ORIGEN = ?
                 FOR UPDATE'
            );
            $stmt->bind_param('ss', $origin, $eventId);
            $stmt->execute();
            $stmt->bind_result($id, $storedIncident, $storedCategory, $storedCode, $previousStatus, $storedUpdated);
            if (!$stmt->fetch()) {
                throw new RuntimeException('Notification was not found after upsert');
            }
            $stmt->close();

            if ($storedIncident !== $incident || $storedCategory !== $category || $storedCode !== $code) {
                throw new DomainException('Conflicting notification event identity');
            }
            $id = (int) $id;
            // Evitar regressions amb projeccions SIF rebudes fora d'ordre.
            if ($origin === 'SIF' && $storedUpdated !== null) {
                if (strcmp($updated, (string) $storedUpdated) < 0) {
                    // Una projeccio antiga no ha de rebaixar l'estat, pero encara
                    // pot incorporar nous destinataris autoritzats.
                    self::insertRecipients($db, $id, $recipients);
                    $db->commit();
                    return $id;
                }
                if (strcmp($updated, (string) $storedUpdated) === 0 && $previousStatus !== $status) {
                    throw new DomainException('Conflicting SIF incident state at same source version');
                }
            }
            $stmt = $db->prepare(
                'UPDATE notificacions SET SEVERITAT=?, ESTAT_ORIGEN=?, TITOL=?,
                 MISSATGE=?, ACCIO_REQUERIDA=?, ORIGEN_UPDATED_AT=?, SYNCED_AT=UTC_TIMESTAMP(6)
                 WHERE ID=?'
            );
            $stmt->bind_param('ssssisi', $severity, $status, $title, $message, $required, $updated, $id);
            $stmt->execute();
            $stmt->close();

            if (in_array((string) $previousStatus, ['RESOLVED', 'DISMISSED'], true)
                && in_array($status, ['OPEN', 'IN_PROGRESS'], true)) {
                $stmt = $db->prepare(
                    'UPDATE notificacions_usuaris SET VISTA_AT=NULL, LLEGIDA_AT=NULL,
                     DESCARTADA_AT=NULL, CONFIRMADA_AT=NULL WHERE NOTIFICACIO_ID=?'
                );
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $stmt->close();
            }
            // Inserir els destinataris dins la mateixa transaccio: mai
            // publicar una notificacio sense els seus destinataris previstos.
            self::insertRecipients($db, $id, $recipients);
            $db->commit();
            return $id;
        } catch (Throwable $e) {
            $db->rollback();
            throw $e;
        }
    }

    /**
     * Un objecte de notificacio no concedeix permisos: la llista de destinataris
     * es calcula al caller amb una politica RBAC verificable.
     * No accepta valors string ni objectes que puguin forcar identitats.
     */
    private static function normalizeRecipients(array $ids): array
    {
        if (count($ids) > 100) {
            throw new DomainException('Too many notification recipients');
        }
        $normalized = [];
        foreach ($ids as $id) {
            if (!is_int($id) || $id < 1) {
                throw new DomainException('Invalid notification recipient');
            }
            $normalized[$id] = true;
        }
        return array_keys($normalized);
    }

    private static function insertRecipients(mysqli $db, int $id, array $recipients): void
    {
        foreach ($recipients as $userId) {
            self::assignRecipient($db, $id, $userId);
        }
    }

    /** Només s'ha de cridar després de comprovar el destinatari i els permisos. */
    public static function assignRecipient(mysqli $db, int $notificationId, int $userId): void
    {
        self::assertIds($notificationId, $userId);
        $stmt = $db->prepare(
            'INSERT INTO notificacions_usuaris (NOTIFICACIO_ID, USUARI_ID)
             VALUES (?, ?) ON DUPLICATE KEY UPDATE NOTIFICACIO_ID=NOTIFICACIO_ID'
        );
        $stmt->bind_param('ii', $notificationId, $userId);
        $stmt->execute();
        $stmt->close();
    }

    /** L'usuari autenticat ha de ser l'ID resolt del servidor, mai del JSON del client. */
    public static function markForUser(
        mysqli $db,
        int $notificationId,
        int $userId,
        string $action,
        array $allowedOrigins
    ): bool {
        self::assertIds($notificationId, $userId);
        $origins = self::validateAllowedOrigins($allowedOrigins);
        $field = match ($action) {
            'read' => 'LLEGIDA_AT',
            'seen' => 'VISTA_AT',
            'dismiss' => 'DESCARTADA_AT',
            'acknowledge' => 'CONFIRMADA_AT',
            default => throw new DomainException('Unknown notification interaction'),
        };
        $marks = implode(', ', array_fill(0, count($origins), '?'));
        $stmt = $db->prepare(
            'UPDATE notificacions_usuaris nu
             JOIN notificacions n ON n.ID = nu.NOTIFICACIO_ID
             SET nu.' . $field . ' = COALESCE(nu.' . $field . ', UTC_TIMESTAMP(6))
             WHERE nu.NOTIFICACIO_ID = ? AND nu.USUARI_ID = ?
             AND n.ORIGEN_SISTEMA IN (' . $marks . ')'
        );
        $params = array_merge([$notificationId, $userId], $origins);
        $types = 'ii' . str_repeat('s', count($origins));
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $stmt->close();

        // No es pot endevinar l'existencia de notificacions d'orígens no autoritzats.
        $stmt = $db->prepare(
            'SELECT 1 FROM notificacions_usuaris nu
             JOIN notificacions n ON n.ID = nu.NOTIFICACIO_ID
             WHERE nu.NOTIFICACIO_ID = ? AND nu.USUARI_ID = ?
               AND n.ORIGEN_SISTEMA IN (' . $marks . ')'
        );
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $stmt->bind_result($exists);
        $found = $stmt->fetch() === true;
        $stmt->close();
        return $found;
    }

    public static function unreadCountForUser(mysqli $db, int $userId, array $allowedOrigins): int
    {
        if ($userId < 1) {
            throw new DomainException('Invalid user');
        }
        $origins = self::validateAllowedOrigins($allowedOrigins);
        $marks = implode(', ', array_fill(0, count($origins), '?'));
        $stmt = $db->prepare(
            'SELECT COUNT(*) FROM notificacions_usuaris nu
             JOIN notificacions n ON n.ID = nu.NOTIFICACIO_ID
             WHERE nu.USUARI_ID = ?
               AND nu.LLEGIDA_AT IS NULL AND nu.DESCARTADA_AT IS NULL
               AND n.ORIGEN_SISTEMA IN (' . $marks . ')'
        );
        $params = array_merge([$userId], $origins);
        $stmt->bind_param('i' . str_repeat('s', count($origins)), ...$params);
        $stmt->execute();
        $stmt->bind_result($count);
        if (!$stmt->fetch()) {
            throw new RuntimeException('Could not count unread notifications');
        }
        $stmt->close();
        return (int) $count;
    }

    public static function listForUser(
        mysqli $db,
        int $userId,
        int $limit,
        array $allowedOrigins,
        int $offset = 0
    ): array {
        if ($userId < 1) {
            throw new DomainException('Invalid user');
        }
        $origins = self::validateAllowedOrigins($allowedOrigins);
        $limit = max(1, min(50, $limit));
        if ($offset < 0 || $offset > 100000) throw new DomainException('Invalid notification offset');
        $marks = implode(', ', array_fill(0, count($origins), '?'));
        $stmt = $db->prepare(
            'SELECT n.ID, n.ORIGEN_SISTEMA, n.CATEGORIA, n.CODI, n.SEVERITAT,
                    n.ESTAT_ORIGEN, n.TITOL, n.MISSATGE, n.UUID_INCIDENCIA_SIF,
                    n.ACCIO_REQUERIDA, n.OCCURRED_AT,
                    nu.LLEGIDA_AT
             FROM notificacions_usuaris nu
             JOIN notificacions n ON n.ID = nu.NOTIFICACIO_ID
             WHERE nu.USUARI_ID = ? AND nu.DESCARTADA_AT IS NULL
               AND n.ORIGEN_SISTEMA IN (' . $marks . ')
             ORDER BY n.OCCURRED_AT DESC, n.ID DESC LIMIT ? OFFSET ?'
        );
        $params = array_merge([$userId], $origins, [$limit, $offset]);
        $stmt->bind_param('i' . str_repeat('s', count($origins)) . 'ii', ...$params);
        $stmt->execute();
        $stmt->bind_result($id, $origin, $category, $code, $severity,
            $status, $title, $message, $incident, $required, $occurred, $readAt);
        $rows = [];
        while ($stmt->fetch()) {
            $rows[] = [
                'id' => (int) $id, 'origin' => $origin,
                'category' => $category, 'code' => $code,
                'severity' => $severity, 'status' => $status,
                'title' => $title, 'message' => $message,
                'sif_incident_uuid' => $incident,
                'action_required' => (bool) $required,
                'occurred_at' => $occurred, 'read_at' => $readAt,
            ];
        }
        $stmt->close();
        return $rows;
    }

    private static function validateAllowedOrigins(array $allowedOrigins): array
    {
        $origins = [];
        foreach ($allowedOrigins as $origin) {
            if (!is_string($origin) || !in_array($origin, ['SIF', 'WEB', 'INTRANET'], true)) {
                throw new DomainException('Invalid notification origin grant');
            }
            $origins[$origin] = true;
        }
        if ($origins === []) {
            throw new DomainException('No notification origin grants');
        }
        return array_keys($origins);
    }

    private static function required(array $row, string $field, int $max): string
    {
        if (!is_string($row[$field] ?? null)) {
            throw new DomainException('Invalid notification field: ' . $field);
        }
        $text = trim($row[$field]);
        if ($text === '' || strlen($text) > $max || preg_match('//u', $text) !== 1) {
            throw new DomainException('Invalid notification field: ' . $field);
        }
        return $text;
    }

    private static function optional(array $row, string $field, int $max): ?string
    {
        if (($row[$field] ?? null) === null) {
            return null;
        }
        return self::required($row, $field, $max);
    }

    private static function validateDateTime(string $value): string
    {
        $format = str_contains($value, '.') ? '!Y-m-d H:i:s.u' : '!Y-m-d H:i:s';
        $date = DateTimeImmutable::createFromFormat($format, $value, new DateTimeZone('UTC'));
        if ($date === false || $date->format(substr($format, 1)) !== $value) {
            throw new DomainException('Invalid notification timestamp');
        }
        return $date->format('Y-m-d H:i:s.u');
    }

    private static function isUuid(string $uuid): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $uuid) === 1;
    }

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 15) | 64);
        $bytes[8] = chr((ord($bytes[8]) & 63) | 128);
        $hex = bin2hex($bytes);
        return sprintf('%s-%s-%s-%s-%s', substr($hex, 0, 8), substr($hex, 8, 4),
            substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20, 12));
    }

    private static function assertIds(int $notificationId, int $userId): void
    {
        if ($notificationId < 1 || $userId < 1) {
            throw new DomainException('Invalid notification or user ID');
        }
    }
}
