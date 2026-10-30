<?php
declare(strict_types=1);

/**
 * Preserve the existing document-digits -> numeric WEB.USUARI conversion.
 * This does not identify a Moodle account, authorize portal access, or create
 * a new username. The historical empty/all-zero value remains zero.
 */
final class Uc087LegacyStudentAccountStorageException extends RuntimeException {}

final class Uc087LegacyStudentAccount
{
    private const MAX_SIGNED_INT = '2147483647';

    /** Exact decimal text for the current signed INT column; never a float. */
    public static function fromDocument(string $document): string
    {
        $digits = (string) preg_replace('~[^0-9]+~', '', $document);
        $account = ltrim($digits, '0');
        if ($account === '') {
            // The old mysqli 'd' binding stored empty digits as 0. Preserve
            // this sentinel; the existing portal policy denies account zero.
            return '0';
        }
        if (strlen($account) > strlen(self::MAX_SIGNED_INT)
            || (strlen($account) === strlen(self::MAX_SIGNED_INT)
                && strcmp($account, self::MAX_SIGNED_INT) > 0)) {
            // Do not clamp, truncate, invent a username or fall back to zero.
            throw new InvalidArgumentException('UC087_LEGACY_STUDENT_ACCOUNT_OUT_OF_RANGE', 422);
        }
        return $account;
    }

    /**
     * Same selected WEB database/connection, only after original replay returns
     * and before a fresh claim, IDPAG or SMTP. No DDL or account-table writes.
     */
    public static function assertStorageReady(mysqli $db): void
    {
        $stmt = null;
        try {
            $stmt = $db->prepare(
                "SELECT DATA_TYPE,COLUMN_TYPE,IS_NULLABLE,EXTRA FROM information_schema.COLUMNS " .
                "WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions' " .
                "AND COLUMN_NAME='USUARI'"
            );
            if ($stmt === false || !$stmt->execute()) {
                throw new Uc087LegacyStudentAccountStorageException('UC087_LEGACY_STUDENT_ACCOUNT_STORAGE_UNAVAILABLE', 503);
            }
            $type = null; $columnType = null; $nullable = null; $extra = null;
            if (!$stmt->bind_result($type, $columnType, $nullable, $extra)
                || $stmt->fetch() !== true || $stmt->errno !== 0) {
                throw new Uc087LegacyStudentAccountStorageException('UC087_LEGACY_STUDENT_ACCOUNT_STORAGE_UNAVAILABLE', 503);
            }
            self::assertColumn([
                'type' => $type, 'column_type' => $columnType,
                'nullable' => $nullable, 'extra' => $extra,
            ]);
            // One physical column only; distinguish end-of-result from error.
            if ($stmt->fetch() !== null || $stmt->errno !== 0) {
                throw new Uc087LegacyStudentAccountStorageException('UC087_LEGACY_STUDENT_ACCOUNT_STORAGE_UNAVAILABLE', 503);
            }
        } catch (Uc087LegacyStudentAccountStorageException $failure) {
            throw $failure;
        } catch (Throwable $failure) {
            throw new Uc087LegacyStudentAccountStorageException(
                'UC087_LEGACY_STUDENT_ACCOUNT_STORAGE_UNAVAILABLE', 503, $failure
            );
        } finally {
            if ($stmt instanceof mysqli_stmt) {
                try { $stmt->close(); }
                catch (Throwable $failure) {
                    throw new Uc087LegacyStudentAccountStorageException(
                        'UC087_LEGACY_STUDENT_ACCOUNT_STORAGE_UNAVAILABLE', 503, $failure
                    );
                }
            }
        }
    }

    /** Pure metadata check; wider/unsigned/other layouts require explicit review. */
    public static function assertColumn(array $column): void
    {
        if (!is_string($column['type'] ?? null)
            || strtolower($column['type']) !== 'int'
            || !is_string($column['column_type'] ?? null)
            || preg_match('/^int(?:\\([0-9]+\\))?$/D', strtolower($column['column_type'])) !== 1
            || ($column['nullable'] ?? null) !== 'NO'
            || ($column['extra'] ?? null) !== '') {
            throw new Uc087LegacyStudentAccountStorageException(
                'UC087_LEGACY_STUDENT_ACCOUNT_STORAGE_INCOMPATIBLE', 503
            );
        }
    }
}

