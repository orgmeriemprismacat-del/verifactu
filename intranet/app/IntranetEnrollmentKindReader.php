<?php
declare(strict_types=1);

/** Original inscription-kind modal, with academic/administrative data only. */
final class IntranetEnrollmentKindReader
{
    private const MAX_MEMBERS = 500;
    public const ROOT_SQL = 'SELECT ID, DNI, NOM, COGNOMS, ANY, MES, CURS, Grup, TIPUS_INSC, IDPAG,
        `INSC CURS` AS ESTAT, LEFT(OBSERVACIONS, 2000) AS MARKERS
        FROM inscripcions WHERE ID = ? AND BINARY DNI = BINARY ? LIMIT 2';
    public const MEMBERS_SQL = 'SELECT m.ID, m.DNI, m.NOM, m.COGNOMS, m.CORREU, m.ANY, m.MES, m.CURS,
        m.Grup, m.TIPUS_INSC, m.IDPAG, m.`INSC CURS` AS ESTAT, LEFT(m.OBSERVACIONS, 2000) AS MARKERS,
        c.NOM_CURS AS TITOL, c.HORES
        FROM inscripcions i INNER JOIN inscripcions m ON m.IDPAG = i.IDPAG
        LEFT JOIN curs c ON c.ID_CURS = CONCAT(m.ANY, m.CURS, m.MES)
        WHERE i.ID = ? AND BINARY i.DNI = BINARY ? AND i.IDPAG = ? AND i.TIPUS_INSC = ? AND i.IDPAG > 0
        ORDER BY m.ID LIMIT 501';
    public const RESPONSIBLE_SQL = 'SELECT r.NOM, r.COGNOMS, r.DNI, r.CORREU
        FROM inscripcions i INNER JOIN respGrups r ON r.IDPAG = i.IDPAG
        WHERE i.ID = ? AND BINARY i.DNI = BINARY ? AND i.IDPAG = ? AND i.TIPUS_INSC = \'G\' AND i.IDPAG > 0 LIMIT 2';
    public const GIFT_SQL = 'SELECT r.ID AS GIFT_ID, r.ORIGEN, r.DESTI, r.NOM_CURS, r.CCURS,
        CASE WHEN CHAR_LENGTH(r.CODI) >= 8 THEN RIGHT(r.CODI, 4) ELSE NULL END AS CODE_SUFFIX,
        SHA2(CAST(r.CODI AS BINARY), 256) AS CODE_SNAPSHOT
        FROM inscripcions i INNER JOIN regal r ON r.USAT = i.ID
        WHERE i.ID = ? AND BINARY i.DNI = BINARY ? AND i.TIPUS_INSC IN (\'I\', \'R\') LIMIT 2';

    private static function rows(LegacyConnexioWeb $db, string $sql, string $types, array $params): array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt instanceof mysqli_stmt) throw new RuntimeException('Consulta de la inscripció no disponible', 503);
        try {
            if (!$stmt->bind_param($types, ...$params) || !$stmt->execute() || !$stmt->store_result()) {
                throw new RuntimeException('Consulta de la inscripció no disponible', 503);
            }
            $metadata = $stmt->result_metadata();
            if ($metadata === false) throw new RuntimeException('Consulta de la inscripció no disponible', 503);
            $row = [];
            $bindings = [];
            try {
                foreach ($metadata->fetch_fields() as $field) {
                    $row[$field->name] = null;
                    $bindings[] = &$row[$field->name];
                }
            } finally { $metadata->free(); }
            if (!$stmt->bind_result(...$bindings)) throw new RuntimeException('Consulta de la inscripció no disponible', 503);
            $rows = [];
            while (($fetched = $stmt->fetch()) === true) {
                $copy = [];
                foreach ($row as $key => $value) $copy[$key] = $value;
                $rows[] = $copy;
            }
            if ($fetched === false || count($rows) !== (int) $stmt->num_rows) {
                throw new RuntimeException('Consulta de la inscripció incompleta', 503);
            }
            return $rows;
        } finally { $stmt->close(); }
    }

    private static function positive(mixed $value): bool
    {
        return (is_string($value) || is_int($value))
            && preg_match('/^[1-9][0-9]{0,9}$/D', (string) $value) === 1
            && (int) $value <= 2147483647;
    }

    private static function edition(array $row): array
    {
        return [(string) ($row['ANY'] ?? ''), (string) ($row['MES'] ?? ''), (string) ($row['CURS'] ?? '')];
    }

    private static function conflict(): never
    {
        throw new RuntimeException('La relació de les inscripcions necessita revisió. No es poden mostrar altres participants o cursos amb seguretat.', 409);
    }

    /** Validate all rows, not just the convenient active subset of an IDPAG. */
    public static function validateMembers(array $root, array $members): void
    {
        $kind = $root['TIPUS_INSC'] ?? null;
        if (!in_array($kind, ['P', 'G'], true) || !self::positive($root['IDPAG'] ?? null)
            || !self::positive($root['ID'] ?? null) || $members === []
            || count($members) > self::MAX_MEMBERS) self::conflict();
        $seen = [];
        $rootFound = false;
        $packIds = [];
        foreach ($members as $m) {
            $id = (string) ($m['ID'] ?? '');
            if (!self::positive($id) || isset($seen[$id]) || ($m['TIPUS_INSC'] ?? null) !== $kind
                || (string) ($m['IDPAG'] ?? '') !== (string) $root['IDPAG']) self::conflict();
            $seen[$id] = true;
            if ($id === (string) $root['ID']) {
                if ((string) ($m['DNI'] ?? '') !== (string) ($root['DNI'] ?? '')
                    || self::edition($m) !== self::edition($root)
                    || (string)($m['Grup'] ?? '') !== (string)($root['Grup'] ?? '')
                    || (string)($m['MARKERS'] ?? '') !== (string)($root['MARKERS'] ?? '')
                    || (string) ($m['ESTAT'] ?? '') !== (string) ($root['ESTAT'] ?? '')) self::conflict();
                $rootFound = true;
            }
            if ($kind === 'P') {
                // A PACK belongs to one student; never reveal another one.
                if ((string) ($m['DNI'] ?? '') !== (string) ($root['DNI'] ?? '')) self::conflict();
                // Technical marker corroborates membership, not authorization.
                preg_match_all('/(?:^|\s)PACK\|([1-9][0-9]*)(?=\s|$)/', (string) ($m['MARKERS'] ?? ''), $matches);
                // Missing markers are common in legacy rows; do not treat them
                // as explicit commercial provenance. A partial set is only
                // an administrative association, not a reconciled purchase.
                foreach ($matches[1] as $packId) $packIds[$packId] = true;
                if (count($packIds) > 1) self::conflict();
            } else {
                // Same academic scope as the governed GRUP confirmation.
                // Mixed historical editions are deliberately left for review.
                if (self::edition($m) !== self::edition($root)) self::conflict();
            }
        }
        if (!$rootFound) self::conflict();
    }

    public static function read(int $id, string $dni, ?callable $giftEvidence = null): string
    {
        $db = new LegacyConnexioWeb();
        $db->connectarBD();
        try {
            $roots = self::rows($db, self::ROOT_SQL, 'is', [$id, $dni]);
            if (count($roots) !== 1) throw new RuntimeException('Matrícula no trobada per a aquest alumne', 404);
            $root = $roots[0];
            $kind = $root['TIPUS_INSC'] ?? '';
            if ($kind === 'I' || $kind === 'R') {
                // Redeemed gifts are linked by USAT = enrollment ID, never by
                // regal.ID = enrollment ID. Older redemption code left type I.
                $gifts = self::rows($db, self::GIFT_SQL, 'is', [$id, $dni]);
                if (count($gifts) > 1) self::conflict();
                if (count($gifts) === 1) {
                    $gift = $gifts[0];
                    $state = 'UNAVAILABLE';
                    if ($giftEvidence !== null && self::positive($gift['GIFT_ID'] ?? null)) {
                        try {
                            $state = $giftEvidence($id, (int) $gift['GIFT_ID']);
                        } catch (Throwable $error) {
                            // Fail closed; do not expose third parties on unverified scope.
                            error_log('INTRA_GIFT_EVIDENCE_UNAVAILABLE class=' . get_class($error));
                        }
                    }
                    $again = self::rows($db, self::GIFT_SQL, 'is', [$id, $dni]);
                    $rootsAgain = self::rows($db, self::ROOT_SQL, 'is', [$id, $dni]);
                    // The internal fingerprint detects even a changed code with
                    // the same displayed suffix. Never pass it to the renderer.
                    if (count($again) !== 1 || $again[0] !== $gift || count($rootsAgain) !== 1
                        || $rootsAgain[0] !== $root) self::conflict();
                    if (!is_string($gift['CODE_SNAPSHOT'] ?? null)
                        || preg_match('/^[a-f0-9]{64}$/D', $gift['CODE_SNAPSHOT']) !== 1) {
                        $state = 'REVIEW';
                    }
                    unset($gift['CODE_SNAPSHOT']);
                    return self::render($root, [], [], $gift, $state);
                }
                $state = 'UNAVAILABLE';
                if ($giftEvidence !== null) {
                    try {
                        $state = $giftEvidence($id, null);
                    } catch (Throwable $error) {
                        error_log('INTRA_GIFT_EVIDENCE_UNAVAILABLE class=' . get_class($error));
                    }
                }
                $again = self::rows($db, self::GIFT_SQL, 'is', [$id, $dni]);
                $rootsAgain = self::rows($db, self::ROOT_SQL, 'is', [$id, $dni]);
                if ($again !== [] || count($rootsAgain) !== 1 || $rootsAgain[0] !== $root) self::conflict();
                return self::render($root, [], [], null, $state);
            }
            if (!in_array($kind, ['P', 'G'], true)) {
                throw new RuntimeException('Tipus d’inscripció no disponible', 409);
            }
            if (!self::positive($root['IDPAG'] ?? null)) self::conflict();
            $idpag = (int) $root['IDPAG'];
            $members = self::rows($db, self::MEMBERS_SQL, 'isis', [$id, $dni, $idpag, $kind]);
            self::validateMembers($root, $members);
            $responsible = [];
            if ($kind === 'G') {
                $contacts = self::rows($db, self::RESPONSIBLE_SQL, 'isi', [$id, $dni, $idpag]);
                if (count($contacts) !== 1) self::conflict();
                $responsible = $contacts[0];
            }
            // Legacy WEB tables may be MyISAM: no transaction snapshot is assumed.
            // Revalidate the complete bounded scope and responsible before disclosure.
            // This detects observed changes, not an atomic snapshot or an ABA guarantee.
            $membersAgain = self::rows($db, self::MEMBERS_SQL, 'isis', [$id, $dni, $idpag, $kind]);
            if ($membersAgain !== $members) self::conflict();
            if ($kind === 'G') {
                $contactsAgain = self::rows($db, self::RESPONSIBLE_SQL, 'isi', [$id, $dni, $idpag]);
                if ($contactsAgain !== [$responsible]) self::conflict();
            }
            $rootsAgain = self::rows($db, self::ROOT_SQL, 'is', [$id, $dni]);
            if ($rootsAgain !== [$root]) self::conflict();
            return self::render($root, $members, $responsible);
        } finally {
            if ($db->connexio instanceof mysqli) $db->desconectarBD();
        }
    }

    private static function esc(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function table(string $title, array $headers, array $rows): string
    {
        $html = '<section class="w-100 mb-3"><p class="titol-apartat">' . self::esc($title) . '</p>';
        if ($rows === []) return $html . '<p class="small text-muted">No hi ha dades disponibles.</p></section>';
        $html .= '<div class="table-responsive"><table class="table table-striped text-center"><thead><tr>';
        foreach ($headers as $header) $html .= '<th scope="col">' . self::esc($header) . '</th>';
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $html .= '<tr>';
            foreach ($row as $value) $html .= '<td>' . self::esc($value) . '</td>';
            $html .= '</tr>';
        }
        return $html . '</tbody></table></div></section>';
    }

    private static function state(mixed $state): string
    {
        return match ((string) $state) {
            '0' => 'No inscrit', '1' => 'Inscrit', 'M' => 'Morós', 'X' => 'Baixa',
            'C' => 'Canvi', 'D' => 'Duplicat', default => 'Estat no disponible',
        };
    }

    private static function person(array $p): array
    {
        return [$p['NOM'] ?? '', $p['COGNOMS'] ?? '', $p['DNI'] ?? '', $p['CORREU'] ?? ''];
    }

    public static function render(array $root, array $members = [], array $responsible = [], ?array $gift = null, string $giftState = 'UNAVAILABLE'): string
    {
        $kind = $root['TIPUS_INSC'] ?? '';
        if ($gift !== null && !in_array($kind, ['I', 'R'], true)) self::conflict();
        if (in_array($kind, ['P', 'G'], true)) self::validateMembers($root, $members);
        $html = '<div class="d-flex flex-column align-items-center mt-2">';
        if (in_array($kind, ['I','R'], true) && $giftState === 'SIF_WITHOUT_WEB') {
            $html .= '<p class="titol-apartat">Dades del regal</p><p>Hi ha evidència de regal al SIF, però falta el vincle WEB. Pendent de conciliació.</p>';
        } elseif (in_array($kind, ['I','R'], true) && $giftState === 'CHANGE_REVIEW') {
            $html .= '<p class="titol-apartat">Dades del regal</p><p>Possible origen REGAL en una matrícula anterior per canvi de curs. Pendent de conciliació. No és un nou bescanvi.</p>';
        } elseif (in_array($kind, ['I','R'], true) && $giftState === 'CHANGE_UNVERIFIED') {
            $html .= '<p>La procedència del canvi de curs no es pot verificar. Pendent de conciliació; no s’acredita cap regal.</p>';
        } elseif ($gift !== null && !in_array($giftState, ['CONSUMED_VERIFIED','HISTORICAL_WEB_ONLY'], true)) {
            $html .= '<p class="titol-apartat">Dades del regal</p><p>No s’ha pogut acreditar la relació WEB/SIF. Pendent de conciliació.</p>';
        } elseif ($gift !== null) {
            $html .= $giftState === 'CONSUMED_VERIFIED'
                ? '<p class="prisma-gift-consumed-verified font-weight-bold">REGAL verificat: dret consumit al SIF.</p>'
                : '<p class="prisma-gift-web-only font-weight-bold">REGAL: vincle WEB verificat, sense dret SIF localitzat (possible històric).</p>';
            $suffix = (string) ($gift['CODE_SUFFIX'] ?? '');
            $masked = $suffix === '' ? '••••' : '••••' . $suffix;
            $html .= self::table('Dades del regal', ['Origen', 'Destí', 'Codi regal (parcial)', 'Curs regalat'],
                [[$gift['ORIGEN'] ?? '', $gift['DESTI'] ?? '', $masked, $gift['NOM_CURS'] ?? '']]);
            if ($giftState === 'HISTORICAL_WEB_ONLY') $html .= '<p class="small text-muted">No acredita l’estat del dret al SIF ni autoritza cap recuperació de token.</p>';
        } elseif ($kind === 'R' || ($kind === 'I' && ($giftState === 'REVIEW' || stripos((string) ($root['MARKERS'] ?? ''), 'CURS REGAL') !== false))) {
            $html .= '<p class="titol-apartat">Dades del regal</p><p>No s’ha pogut verificar la relació del regal amb aquesta matrícula. Pendent de conciliació.</p>';
        } elseif ($kind === 'I' || $kind === 'P') {
            $html .= self::table('Dades de l’alumne', ['Nom', 'Cognoms'],
                [[$root['NOM'] ?? '', $root['COGNOMS'] ?? '']]);
            if ($kind === 'I' && $giftState === 'UNAVAILABLE') {
                $html .= '<p class="small text-muted">Tipus WEB individual; no s’ha pogut contrastar l’origen al SIF.</p>';
            }
            if ($kind === 'P') {
                $courses = [];
                foreach ($members as $m) {
                    $courses[] = array_merge(self::edition($m), [$m['Grup'] ?? '',
                        $m['TITOL'] ?? 'Nom del curs no disponible', self::state($m['ESTAT'] ?? '')]);
                }
                $html .= self::table('Cursos relacionats amb el pack', ['Any', 'Mes', 'Curs', 'Aula', 'Nom curs', 'Estat'], $courses);
                $html .= '<p class="small text-muted">Inscripcions WEB associades per IDPAG, inclòs l’històric; no és el catàleg actual del pack ni acredita l’atribució dels cobraments.</p>';
            }
        } elseif ($kind === 'G') {
            $html .= self::table('Dades de la persona responsable', ['Nom', 'Cognoms', 'DNI', 'Correu'],
                $responsible === [] ? [] : [self::person($responsible)]);
            $course = $members[0];
            $html .= self::table('Dades del curs', ['Any', 'Mes', 'Curs', 'Nom curs', 'Hores'],
                [array_merge(self::edition($course), [$course['TITOL'] ?? 'Nom del curs no disponible', $course['HORES'] ?? ''])]);
            $active = [];
            $historical = [];
            foreach ($members as $m) {
                $state = (string)($m['ESTAT'] ?? '');
                if (in_array($state, ['0','1','M'], true)) $active[] = self::person($m);
                else $historical[self::state($state)] = ($historical[self::state($state)] ?? 0)+1;
            }
            $html .= self::table('Alumnes del grup', ['Nom', 'Cognoms', 'DNI', 'Correu'], $active);
            $html .= '<p class="small text-muted">Participants amb estat actiu segons el WEB (0, 1, M). Les baixes i els canvis no s’inclouen.</p>';
            if ($historical !== []) {
                $states = [];
                foreach ($historical as $label=>$total) $states[] = [$label,$total];
                $html .= self::table('Històric del grup (sense dades personals)', ['Estat','Inscripcions'], $states);
            }
            $html .= '<p class="small text-muted">La relació administrativa WEB no acredita titularitat ni repartiment dels cobraments.</p>';
        } else {
            throw new RuntimeException('Tipus d’inscripció no disponible', 409);
        }
        return $html . '<p class="small text-muted border rounded p-2 w-100">Informació administrativa. Consulta els pagaments i documents de la matrícula a l’apartat Pagament; aquest resum no acredita imports ni titularitat.</p></div>';
    }
}
