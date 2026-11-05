#!/usr/bin/env python3
"""Synthetic identity-partition and preservation regressions; no database."""
import copy
import csv
import io
import hashlib
import json
from pathlib import Path
import tempfile
import types
import unittest

import prepare_4bd_review_disposition as disposition
from reproduce_4bd_release import GuardError
from verify_4bd_reviewed_supplements import Reader


class ReviewDispositionTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory(prefix='review-disposition-synthetic-')
        self.root = Path(self.temp.name)
        self.root.chmod(0o700)

    def tearDown(self):
        self.temp.cleanup()

    def write(self, name, value, lines=False):
        path = self.root / name
        path.parent.mkdir(parents=True, mode=0o700, exist_ok=True)
        raw = (''.join(json.dumps(v) + '\n' for v in value) if lines else json.dumps(value)).encode()
        path.write_bytes(raw)
        path.chmod(0o600)
        return path, hashlib.sha256(raw).hexdigest()

    @staticmethod
    def row(ident, series='A'):
        return {'source': {'legacy_id': ident, 'invoice': {'id': ident, 'tipus': series}},
                'application_allowed': False, 'ready_for_import': False, 'review_codes': ['UNCHANGED_RAW_REVIEW']}

    def groups(self):
        ordinary = {i: self.row(i) for i in range(1001, 1065)}
        review = {i: self.row(i, 'R') for i in range(2001, 2294)}
        review.update({i: self.row(i) for i in range(3001, 3018)})
        excluded = {i: self.row(i) for i in range(4001, 4122)}
        return ordinary, review, excluded, set(range(2001, 2009)), set(range(2009, 2019))

    def test_exact_partition_preserves_raw_codes_and_never_grants_admission(self):
        groups = self.groups()
        before = copy.deepcopy(groups)
        result = disposition.consolidate(*groups)
        self.assertEqual(result['counts']['remaining_material_pending'], 292)
        self.assertEqual(result['counts']['remaining_material_pending_R'], 275)
        self.assertEqual(result['counts']['remaining_material_pending_A'], 17)
        self.assertEqual(result['counts']['raw_review_unchanged'], 310)
        self.assertEqual(result['counts']['previous_material_pending'], 302)
        self.assertEqual(result['counts']['source_prepared_total'], 82)
        self.assertEqual(len(result['records_PRIVATE']), 495)
        self.assertTrue(all(not r['application_allowed'] and not r['ready_for_import'] for r in result['records_PRIVATE']))
        self.assertEqual(groups, before)
        self.assertTrue(all(r['original_review_codes'] == ['UNCHANGED_RAW_REVIEW'] for r in result['records_PRIVATE']))

    def test_overlapping_or_ordinary_qualified_ids_are_rejected(self):
        for ordinary_id in (False, True):
            groups = list(self.groups())
            groups[4].remove(2018)
            groups[4].add(3001 if ordinary_id else 2001)
            with self.assertRaises(GuardError):
                disposition.consolidate(*groups)

    def test_source_cohort_overlap_and_duplicate_identity_are_rejected(self):
        groups = list(self.groups())
        groups[0][2001] = groups[0].pop(1001)
        with self.assertRaises(GuardError):
            disposition.consolidate(*groups)
        row = self.row(1)
        with self.assertRaises(GuardError):
            disposition.source_index([row, row], {'A'}, 2)
        row['source']['legacy_id'] = True
        with self.assertRaises(GuardError):
            disposition.source_index([row], {'A'}, 1)

    def test_report_requires_explicit_source_checks_external_pins_and_no_authority(self):
        report = {'format': disposition.REPORT_FORMAT, 'profile': 'c45-source-backed-r10',
                  'status': 'VERIFIED_INPUTS_ONLY_NOT_IMPORT_AUTHORITY',
                  'r10_manifest_sha256': 'a' * 64, 'kit_manifest_sha256': 'b' * 64,
                  'current_core_source_closure_checked': True, 'source_facts_original_match': True,
                  'cases': 10, 'source_backed_r10_cases': 10, 'current_pure_requalification_cases': 10,
                  'application_allowed': False, 'ready_for_import': False, 'database_connections': 0,
                  'SQL_executed': False, 'owner_writer_invoked': False}
        self.assertEqual(disposition.safe_report(report, 'a' * 64), 'b' * 64)
        for field, value in [('source_facts_original_match', False), ('application_allowed', True),
                             ('database_connections', False), ('SQL_executed', True), ('owner_writer_invoked', True), ('cases', 9), ('r10_manifest_sha256', 'c' * 64)]:
            bad = {**report, field: value}
            with self.assertRaises(GuardError):
                disposition.safe_report(bad, 'a' * 64)

    def test_private_json_index_rejects_duplicate_keys_and_changed_bytes(self):
        path, digest = self.write('index.jsonl', [self.row(1)], lines=True)
        reader = Reader(self.root, disposition.REPO)
        self.assertEqual(len(disposition.json_lines(reader, 'index.jsonl', digest)), 1)
        path.write_text('{"source":1,"source":2}\n')
        path.chmod(0o600)
        with self.assertRaises(GuardError):
            reader.recheck()
        digest = hashlib.sha256(path.read_bytes()).hexdigest()
        with self.assertRaises(GuardError):
            disposition.json_lines(Reader(self.root, disposition.REPO), 'index.jsonl', digest)

    def admin_fixture(self):
        fields_list = [{'ordre'}] * 2 + [{'data_pagament'}] + [{'data_pagament', 'forma_pagament'}] * 4
        fields_list += [{'observacions'}] * 2 + [{'import', 'observacions'}] + [{'data'}] * 2 + [{'factura_relacionada'}] * 2
        cases = []; reviews = []
        for ident, fields in enumerate(fields_list, 5001):
            original = {name: 'NULL' for name in disposition.INVOICE_COLUMNS}
            original.update(id=str(ident), num="'A2016/" + str(ident) + "'", ordre=str(ident), any='2016', tipus="'A'")
            target = dict(original)
            for field in fields:
                original[field], target[field] = "'source'", 'NULL'
            if fields == {'ordre'}:
                original['ordre'], target['ordre'] = str(ident + 1), str(ident)
            if fields == {'data_pagament'}:
                original['data_pagament'] = "'0000-00-00 00:00:00'"
            diffs = {f: {'original_literal': original[f], 'target_literal': target[f],
                         'decimal_numeric_literal_equal_review_only': False} for f in fields}
            review = {'review_kind': 'SAME_ID_LITERAL_DIFFERENCE_REVIEW', 'raw_pk': {'id': str(ident)}, 'differing_fields': diffs}
            reviews.append(review)
            relation = {'SOURCE_ID': str(ident), 'SOURCE_TYPE': "'HISTORIC_WEB_FACTURES'",
                        'RELATION_TYPE': "'HISTORIC_LINK'", 'UUID_FACTURA': "'synthetic-" + str(ident) + "'"}
            doc = {'UUID_FACTURA': relation['UUID_FACTURA'], 'NUM_VISIBLE': original['num'], 'NUM_SEQ': str(ident),
                   'ESTAT_FACTURA': "'HISTORICAL'", 'ESTAT_AEAT': "'NO_VERIFACTU'", 'SOURCE_CHANNEL': "'MIGRACIO'"}
            cases.append({'review': review, 'classification': disposition.ADMIN_FIELDS[frozenset(fields)][0],
                          'original24': original, 'initial_target24': target, 'sif_origin_relations': [relation],
                          'sif_documents': [doc], 'no_update_authorized': True})
        reviews += [{'snapshot_alias_explanation': {'preserve_existing_target': True}} for _ in range(17)]
        audit = {'format': 'C45_ADMIN14_READONLY_AUDIT_V1', 'SQL_executed': False, 'cases': cases}
        name = 'migracio-C43/postflight_LAB_REVIEW/administrative_history/administrative_invoice_history_review.jsonl'
        _, raw_sha = self.write(name, reviews, lines=True)
        path, digest = self.write('admin_PRIVATE.json', audit)
        source_hashes = dict(zip(('original_gestio', 'initial_gestio_dev', 'initial_sif_dev'), ('a' * 64, 'b' * 64, 'c' * 64)))
        audit.update(source_sha256=source_hashes, review_sha256=raw_sha)
        path, digest = self.write('admin_PRIVATE.json', audit)
        kit = types.SimpleNamespace(manifest={'source_dir': 'sources/originals',
            'files': {name: {'sha256': raw_sha}, **{'sources/originals/synthetic-' + key: {'sha256': value}
                                                    for key, value in source_hashes.items()}}})
        return kit, path, digest, audit

    def test_administrative_disposition_preserves_raw31_and_nine_five_partition(self):
        kit, path, digest, _ = self.admin_fixture()
        result = disposition.administrative_disposition(Reader(self.root, disposition.REPO), kit, path, digest)
        self.assertEqual(result['raw_protected_divergences_unchanged'], 31)
        self.assertEqual(result['documentary_order_or_zero_date_differences'], 9)
        self.assertEqual(result['amount_date_or_related_group_material_differences'], 5)
        self.assertFalse(result['new_user_decision_required_to_preserve'])
        self.assertTrue(all(r['preserve_existing_GESTIO_and_SIF'] for r in result['records_PRIVATE']))

    def test_administrative_wrong_sif_identity_or_renumbering_is_rejected(self):
        for mutate in ('identity', 'number', 'category', 'rawdiff'):
            kit, path, _, audit = self.admin_fixture()
            case = audit['cases'][0]
            if mutate == 'identity':
                case['sif_origin_relations'][0]['SOURCE_ID'] = '9999'
            elif mutate == 'number':
                case['sif_documents'][0]['NUM_VISIBLE'] = "'A2016/9999'"
            elif mutate == 'category':
                case['classification'] = 'RESOLVED_ALLOW_UPDATE'
            else:
                case['original24']['ordre'] = '9999'
            _, digest = self.write('admin_PRIVATE.json', audit)
            with self.assertRaises(GuardError):
                disposition.administrative_disposition(Reader(self.root, disposition.REPO), kit, path, digest)

    def test_output_is_private_refuses_overwrite_symlink_and_checkout(self):
        path = self.root / 'result_PRIVATE.json'
        disposition.write_private_output(path, {'application_allowed': False})
        self.assertEqual(path.stat().st_mode & 0o777, 0o600)
        with self.assertRaises(FileExistsError):
            disposition.write_private_output(path, {})
        linked = self.root / 'link.json'
        linked.symlink_to(path)
        with self.assertRaises(GuardError):
            disposition.write_private_output(linked, {})
        with self.assertRaises(GuardError):
            disposition.write_private_output(disposition.REPO / 'result_PRIVATE.json', {})
        with self.assertRaises(GuardError):
            disposition.write_private_output(self.root / 'would-change-input-tree.json', {}, forbidden_roots=(self.root,))
        self.assertFalse((self.root / 'would-change-input-tree.json').exists())
        (self.root / '.git').mkdir()
        with self.assertRaises(GuardError):
            disposition.write_private_output(self.root / 'another-checkout.json', {})
        self.assertFalse((self.root / 'another-checkout.json').exists())


    def test_worksheet_contains_exact_remaining_scope_blank_decisions_and_deferred_unknowns(self):
        groups = self.groups()
        for ident, item in groups[1].items():
            item['source']['invoice'].update(num='SYNTHETIC-' + str(ident), data='2020-01-01 00:00:00',
                data_pagament=None,
                factura_relacionada=ident, E_FACT=0, observacions='source note')
            item['source']['invoice']['import'] = '-80.00' if item['source']['invoice']['tipus'] == 'R' else '80.00'
        current = disposition.consolidate(*groups)
        pending = {r['legacy_source_id'] for r in current['records_PRIVATE'] if r['disposition'] == 'MATERIAL_REVIEW_REMAINS'}
        dossiers = {i: {'legacy_invoice_source': groups[1][i]['source']['invoice'],
                         'same_explicit_original_invoice_group_context': [], 'candidate_parents_not_approved': [],
                         'owner_R_candidate_result': None} for i in pending}
        deferred = {groups[1][i]['source']['invoice']['num'] for i in range(3001, 3007)}
        first_id = next(iter(pending))
        groups[1][first_id]['source']['invoice']['hores'] = 40
        dossiers = copy.deepcopy(dossiers)
        dossiers[first_id]['legacy_invoice_source']['hores'] = '40'
        records = disposition.worksheet_records(groups[1], current, dossiers, {}, deferred)
        self.assertEqual(len(records), 292)
        self.assertEqual({r['legacy_source_id'] for r in records}, pending)
        self.assertEqual(sum(r['series'] == 'R' for r in records), 275)
        self.assertEqual(sum(r['link_status'] == 'DEFERRED_UNKNOWN_LINKS_NOT_MANUAL_INVOICE' for r in records), 6)
        self.assertTrue(all(all(r[k] == '' for k in disposition.HUMAN_FIELDS) for r in records))
        self.assertTrue(all(r['review_aid_only'] == 'NO_IMPORT_OR_APPROVAL_AUTHORITY' for r in records))
        mutated = copy.deepcopy(dossiers)
        mutated[next(iter(pending))]['legacy_invoice_source']['data'] = '2021-01-01 00:00:00'
        with self.assertRaises(GuardError):
            disposition.worksheet_records(groups[1], current, mutated, {}, deferred)

    def test_worksheet_csv_formula_escaping_is_reversible_and_decimal_amounts_unchanged(self):
        source_texts = ['=2+2', '+cmd', '-formula', '@SUM(A1)', '\t=1', ' \n=2', "'already quoted", '\x00=3', 'ordinary note']
        records = [{'legacy_source_id': i, 'invoice_number': 'SYNTHETIC-' + str(i), 'amount': '-80.00',
                    'source_invoice_observations': text, **dict.fromkeys(disposition.HUMAN_FIELDS, '')}
                   for i, text in enumerate(source_texts, 1)]
        payload = disposition.worksheet_csv(records)
        decoded = list(csv.DictReader(io.StringIO(payload.decode('utf-8-sig'))))
        for source_text, row in zip(source_texts, decoded):
            self.assertEqual(row['amount'], '-80.00')
            value = row['source_invoice_observations']
            if 'source_invoice_observations' in row['display_escaped_fields'].split(';'):
                self.assertTrue(value.startswith("'")); value = value[1:]
            self.assertEqual(value, source_text)
            self.assertTrue(all(row[k] == '' for k in disposition.HUMAN_FIELDS))
        self.assertTrue(all('source_invoice_observations' in row['display_escaped_fields'] for row in decoded[:-1]))
        with self.assertRaises(GuardError):
            disposition.worksheet_csv([{'amount': '=1+1'}])


if __name__ == '__main__':
    unittest.main()
