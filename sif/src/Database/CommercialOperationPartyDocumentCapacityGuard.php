<?php

declare(strict_types=1);

namespace Prisma\Sif\Database;

use Prisma\Sif\Exception\SifException;

/** Storage capacity only: never classify, normalize or replace a document. */
final class CommercialOperationPartyDocumentCapacityGuard
{
    public static function assertRoleValue(string $role, mixed $document): void
    {
        // Some privacy-restricted parties deliberately have no stored number.
        if ($document === null) {
            return;
        }
        if (!is_string($document)) {
            throw SifException::validation('Commercial party document must be a string or null');
        }
        $maximum = $role === 'PARTICIPANT' ? 30 : 20;
        if (self::characterLength($document) > $maximum) {
            throw SifException::validation('Commercial party document exceeds its role storage limit');
        }
    }

    /** SELECT-only preflight, called before the first new commercial INSERT. */
    public static function assertParticipantFits(\PDO $db, string $document): void
    {
        self::assertParticipantsFit($db, [$document]);
    }

    /** @param list<string> $documents */
    public static function assertParticipantsFit(\PDO $db, array $documents): void
    {
        if ($documents === []) {
            return;
        }
        foreach ($documents as $document) {
            if (!is_string($document)) {
                throw SifException::validation('Commercial participant document must be a string');
            }
            self::assertRoleValue('PARTICIPANT', $document);
        }
        $stmt = $db->prepare(
            "SELECT DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, IS_NULLABLE, EXTRA
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'commercial_operation_party'
               AND COLUMN_NAME = 'NIF_CIF'"
        );
        if ($stmt === false) {
            throw SifException::unavailable('Commercial participant document capacity is unavailable');
        }
        try {
            if ($stmt->execute() !== true) {
                throw SifException::unavailable('Commercial participant document capacity read failed');
            }
            self::assertReadSucceeded($stmt);
            $columns = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            self::assertReadSucceeded($stmt);
        } finally {
            $closed = $stmt->closeCursor();
        }
        if ($closed !== true) {
            throw SifException::unavailable('Commercial participant document capacity read did not close');
        }
        self::assertCapacity($columns, $documents);
    }

    /** Pure boundary shared with the prepared fixture; no schema inference. */
    public static function assertCapacity(array $columns, array $documents): void
    {
        $column = count($columns) === 1 ? ($columns[0] ?? null) : null;
        $maximum = is_array($column) ? ($column['CHARACTER_MAXIMUM_LENGTH'] ?? null) : null;
        if (!is_array($column)
            || strtolower((string) ($column['DATA_TYPE'] ?? '')) !== 'varchar'
            || ($column['IS_NULLABLE'] ?? null) !== 'YES'
            || ($column['EXTRA'] ?? null) !== ''
            || (!is_int($maximum) && !is_string($maximum))
            || !ctype_digit((string) $maximum)
            || (int) $maximum < 1) {
            throw SifException::conflict('Commercial participant document column requires schema review');
        }
        foreach ($documents as $document) {
            if (!is_string($document)) {
                throw SifException::validation('Commercial participant document must be a string');
            }
            self::assertRoleValue('PARTICIPANT', $document);
            if (self::characterLength($document) > (int) $maximum) {
                throw SifException::conflict(
                    'Commercial participant document requires the prepared UC087 capacity migration'
                );
            }
        }
    }

    private static function assertReadSucceeded(\PDOStatement $stmt): void
    {
        $info = $stmt->errorInfo();
        if ($stmt->errorCode() !== '00000'
            || !is_array($info) || ($info[0] ?? null) !== '00000'
            || !in_array($info[1] ?? null, [null, 0, '0'], true)
            || !in_array($info[2] ?? null, [null, ''], true)) {
            throw SifException::unavailable('Commercial participant document capacity read is incomplete');
        }
    }

    private static function characterLength(string $document): int
    {
        // MySQL VARCHAR limits characters, including multibyte legacy values.
        $length = preg_match_all('/./us', $document);
        if ($length === false) {
            throw SifException::validation('Commercial party document is not valid UTF-8');
        }
        return $length;
    }
}
