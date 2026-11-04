<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/NotificacionsService.php';

/**
 * Adaptador per un LOT d'incidencies ja autoritzat i rebut del SIF.
 * NO fa crides HTTP i NO exposa endpoints publics. El caller ha de:
 * - autenticar-se amb l'API SIF signada,
 * - comprovar entorn (sif_dev <-> intra_dev),
 * - calcular destinataris per rol sobre la BD actual,
 * - gestionar paginacio/reintents i reconciliacio.
 *
 * Una llista limit=20 NO es un feed exhaustiu.
 */
final class SifIncidentNotificationBridge
{
    /**
     * @param array<string,mixed> $response Resposta del servei SIF "list"
     * @param list<int> $authorizedUserIds IDs obtinguts d'una politica RBAC del servidor
     * @return array{received:int,projected:int,ids:list<int>}
     */
    public static function projectAuthorizedPage(
        mysqli $intranetDb,
        array $response,
        array $authorizedUserIds
    ): array {
        $normalized = self::normalizeAuthorizedPage($response);
        if ($authorizedUserIds === []) {
            throw new DomainException('SIF incident notifications require an explicitly authorized audience');
        }

        // Cada registre + els seus destinataris es persisteix atomicament.
        $ids = [];
        foreach ($normalized as $event) {
            $ids[] = NotificacionsService::upsert($intranetDb, $event, $authorizedUserIds);
        }

        return [
            'received' => count($normalized),
            'projected' => count($ids),
            'ids' => $ids,
        ];
    }

    /**
     * Validacio pura dels elements del lot, utilitzable en proves sense MySQL.
     *
     * @return list<array<string,mixed>>
     */
    public static function normalizeAuthorizedPage(array $response): array
    {
        if (($response['ok'] ?? false) !== true
            || !is_array($response['incidents'] ?? null)) {
            throw new DomainException('Invalid SIF incident batch');
        }

        $items = $response['incidents'];
        if (count($items) > 100) {
            throw new DomainException('SIF incident batch is unexpectedly large');
        }

        $normalized = [];
        $seen = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new DomainException('Invalid SIF incident item');
            }
            // El contracte HMAC només pot transportar camps operatius minimitzats.
            // Rebutgem camps inesperats abans de qualsevol escriptura a INTRANET.
            $allowed = array_fill_keys([
                'ID', 'UUID_INCIDENT', 'TIPUS_INCIDENCIA', 'SEVERITY',
                'ESTAT', 'CORRELATION_ID', 'CREATED_AT', 'UPDATED_AT',
            ], true);
            if (array_diff_key($item, $allowed) !== []) {
                throw new DomainException('Unexpected SIF incident fields');
            }
            // Cal fallar si manca UUID: els errors legacy sense UUID requereixen
            // un proces de normalitzacio al SIF, no inventar identificadors.
            $row = NotificacionsService::fromSifIncident($item);
            $uuid = $row['event_id'];
            if (isset($seen[$uuid])) {
                throw new DomainException('Repeated incident UUID within the same SIF page');
            }
            $seen[$uuid] = true;
            $normalized[] = $row;
        }

        return $normalized;
    }
}
