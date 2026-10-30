"""Current-reference composition tests, private synthetic dumps and opt-in lab."""
import copy
import hashlib
import json
import os
from pathlib import Path
import re
import sys
import tempfile
import unittest
import uuid
import zipfile
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parent))
import additive_schema_runner as ddl
import reconcile_current_references as references
from test_reconcile_nonfiscal_source_lineage import source


def sha(path):
    return hashlib.sha256(Path(path).read_bytes()).hexdigest()


def write_dump(path, data, tables, extra=None):
    lines = []
    for table, fields in tables.items():
        columns = list(fields)
        if extra and table in extra:
            columns += list(extra[table])
        lines.append('CREATE TABLE `' + table + '` (')
        lines.append(',\n'.join('  `' + name + '` varchar(200) NULL' for name in columns))
        lines.append(');')
        rows = data.get(table, [])
        if rows:
            lines.append('INSERT INTO `' + table + '` (' + ', '.join('`' + name + '`' for name in columns) + ') VALUES')
            for position, row in enumerate(rows):
                lines.append('(' + ', '.join(row.get(name, 'NULL') for name in columns) +
                             (');' if position == len(rows) - 1 else '),'))
    path.write_text('\n'.join(lines) + '\n')


class References(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.root = Path(self.tmp.name)
        self.originals = {name: self.root / (name + '.sql') for name in references.ORIGINALS}
        self.current = {name: self.root / (name + '.sql') for name in references.CURRENT_REQUIRED}
        self.web = {table: references.lineage.TECHNICAL_FIELDS[table]
                    for table in references.lineage.TABLES_WEB}
        self.intra = {'motiu_canvi': references.lineage.TECHNICAL_FIELDS['motiu_canvi']}
        data = source()
        data['inscripcions'][0]['EXTRA_TEXT'] = "'sensitive-test-string'"
        for name, path in {**self.originals, **self.current}.items():
            write_dump(path, data, self.intra if name in ('intranet_original', 'intra_dev') else self.web,
                       {'inscripcions': ['EXTRA_TEXT']})
        self.pins = self.root / 'pins.json'
        self.pins.write_text(json.dumps({'sources': {
            name: {'sha256': sha(path)} for name, path in self.originals.items()}}))
        self.patch = patch.object(references, 'PINS', self.pins)
        self.patch.start()
        self.addCleanup(self.patch.stop)
        self.out = self.root / 'reference-report.json'

    def reconcile(self, **kwargs):
        return references.reconcile(self.originals, self.current,
            {name: sha(path) for name, path in self.current.items()}, self.out, **kwargs)

    def test_equal_relationship_counts_remain_review_only_and_hide_rows(self):
        result = self.reconcile()
        temporal = result['intra_entity_temporal_references']
        self.assertEqual(temporal['status'], 'NOT_ASSESSED_EXPLICIT_AS_OF_REQUIRED')
        self.assertIsNone(temporal['comparison'])
        self.assertIsNone(temporal['current'])
        self.assertFalse(result['current_reference_anomalies_observed'])
        self.assertTrue(result['review_required'])
        self.assertFalse(result['full_reference_orphan_postflight_complete'])
        self.assertIsNone(result['physical_fk_orphan_counts'])
        self.assertFalse(result['current_export_freshness_or_server_identity_verified'])
        self.assertEqual(result['academic_metric_comparison']['enrollments']['current'], 2)
        text = self.out.read_text()
        self.assertNotIn('sensitive-test-string', text)
        self.assertNotIn(str(self.root), text)
        self.assertEqual(self.out.stat().st_mode & 0o777, 0o600)

    def temporal_fixture(self, *, invalid_current=False):
        data = source()
        data['entitats'] = [{'ID': '1720001234', 'ID_RESP': '7'}]
        data['entitats_resp'] = [{'ID': '21', 'ID_RESP': '7',
            'DATAI': "'2026-01-01 00:00:00'", 'DATAF': 'NULL'}]
        tables = {**self.intra, **references.lineage.INTRA_ENTITY_FIELDS}
        write_dump(self.originals['intranet_original'], data, tables)
        if invalid_current:
            data['entitats_resp'][0]['DATAI'] = "'0000-00-00 00:00:00'"
        write_dump(self.current['intra_dev'], data, tables)
        pins = json.loads(self.pins.read_text())
        pins['sources']['intranet_original']['sha256'] = sha(self.originals['intranet_original'])
        self.pins.write_text(json.dumps(pins))

    def test_explicit_temporal_diagnostic_compares_same_literal_and_preserves_no_go(self):
        self.temporal_fixture()
        result = self.reconcile(intra_as_of='2026-10-30 00:00:00')
        temporal = result['intra_entity_temporal_references']
        self.assertEqual(temporal['as_of_literal'], '2026-10-30 00:00:00')
        self.assertEqual(temporal['comparison']['entity_one_active_candidate_rows'],
            {'original': 1, 'current': 1, 'delta': 0, 'status': 'QUALIFIED_COUNT'})
        self.assertEqual(temporal['timezone_authority'], 'NOT_ASSERTED_DATETIME_LITERAL_COMPARISON')
        self.assertFalse(result['full_reference_orphan_postflight_complete'])
        self.assertTrue(result['review_required'])
        self.assertNotIn('1720001234', self.out.read_text())

    def test_invalid_temporal_data_keeps_null_counts_and_null_delta(self):
        self.temporal_fixture(invalid_current=True)
        result = self.reconcile(intra_as_of='2026-10-30 00:00:00')
        row = result['intra_entity_temporal_references']['comparison']['entity_one_active_candidate_rows']
        self.assertEqual(row, {'original': 1, 'current': None, 'delta': None,
                               'status': 'UNQUALIFIED_REVIEW'})
        self.assertTrue(result['current_reference_anomalies_observed'])

    def test_explicit_temporal_scope_requires_tables_and_literal_without_timezone(self):
        with self.assertRaisesRegex(references.dump.Stop, 'DDL_COVERAGE_INCOMPLETE'):
            self.reconcile(intra_as_of='2026-10-30 00:00:00')
        self.assertFalse(self.out.exists())
        self.temporal_fixture()
        for value in ('2026-10-30', '2026-10-30 00:00:00Z'):
            with self.subTest(value=value), self.assertRaises(references.dump.Stop):
                self.reconcile(intra_as_of=value)
            self.assertFalse(self.out.exists())

    def test_temporal_input_change_cannot_emit_outer_report(self):
        self.temporal_fixture()
        original = references.lineage.intra_entity_temporal_diagnostics
        def changing(*args):
            report = original(*args)
            path = self.current['intra_dev']
            path.write_text(path.read_text() + '\n')
            return report
        with patch.object(references.lineage, 'intra_entity_temporal_diagnostics', changing), \
                self.assertRaisesRegex(references.Stop, 'INPUT_CHANGED_DURING_RUN'):
            self.reconcile(intra_as_of='2026-10-30 00:00:00')
        self.assertFalse(self.out.exists())

    def test_missing_and_ambiguous_php_join_are_not_declared_fk_orphans(self):
        data = source()
        data['curs'].append(dict(data['curs'][0], ID_CURS="'SECOND'"))
        data['recent_titulat'][0]['ID_INSC'] = '999'
        write_dump(self.current['web_dev'], data, self.web)
        result = self.reconcile()
        metrics = result['academic_metric_comparison']
        self.assertEqual(metrics['canonical_curs_edition_ambiguous_enrollments']['current'], 2)
        self.assertEqual(metrics['canonical_curs_edition_ambiguous_enrollments']['classification'], 'PHP_REFERENCE_DIAGNOSTIC')
        self.assertEqual(metrics['recent_titulat_enrollment_candidate_not_found']['current'], 1)
        self.assertTrue(result['current_reference_anomalies_observed'])
        self.assertIsNone(result['physical_fk_orphan_counts'])

    def test_candidate_pack_join_stays_candidate(self):
        data = source()
        data['packs'][0]['ID_CURS'] = "'not-present'"
        write_dump(self.current['web_dev'], data, self.web)
        row = self.reconcile()['academic_metric_comparison']['pack_course_catalog_candidate_not_found']
        self.assertEqual((row['current'], row['delta'], row['classification']),
                         (1, 1, 'CANDIDATE_RELATION_DIAGNOSTIC'))

    def test_empty_tables_with_complete_ddl_are_not_missing_coverage_or_acceptance(self):
        write_dump(self.current['web_dev'], {}, self.web)
        write_dump(self.current['intra_dev'], {}, self.intra)
        result = self.reconcile()
        self.assertEqual(result['academic_metric_comparison']['enrollments']['current'], 0)
        self.assertFalse(result['current_reference_anomalies_observed'])
        self.assertTrue(result['fewer_current_anomalies_does_not_prove_preserved_source_rows'])
        self.assertTrue(result['copied_row_reconciliation_still_required'])
        self.assertTrue(result['review_required'])

    def test_partial_export_without_required_table_is_blocked(self):
        partial = dict(self.web)
        partial.pop('preu')
        write_dump(self.current['web_dev'], source(), partial)
        with self.assertRaisesRegex(references.Stop, 'COVERAGE_INCOMPLETE'):
            self.reconcile()
        self.assertFalse(self.out.exists())

    def test_missing_required_column_is_blocked(self):
        partial = copy.deepcopy(self.web)
        partial['inscripcions'] = [name for name in partial['inscripcions'] if name != 'IDPAG']
        write_dump(self.current['web_dev'], source(), partial)
        with self.assertRaisesRegex(references.Stop, 'COVERAGE_INCOMPLETE'):
            self.reconcile()

    def test_unknown_current_hash_or_changed_original_is_blocked(self):
        with self.assertRaisesRegex(references.Stop, 'SHA_DIFFERS'):
            references.reconcile(self.originals, self.current, {name: 'f' * 64 for name in self.current}, self.out)
        self.originals['legacy_gestio'].write_text(self.originals['legacy_gestio'].read_text() + '\n')
        with self.assertRaisesRegex(references.Stop, 'SHA_DIFFERS'):
            self.reconcile()

    def test_complete_create_does_not_hide_required_insert_column_omission(self):
        path = self.current['web_dev']
        lines = path.read_text().splitlines()
        for i, line in enumerate(lines):
            header = references.dump.HEADER.fullmatch(line)
            if header and header.group(1) == 'curs':
                columns = references.dump.IDENT.findall(header.group(2))
                values = references.dump.parse_tuple(lines[i + 1][:-1])
                index = columns.index('ID_PREU')
                del columns[index], values[index]
                lines[i] = 'INSERT INTO `curs` (' + ', '.join('`' + name + '`' for name in columns) + ') VALUES'
                lines[i + 1] = '(' + ', '.join(values) + ');'
                break
        else:
            self.fail('synthetic INSERT fixture missing')
        path.write_text('\n'.join(lines) + '\n')
        with self.assertRaisesRegex(references.Stop, 'INSERT_COLUMN_COVERAGE_INCOMPLETE'):
            self.reconcile()
        self.assertFalse(self.out.exists())

    def test_renamed_insert_cannot_hide_a_bad_reference_as_zero(self):
        data = source()
        data['recent_titulat'][0]['ID_INSC'] = '999'
        write_dump(self.current['web_dev'], data, self.web)
        baseline = self.reconcile()
        self.assertEqual(baseline['academic_metric_comparison']
                         ['recent_titulat_enrollment_candidate_not_found']['current'], 1)
        self.out.unlink()  # Only this synthetic test's temporary report.
        path = self.current['web_dev']
        path.write_text(path.read_text().replace('INSERT INTO `recent_titulat`',
                                                'INSERT INTO `renamed_recent_titulat`'))
        with self.assertRaisesRegex(references.Stop, 'INSERT_TABLE_WITHOUT_DDL'):
            self.reconcile()
        self.assertFalse(self.out.exists())

    def test_undeclared_column_in_unselected_table_stops_before_report(self):
        path = self.current['web_dev']
        with path.open('a') as output:
            output.write('CREATE TABLE `unselected` (\n  `ID` int\n);\n'
                         'INSERT INTO `unselected` (`UNDECLARED`) VALUES\n(1);\n')
        with self.assertRaisesRegex(references.Stop, 'INSERT_HEADER_DIFFERS_FROM_DDL'):
            self.reconcile()
        self.assertFalse(self.out.exists())

    def test_input_changed_during_comparison_does_not_emit_report(self):
        original_build = references.lineage.build
        def build(*args):
            result = original_build(*args)
            if args[0] == self.originals['legacy_gestio']:
                path = self.current['web_dev']
                path.write_text(path.read_text() + '\n')
            return result
        with patch.object(references.lineage, 'build', side_effect=build):
            with self.assertRaisesRegex(references.Stop, 'INPUT_CHANGED_DURING_RUN'):
                self.reconcile()
        self.assertFalse(self.out.exists())

    def test_source_evidence_drift_is_blocked(self):
        data = json.loads(references.EVIDENCE.read_text())
        next(iter(data['references'].values()))['evidence'][0]['sha256'] = 'f' * 64
        evidence = self.root / 'evidence.json'
        evidence.write_text(json.dumps(data))
        with patch.object(references, 'EVIDENCE', evidence):
            with self.assertRaisesRegex(references.Stop, 'PHP_EVIDENCE_CHANGED'):
                self.reconcile()

    def test_current_sif_is_optional_and_never_relabelled_as_original(self):
        result = self.reconcile()
        self.assertEqual(result['current_web_sif_references']['status'], 'NOT_ASSESSED_SIF_EXPORT_NOT_PROVIDED')
        self.assertNotIn('sif_dev', result['current_export_sha256'])

    def test_missing_or_empty_php_evidence_never_grants_a_classification(self):
        original = json.loads(references.EVIDENCE.read_text())
        variants = [dict(original, references={})]
        missing = copy.deepcopy(original)
        missing['references'].pop('enrollment_canonical_course')
        variants.append(missing)
        empty = copy.deepcopy(original)
        empty['references']['enrollment_canonical_course']['evidence'] = []
        variants.append(empty)
        wrong = copy.deepcopy(original)
        wrong['references']['enrollment_canonical_course']['classification'] = 'DECLARED_PHYSICAL_FK'
        variants.append(wrong)
        evidence = self.root / 'evidence.json'
        for variant in variants:
            with self.subTest(variant=variant):
                evidence.write_text(json.dumps(variant))
                with patch.object(references, 'EVIDENCE', evidence), self.assertRaises(references.Stop):
                    self.reconcile()
                self.assertFalse(self.out.exists())

    def test_php_sources_are_checked_again_after_the_snapshot_reads(self):
        evidence = references._source_evidence()
        changed = copy.deepcopy(evidence)
        changed['references']['enrollment_canonical_course']['evidence'][0]['sha256'] = 'f' * 64
        with patch.object(references, '_source_evidence', side_effect=[evidence, changed]) as check:
            with self.assertRaisesRegex(references.Stop, 'PHP_EVIDENCE_CHANGED_DURING_RUN'):
                self.reconcile()
            self.assertEqual(check.call_count, 2)
        self.assertFalse(self.out.exists())

    def test_optional_sif_reuses_explicit_reference_auditor(self):
        self.current['sif_dev'] = self.root / 'sif.sql'
        data = source()
        data['fact_rels'] = [{'FACTURA_RELACIONADA': '7', 'SIF_UUID_FACTURA': "'uuid-existing'"}]
        web = dict(self.web, fact_rels=('FACTURA_RELACIONADA', 'SIF_UUID_FACTURA'))
        write_dump(self.current['web_dev'], data, web)
        tables = {'factura': ('UUID_FACTURA',),
                  'fact_rels': ('UUID_FACTURA', 'FACTURA_RELACIONADA', 'SOURCE_TYPE', 'SOURCE_ID'),
                  'factura_linia': ('UUID_FACTURA', 'SOURCE_TYPE', 'SOURCE_ID')}
        write_dump(self.current['sif_dev'], {
            'factura': [{'UUID_FACTURA': "'uuid-existing'"}],
            'fact_rels': [{'UUID_FACTURA': "'uuid-existing'", 'FACTURA_RELACIONADA': '7',
                           'SOURCE_TYPE': "'INSCRIPCIO'", 'SOURCE_ID': '999'}],
            'factura_linia': [{'UUID_FACTURA': "'uuid-missing'", 'SOURCE_TYPE': "'ENROLLMENT'", 'SOURCE_ID': '999'}],
        }, tables)
        result = self.reconcile()
        counts = result['current_web_sif_references']['counts']
        self.assertEqual(counts['fact_rels_explicit_inscription_orphans'], 1)
        self.assertEqual(counts['factura_linia_invoice_orphans'], 1)
        self.assertEqual(counts['factura_linia_explicit_inscription_orphans'], 0)
        self.assertFalse(result['current_web_sif_references']['source_type_ENROLLMENT_not_assessed'])
        self.assertEqual(counts['factura_linia_enrollment_reader_orphan_refs'],1)
        self.assertEqual(result['current_web_sif_references']['enrollment_reader_reference_scope']['classification'],
                         'READER_CANDIDATE_REFERENCE_ONLY')
        self.assertNotIn('uuid-existing', self.out.read_text())

    def test_single_member_zip_uses_existing_column_parser_and_original_zip_sha(self):
        self.current['sif_dev'] = self.root / 'sif.sql'
        data = source()
        data['fact_rels'] = []
        write_dump(self.current['web_dev'], data,
                   dict(self.web, fact_rels=('FACTURA_RELACIONADA', 'SIF_UUID_FACTURA')))
        write_dump(self.current['sif_dev'], {}, {
            'factura': ('UUID_FACTURA',),
            'fact_rels': ('UUID_FACTURA', 'FACTURA_RELACIONADA', 'SOURCE_TYPE', 'SOURCE_ID'),
            'factura_linia': ('UUID_FACTURA', 'SOURCE_TYPE', 'SOURCE_ID'),
        })
        plain = self.reconcile()
        self.out.unlink()  # Only this synthetic test's temporary report.
        archive = self.root / 'sif.zip'
        with zipfile.ZipFile(archive, 'w') as zipped:
            zipped.write(self.current['sif_dev'], 'nested/snapshot.sql')
        self.current['sif_dev'] = archive
        zipped = self.reconcile()
        self.assertEqual(plain['current_web_sif_references']['counts'], zipped['current_web_sif_references']['counts'])
        self.assertEqual(zipped['current_export_sha256']['sif_dev'], sha(archive))
        self.assertNotEqual(plain['current_export_sha256']['sif_dev'], sha(archive))

    def test_multiple_member_sif_zip_is_not_silently_selected(self):
        data = source()
        write_dump(self.current['web_dev'], data,
                   dict(self.web, fact_rels=('FACTURA_RELACIONADA', 'SIF_UUID_FACTURA')))
        archive = self.root / 'sif.zip'
        with zipfile.ZipFile(archive, 'w') as zipped:
            zipped.writestr('a.sql', 'CREATE TABLE factura (`UUID_FACTURA` int);')
            zipped.writestr('b.sql', 'CREATE TABLE factura (`UUID_FACTURA` int);')
        self.current['sif_dev'] = archive
        with self.assertRaisesRegex(ValueError, 'EXPECTED_SINGLE_SIF_SQL_MEMBER'):
            self.reconcile()
        self.assertFalse(self.out.exists())

    def test_optional_sif_canonical_numeric_text_is_not_a_false_enrollment_orphan(self):
        self.current['sif_dev'] = self.root / 'sif.sql'
        write_dump(self.current['web_dev'], source(),
                   dict(self.web, fact_rels=('FACTURA_RELACIONADA', 'SIF_UUID_FACTURA')))
        write_dump(self.current['sif_dev'], {
            'factura': [{'UUID_FACTURA': "'uuid-existing'"}],
            'fact_rels': [{'UUID_FACTURA': "'uuid-existing'", 'FACTURA_RELACIONADA': '7',
                           'SOURCE_TYPE': "'INSCRIPCIO'", 'SOURCE_ID': value}
                          for value in ("'1'", "'001'", "'999'")],
        }, {'factura': ('UUID_FACTURA',),
            'fact_rels': ('UUID_FACTURA', 'FACTURA_RELACIONADA', 'SOURCE_TYPE', 'SOURCE_ID'),
            'factura_linia': ('UUID_FACTURA', 'SOURCE_TYPE', 'SOURCE_ID')})
        result = self.reconcile()
        counts = result['current_web_sif_references']['counts']
        self.assertEqual(counts['fact_rels_explicit_inscription_orphans'], 1)
        self.assertEqual(counts['fact_rels_invalid_inscription_source_id_review'], 1)
        self.assertEqual(result['current_web_sif_references']['comparison_policy_version'], 3)

    def test_enrollment_reader_tag_review_is_an_anomaly_without_inventing_an_orphan(self):
        self.current['sif_dev'] = self.root / 'sif.sql'
        write_dump(self.current['web_dev'], source(),
                   dict(self.web, fact_rels=('FACTURA_RELACIONADA', 'SIF_UUID_FACTURA')))
        write_dump(self.current['sif_dev'], {
            'factura': [{'UUID_FACTURA': "'uuid-existing'"}],
            'factura_linia': [{'UUID_FACTURA': "'uuid-existing'", 'SOURCE_TYPE': "' ENROLLMENT '",
                               'SOURCE_ID': "'999'"}],
        }, {'factura': ('UUID_FACTURA',),
            'fact_rels': ('UUID_FACTURA', 'FACTURA_RELACIONADA', 'SOURCE_TYPE', 'SOURCE_ID'),
            'factura_linia': ('UUID_FACTURA', 'SOURCE_TYPE', 'SOURCE_ID')})
        result = self.reconcile()
        counts=result['current_web_sif_references']['counts']
        self.assertEqual(counts['factura_linia_enrollment_reader_candidate_refs'],1)
        self.assertEqual(counts['factura_linia_enrollment_reader_source_type_review'],1)
        self.assertEqual(counts['factura_linia_enrollment_reader_orphan_refs'],0)
        self.assertEqual(counts['factura_linia_enrollment_reader_matched_refs'],0)
        self.assertTrue(result['current_reference_anomalies_observed'])
        self.assertFalse(result['full_reference_orphan_postflight_complete'])
        self.assertFalse(result['application_allowed'])

    def test_enrollment_reader_contract_is_pinned_to_candidate_read_and_authorization_boundary(self):
        evidence=references._source_evidence()['references']['student_economic_enrollment_reader']
        self.assertEqual(evidence['classification'],'PHP_REFERENCE')
        self.assertFalse(evidence['physical_fk_inferred'])
        self.assertEqual({item['path'] for item in evidence['evidence']},
                         {'sif/src/Repository/StudentEconomicReadRepository.php',
                          'sif/src/Service/StudentEconomicReadService.php'})
        self.assertTrue(any("'ENROLLMENT'" in item['anchor'] for item in evidence['evidence']))
        self.assertTrue(any('invoiceQuery->view' in item['anchor'] for item in evidence['evidence']))

    def test_enrollment_reader_contract_anchor_or_source_digest_drift_blocks_before_output(self):
        original=references._source_evidence()
        variants=[]
        digest=copy.deepcopy(original)
        digest['references']['student_economic_enrollment_reader']['evidence'][0]['sha256']='f'*64
        variants.append(digest)
        anchor=copy.deepcopy(original)
        anchor['references']['student_economic_enrollment_reader']['evidence'][0]['anchor']='UNKNOWN_READER_CONTRACT'
        variants.append(anchor)
        path=self.root/'changed-evidence.json'
        for variant in variants:
            with self.subTest(variant=variant):
                path.write_text(json.dumps(variant))
                with patch.object(references,'EVIDENCE',path), self.assertRaises(references.Stop):
                    self.reconcile()
                self.assertFalse(self.out.exists())

    def test_output_never_overwrites_previous_review(self):
        self.reconcile()
        previous = self.out.read_bytes()
        with self.assertRaisesRegex(references.Stop, 'OUTPUT_ALREADY_EXISTS'):
            self.reconcile()
        self.assertEqual(self.out.read_bytes(), previous)

    def test_repeated_review_on_same_frozen_inputs_has_identical_bytes(self):
        self.reconcile()
        previous = self.out.read_bytes()
        self.out = self.root / 'second-reference-report.json'
        self.reconcile()
        self.assertEqual(self.out.read_bytes(), previous)


class DeclaredFkSql(unittest.TestCase):
    def test_diagnostic_contains_only_selects_and_never_executes_its_output(self):
        path = Path(__file__).with_name('02_declared_fk_orphan_queries_readonly.sql')
        statements = ddl.statements(path.read_text())
        self.assertEqual(len(statements), 2)
        self.assertTrue(statements[0].startswith('SELECT '))
        self.assertTrue(statements[1].startswith('WITH '))
        self.assertNotRegex('\n'.join(statements), r'\b(?:PREPARE|EXECUTE|INSERT|UPDATE|DELETE|DROP|TRUNCATE|SET)\b')


@unittest.skipUnless(os.getenv('PRISMA_MIGRATION_DB_SOCKET'), 'isolated local MySQL socket required')
class DeclaredFkMySQL(unittest.TestCase):
    def test_composite_null_semantics_truncation_and_external_schema_review(self):
        import pymysql
        schema = 'migration_lab_fk_diagnostics_' + uuid.uuid4().hex[:14]
        other = schema + '_other'
        server = pymysql.connect(unix_socket=os.environ['PRISMA_MIGRATION_DB_SOCKET'], user='root', autocommit=True)
        self.addCleanup(server.close)
        with server.cursor() as cur:
            cur.execute('CREATE DATABASE ' + ddl.ident(schema))
            cur.execute('CREATE DATABASE ' + ddl.ident(other))
        db = pymysql.connect(unix_socket=os.environ['PRISMA_MIGRATION_DB_SOCKET'], user='root',
                             database=schema, autocommit=True, cursorclass=pymysql.cursors.DictCursor)
        self.addCleanup(db.close)
        with db.cursor() as cur:
            script = Path(__file__).with_name('02_declared_fk_orphan_queries_readonly.sql').read_text()
            statement = ddl.statements(script)[1]
            cur.execute(statement)
            self.assertEqual(cur.fetchall(), ())
            cur.execute('CREATE TABLE parent (A INT, B INT, PRIMARY KEY(A,B)) ENGINE=InnoDB')
            cur.execute('CREATE TABLE child (ID INT PRIMARY KEY,A INT,B INT,CONSTRAINT fk_composite '
                        'FOREIGN KEY(A,B) REFERENCES parent(A,B)) ENGINE=InnoDB')
            cur.execute('CREATE TABLE ' + ddl.ident(other) + '.external_parent (ID INT PRIMARY KEY) ENGINE=InnoDB')
            cur.execute('CREATE TABLE external_child (ID INT PRIMARY KEY,PARENT_ID INT,CONSTRAINT fk_external '
                        'FOREIGN KEY(PARENT_ID) REFERENCES ' + ddl.ident(other) + '.external_parent(ID)) ENGINE=InnoDB')
            cur.execute('INSERT INTO parent VALUES(1,2)')
            cur.execute('SET SESSION foreign_key_checks=0')
            cur.execute('INSERT INTO child VALUES(1,1,2),(2,9,9),(3,NULL,9),(4,9,NULL),(5,NULL,NULL)')
            cur.execute('SET SESSION foreign_key_checks=1')
            cur.execute(statement)
            rows = {row['CONSTRAINT_NAME']: row for row in cur.fetchall()}
            self.assertEqual(rows['fk_external']['diagnostic_status'], 'OUTSIDE_SELECTED_SCHEMA_REVIEW')
            self.assertIsNone(rows['fk_external']['orphan_count_select'])
            generated = rows['fk_composite']['orphan_count_select']
            self.assertEqual(rows['fk_composite']['diagnostic_status'], 'QUERY_PREPARED_NOT_EXECUTED')
            cur.execute(generated)
            self.assertEqual(cur.fetchone()['orphan_rows'], 1)
            cur.execute('SET SESSION group_concat_max_len=4')
            cur.execute(statement)
            rows = {row['CONSTRAINT_NAME']: row for row in cur.fetchall()}
            self.assertEqual(rows['fk_composite']['diagnostic_status'], 'CONCAT_LIMIT_REVIEW')
            self.assertIsNone(rows['fk_composite']['orphan_count_select'])


if __name__ == '__main__':
    unittest.main()
