<?php
declare(strict_types=1);

require_once __DIR__ . '/ConnexioWeb.php';
require_once __DIR__ . '/ConnexioIntranet.php';

/** WEB commercial debt, not fiscal balance or proof of a new payment. */
final class Uc012DefaulterReadModel
{
    public const LABELS = [
        'DEFAULTER_ENTITY' => 'Entitats o empreses',
        'DEFAULTER_STUDENT_NO_CERT' => 'Alumnes aprovats sense certificat',
        'DEFAULTER_STUDENT_CERT' => 'Alumnes amb certificat (deutes antics)',
    ];

    public static function category(array $row): string
    {
        // Preserve the exact legacy SQL categories (entity takes precedence).
        if ((string) ($row['entity'] ?? '') !== '') return 'DEFAULTER_ENTITY';
        return (string) ($row['certificate'] ?? '') === ''
            ? 'DEFAULTER_STUDENT_NO_CERT' : 'DEFAULTER_STUDENT_CERT';
    }

    private static function rows(object $db, string $sql, string $types = '', array $params = []): array
    {
        $stmt = $db->prepare($sql);
        if ($types !== '' && !$stmt->bind_param($types, ...$params)) throw new RuntimeException('Consulta no disponible', 503);
        if (!$stmt->execute()) throw new RuntimeException('Consulta no disponible', 503);
        $result = $stmt->get_result();
        if (!$result) throw new RuntimeException('Consulta no disponible', 503);
        return $result->fetch_all(MYSQLI_ASSOC);
    }

    public static function listing(string $category, string $search, string $sort, int $page): array
    {
        $where = match ($category) {
            'DEFAULTER_ENTITY' => "ENTITAT IS NOT NULL AND ENTITAT != ''",
            'DEFAULTER_STUDENT_NO_CERT' => "(ENTITAT IS NULL OR ENTITAT = '') AND (CERTIFICAT IS NULL OR CERTIFICAT = '')",
            'DEFAULTER_STUDENT_CERT' => "(ENTITAT IS NULL OR ENTITAT = '') AND CERTIFICAT IS NOT NULL AND CERTIFICAT != ''",
            default => throw new InvalidArgumentException('Casuística no vàlida', 422),
        };
        $order = match ($sort) {
            'course' => 'CURS, `ANY` DESC, MES DESC, ID',
            'course_desc' => 'CURS DESC, `ANY` DESC, MES DESC, ID',
            'name' => 'COGNOMS, NOM, ID',
            'name_desc' => 'COGNOMS DESC, NOM DESC, ID',
            'pending' => 'A_PAGAR-PAGAMENT DESC, ID',
            'pending_asc' => 'A_PAGAR-PAGAMENT, ID',
            'last' => 'data_reclamacio, ID',
            'last_desc' => 'data_reclamacio DESC, ID',
            'date' => '`ANY` DESC, MES DESC, CURS, ID',
            'date_asc' => '`ANY`, MES, CURS, ID',
            'entity' => 'ENTITAT, COGNOMS, NOM, ID',
            'entity_desc' => 'ENTITAT DESC, COGNOMS, NOM, ID',
            default => throw new InvalidArgumentException('Ordenació no vàlida', 422),
        };
        if (strlen($search) > 160 || $page < 1 || $page > 10000) throw new InvalidArgumentException('Filtre no vàlid', 422);
        $search = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($search)) . '%';
        $base = " FROM inscripcions WHERE A_PAGAR-PAGAMENT > 0 AND `INSC CURS` = 'M' AND ($where)
            AND (CAST(ID AS CHAR) LIKE ? ESCAPE '!' OR CURS LIKE ? ESCAPE '!' OR
            CONCAT_WS(' ',NOM,COGNOMS,DNI,CORREU,ENTITAT) LIKE ? ESCAPE '!')";
        $web = new ConnexioWeb();
        $intra = new ConnexioIntranet();
        try {
            $web->connectarBD();
            $intra->connectarBD();
            $rows = self::rows($web, 'SELECT ID AS id, `ANY` AS year, MES AS month, CURS AS course,
                NOM AS name, COGNOMS AS surname, DNI AS dni, CORREU AS email, TIPUS_INSC AS enrollment_type,
                IDPAG AS idpag, ENTITAT AS entity, CERTIFICAT AS certificate,
                A_PAGAR AS due, PAGAMENT AS paid, A_PAGAR-PAGAMENT AS pending,
                data_reclamacio AS last_notice, reclamat AS claim_notes, pag_observacions AS payment_notes'
                . $base . " ORDER BY $order LIMIT 51 OFFSET ?", 'sssi', [$search,$search,$search,($page-1)*50]);
            $more = count($rows) > 50;
            $rows = array_slice($rows, 0, 50);
            $entityCache = $groupCache = [];
            foreach ($rows as &$row) {
                $entity = (string) $row['entity'];
                $idpag = (int) $row['idpag'];
                if ($entity !== '') {
                    // Same responsible validity interval as buscarRespEntitatByCIF; ambiguity is visible.
                    $matches = $entityCache[$entity] ??= self::rows($intra,
                        'SELECT RAO AS company, NOM AS name, COGNOMS AS surname, CORREU AS email
                         FROM entitats AS e INNER JOIN entitats_resp AS r ON r.ID_RESP=e.ID_RESP
                         WHERE CIF=? AND DATAI<=CURRENT_TIMESTAMP AND (DATAF>=CURRENT_TIMESTAMP OR DATAF IS NULL) LIMIT 2',
                         's', [$entity]);
                    $row['payer_type'] = 'ENTITY';
                } elseif ($row['enrollment_type'] === 'G') {
                    $matches = $groupCache[$idpag] ??= self::rows($web,
                        'SELECT NOM AS name, COGNOMS AS surname, CORREU AS email FROM respGrups WHERE IDPAG=? LIMIT 2',
                        'i', [$idpag]);
                    $row['payer_type'] = 'GROUP';
                } else {
                    $matches = [];
                    // The enrollment contact is not proof of authorized current payer.
                    $row['payer_type'] = $row['enrollment_type']==='P'?'PACK':'INDIVIDUAL';
                }
                $row['legacy_contact'] = count($matches) === 1 ? $matches[0] : null;
                $row['category'] = self::category($row);
                $row['next_legacy_notice'] = self::nextNotice($row['last_notice']);
            }
            unset($row);
            // Original entity summary, not a sum of the paginated rows and not a fiscal balance.
            $entities = $category === 'DEFAULTER_ENTITY' ? self::rows($web,
                'SELECT ENTITAT AS entity, SUM(A_PAGAR-PAGAMENT) AS pending, COUNT(*) AS enrollments'
                . $base . ' GROUP BY ENTITAT ORDER BY ENTITAT', 'sss', [$search,$search,$search]) : [];
            return ['rows'=>$rows, 'has_more'=>$more, 'entities'=>$entities];
        } finally { $web->desconectarBD(); $intra->desconectarBD(); }
    }

    /** Legacy reference only; SIF also considers the latest confirmed notice and extension veto. */
    public static function nextNotice(mixed $value): ?string
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2}:\d{2}(?:\.\d{1,6})?)?$/D', $value)) return null;
        try {
            $date = new DateTimeImmutable($value, new DateTimeZone('Europe/Madrid'));
            if ($date->format('Y-m-d') !== substr($value,0,10)) return null;
            return $date->modify('+30 days')->format('Y-m-d H:i:s');
        } catch (Throwable) { return null; }
    }
}
