"""Run the existing WEB relationship SQL unchanged; aggregate-only, no repairs."""
from decimal import Decimal
import hashlib

SQL_PATH = 'scripts/migration/4bd-2026-10-29/web_dev/07_nonfiscal_integrity_prepostflight_readonly.sql'
SQL_SHA256 = 'b447f333574821e3d10a7866a6ed8e0833f1cd65ff4eb0bd01e05e0749b99625'
REQUIRED = {
    'inscripcions': ('ID', 'IDPAG', 'ANY', 'MES', 'CURS', 'TIPUS_INSC',
                     'DATA_BAIXA', 'MOTIU_BAIXA', 'FACTURA_RELACIONADA'),
    'curs': ('ID_CURS', 'ANY', 'MES', 'CURS', 'ID_PREU'),
    'cursos': ('ANY', 'MES', 'CURS', 'ID_PREU'),
    'packs': ('ID_PACK', 'ID_CURS'), 'info_pack': ('ID_PACK', 'ID_PREU'),
    'respGrups': ('IDPAG',), 'preu': ('ID',), 'descomptes': ('ID_PREU',),
    'descomptes_grup': ('ID_PREU',), 'recent_titulat': ('ID_INSC',),
}
# Exact aggregate result shapes of the pinned SQL, in statement order.
RESULT_COLUMNS = (
    ('selected_schema', 'mysql_version'), ('table_name', 'rows_count'),
    ('invalid_enrollment_pk',), ('shared_positive_idpag_groups', 'member_rows'),
    ('null_idpag_rows', 'legacy_zero_idpag_rows', 'negative_idpag_review_rows'),
    ('enrollments_without_canonical_curs_candidate',),
    ('enrollments_with_ambiguous_canonical_curs_candidate',),
    ('repeated_canonical_curs_edition_values',),
    ('enrollments_without_legacy_cursos_candidate',),
    ('pack_members_without_catalog_course_candidate',),
    ('pack_members_without_header_candidate',),
    ('repeated_pack_component_pairs', 'repeated_pack_component_extra_rows'),
    ('group_contacts_without_enrollment_candidate',),
    ('repeated_positive_contact_idpag_values',),
    ('historical_group_enrollments_without_contact',),
    ('historical_group_enrollments_with_ambiguous_contact',),
    ('source_table', 'price_candidate_absent_rows'),
    ('recent_titulat_without_enrollment_candidate',),
    ('cancellation_zero_date_sentinel_rows',),
    ('cancellations_with_original_date', 'cancellation_reason_missing'),
    ('original_invoice_group_reference_rows',),
)
PRICE_TABLES = {'curs', 'cursos', 'info_pack', 'descomptes', 'descomptes_grup'}
CONTEXT = {'shared_positive_idpag_groups', 'member_rows',
           'cancellation_zero_date_sentinel_rows', 'cancellations_with_original_date',
           'original_invoice_group_reference_rows'}


def count(value, require):
    # PyMySQL uses Decimal for SUM. Never serialize row fields or unknown values.
    require(type(value) in (int, Decimal) and value >= 0 and value == int(value),
            'RELATION_AGGREGATE_VALUE_INVALID')
    return int(value)


def normalize(number, raw, require):
    columns = RESULT_COLUMNS[number - 1]
    require(isinstance(raw, (list, tuple)) and bool(raw), 'RELATION_RESULT_MISSING')
    require(all(isinstance(row, dict) and set(row) == set(columns) for row in raw),
            'RELATION_RESULT_COLUMNS_DIFFER')
    if number == 1:
        require(len(raw) == 1 and raw[0]['selected_schema'] == 'web_dev'
                and isinstance(raw[0]['mysql_version'], str), 'RELATION_RESULT_IDENTITY_DIFFERS')
        return [dict(raw[0])]
    if number in (2, 17):
        key, metric = columns
        expected = set(REQUIRED) if number == 2 else PRICE_TABLES
        require(len(raw) == len(expected) and {r[key] for r in raw} == expected,
                'RELATION_AGGREGATE_TABLE_SET_DIFFERS')
        return sorted([{key: r[key], metric: count(r[metric], require)} for r in raw],
                      key=lambda row: row[key])
    require(len(raw) == 1, 'RELATION_AGGREGATE_ROW_COUNT_DIFFERS')
    return [{key: count(raw[0][key], require) for key in columns}]


def run_queries(db, ddl, statements, require):
    result = []
    for number, query in enumerate(statements, 1):
        try:
            rows = normalize(number, ddl.rows(db, query, ()), require)
        except Exception as error:
            error.diagnostic_query = 'Q%02d' % number
            raise
        result.append({'query_id': 'Q%02d' % number, 'rows': rows})
    return result


def inspect_connection(connection, route, ddl, readonly_connection, require):
    try:
        db = readonly_connection(connection)
        identity = ddl.target_identity(db)
        require(identity == {'schema': 'web_dev', 'server_uuid': route['expected_server_uuid']},
                'TARGET_IDENTITY_DIFFERS')
        source = ddl.REPO / SQL_PATH
        raw = source.read_bytes()
        require(hashlib.sha256(raw).hexdigest() == SQL_SHA256, 'RELATION_SQL_CHANGED')
        statements = ddl.statements(raw.decode('utf-8'))
        require(len(statements) == len(RESULT_COLUMNS), 'RELATION_QUERY_SET_CHANGED')
        with connection.cursor() as cur:
            # Session-only bounds; no global settings, writer pause or allocator lock.
            cur.execute('SET SESSION lock_wait_timeout=5, max_execution_time=15000')
            cur.execute('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY')
        coverage, codes = {}, []
        for table, required in REQUIRED.items():
            physical = ddl.catalog(db, table)
            if physical is None:
                codes.append('MISSING_TABLE:' + table)
                coverage[table] = {'present': False, 'missing_columns': list(required)}
                continue
            # Hold table metadata stable until rollback. No row locks or modifications.
            ddl.rows(db, 'SELECT 1 FROM ' + ddl.ident(table) + ' LIMIT 0', ())
            physical = ddl.catalog(db, table)
            fields = {c['COLUMN_NAME'].casefold() for c in physical['columns']}
            missing = [c for c in required if c.casefold() not in fields]
            coverage[table] = {'present': True, 'engine': physical['table']['ENGINE'],
                               'missing_columns': missing}
            if missing:
                codes.append('MISSING_COLUMNS:' + table)
        base = {'target_identity': identity, 'sql_source': SQL_PATH,
                'sql_source_sha256': SQL_SHA256, 'table_coverage': coverage,
                'source_rows_modified': False, 'counter_modified': False,
                'apply_authorized_by_this_diagnosis': False,
                'business_idpag_groupings_validated': False,
                'per_enrollment_pack_membership_validated': False,
                'original_snapshot_comparison_performed': False,
                'shared_idpag_is_not_an_error': True,
                'physical_foreign_keys_inferred': False,
                'contains_personal_data': False, 'query_timeout_ms': 15000}
        if codes:
            return {**base, 'diagnosis_state': 'STRUCTURE_REVIEW_REQUIRED',
                    'review_codes': codes, 'queries_completed': 0,
                    'aggregate_results': None, 'review_findings': None,
                    'consistent_snapshot_supported': None, 'two_reads_equal': None}
        nontransactional = [t for t, v in coverage.items() if v['engine'] != 'InnoDB']
        codes += ['NONTRANSACTIONAL_TABLE:' + table for table in nontransactional]
        first = run_queries(db, ddl, statements, require)
        second = run_queries(db, ddl, statements, require)
        require(first == second, 'RELATION_OBSERVATION_CHANGED')
        require(ddl.target_identity(db) == identity, 'TARGET_IDENTITY_DIFFERS')
        findings = []
        for entry in first[2:]:
            for row in entry['rows']:
                for metric, value in row.items():
                    if metric != 'source_table' and metric not in CONTEXT and value:
                        findings.append({'query_id': entry['query_id'], 'metric': metric,
                                         'count': value, **({'table': row['source_table']}
                                         if 'source_table' in row else {})})
        return {**base, 'diagnosis_state': ('REVIEW_REQUIRED' if codes or findings else
                                          'NO_ANOMALIES_IN_SELECTED_CHECKS'),
                'review_codes': codes, 'queries_completed': len(first),
                'aggregate_results': first, 'review_findings': findings,
                'consistent_snapshot_supported': not nontransactional, 'two_reads_equal': True,
                'historical_exceptions_automatically_repaired': False}
    finally:
        try:
            connection.rollback()
        finally:
            connection.close()
