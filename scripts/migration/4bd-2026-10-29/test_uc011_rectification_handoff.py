"""Technical projection into the existing owner's R-review inputs, never imports."""
from contextlib import contextmanager
import csv
import json
import os
from pathlib import Path
import stat
import unittest
from unittest.mock import patch

import prepare_uc011_material_handoff as material
import prepare_uc011_rectification_handoff as handoff
from test_uc011_material_handoff import fixture, invoice, items, reviewed_pdo_r_owner_fixture


SIF_PIN = 'd' * 64


def sif_row(uuid='synthetic-uuid', **changes):
    row = dict.fromkeys(handoff.TECHNICAL_FIELDS['sif'], '')
    row.update(UUID_FACTURA=uuid, NUM_VISIBLE='A2026/7', TIPUS_SERIE='A', ESTAT_FACTURA='GENERADA',
               ESTAT_AEAT='PENDENT', SOURCE_CHANNEL='LEGACY')
    row.update(changes)
    return row


def relation(uuid='synthetic-uuid', source_id='7', **changes):
    row = dict(SOURCE_TYPE='HISTORIC_WEB_FACTURES', SOURCE_ID=source_id,
               RELATION_TYPE='ORIGINAL', UUID_FACTURA=uuid)
    row.update(changes)
    return row


@contextmanager
def prepared(invoices=None, sif=None, relations=None):
    with fixture(invoices=invoices) as (root, source, material_dir):
        pins = json.loads(material.SNAPSHOTS.read_text())
        pins['sources']['sif_dev'] = {'filename': 'synthetic-sif.zip', 'sha256': SIF_PIN}
        material.SNAPSHOTS.write_text(json.dumps(pins))
        with reviewed_pdo_r_owner_fixture(root) as checkout:
            material.prepare(source, material_dir, owner_checkout=checkout,
                             owner_ref=material.REVIEWED_PDO_R_OWNER_REF)
            technical = root / 'technical'
            technical.mkdir(mode=0o700)
            records = {
                'legacy': [{key: handoff._cell(item['source']['invoice'][key])
                            for key in handoff.TECHNICAL_FIELDS['legacy']} for item in items(material_dir)],
                'sif': [sif_row()] if sif is None else sif,
                'claims': [], 'relations': [relation()] if relations is None else relations,
            }
            report = {'format': 'PRISMA_UC011_CSV_HANDOFF_V1', 'ready_for_import': False,
                      'fiscal_writes_allowed': False, 'source_sha256': {
                          'legacy_gestio': material.source.sha256(source), 'sif_dev': SIF_PIN},
                      'implementation_sha256': {handoff.EXPORTER: handoff._sha(handoff.private_io.REPO / handoff.EXPORTER)},
                      'row_counts': {}, 'files_sha256': {}}
            for key, rows in records.items():
                path = technical / (key + '.csv')
                path.write_text(handoff._csv_text(handoff.TECHNICAL_FIELDS[key], rows), newline='')
                report['row_counts'][key] = len(rows)
                report['files_sha256'][key] = handoff._sha(path)
            (technical / 'handoff.json').write_text(json.dumps(report))
            yield root, material_dir, technical, checkout, root / 'r-output'


def run_prepare(material_dir, technical, checkout, output):
    return handoff.prepare(material_dir, technical, checkout, material.REVIEWED_PDO_R_OWNER_REF, output)


def read_csv(path):
    with path.open(newline='') as stream:
        reader = csv.DictReader(stream)
        return reader.fieldnames, list(reader)


def update_technical_report(technical, **changes):
    path = technical / 'handoff.json'
    report = json.loads(path.read_text())
    report.update(changes)
    path.write_text(json.dumps(report))


class RectificationHandoffTests(unittest.TestCase):
    def test_exact_owner_projection_and_descriptor_do_not_infer_or_execute(self):
        with prepared(invoices=[invoice(7, cif="'PERSONAL-CIF-DO-NOT-EXPORT'"),
                                invoice(8, tipus="'R'", num="'R2026/8'")]) as (_, mat, tech, owner, output):
            report = run_prepare(mat, tech, owner, output)
            fields, legacy = read_csv(output / 'legacy-r-candidates.csv')
            self.assertEqual(fields, list(handoff.LEGACY_FIELDS))
            self.assertEqual([row['id'] for row in legacy], ['7', '8'])
            self.assertEqual(read_csv(output / 'sif-r-origins.csv')[0], list(handoff.SIF_FIELDS))
            self.assertEqual(report['row_counts']['rectifications'], 1)
            descriptor = json.loads((output / 'owner-builder.json').read_text())
            self.assertEqual(descriptor['owner_ref'], material.REVIEWED_PDO_R_OWNER_REF)
            self.assertEqual(descriptor['owner_builder_sha256'], handoff._sha(owner / handoff.OWNER_BUILDER))
            self.assertEqual(descriptor['argv_template'][1], '{owner_checkout}/' + handoff.OWNER_BUILDER)
            self.assertFalse(descriptor['owner_code_invoked_by_preparer'])
            for key in ('ready_for_import', 'original_link_verified', 'mode_inferred', 'reason_inferred',
                        'historical_reconciliation_complete', 'application_allowed', 'database_connections_made',
                        'fiscal_payload_generated'):
                self.assertIs(report[key], False)
            self.assertNotIn('PERSONAL-CIF-DO-NOT-EXPORT', ''.join(p.read_text() for p in output.iterdir()))
            self.assertNotIn('125.50', (output / 'legacy-r-candidates.csv').read_text())
            self.assertEqual(stat.S_IMODE(output.stat().st_mode), 0o700)
            self.assertTrue(all(stat.S_IMODE(p.stat().st_mode) == 0o600 for p in output.iterdir()))

    def test_duplicate_source_and_uuid_rows_and_orphans_are_preserved(self):
        with prepared(invoices=[invoice(), invoice()],
                      sif=[sif_row(), sif_row(NUM_VISIBLE='D2026/7')],
                      relations=[relation(), relation(), relation('unknown-uuid', '9'),
                                 relation('ignored', '44', SOURCE_TYPE='OTHER_SOURCE')]) as (_, mat, tech, owner, out):
            report = run_prepare(mat, tech, owner, out)
            self.assertEqual(len(read_csv(out / 'legacy-r-candidates.csv')[1]), 2)
            rows = read_csv(out / 'sif-r-origins.csv')[1]
            self.assertEqual(len(rows), 5)
            self.assertEqual([row['NUM_VISIBLE'] for row in rows[:4]], ['A2026/7', 'D2026/7'] * 2)
            self.assertEqual(rows[-1]['UUID_FACTURA'], 'unknown-uuid')
            self.assertEqual(rows[-1]['ESTAT_FACTURA'], '')
            self.assertEqual(report['row_counts']['historical_origin_relations'], 3)
            self.assertEqual(report['row_counts']['orphan_origin_uuid_rows'], 1)
            self.assertEqual(report['duplicate_source_invoice_id_rows'], 1)
            self.assertEqual(report['duplicate_sif_invoice_uuid_rows'], 1)

    def test_csv_or_material_tamper_blocks_before_output(self):
        for role in ('csv', 'material'):
            with self.subTest(role=role), prepared() as (_, mat, tech, owner, out):
                path = tech / 'claims.csv' if role == 'csv' else next((mat / 'items').glob('*.jsonl'))
                path.write_text(path.read_text() + '\n')
                with self.assertRaisesRegex(handoff.Stop, 'SHA_DIFFERS'):
                    run_prepare(mat, tech, owner, out)
                self.assertFalse(out.exists())

    def test_missing_or_null_file_hash_is_not_optional_validation(self):
        for role in ('csv', 'material'):
            with self.subTest(role=role), prepared() as (_, mat, tech, owner, out):
                path = tech / 'handoff.json' if role == 'csv' else mat / 'manifest.json'
                report = json.loads(path.read_text())
                if role == 'csv':
                    report['files_sha256']['legacy'] = None
                else:
                    del report['files'][0]['sha256']
                path.write_text(json.dumps(report))
                with self.assertRaisesRegex(handoff.Stop, 'DIGEST_REQUIRED'):
                    run_prepare(mat, tech, owner, out)
                self.assertFalse(out.exists())

    def test_source_and_implementation_provenance_must_match(self):
        for key in ('source_sha256', 'implementation_sha256'):
            with self.subTest(key=key), prepared() as (_, mat, tech, owner, out):
                report = json.loads((tech / 'handoff.json').read_text())
                report[key][next(iter(report[key]))] = 'e' * 64
                update_technical_report(tech, **{key: report[key]})
                with self.assertRaisesRegex(handoff.Stop, 'TECHNICAL_PROVENANCE_DIFFERS'):
                    run_prepare(mat, tech, owner, out)
                self.assertFalse(out.exists())

    def test_technical_source_identity_drift_is_not_hidden_by_renewed_csv_hash(self):
        with prepared() as (_, mat, tech, owner, out):
            fields, rows = read_csv(tech / 'legacy.csv')
            rows[0]['num'] = 'A2026/DIVERGENT'
            (tech / 'legacy.csv').write_text(handoff._csv_text(fields, rows), newline='')
            report = json.loads((tech / 'handoff.json').read_text())
            report['files_sha256']['legacy'] = handoff._sha(tech / 'legacy.csv')
            update_technical_report(tech, files_sha256=report['files_sha256'])
            with self.assertRaisesRegex(handoff.Stop, 'IDENTITIES_DIFFER'):
                run_prepare(mat, tech, owner, out)
            self.assertFalse(out.exists())

    def test_material_ready_flag_is_rejected_even_when_member_hash_is_renewed(self):
        with prepared() as (_, mat, tech, owner, out):
            path = next((mat / 'items').glob('*.jsonl'))
            item = json.loads(path.read_text())
            item['ready_for_import'] = True
            path.write_text(json.dumps(item) + '\n')
            manifest = json.loads((mat / 'manifest.json').read_text())
            entry = next(entry for entry in manifest['files'] if entry['file'].startswith('items/'))
            entry.update(sha256=handoff._sha(path), bytes=path.stat().st_size)
            (mat / 'manifest.json').write_text(json.dumps(manifest))
            with self.assertRaisesRegex(handoff.Stop, 'NOT_UNAPPROVED_SOURCE'):
                run_prepare(mat, tech, owner, out)
            self.assertFalse(out.exists())

    def test_file_inventory_and_paths_are_closed(self):
        for kind in ('extra', 'traversal', 'duplicate', 'symlink'):
            with self.subTest(kind=kind), prepared() as (root, mat, tech, owner, out):
                if kind == 'extra':
                    (tech / 'unlisted.csv').write_text('synthetic extra')
                elif kind in ('traversal', 'duplicate'):
                    manifest = json.loads((mat / 'manifest.json').read_text())
                    if kind == 'traversal':
                        manifest['files'][0]['file'] = '../outside.json'
                    else:
                        manifest['files'].append(manifest['files'][0].copy())
                    (mat / 'manifest.json').write_text(json.dumps(manifest))
                else:
                    original = root / 'elsewhere.csv'
                    (tech / 'legacy.csv').rename(original)
                    (tech / 'legacy.csv').symlink_to(original)
                with self.assertRaises(handoff.Stop):
                    run_prepare(mat, tech, owner, out)
                self.assertFalse(out.exists())

    def test_output_must_be_new_private_and_outside_input_directories(self):
        with prepared() as (_, mat, tech, owner, out):
            for output in (mat / 'nested', tech / 'nested', owner / 'nested', handoff.private_io.REPO / 'private-bad'):
                with self.subTest(output=output.name), self.assertRaises((handoff.Stop, handoff.private_io.PrivatePathError)):
                    run_prepare(mat, tech, owner, output)
            run_prepare(mat, tech, owner, out)
            before = {p.name: p.read_bytes() for p in out.iterdir()}
            with self.assertRaisesRegex(handoff.Stop, 'NEW_OUTPUT'):
                run_prepare(mat, tech, owner, out)
            self.assertEqual(before, {p.name: p.read_bytes() for p in out.iterdir()})

    def test_concurrent_input_drift_does_not_publish_a_report(self):
        with prepared() as (_, mat, tech, owner, out):
            original = handoff._csv_text
            def changed(*args):
                (tech / 'claims.csv').write_text((tech / 'claims.csv').read_text() + '\n')
                return original(*args)
            with patch.object(handoff, '_csv_text', changed), self.assertRaisesRegex(handoff.Stop, 'CHANGED'):
                run_prepare(mat, tech, owner, out)
            self.assertFalse((out / 'handoff-report.json').exists())

    def test_output_directory_swap_cannot_redirect_artifact_writes(self):
        with prepared() as (root, mat, tech, owner, out):
            moved = root / 'moved-original-output'
            redirected = root / 'redirected-output'
            redirected.mkdir()
            original = os.open
            def swapped(path, *args, **kwargs):
                if path == 'legacy-r-candidates.csv':
                    out.rename(moved)
                    out.symlink_to(redirected, target_is_directory=True)
                return original(path, *args, **kwargs)
            with patch.object(handoff.os, 'open', swapped), self.assertRaises(handoff.Stop):
                run_prepare(mat, tech, owner, out)
            self.assertEqual(list(redirected.iterdir()), [])
            self.assertFalse((moved / 'handoff-report.json').exists())

    def test_parent_symlinks_and_reviewed_owner_drift_are_rejected(self):
        with prepared() as (root, mat, tech, owner, out):
            alias = root / 'alias'
            alias.symlink_to(root, target_is_directory=True)
            with self.assertRaisesRegex(handoff.Stop, 'SYMLINK'):
                run_prepare(alias / mat.name, tech, owner, out)
            (owner / handoff.OWNER_BUILDER).write_text('changed synthetic owner source')
            with self.assertRaisesRegex(material.Stop, 'SOURCE_SHA_MISMATCH'):
                run_prepare(mat, tech, owner, out)
            self.assertFalse(out.exists())

    def test_empty_sif_requires_owner_review_without_automatic_override(self):
        with prepared(sif=[], relations=[]) as (_, mat, tech, owner, out):
            report = run_prepare(mat, tech, owner, out)
            self.assertTrue(report['empty_sif_requires_explicit_owner_review'])
            self.assertNotIn('--allow-empty-sif-for-review', report['owner_builder_descriptor']['argv_template'])
            self.assertEqual(report['row_counts']['sif_origins'], 0)
            self.assertFalse(report['ready_for_import'])

    def test_empty_a_r_source_is_not_a_usable_owner_bundle(self):
        with prepared(invoices=[invoice(tipus="'D'")]) as (_, mat, tech, owner, out):
            with self.assertRaisesRegex(handoff.Stop, 'EMPTY_A_R_SOURCE'):
                run_prepare(mat, tech, owner, out)
            self.assertFalse(out.exists())

    def test_unmatched_material_count_and_csv_header_drift_are_rejected(self):
        for kind in ('unmatched_count', 'header'):
            with self.subTest(kind=kind), prepared() as (_, mat, tech, owner, out):
                if kind == 'unmatched_count':
                    path = mat / 'manifest.json'
                    manifest = json.loads(path.read_text())
                    manifest['unmatched_original_relation_rows'] = 1
                    path.write_text(json.dumps(manifest))
                else:
                    path = tech / 'relations.csv'
                    path.write_text(path.read_text().replace('SOURCE_TYPE', 'UNKNOWN_TYPE', 1))
                    report = json.loads((tech / 'handoff.json').read_text())
                    report['files_sha256']['relations'] = handoff._sha(path)
                    update_technical_report(tech, files_sha256=report['files_sha256'])
                with self.assertRaises(handoff.Stop):
                    run_prepare(mat, tech, owner, out)
                self.assertFalse(out.exists())

    def test_only_declared_alternative_sif_pin_is_accepted(self):
        with prepared() as (_, mat, tech, owner, out):
            alternative = 'e' * 64
            pins = json.loads(material.SNAPSHOTS.read_text())
            pins['sources']['sif_dev']['accepted_alternatives'] = [{'sha256': alternative}]
            material.SNAPSHOTS.write_text(json.dumps(pins))
            source_pins = json.loads((tech / 'handoff.json').read_text())['source_sha256']
            source_pins['sif_dev'] = alternative
            update_technical_report(tech, source_sha256=source_pins)
            report = run_prepare(mat, tech, owner, out)
            self.assertEqual(report['source_sha256']['sif_dev'], alternative)
            self.assertFalse(report['ready_for_import'])

    def test_exported_uuid_bytes_are_not_silently_mysql_collation_joined(self):
        with prepared(sif=[sif_row('Aa-bb')], relations=[relation('aa-bb')]) as (_, mat, tech, owner, out):
            report = run_prepare(mat, tech, owner, out)
            row = read_csv(out / 'sif-r-origins.csv')[1][0]
            self.assertEqual(row['UUID_FACTURA'], 'aa-bb')
            self.assertEqual(row['NUM_VISIBLE'], '')
            self.assertEqual(report['row_counts']['orphan_origin_uuid_rows'], 1)

    def test_limits_fail_without_truncating_or_publishing_output(self):
        for limit in ('rows', 'csv_bytes', 'json_bytes'):
            with self.subTest(limit=limit), prepared(sif=[sif_row(), sif_row()], relations=[relation(), relation()]) as (_, mat, tech, owner, out):
                name, value = {'rows': ('MAX_ROWS', 3), 'csv_bytes': ('MAX_CSV_BYTES', 1),
                               'json_bytes': ('MAX_PREVIEW_BYTES', 1)}[limit]
                with patch.object(handoff, name, value), self.assertRaises(handoff.Stop):
                    run_prepare(mat, tech, owner, out)
                self.assertFalse(out.exists())

    def test_null_encoding_keeps_original_material_and_non_ar_exclusion_is_explicit(self):
        with prepared(invoices=[invoice(entitat='NULL', factura_relacionada='NULL'), invoice(9, tipus="'D'")]) as (_, mat, tech, owner, out):
            report = run_prepare(mat, tech, owner, out)
            row = read_csv(out / 'legacy-r-candidates.csv')[1][0]
            self.assertEqual(row['entitat'], '')
            self.assertEqual(row['factura_relacionada'], '')
            self.assertIsNone(items(mat)[0]['source']['invoice']['entitat'])
            self.assertEqual(report['non_ar_source_rows_excluded_by_owner_query'], 1)
            self.assertEqual(report['row_counts']['source_material_invoices'], 2)


if __name__ == '__main__':
    unittest.main()
