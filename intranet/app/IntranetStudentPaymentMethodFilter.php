<?php
declare(strict_types=1);
require_once __DIR__ . '/ConnexioWeb.php';

/** #2005: resolve payment-search IDs to academic DNI using bounded WEB reads. */
final class IntranetStudentPaymentMethodFilter
{
    public const OPTIONS = ['TPV','Caixa','BBVA','Transferència','Manual','Compensació'];

    private static function rows(ConnexioWeb $db, string $column, array $values): array
    {
        if ($values === []) return [];
        if (!in_array($column,['ID','DNI'],true) || count($values)>500)
            throw new RuntimeException('Lot de consulta invàlid',503);
        $marks = implode(',',array_fill(0,count($values),'?'));
        $stmt = $db->prepareIndependent('SELECT ID,DNI FROM inscripcions WHERE ' . $column
            . ' IN (' . $marks . ') ORDER BY ID');
        if (!$stmt instanceof mysqli_stmt) throw new RuntimeException('Consulta WEB no disponible',503);
        try {
            if (!$stmt->execute($values) || !$stmt->bind_result($id,$dni))
                throw new RuntimeException('Consulta WEB no disponible',503);
            $rows = [];
            while (($ok=$stmt->fetch()) === true) {
                if ((int)$id <= 0 || !is_string($dni) || $dni === '')
                    throw new RuntimeException('Identitat de matrícula no disponible',503);
                $rows[(int)$id] = $dni;
            }
            if ($ok === false || $stmt->errno !== 0)
                throw new RuntimeException('Consulta WEB incompleta',503);
            return $rows;
        } finally { $stmt->close(); }
    }

    public static function read(Usuari $user, string $method, ?array $candidates): array
    {
        if ($candidates === []) return [];
        require_once __DIR__ . '/SifInternalApiClient.php';
        [$actor,$roles] = SifAuthenticatedActor::fromUser($user);
        $client = SifInternalApiClient::forStudentConsultation();
        $connection = new ConnexioWeb();
        $connection->connectarBD();
        try {
            $db = $connection;
            $result = [];
            if ($candidates !== null) {
                // All other filters are already intersected by DNI. Do not
                // restrict to the same enrollment that matched another filter.
                foreach (array_chunk($candidates,200) as $dniBatch) {
                    $rows = self::rows($db,'DNI',$dniBatch);
                    foreach (array_chunk(array_keys($rows),500) as $ids) {
                        $page = $client->searchEnrollmentPaymentMethods($actor,$roles,$method,0,$ids,fromStudentConsultation:true);
                        foreach ($page['matches'] as $id) $result[$rows[$id]] = true;
                    }
                    if (count($result)>2000) throw new RuntimeException('Acota la cerca a menys de 2.000 alumnes',413);
                }
                return array_values(array_filter($candidates,static fn($dni)=>isset($result[$dni])));
            }
            // Standalone method search pages the matching candidate space
            // rather than scanning every enrollment or capping before DNI dedup.
            $after = 0;
            do {
                $page = $client->searchEnrollmentPaymentMethods($actor,$roles,$method,$after,null,fromStudentConsultation:true);
                $rows = self::rows($db,'ID',$page['matches']);
                if (count($rows)!==count($page['matches']))
                    throw new RuntimeException('Hi ha matrícules pendents de conciliar entre WEB i SIF.',409);
                foreach ($rows as $dni) $result[$dni] = true;
                if (count($result)>2000) throw new RuntimeException('Acota la cerca a menys de 2.000 alumnes',413);
                $after = $page['next_after'];
            } while ($after !== null);
            // DNI may be numeric: PHP array keys cast numeric strings to int.
            return array_map('strval',array_keys($result));
        } finally {
            if ($connection->connexio instanceof mysqli) $connection->desconectarBD();
        }
    }
}
