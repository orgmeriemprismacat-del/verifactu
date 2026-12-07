<?php
require_once __DIR__ . '/../app/Uc108LegacySchemaReadiness.php';

$columns = [];
foreach ([
    'amigable' => ['ID', 'URL'],
    'reptes' => ['CODI_CURS', 'TITOL', 'ID_URL', 'ESTAT'],
    'inscripcions_reptes' => [
        'ID', 'CURS', 'DATA_INSC', 'NOM', 'COGNOMS', 'CORREU',
        'DNI', 'POBLACIO', 'COMENTARIS', 'USUARI_MDL', 'CONEGUT', 'INSC_CURS',
    ],
    'mailing' => ['ID', 'MAIL', 'NOM', 'USUARI'],
    'params' => ['TIPUS', 'VALOR', 'DATAI', 'DATAF'],
] as $table => $fields) {
    foreach ($fields as $field) {
        $columns[] = ['TABLE_NAME' => $table, 'COLUMN_NAME' => $field,
            'DATA_TYPE' => $field === 'DATA_INSC' ? 'datetime' : ($field === 'USUARI_MDL' ? 'varchar' : 'int'),
            'IS_NULLABLE' => 'NO'];
    }
}
$tables = array_map(fn($name) => ['TABLE_NAME' => $name, 'ENGINE' => 'InnoDB'], Uc108LegacySchemaReadiness::tableNames());
$indexes = [];
foreach (['CURS', 'DNI'] as $i => $column) {
    $indexes[] = [
        'TABLE_NAME' => 'inscripcions_reptes', 'INDEX_NAME' => 'UQ_CURS_DNI_ACTIVE',
        'NON_UNIQUE' => 0, 'SEQ_IN_INDEX' => $i + 1, 'COLUMN_NAME' => $column, 'SUB_PART' => null,
    ];
}
$base = Uc108LegacySchemaReadiness::evaluate($tables, $columns, $indexes);
$contains = fn(array $report, string $issue): bool => in_array($issue, $report['issues'], true);
$tests = [];
$check = function(string $name, bool $pass) use (&$tests): void { $tests[] = [$name, $pass]; };
$check('report never claims go-live approval', $base['status'] === 'NO_GO');
$check('complete metadata passes structural checks', $base['schemaChecksPassed'] === true);
$check('still requires concurrency with other writers', in_array('legacyWritersAndConcurrency', $base['pendingExternal'], true));
$check('records raw index only, not canonical uniqueness', $base['facts']['hasRawUniqueIndexCandidate'] === true);
$check('does not include customer information', !array_key_exists('dni', $base) && !array_key_exists('email', $base));
$check('missing table fails closed', $contains(Uc108LegacySchemaReadiness::evaluate(array_slice($tables, 1), $columns, $indexes), 'MISSING_TABLE:amigable'));
$check('missing column fails closed', $contains(Uc108LegacySchemaReadiness::evaluate($tables, array_filter($columns, fn($r)=>$r['COLUMN_NAME'] !== 'DNI'), $indexes), 'MISSING_COLUMN:inscripcions_reptes.DNI'));
$wrongEngine = $tables;
$wrongEngine[2]['ENGINE'] = 'MyISAM';
$check('nontransactional engine fails', $contains(Uc108LegacySchemaReadiness::evaluate($wrongEngine, $columns, $indexes), 'NOT_TRANSACTIONAL_ENGINE:inscripcions_reptes'));
$wrongDate = $columns;
foreach ($wrongDate as &$row) { if ($row['COLUMN_NAME'] === 'DATA_INSC') $row['DATA_TYPE'] = 'time'; }
unset($row);
$check('time-only inscription date flagged', $contains(Uc108LegacySchemaReadiness::evaluate($tables, $wrongDate, $indexes), 'REVIEW_DATA_INSC_TYPE'));
$wrongUser = $columns;
foreach ($wrongUser as &$row) { if ($row['COLUMN_NAME'] === 'USUARI_MDL') $row['DATA_TYPE'] = 'double'; }
unset($row);
$check('numeric Moodle ID field flagged', $contains(Uc108LegacySchemaReadiness::evaluate($tables, $wrongUser, $indexes), 'REVIEW_USUARI_MDL_TYPE'));
$check('no unique index flagged', $contains(Uc108LegacySchemaReadiness::evaluate($tables, $columns, []), 'NO_SUPPORTED_UNIQUE_COURSE_DOCUMENT_INDEX'));
$wrongIndex = $indexes;
$wrongIndex[1]['NON_UNIQUE'] = 1;
$check('partial metadata index not accepted', $contains(Uc108LegacySchemaReadiness::evaluate($tables, $columns, $wrongIndex), 'NO_SUPPORTED_UNIQUE_COURSE_DOCUMENT_INDEX'));
$prefixed = $indexes;
$prefixed[1]['SUB_PART'] = 8;
$check('prefix-based uniqueness not accepted', $contains(Uc108LegacySchemaReadiness::evaluate($tables, $columns, $prefixed), 'NO_SUPPORTED_UNIQUE_COURSE_DOCUMENT_INDEX'));


$stateScoped = $indexes;
$stateScoped[] = [
    'TABLE_NAME' => 'inscripcions_reptes', 'INDEX_NAME' => 'UQ_CURS_DNI_ACTIVE',
    'NON_UNIQUE' => 0, 'SEQ_IN_INDEX' => 3, 'COLUMN_NAME' => 'INSC_CURS', 'SUB_PART' => null,
];
$state = Uc108LegacySchemaReadiness::evaluate($tables, $columns, $stateScoped);
$check('state-scoped key is not a global unique key', $state['schemaChecksPassed'] === false && $state['facts']['hasRawUniqueIndexCandidate'] === false);
$check('state-scoped key specifically reported', $contains($state, 'STATE_SCOPED_UNIQUENESS_ONLY') && $state['facts']['hasStateScopedUniqueIndex'] === true);
$check('state-scoped key has missing global-index issue', $contains($state, 'NO_SUPPORTED_UNIQUE_COURSE_DOCUMENT_INDEX'));
$nullable = $columns;
foreach ($nullable as &$row) {
    if ($row['TABLE_NAME'] === 'inscripcions_reptes' && $row['COLUMN_NAME'] === 'DNI') $row['IS_NULLABLE'] = 'YES';
}
unset($row);
$nullableReport = Uc108LegacySchemaReadiness::evaluate($tables, $nullable, $indexes);
$check('nullable DNI prevents raw uniqueness endorsement', $nullableReport['schemaChecksPassed'] === false && $nullableReport['facts']['hasRawUniqueIndexCandidate'] === false);
$check('nullable DNI reported explicitly', $contains($nullableReport, 'NULLABLE_IDENTITY_COLUMN:inscripcions_reptes.DNI'));
$nullableCourse = $columns;
foreach ($nullableCourse as &$row) {
    if ($row['TABLE_NAME'] === 'inscripcions_reptes' && $row['COLUMN_NAME'] === 'CURS') $row['IS_NULLABLE'] = 'YES';
}
unset($row);
$check('nullable course reported explicitly', $contains(Uc108LegacySchemaReadiness::evaluate($tables, $nullableCourse, $indexes), 'NULLABLE_IDENTITY_COLUMN:inscripcions_reptes.CURS'));
$unknown = $columns;
foreach ($unknown as &$row) {
    if ($row['TABLE_NAME'] === 'inscripcions_reptes' && $row['COLUMN_NAME'] === 'DNI') unset($row['IS_NULLABLE']);
}
unset($row);
$unknownReport = Uc108LegacySchemaReadiness::evaluate($tables, $unknown, $indexes);
$check('unknown document nullability fails closed', $unknownReport['schemaChecksPassed'] === false && $unknownReport['facts']['hasRawUniqueIndexCandidate'] === false);
$check('unknown nullability has stable issue', $contains($unknownReport, 'UNKNOWN_IDENTITY_NULLABILITY:inscripcions_reptes.DNI'));
$shifted = $indexes;
foreach ($shifted as &$row) $row['SEQ_IN_INDEX']++;
unset($row);
$check('noncontiguous index positions rejected', $contains(Uc108LegacySchemaReadiness::evaluate($tables, $columns, $shifted), 'NO_SUPPORTED_UNIQUE_COURSE_DOCUMENT_INDEX'));
$duplicatePos = $indexes;
$duplicatePos[1]['SEQ_IN_INDEX'] = 1;
$check('duplicate index position rejected', $contains(Uc108LegacySchemaReadiness::evaluate($tables, $columns, $duplicatePos), 'NO_SUPPORTED_UNIQUE_COURSE_DOCUMENT_INDEX'));
$both = $stateScoped;
foreach ($indexes as $row) {
    $row['INDEX_NAME'] = 'UQ_GLOBAL';
    $both[] = $row;
}
$bothReport = Uc108LegacySchemaReadiness::evaluate($tables, $columns, $both);
$check('global raw key accepted alongside state-scoped key', $bothReport['schemaChecksPassed'] === true && $bothReport['facts']['hasRawUniqueIndexCandidate'] === true);
$check('global and scoped indexes distinguished', $bothReport['facts']['hasStateScopedUniqueIndex'] === true && $bothReport['facts']['rawCourseDocumentUniqueIndexPresent'] === true);
$check('all outcomes are still NO_GO', count(array_filter([$base,$state,$nullableReport,$unknownReport,$bothReport],fn($r)=>$r['status']!=='NO_GO')) === 0);

$failures = array_values(array_filter($tests, fn($test) => !$test[1]));
foreach ($tests as [$name, $passed]) { echo ($passed ? 'PASS ' : 'FAIL ') . $name . "\n"; }
echo 'UC-108 legacy schema: ' . (count($tests) - count($failures)) . '/' . count($tests) . " checks\n";
exit($failures ? 1 : 0);
