#!/usr/bin/env python3
"""Source-only deployment contract; does not parse/execute PHP, SQL or Node."""
from pathlib import Path
import re

ROOT = Path(__file__).resolve().parents[2]
MIGRATION = ROOT / 'web/database/migrations/2026_10_24_uc087_student_document_type.sql'
GUARD = ROOT / 'web/inc/Uc087EnrollmentSchemaGuard.php'
DIAGNOSTICS = ROOT / 'web/database/diagnostics'


def source_contract():
    migration = MIGRATION.read_text()
    guard = GUARD.read_text()
    postflight = (DIAGNOSTICS / 'UC087_STUDENT_DOCUMENT_POSTFLIGHT_READ_ONLY.sql').read_text()
    checks = {
        'DNI widening never shrinks an existing longer column':
            'GREATEST(30, @uc087_dni_length)' in migration,
        'DNI character set and comparison collation come from the existing column':
            all(token in migration for token in [
                "COLUMN_NAME='DNI' THEN CHARACTER_SET_NAME",
                "COLUMN_NAME='DNI' THEN COLLATION_NAME",
                "@uc087_dni_charset,", "@uc087_dni_collation, '` NOT NULL'",
            ]),
        'DNI default and comment are carried into the reviewed DDL':
            "QUOTE(@uc087_dni_default)" in migration and "QUOTE(@uc087_dni_comment)" in migration,
        'missing, partial and non-InnoDB schemas cannot prepare an ALTER':
            "TABLE_NAME='inscripcions')='InnoDB'" in migration
            and '@uc087_new_columns=0' in migration
            and migration.count("'UC087_SCHEMA_MIGRATION_ABORTED_RUN_PREFLIGHT'") == 2,
        'a complete compatible migration has an explicit no-op rerun':
            '@uc087_new_columns=2 AND @uc087_ready_columns=2 AND @uc087_dni_length>=30' in migration
            and 'UC087_ALREADY_APPLIED' in migration,
        'one generated ALTER applies the width and both nullable fields together':
            migration.count("CONCAT('ALTER TABLE `inscripcions`") == 1
            and migration.count('NULL DEFAULT NULL AFTER') == 2,
        'metadata quoting refuses incompatible session escaping':
            "FIND_IN_SET('NO_BACKSLASH_ESCAPES', @@SESSION.sql_mode)=0" in migration,
        'no stored-routine privilege or history reclassification is introduced':
            not re.search(r'\b(?:CREATE\s+PROCEDURE|UPDATE\s+inscripcions|DROP\s+COLUMN)\b', migration, re.I),
        'runtime preflight retrieves generated-column metadata':
            'IS_NULLABLE, EXTRA' in guard and '$nullable, $extra)' in guard,
        'runtime preflight rejects unwritable/generated identity columns':
            all('!self::isWritableColumn($' + name + ')' in guard for name in ['id', 'type', 'issuer'])
            and "stripos($extra, 'GENERATED') === false" in guard,
        'postflight stored type comparison does not inherit case/accent/PAD SPACE equality':
            re.search(r'CAST\(TIPUS_DOCUMENT AS BINARY\)\s+NOT IN', postflight) is not None,
        'postflight stored issuer requires exactly two bytes including no final newline':
            'OCTET_LENGTH(PAIS_EMISSOR_DOCUMENT)<>2' in postflight,
        'postflight ICU issuer regex uses text and explicit case sensitivity':
            "REGEXP_LIKE(PAIS_EMISSOR_DOCUMENT,'^[A-Z]{2}$','c')" in postflight
            and not re.search(r'REGEXP_LIKE\(\s*(?:BINARY\b|CAST\()', postflight),
    }
    for filename in ['UC087_STUDENT_DOCUMENT_PREFLIGHT_READ_ONLY.sql',
                     'UC087_STUDENT_DOCUMENT_POSTFLIGHT_READ_ONLY.sql']:
        sql = (DIAGNOSTICS / filename).read_text()
        uncommented = re.sub(r'--[^\n]*', '', sql)
        uncommented = re.sub(r'\bSHOW\s+CREATE\s+TABLE\b', 'SHOW_TABLE_DDL', uncommented, flags=re.I)
        checks[filename + ' contains read-only statements'] = not re.search(
            r'\b(?:ALTER|INSERT|UPDATE|DELETE|REPLACE|CREATE|DROP|TRUNCATE|CALL|EXECUTE|PREPARE|SET|USE)\b',
            uncommented, re.I,
        )
    return checks


if __name__ == '__main__':
    checks = source_contract()
    for label, ok in checks.items():
        print(('PASS' if ok else 'FAIL') + ' ' + label)
    print(f'{sum(checks.values())}/{len(checks)} source checks; no SQL/PHP/Node execution')
    raise SystemExit(0 if all(checks.values()) else 1)
