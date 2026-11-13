<?php
declare(strict_types=1);

require_once __DIR__ . '/NotificacionsService.php';
require_once __DIR__ . '/NotificationAudienceResolver.php';

/**
 * Contracte de publicacio d'errors per web/intranet.
 * L'aplicacio d'origen ha de cridar publishKnownError amb un event_id ESTABLE
 * (p.ex. UUID de registre d'error o request_id persistent) i destinataris
 * resolts al servidor. Cap payload de client es considera font autoritzada.
 */
final class IntranetErrorNotificationProducer
{
    /** @return array<string,mixed> */
    public static function normalizeError(
        string $origin,
        string $eventId,
        string $errorCode,
        string $severity,
        string $occurredAt
    ): array {
        $origin = strtoupper(trim($origin));
        $errorCode = strtoupper(trim($errorCode));
        $severity = strtoupper(trim($severity));
        $eventId = trim($eventId);
        if (!in_array($origin, ['WEB', 'INTRANET'], true)) {
            throw new DomainException('Unsupported application error origin');
        }
        if (preg_match('/^[A-Za-z0-9._:-]{1,140}$/D', $eventId) !== 1) {
            throw new DomainException('Invalid application error event key');
        }
        if (preg_match('/^[A-Z0-9_-]{1,80}$/D', $errorCode) !== 1) {
            throw new DomainException('Invalid application error code');
        }
        if (!in_array($severity, ['LOW','MEDIUM','HIGH','CRITICAL'], true)) {
            throw new DomainException('Invalid application error severity');
        }

        // Do not copy GET/POST values, stack traces, IP, cookies, URLs or NIFs.
        return NotificacionsService::normalize([
            'origin' => $origin,
            'event_id' => $eventId,
            'category' => $origin === 'WEB' ? 'ERROR_WEB' : 'ERROR_INTRANET',
            'code' => $errorCode,
            'severity' => $severity,
            'status' => 'REVIEW_REQUIRED',
            'title' => 'Error ' . $errorCode . ' a ' . $origin,
            'message' => 'S’ha registrat un error ' . $errorCode .
                '. Consulteu el registre autoritzat de l’aplicació d’origen.',
            'occurred_at' => $occurredAt,
        ]);
    }

    public static function publishKnownError(
        mysqli $db,
        string $origin,
        string $eventId,
        string $errorCode,
        string $severity,
        string $occurredAt,
        array $authorizedUserIds
    ): int {
        if ($authorizedUserIds === []) {
            throw new DomainException('Missing error notification audience');
        }
        return NotificacionsService::upsert(
            $db,
            self::normalizeError($origin, $eventId, $errorCode, $severity, $occurredAt),
            $authorizedUserIds
        );
    }
    /**
     * Trusted, server-side WEB/INTRANET journal consumers use the same current
     * apartats role audience as the notifications page. This is not an HTTP
     * ingestion endpoint and does not alter existing error emails.
     */
    public static function publishForNotificationSection(
        mysqli $db,
        string $origin,
        string $eventId,
        string $errorCode,
        string $severity,
        string $occurredAt
    ): int {
        $recipients = NotificationAudienceResolver::usersAllowedByApartat($db);
        return self::publishKnownError(
            $db, $origin, $eventId, $errorCode, $severity, $occurredAt, $recipients
        );
    }

}
