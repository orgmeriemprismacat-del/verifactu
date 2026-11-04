<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/ConnexioWeb.php';
require_once dirname(__DIR__) . '/ConnexioGestio.php';

/** Selective WEB legacy projection; no Intranet graph, writers or PDF generation. */
final class Uc001LegacyInvoiceLookup
{
    public const LIMIT = 2000;

    public static function assertFullReader(string $actor, array $roles): void
    {
        // INTRANET and PAY/SIF are separate hosts. This local FULL preflight
        // must never load the fiscal PHP tree from a sibling /sif/src folder.
        // The common POST endpoint refreshes the actor/roles from the session,
        // enforces same-origin and checks read authorization before this call.
        require_once dirname(__DIR__) . '/Uc001HistoricalFullReadGate.php';
        Uc001HistoricalFullReadGate::assertAllowed($actor, $roles);
    }

    public static function text(array $input, string $key, int $limit): string
    {
        $value = $input[$key] ?? '';
        if (!is_string($value) || strlen($value) > $limit || preg_match('/[\x00-\x1f\x7f]/', $value)) {
            throw new InvalidArgumentException('Criteri no valid', 422);
        }
        return trim($value);
    }

    public static function identifier(string $value): string
    {
        $value = strtoupper(trim($value));
        if (preg_match('/^[A-Z0-9.-]{1,32}$/D', $value) !== 1) {
            throw new InvalidArgumentException('Identificador no valid', 422);
        }
        return $value;
    }

    private static function like(string $value): string
    {
        return '%' . strtr($value, ['=' => '==', '%' => '=%', '_' => '=_']) . '%';
    }

    /** @return list<string> Billing identifiers, with all populated filters intersected. */
    public static function search(array $input): array
    {
        $dni = self::text($input, 'dni', 64);
        $email = self::text($input, 'email', 190);
        $relation = self::text($input, 'factRel', 40);
        $number = self::text($input, 'factNum', 40);
        if ($dni === '' && $email === '' && $relation === '' && $number === '') {
            throw new InvalidArgumentException('Cal un criteri de cerca', 422);
        }
        $conditions = []; $params = [];
        if ($dni !== '') {
            // WEB owns enrolments; GESTIO owns historical invoices. Do not
            // join across schemas/hosts or copy the history back into WEB.
            $relations = self::enrollmentRelations('DNI', self::like($dni), true);
            if ($relations !== []) {
                $conditions[] = self::relationCondition($relations, $params);
            } else {
                $conditions[] = "f.ID IN (SELECT MIN(c.ID) FROM factures c WHERE c.cif LIKE ? ESCAPE '=' GROUP BY c.factura_relacionada)";
                $params[] = self::like($dni);
            }
        }
        if ($email !== '') {
            $relations = self::enrollmentRelations('CORREU', self::like($email), true);
            if ($relations === []) return [];
            $conditions[] = self::relationCondition($relations, $params);
        }
        if ($relation !== '') {
            $conditions[] = "CAST(f.factura_relacionada AS CHAR) LIKE ? ESCAPE '='";
            $params[] = self::like($relation);
        }
        if ($number !== '') { $conditions[] = 'f.num = ?'; $params[] = $number; }
        $rows = self::query('SELECT DISTINCT UPPER(TRIM(f.cif)) AS dni FROM factures f WHERE '
            . implode(' AND ', $conditions) . ' ORDER BY dni LIMIT 2001', $params);
        return array_map(static fn (array $row): string => self::identifier((string) $row['dni']), $rows);
    }

    public static function candidates(array $input): array
    {
        $raw = self::text($input, 'dnies', 128000);
        $parts = explode('|', $raw);
        if (count($parts) > self::LIMIT) throw new InvalidArgumentException('Massa candidats', 422);
        $ids = [];
        foreach ($parts as $value) { $id = self::identifier($value); $ids[$id] = $id; }
        return array_values($ids);
    }

    /** Names/companies are read only for identifiers with an actual invoice. */
    public static function renderCandidates(array $input): string
    {
        $ids = self::candidates($input);
        $order = self::text($input, 'orderBy', 8);
        $direction = self::text($input, 'asc', 1);
        if (!in_array($order, ['dni', 'nom', 'cog'], true) || !in_array($direction, ['0', '1'], true)) {
            throw new InvalidArgumentException('Ordre no valid', 422);
        }
        $rows = self::query('SELECT dni, rao FROM (SELECT UPPER(TRIM(f.cif)) AS dni, f.rao,
            ROW_NUMBER() OVER (PARTITION BY UPPER(TRIM(f.cif)) ORDER BY f.any DESC, f.ID DESC) AS position
            FROM factures f WHERE f.cif IN (' . self::placeholders($ids) . ')) ranked WHERE position = 1 LIMIT 2001', $ids);
        $actual = array_column($rows, 'dni');
        $names = $actual === [] ? [] : self::query('SELECT dni, nom, cog FROM (SELECT UPPER(TRIM(i.DNI)) AS dni,
            i.NOM AS nom, i.COGNOMS AS cog, ROW_NUMBER() OVER (PARTITION BY UPPER(TRIM(i.DNI)) ORDER BY i.DATA_INSC, i.ID) AS position
            FROM inscripcions i WHERE i.DNI IN (' . self::placeholders($actual) . ')) ranked WHERE position = 1 LIMIT 2001', $actual, true);
        $byId = array_column($names, null, 'dni');
        foreach ($rows as &$row) {
            $name = $byId[$row['dni']] ?? null;
            $row['nom'] = $name !== null && ($name['nom'] !== '' || $name['cog'] !== '') ? $name['nom'] : (string) $row['rao'];
            $row['cog'] = $name['cog'] ?? '';
        }
        unset($row);
        usort($rows, static fn (array $a, array $b): int => ((int) $direction === 1 ? 1 : -1)
            * (strnatcasecmp((string) $a[$order], (string) $b[$order]) ?: strcmp($a['dni'], $b['dni'])));
        $html = '<table class="table table-striped table-hover table-order text-center"><thead><tr>';
        foreach (['dni' => 'DNI/CIF', 'nom' => 'NOM / RAÓ', 'cog' => 'COGNOMS'] as $key => $label) {
            $class = $order === $key ? ($direction === '1' ? ' asc' : ' desc') : '';
            $html .= '<th id="th-' . $key . '" class="sorting' . $class . '">' . $label . '</th>';
        }
        $html .= '<th></th></tr></thead><tbody>';
        foreach ($rows as $row) {
            $id = self::escape(self::identifier($row['dni']));
            $html .= '<tr><td>' . $id . '</td><td>' . self::escape($row['nom']) . '</td><td>' . self::escape($row['cog'])
                . '</td><td><button class="boto-blau seleccionar" id="' . $id . '">Selecciona</button></td></tr>';
        }
        return $html . '</tbody></table>';
    }

    public static function renderInvoices(array $input): string
    {
        $id = self::identifier(self::text($input, 'dni', 32));
        $title = self::text($input, 'cercaPer', 1200);
        $relations = self::enrollmentRelations('DNI', $id, false);
        $companyRelations = self::query('SELECT DISTINCT factura_relacionada AS relation_id FROM factures
            WHERE cif = ? AND factura_relacionada IS NOT NULL AND factura_relacionada <> 0 LIMIT 2001', [$id]);
        $relations = array_values(array_unique(array_merge($relations, array_column($companyRelations, 'relation_id'))));
        if (count($relations) > self::LIMIT) throw new InvalidArgumentException('Cal acotar la cerca', 422);
        $params = [$id];
        $condition = $relations === [] ? '' : ' OR ' . self::relationCondition($relations, $params);
        $rows = self::query('SELECT f.ID, f.factura_relacionada, f.any, f.num, f.rao, f.cif, f.curs
            FROM factures f WHERE f.cif = ?' . $condition . ' ORDER BY f.any DESC, f.ID DESC LIMIT 2001', $params);
        usort($rows, static function (array $a, array $b): int {
            $year = ((int) $b['any']) <=> ((int) $a['any']);
            if ($year !== 0) return $year;
            $parse = static function (string $visible): array {
                $value = trim($visible); $series = ''; $sequence = 0;
                if (preg_match('/^([A-Za-z]+).*?(\d+)$/D', $value, $match) === 1) {
                    $series = strtoupper($match[1]); $sequence = (int) $match[2];
                } elseif (preg_match('/(\d+)$/D', $value, $match) === 1) $sequence = (int) $match[1];
                return [$series, $sequence, $value];
            };
            [$sa, $na, $va] = $parse((string) $a['num']);
            [$sb, $nb, $vb] = $parse((string) $b['num']);
            return strcmp($sa, $sb) ?: ($nb <=> $na) ?: strnatcasecmp($vb, $va) ?: (((int) $b['ID']) <=> ((int) $a['ID']));
        });
        $html = '<div class="card-header"><p class="title">' . self::escape($title) . '</p></div><div class="card-body"><div id="totes-factures" class="regCursos">';
        if ($rows === []) return $html . '<p>No s\'han trobat resultats</p></div></div>';
        $html .= '<p class="titol-apartat">Totes les factures</p>'
            . '<p>Consulta històrica de només lectura; PDF llegat no disponible.</p>'
            . '<table class="table table-striped text-center"><thead><tr><th>FACTURA REL.</th><th>ANY</th><th>N. FACT</th><th>RAÓ</th><th>CIF</th><th>CURS</th><th>ACCIONS</th></tr></thead><tbody>';
        foreach ($rows as $row) {
            $invoiceId = (string) ($row['ID'] ?? '');
            if (preg_match('/^[1-9][0-9]{0,9}$/D', $invoiceId) !== 1
                || (strlen($invoiceId) === 10 && strcmp($invoiceId, '2147483647') > 0)) {
                throw new RuntimeException('Identificador històric inconsistent', 503);
            }
            $html .= '<tr>';
            foreach (['factura_relacionada', 'any', 'num', 'rao', 'cif', 'curs'] as $field) {
                $html .= '<td>' . self::escape($row[$field]) . '</td>';
            }
            // Both actions use the existing staged JS handlers. Never add edit,
            // cancellation, or an unauthorised legacy fiscal-PDF link.
            $safeId = self::escape($invoiceId);
            $html .= '<td><button type="button" class="btn btn-default btn-sm cns-informacio" id="info-'
                . $safeId . '">Detall</button> '
                . '<button type="button" class="btn btn-default btn-sm prev-factura" id="preview-'
                . $safeId . '">Resum</button></td>';
            $html .= '</tr>';
        }
        return $html . '</tbody></table></div></div>';
    }

    private static function escape(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function placeholders(array $values): string
    {
        return implode(',', array_fill(0, count($values), '?'));
    }

    private static function relationCondition(array $relations, array &$params): string
    {
        array_push($params, ...$relations);
        return 'f.factura_relacionada IN (' . self::placeholders($relations) . ')';
    }

    private static function enrollmentRelations(string $column, string $value, bool $like): array
    {
        if (!in_array($column, ['DNI', 'CORREU'], true)) throw new LogicException('Columna no admesa');
        $operator = $like ? "LIKE ? ESCAPE '='" : '= ?';
        $rows = self::query('SELECT DISTINCT FACTURA_RELACIONADA AS relation_id FROM inscripcions WHERE '
            . $column . ' ' . $operator . ' AND FACTURA_RELACIONADA IS NOT NULL AND FACTURA_RELACIONADA <> 0 LIMIT 2001', [$value], true);
        return array_column($rows, 'relation_id');
    }

    private static function query(string $sql, array $params, bool $web = false): array
    {
        $connection = $web ? new ConnexioWeb() : new ConnexioGestio();
        try {
            $connection->connectarBD();
            $stmt = $connection->prepare($sql);
            $types = str_repeat('s', count($params));
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();
            $rows = $result->fetch_all(MYSQLI_ASSOC);
            if (count($rows) > self::LIMIT) throw new InvalidArgumentException('Cal acotar la cerca', 422);
            return $rows;
        } finally { $connection->desconectarBD(); }
    }
}
