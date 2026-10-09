<?php
/**
 * Audita només les metadades de l'esquema legacy UC-108.
 * Els resultats MAI autoritzen automàticament el cutover ni les escriptures.
 */
final class Uc108LegacySchemaReadiness
{
    private const REQUIRED = [
        'amigable' => ['ID', 'URL'],
        'reptes' => ['CODI_CURS', 'TITOL', 'ID_URL', 'ESTAT'],
        'inscripcions_reptes' => [
            'ID', 'CURS', 'DATA_INSC', 'NOM', 'COGNOMS', 'CORREU',
            'DNI', 'POBLACIO', 'COMENTARIS', 'USUARI_MDL', 'CONEGUT', 'INSC_CURS',
        ],
        'mailing' => ['ID', 'MAIL', 'NOM', 'USUARI'],
        'params' => ['TIPUS', 'VALOR', 'DATAI', 'DATAF'],
    ];

    public static function tableNames(): array
    {
        return array_keys(self::REQUIRED);
    }

    public static function evaluate(array $tables, array $columns, array $indexes): array
    {
        $errors = [];
        $tableData = [];
        foreach ($tables as $row) {
            if (isset($row['TABLE_NAME'])) {
                $tableData[(string) $row['TABLE_NAME']] = $row;
            }
        }

        $columnData = [];
        foreach ($columns as $row) {
            if (isset($row['TABLE_NAME'], $row['COLUMN_NAME'])) {
                $columnData[(string) $row['TABLE_NAME']][(string) $row['COLUMN_NAME']] = $row;
            }
        }
        foreach (self::REQUIRED as $table => $requiredColumns) {
            if (!isset($tableData[$table])) {
                $errors[] = 'MISSING_TABLE:' . $table;
                continue;
            }
            foreach ($requiredColumns as $column) {
                if (!isset($columnData[$table][$column])) {
                    $errors[] = 'MISSING_COLUMN:' . $table . '.' . $column;
                }
            }
        }
        if (isset($tableData['inscripcions_reptes']) && strtoupper((string) ($tableData['inscripcions_reptes']['ENGINE'] ?? '')) !== 'INNODB') {
            $errors[] = 'NOT_TRANSACTIONAL_ENGINE:inscripcions_reptes';
        }

        $dateType = strtolower((string) ($columnData['inscripcions_reptes']['DATA_INSC']['DATA_TYPE'] ?? ''));
        if ($dateType !== '' && !in_array($dateType, ['datetime', 'timestamp'], true)) {
            $errors[] = 'REVIEW_DATA_INSC_TYPE';
        }
        $userType = strtolower((string) ($columnData['inscripcions_reptes']['USUARI_MDL']['DATA_TYPE'] ?? ''));
        if ($userType !== '' && !in_array($userType, ['char', 'varchar', 'text', 'mediumtext'], true)) {
            $errors[] = 'REVIEW_USUARI_MDL_TYPE';
        }

        $indexColumns = [];
        $invalidIndexes = [];
        foreach ($indexes as $row) {
            if (($row['TABLE_NAME'] ?? null) !== 'inscripcions_reptes' || (int) ($row['NON_UNIQUE'] ?? 1) !== 0) {
                continue;
            }
            if (!isset($row['INDEX_NAME'], $row['SEQ_IN_INDEX'], $row['COLUMN_NAME'])) {
                continue;
            }
            $name = (string) $row['INDEX_NAME'];
            $position = (int) $row['SEQ_IN_INDEX'];
            if ($position <= 0 || !empty($row['SUB_PART'])) {
                $invalidIndexes[$name] = true;
                continue;
            }
            $indexColumns[$name][$position] = (string) $row['COLUMN_NAME'];
        }
        $uniqueCandidate = false;
        foreach ($indexColumns as $name => $index) {
            if (isset($invalidIndexes[$name])) {
                continue;
            }
            ksort($index);
            $fields = array_values($index);
            if ($fields === ['CURS', 'DNI'] || $fields === ['CURS', 'DNI', 'INSC_CURS']) {
                $uniqueCandidate = true;
            }
        }
        if (!$uniqueCandidate) {
            $errors[] = 'NO_SUPPORTED_UNIQUE_COURSE_DOCUMENT_INDEX';
        }

        // Ni tan sols un índex cru garanteix unicitat de NIF amb punts/guions.
        // No es pot declarar aptitud de cutover sense altres writers ni dades reals.
        return [
            'status' => 'NO_GO',
            'schemaChecksPassed' => ($errors === []),
            'issues' => $errors,
            'facts' => [
                'dataInscType' => $dateType ?: null,
                'usuariMdlType' => $userType ?: null,
                'hasRawUniqueIndexCandidate' => $uniqueCandidate,
                'checkedTables' => array_keys(self::REQUIRED),
            ],
            'pendingExternal' => [
                'normalizedDocumentUniqueness',
                'legacyWritersAndConcurrency',
                'INSC_CURSBusinessSemantics',
                'mailingUnsubscribeSuppression',
                'outboxAndCommitRecovery',
                'mysqlIntegrationTest',
            ],
        ];
    }
}
