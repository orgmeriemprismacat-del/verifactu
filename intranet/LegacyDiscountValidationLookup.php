<?php

declare(strict_types=1);

require_once __DIR__ . '/ConnexioWeb.php';

/**
 * UC-019: read-only WEB enrollment lookup, not an affiliation verifier.
 *
 * Adapted from codi-drive/intranet-actual/LegacyDiscountValidationLookup.php
 * (blob d101b978d93a3ccccfdd64799635c8c51fbb5b37).
 * Enrollment ownership is WEB, not the INTRANET database. ConnexioWeb
 * enforces environment/physical-DB restrictions and SELECT-only queries.
 * This helper does not activate the staged HTTP 503 endpoint or send mail.
 */
final class LegacyDiscountValidationLookup
{
    public function isUsoc(int $idInsc): bool
    {
        return $this->enrollment($idInsc)['TIPUS_DESC'] === 4;
    }

    /** @return array{ID:int,TIPUS_DESC:int,VALID_DESC:int,IDPAG:?int} */
    public function enrollment(int $idInsc): array
    {
        if ($idInsc <= 0) {
            throw new InvalidArgumentException('Invalid enrollment id');
        }

        $reader = new ConnexioWeb();
        $reader->connectarBD();
        try {
            $stmt = $reader->prepare(
                'SELECT ID, TIPUS_DESC, VALID_DESC, IDPAG FROM inscripcions WHERE ID = ? LIMIT 2'
            );
            if (!$stmt->bind_param('i', $idInsc) || !$stmt->execute() || !$stmt->store_result()) {
                throw new RuntimeException('Could not read WEB discount enrollment');
            }
            if ($stmt->num_rows !== 1) {
                throw new RuntimeException('A single WEB discount enrollment is required');
            }
            if (!$stmt->bind_result($id, $type, $validation, $idpag) || !$stmt->fetch()) {
                throw new RuntimeException('Could not fetch WEB discount enrollment');
            }

            return self::normalizeRow([
                'ID' => $id,
                'TIPUS_DESC' => $type,
                'VALID_DESC' => $validation,
                'IDPAG' => $idpag,
            ]);
        } finally {
            $reader->desconectarBD();
        }
    }

    /** Pure normalization for DB-independent contract tests. */
    public static function normalizeRow(array $row): array
    {
        foreach (['ID', 'TIPUS_DESC', 'VALID_DESC'] as $column) {
            if (!array_key_exists($column, $row)
                || filter_var($row[$column], FILTER_VALIDATE_INT) === false) {
                throw new RuntimeException('Invalid WEB discount enrollment fields');
            }
        }
        $id = (int) $row['ID'];
        $type = (int) $row['TIPUS_DESC'];
        $validation = (int) $row['VALID_DESC'];
        if ($id < 1 || $type < 0 || !in_array($validation, [0, 1, 2], true)) {
            throw new RuntimeException('Unexpected WEB discount enrollment state');
        }
        $idpag = $row['IDPAG'] ?? null;
        if ($idpag !== null && (filter_var($idpag, FILTER_VALIDATE_INT) === false || (int) $idpag < 1)) {
            throw new RuntimeException('Invalid WEB discount payment identifier');
        }
        return [
            'ID' => $id,
            'TIPUS_DESC' => $type,
            'VALID_DESC' => $validation,
            'IDPAG' => $idpag === null ? null : (int) $idpag,
        ];
    }
}
