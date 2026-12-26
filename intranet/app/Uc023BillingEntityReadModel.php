<?php
declare(strict_types=1);

/**
 * UC-023 read-only candidate billing party from INTRANET's pinned SELECT account.
 * It does not confirm a SIF fiscal recipient, create/update an entity or issue F1.
 * Caller authenticates payment-edit ACL and CSRF independently.
 */
final class Uc023BillingEntityReadModel
{
    public function lookup(object $db, mixed $rawId): array
    {
        $id = self::positiveId($rawId);
        $row = $this->one($db,
            'SELECT ID, RAO, CIF, ADRECA, CP, POBLACIO, ID_RESP
               FROM entitats WHERE ID = ? LIMIT 2',
            $id, 7);
        if ($row === null) {
            throw new RuntimeException('Entitat de facturació no disponible', 404);
        }

        [$fetchedId, $name, $nif, $address, $cp, $city, $responsibleId] = $row;
        if ((int) $fetchedId !== $id) {
            throw new RuntimeException('Identitat d’entitat inconsistent', 409);
        }
        $name = self::value($name, 160);
        $nif = self::value($nif, 32);
        $address = self::value($address, 200);
        $cp = self::value($cp, 20);
        $city = self::value($city, 100);

        $responsibleStatus = 'NOT_DECLARED';
        if ($responsibleId !== null && $responsibleId !== '') {
            $rid = self::positiveId($responsibleId);
            $active = $this->one($db,
                'SELECT ID_RESP FROM entitats_resp
                  WHERE ID_RESP = ? AND DATAI <= CURRENT_TIMESTAMP
                    AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)
                  LIMIT 2',
                $rid, 1);
            $responsibleStatus = $active === null ? 'NO_ACTIVE_RESPONSIBLE' : 'ONE_ACTIVE_RESPONSIBLE';
            if ($active !== null && (int) $active[0] !== $rid) {
                throw new RuntimeException('Responsable de l’entitat inconsistent', 409);
            }
        }

        $missing = [];
        foreach (['name' => $name, 'nif' => $nif, 'address' => $address, 'cp' => $cp, 'city' => $city] as $key => $value) {
            if ($value === null) $missing[] = $key;
        }
        if ($responsibleStatus === 'NO_ACTIVE_RESPONSIBLE') {
            $missing[] = 'active_responsible';
        }
        return [
            'entity_id' => $id,
            'status' => 'READ_ONLY_FISCAL_PROPOSAL',
            'billing' => [
                'name' => $name, 'nif' => $nif, 'address' => $address,
                'cp' => $cp, 'city' => $city, 'province' => null, 'country' => 'ES',
            ],
            'responsible_status' => $responsibleStatus,
            'missing_fields' => $missing,
            'fiscal_confirmation_required' => true,
            'sif_snapshot_confirmed' => false,
            'can_issue_invoice' => false,
            'creates_entity' => false,
            'read_only' => true,
        ];
    }

    /**
     * Search only active billing entities; never expose the full directory.
     * Caller must already have payment-edit ACL and a valid CSRF token.
     */
    public function search(object $db, mixed $rawTerm): array
    {
        if (!is_string($rawTerm) || trim($rawTerm) !== $rawTerm
            || strlen($rawTerm) < 2 || strlen($rawTerm) > 80
            || preg_match('/[\\x00-\\x1f\\x7f%_]/', $rawTerm) === 1) {
            throw new InvalidArgumentException('Cal un text de cerca vàlid', 422);
        }
        $stmt = $db->prepare(
            'SELECT e.ID, e.RAO, e.CIF, e.ADRECA, e.POBLACIO,
                    CASE WHEN COUNT(r.ID)=1 THEN MAX(r.NOM) ELSE NULL END,
                    CASE WHEN COUNT(r.ID)=1 THEN MAX(r.COGNOMS) ELSE NULL END
               FROM entitats e
               INNER JOIN entitats_resp r ON r.ID_RESP = e.ID_RESP
              WHERE r.DATAI <= CURRENT_TIMESTAMP
                AND (r.DATAF IS NULL OR r.DATAF >= CURRENT_TIMESTAMP)
                AND (e.RAO LIKE CONCAT(?, CHAR(37)) OR e.CIF = ?)
              GROUP BY e.ID, e.RAO, e.CIF, e.ADRECA, e.POBLACIO
              ORDER BY e.RAO, e.ID
              LIMIT 26'
        );
        if (!$stmt || $stmt->bind_param('ss', $rawTerm, $rawTerm) !== true
            || $stmt->execute() !== true || $stmt->store_result() !== true) {
            throw new RuntimeException('Cerca d’entitats no disponible', 503);
        }
        if ($stmt->num_rows > 25) {
            throw new RuntimeException('Massa entitats coincidents; afina la cerca', 422);
        }
        if ($stmt->bind_result($id, $name, $nif, $address, $city, $first, $surname) !== true) {
            throw new RuntimeException('No es poden vincular els resultats', 503);
        }
        $result = [];
        while (true) {
            $ok = $stmt->fetch();
            if ($ok === null) break;
            if ($ok !== true) throw new RuntimeException('Cerca d’entitats incompleta', 503);
            $positive = self::positiveId($id);
            $display = self::value($name, 160);
            if ($display === null) continue;
            $result[] = ['id' => $positive, 'name' => $display, 'nif' => self::value($nif, 32), 'address' => self::value($address, 200), 'city' => self::value($city, 100), 'responsible_name' => trim((self::value($first, 150) ?? '') . ' ' . (self::value($surname, 150) ?? '')) ?: null];
        }
        if (count($result) > 25) throw new RuntimeException('Cerca d’entitats ambigua', 409);
        return $result;
    }

    private function one(object $db, string $sql, int $id, int $columns): ?array
    {
        // ConnexioIntranet::prepare enforces SELECT-only, pinned schema, no locks.
        $stmt = $db->prepare($sql);
        if (!$stmt || $stmt->bind_param('i', $id) !== true
            || $stmt->execute() !== true || $stmt->store_result() !== true) {
            throw new RuntimeException('No s’ha pogut completar la consulta de l’entitat', 503);
        }
        if ($stmt->num_rows > 1) {
            throw new RuntimeException('Entitat o responsable ambigu', 409);
        }
        if ($stmt->num_rows === 0) return null;
        $values = array_fill(0, $columns, null);
        $args = [];
        foreach ($values as $index => &$value) $args[] = &$value;
        unset($value);
        if ($stmt->bind_result(...$args) !== true || $stmt->fetch() !== true) {
            throw new RuntimeException('Consulta d’entitat incompleta', 503);
        }
        return $values;
    }

    private static function value(mixed $raw, int $max): ?string
    {
        if ($raw === null || $raw === '') return null;
        if (!is_string($raw)) throw new RuntimeException('Dada d’entitat invàlida', 409);
        $v = trim($raw);
        if ($v === '') return null;
        if (strlen($v) > $max || preg_match('/[\\x00-\\x1f\\x7f]/', $v) === 1) {
            throw new RuntimeException('Dada fiscal d’entitat fora de límits', 409);
        }
        return $v;
    }

    private static function positiveId(mixed $value): int
    {
        if (!is_int($value) && !is_string($value)) {
            throw new InvalidArgumentException('Identificador d’entitat no vàlid', 422);
        }
        $raw = (string) $value;
        $max = (string) PHP_INT_MAX;
        if (preg_match('/^[1-9][0-9]*$/D', $raw) !== 1
            || strlen($raw) > strlen($max)
            || (strlen($raw) === strlen($max) && strcmp($raw, $max) > 0)) {
            throw new InvalidArgumentException('Identificador d’entitat no vàlid', 422);
        }
        return (int) $raw;
    }
}
