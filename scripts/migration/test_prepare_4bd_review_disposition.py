#!/usr/bin/env python3
"""Synthetic identity-partition and preservation regressions; no database."""
import copy
from contextlib import redirect_stdout
import csv
import io
import hashlib
import json
import os
from pathlib import Path
import tempfile
import types
import sys
import unittest
from unittest.mock import patch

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

    def qualified_fixture(self, profile, identifiers, series='R', *, qualification_profile=None):
        groups = self.groups()
        for ident, row in groups[1].items():
            invoice = dict.fromkeys(disposition.INVOICE_COLUMNS)
            invoice.update(id=ident, factura_relacionada=ident + 50000, tipus=row['source']['invoice']['tipus'],
                           any=2020, ordre=ident, num='SYNTHETIC-' + str(ident),
                           data='2020-05-02 12:00:00', data_pagament='2020-05-01 12:00:00',
                           rao='Synthetic recipient', cif='TEST', concepte1='Synthetic course',
                           concepte2='Synthetic detail', entitat='Asso', forma_pagament='TPV',
                           curs='TEST', hores=1, observacions='', E_FACT=0)
            invoice['import'] = '-80.00' if invoice['tipus'] == 'R' else '80.00'
            row['source']['invoice'] = invoice
        cases = []; results = []
        for ident in identifiers:
            invoice = groups[1][ident]['source']['invoice']
            material = hashlib.sha256(('material-' + str(ident)).encode()).hexdigest()
            input_sha = hashlib.sha256(('input-' + str(ident)).encode()).hexdigest()
            payload = dict(legacy_id=ident, series=series, type='R1' if series == 'R' else 'F1',
                           num_visible=invoice['num'], year=2020, num_seq=ident,
                           issue_date=invoice['data'], payment_date=invoice['data_pagament'], legacy_e_fact=0,
                           actor_type='PROCESS', payment_status='UNKNOWN', invoice_status='HISTORICAL',
                           aeat_status='NO_VERIFACTU', source_channel='MIGRACIO', emesa_abans_cobrament=0,
                           billing=dict(name=invoice['rao'], nif='TEST', address=None, cp=None, city=None),
                           totals=dict.fromkeys(('total', 'import_base', 'taxable_base'), invoice['import']),
                           lines=[dict(total=invoice['import'], unit_price=invoice['import'], quantity='1.00',
                                       concept='Synthetic course', detail='Synthetic detail')], operation_description=None,
                           relations=[dict(source_type='HISTORIC_WEB_FACTURES', source_id=ident,
                                           relation_type='HISTORIC_LINK', factura_relacionada=invoice['factura_relacionada'])])
            if series == 'R':
                payload['rectification'] = dict(mode='DIFERENCIES', reason='WITHDRAWAL_WITH_DOCUMENTED_REFUND',
                                                original_legacy_id=ident + 100000)
            cases.append(dict(legacy_invoice_id=ident, input_sha256=input_sha, normalized_material_sha256=material,
                              source_group=invoice['factura_relacionada'], normalized_payload=payload))
            results.append(dict(legacy_invoice_id=ident, status='PASS_CURRENT_OWNER_PURE_SOURCE_QUALIFICATION',
                                input_sha256=input_sha, normalized_material_sha256=material,
                                preservation_checks=56 if series == 'R' else 54,
                                application_allowed=False, ready_for_import=False))
        template = qualification_profile or ('source243' if series == 'R' else 'gift2')
        spec = copy.deepcopy(disposition.QUALIFIED_SUPPLEMENTS[template])
        spec.update(series=series, type='R1' if series == 'R' else 'F1',
                    disposition='SYNTHETIC_SEPARATE_' + series + '_SOURCE_PREPARED')
        if series == 'A':
            spec.update(source_format='PRISMA_C48_PREPAID_GIFT_SOURCE_CASES_V1',
                        proof_format='PRISMA_CURRENT_OWNER_PREPAID_GIFT2_PURE_QUALIFICATION_V1')
        proof = dict(format=spec['proof_format'], status='PASS', source_cases=spec['count'],
                     canonical_pure_PASS=spec['count'], canonical_REVIEW=0, results_PRIVATE=results,
                     preservation_checks_true=spec['preservation_checks'], actor_type='PROCESS', payment_status='UNKNOWN',
                     application_allowed=False, ready_for_import=False, SQL_executed=False,
                     database_connections=0, writer_invoked=False, owner_import_admission_tested=False)
        proof.update(dict.fromkeys(spec['proof_false_fields'], False))
        proof.update(dict.fromkeys(spec['proof_true_fields'], True))
        proof_path, proof_sha = self.write(profile + '/pure_PRIVATE.json', proof)
        source = dict(format=spec['source_format'], cases=cases, source_pure_qualification_receipt_sha256=proof_sha,
                      application_allowed=False, ready_for_import=False, SQL_executed=False, database_connections=0,
                      new_child_target_UUIDs_included=False, owner_import_admission_tested=False, ready_for_write=False)
        source.update(dict.fromkeys(spec['source_false_fields'], False))
        source_path, source_sha = self.write(profile + '/source_PRIVATE.json', source)
        authority, authority_sha = self.write('synthetic-repo/' + profile + '.json', {'authority': 'Synthetic test only'})
        spec.update(source_sha256=source_sha, proof_sha256=proof_sha, authority=authority.name,
                    authority_sha256=authority_sha)
        return groups, source_path, proof_path, source, proof, spec

    def test_qualified_sources_join_exact_327_47_without_changing_c45_or_raw_review(self):
        groups, source, proof, _, _, r_spec = self.qualified_fixture('source243', range(2019, 2262))
        _, gift, gift_proof, _, _, a_spec = self.qualified_fixture('gift2', range(3001, 3003), 'A')
        before = copy.deepcopy(groups)
        c45 = disposition.consolidate(*groups)
        frozen_c45 = json.dumps(c45, ensure_ascii=False, sort_keys=True, indent=2)
        with patch.object(disposition, 'REPO', self.root / 'synthetic-repo'), patch.object(
                disposition, 'QUALIFIED_SUPPLEMENTS', {'source243': r_spec, 'gift2': a_spec}):
            supplements = [disposition.qualified_supplement(name, a, spec['source_sha256'], b,
                                                           spec['proof_sha256'], groups[1])
                           for name, a, b, spec in [('source243', source, proof, r_spec),
                                                   ('gift2', gift, gift_proof, a_spec)]]
            result = disposition.join_qualified_supplements(c45, groups[1], supplements)
            only243 = disposition.join_qualified_supplements(c45, groups[1], supplements[:1])
            self.assertEqual((only243['counts']['source_prepared_total'], only243['counts']['remaining_material_pending'],
                              only243['counts']['remaining_material_pending_R'], only243['counts']['remaining_material_pending_A']),
                             (325, 49, 32, 17))
            disposition.recheck_qualified_supplements(supplements)
        self.assertEqual((result['counts']['source_prepared_total'], result['counts']['remaining_material_pending'],
                          result['counts']['remaining_material_pending_R'], result['counts']['remaining_material_pending_A']),
                         (327, 47, 32, 15))
        self.assertEqual(result['format'], disposition.SUPPLEMENTED_FORMAT)
        self.assertEqual(result['counts']['raw_review_unchanged'], 310)
        self.assertEqual(result['counts']['previous_material_pending'], 302)
        self.assertEqual(result['counts']['approved_SIF_excluded_preserve_GESTIO'], 121)
        self.assertEqual(json.dumps(c45, ensure_ascii=False, sort_keys=True, indent=2), frozen_c45)
        self.assertEqual(groups, before)
        self.assertTrue(all(not x['application_allowed'] and not x['ready_for_import'] for x in result['records_PRIVATE']))
        self.assertTrue(all(x['original_review_codes'] == ['UNCHANGED_RAW_REVIEW'] for x in result['records_PRIVATE']))
        self.assertEqual(disposition.join_qualified_supplements(c45, groups[1], []), c45)

    def test_qualified_overlap_arbitrary_id_incomplete_and_wrong_source_type_fail(self):
        for kind in ('old_prepared_overlap', 'outside_raw', 'incomplete', 'wrong_series', 'duplicate'):
            with self.subTest(kind=kind):
                ids = list(range(2019, 2262))
                if kind == 'old_prepared_overlap': ids[0] = 2001
                if kind == 'incomplete': ids.pop()
                if kind == 'duplicate': ids[-1] = ids[0]
                groups, source, proof, src, _, spec = self.qualified_fixture(kind, ids)
                if kind == 'outside_raw':
                    src['cases'][0]['legacy_invoice_id'] = 999999
                if kind == 'wrong_series':
                    src['cases'][0]['normalized_payload']['series'] = 'A'
                if kind in {'outside_raw', 'wrong_series'}:
                    _, spec['source_sha256'] = self.write(kind + '/source_PRIVATE.json', src)
                with patch.object(disposition, 'REPO', self.root / 'synthetic-repo'), patch.object(
                        disposition, 'QUALIFIED_SUPPLEMENTS', {'source243': spec}):
                    with self.assertRaises(GuardError):
                        validated = disposition.qualified_supplement('source243', source, spec['source_sha256'],
                            proof, spec['proof_sha256'], groups[1])
                        disposition.join_qualified_supplements(disposition.consolidate(*groups), groups[1], [validated])

    def test_qualified_seal_pure_phase_and_source_cells_are_fail_closed(self):
        for kind in ('source_bytes', 'unregistered_sha', 'pure_binding', 'paid', 'child_uuid',
                     'payload_child_uuid', 'date', 'boolean_flag'):
            with self.subTest(kind=kind):
                groups, source, proof, src, _, spec = self.qualified_fixture(kind, range(2019, 2262))
                if kind == 'source_bytes':
                    source.write_bytes(source.read_bytes() + b' ')
                elif kind == 'unregistered_sha':
                    pass
                else:
                    if kind == 'pure_binding': src['cases'][0]['normalized_material_sha256'] = '0' * 64
                    if kind == 'paid': src['cases'][0]['normalized_payload']['payment_status'] = 'PAID'
                    if kind == 'child_uuid': src['cases'][0]['uuid_factura'] = 'synthetic-future-child'
                    if kind == 'payload_child_uuid': src['cases'][0]['normalized_payload']['uuid_factura'] = 'synthetic-future-child'
                    if kind == 'date': src['cases'][0]['normalized_payload']['payment_date'] = '2020-05-03 12:00:00'
                    if kind == 'boolean_flag': src['cases'][0]['normalized_payload']['emesa_abans_cobrament'] = False
                    _, spec['source_sha256'] = self.write(kind + '/source_PRIVATE.json', src)
                with patch.object(disposition, 'REPO', self.root / 'synthetic-repo'), patch.object(
                        disposition, 'QUALIFIED_SUPPLEMENTS', {'source243': spec}):
                    with self.assertRaises(GuardError):
                        disposition.qualified_supplement('source243', source,
                            '0' * 64 if kind == 'unregistered_sha' else spec['source_sha256'],
                            proof, spec['proof_sha256'], groups[1])

    def test_qualified_source_late_mutation_and_duplicate_profile_join_fail(self):
        groups, source, proof, _, _, spec = self.qualified_fixture('source243', range(2019, 2262))
        with patch.object(disposition, 'REPO', self.root / 'synthetic-repo'), patch.object(
                disposition, 'QUALIFIED_SUPPLEMENTS', {'source243': spec}):
            validated = disposition.qualified_supplement('source243', source, spec['source_sha256'],
                                                         proof, spec['proof_sha256'], groups[1])
            with self.assertRaises(GuardError):
                disposition.join_qualified_supplements(disposition.consolidate(*groups), groups[1], [validated, validated])
            source.write_bytes(source.read_bytes() + b' ')
            with self.assertRaises(GuardError):
                disposition.recheck_qualified_supplements([validated])

    def test_qualified_proof_phase_preservation_count_and_authority_changes_fail(self):
        for kind in ('status', 'count', 'phase', 'preservation', 'case_preservation', 'authority'):
            with self.subTest(kind=kind):
                groups, source, proof, src, pure, spec = self.qualified_fixture(kind, range(2019, 2262))
                if kind == 'status': pure['status'] = 'REVIEW'
                if kind == 'count': pure['canonical_pure_PASS'] = 242
                if kind == 'phase': pure['writer_invoked'] = True
                if kind == 'preservation': pure['preservation_checks_true'] -= 1
                if kind == 'case_preservation': pure['results_PRIVATE'][0]['preservation_checks'] -= 1
                if kind == 'authority':
                    (self.root / 'synthetic-repo' / spec['authority']).write_text('changed authority')
                else:
                    _, spec['proof_sha256'] = self.write(kind + '/pure_PRIVATE.json', pure)
                    src['source_pure_qualification_receipt_sha256'] = spec['proof_sha256']
                    _, spec['source_sha256'] = self.write(kind + '/source_PRIVATE.json', src)
                with patch.object(disposition, 'REPO', self.root / 'synthetic-repo'), patch.object(
                        disposition, 'QUALIFIED_SUPPLEMENTS', {'source243': spec}):
                    with self.assertRaises(GuardError):
                        disposition.qualified_supplement('source243', source, spec['source_sha256'],
                                                         proof, spec['proof_sha256'], groups[1])

    def test_qualified_inputs_reject_links_nonprivate_modes_and_git_locations(self):
        for kind in ('symlink', 'hardlink', 'mode', 'git'):
            with self.subTest(kind=kind):
                groups, source, proof, _, _, spec = self.qualified_fixture(kind, range(2019, 2262))
                if kind == 'symlink':
                    linked = source.parent / 'linked.json'; linked.symlink_to(source); source = linked
                if kind == 'hardlink':
                    linked = source.parent / 'linked.json'; os.link(source, linked); source = linked
                if kind == 'mode': source.chmod(0o644)
                if kind == 'git': (source.parent / '.git').mkdir()
                with patch.object(disposition, 'REPO', self.root / 'synthetic-repo'), patch.object(
                        disposition, 'QUALIFIED_SUPPLEMENTS', {'source243': spec}):
                    with self.assertRaises(GuardError):
                        disposition.qualified_supplement('source243', source, spec['source_sha256'],
                                                         proof, spec['proof_sha256'], groups[1])

    def test_qualified_cli_partial_tuple_and_old_worksheet_scope_rejected_before_build(self):
        _, source, proof, _, _, spec = self.qualified_fixture('source243', range(2019, 2262))
        common = ['prepare_4bd_review_disposition.py', '--kit-root=' + str(self.root), '--r10-root=' + str(self.root),
                  '--expected-r10-manifest-sha256=' + 'a' * 64, '--validated-source-report=' + str(self.root / 'unused.json'),
                  '--expected-validated-source-report-sha256=' + 'b' * 64, '--output=' + str(self.root / 'unused-output.json')]
        for complete in (False, True):
            args = [*common, '--source243-source-json=' + str(source)]
            expected = 'QUALIFIED_SOURCE_AND_PURE_PROOF_PATHS_AND_SHAS_REQUIRED_TOGETHER'
            if complete:
                args += ['--expected-source243-source-sha256=' + spec['source_sha256'],
                         '--source243-pure-proof=' + str(proof), '--expected-source243-pure-proof-sha256=' + spec['proof_sha256'],
                         '--worksheet-csv=' + str(self.root / 'unused.csv')]
                expected = 'C45_WORKSHEET_SNAPSHOT_REMAINS_SEPARATE_FROM_QUALIFIED_SUPPLEMENTS'
            out = io.StringIO()
            with patch.object(sys, 'argv', args), redirect_stdout(out):
                self.assertEqual(disposition.main(), 2)
            self.assertEqual(json.loads(out.getvalue()), {'ok': False, 'code': expected})
            self.assertFalse((self.root / 'unused-output.json').exists())

    def qualified_worksheet_fixture(self):
        groups = self.groups()
        baseline = {'format': disposition.FORMAT, 'application_allowed': False, 'ready_for_import': False,
                    'kit_manifest_sha256': 'b' * 64, **disposition.consolidate(*groups)}
        r_ids = set(range(2019, 2262)); a_ids = set(range(3001, 3003))
        supplements = []
        for profile, ids in [('source243', r_ids), ('gift2', a_ids)]:
            spec = disposition.QUALIFIED_SUPPLEMENTS[profile]
            supplements.append({'profile': profile, 'ids_PRIVATE': ids, 'series': spec['series'],
                                'disposition': spec['disposition'], 'count': len(ids),
                                'source_qualification_is_admission': False})
        joined = disposition.join_qualified_supplements(baseline, groups[1], supplements)
        records = []
        for row in baseline['records_PRIVATE']:
            if row['disposition'] != 'MATERIAL_REVIEW_REMAINS': continue
            ident = row['legacy_source_id']
            record = dict.fromkeys((f for f in disposition.WORKSHEET_FIELDS if f != 'display_escaped_fields'), '')
            record.update(legacy_source_id=ident, invoice_number='SYNTHETIC-' + str(ident), series=row['source_series'],
                          amount='-80.00' if row['source_series'] == 'R' else '80.00',
                          source_invoice_observations='=SUM(A1)', source_cancellation_and_payment_notes='untouched source note',
                          link_status='DEFERRED_UNKNOWN_LINKS_NOT_MANUAL_INVOICE' if ident in range(3003, 3009) else 'SOURCE_GROUP_CONTEXT_ONLY',
                          review_aid_only='NO_IMPORT_OR_APPROVAL_AUTHORITY')
            records.append(record)
        source = {'format': disposition.WORKSHEET_FORMAT, 'application_allowed': False, 'ready_for_import': False,
                  'kit_manifest_sha256': baseline['kit_manifest_sha256'],
                  'disposition_sha256': hashlib.sha256(disposition.private_json_bytes(baseline)).hexdigest(),
                  'counts': {'rows': 292, 'R': 275, 'A': 17}, 'records_PRIVATE': records}
        return baseline, source, joined

    def test_qualified_worksheet_filters_only_preserves_every_cell_and_csv_escaping(self):
        baseline, source, joined = self.qualified_worksheet_fixture()
        before = copy.deepcopy((baseline, source, joined))
        result = disposition.qualified_review_worksheet(source, joined, baseline)
        self.assertEqual(result['counts'], {'rows': 47, 'R': 32, 'A': 15, 'deferred_unknown_links_not_manual': 6,
                                           'excluded_121_included': 0, 'protected_existing_differences_included': 0})
        pending = {r['legacy_source_id'] for r in joined['records_PRIVATE'] if r['disposition'] == 'MATERIAL_REVIEW_REMAINS'}
        self.assertEqual(result['records_PRIVATE'], [r for r in source['records_PRIVATE'] if r['legacy_source_id'] in pending])
        old_csv = list(csv.DictReader(io.StringIO(disposition.worksheet_csv(source['records_PRIVATE']).decode('utf-8-sig'))))
        current_csv = list(csv.DictReader(io.StringIO(disposition.worksheet_csv(result['records_PRIVATE']).decode('utf-8-sig'))))
        self.assertEqual(current_csv, [r for r in old_csv if int(r['legacy_source_id']) in pending])
        self.assertTrue(all(all(r[k] == '' for k in disposition.HUMAN_FIELDS) for r in result['records_PRIVATE']))
        self.assertFalse(result['source_row_cells_changed']); self.assertFalse(result['new_facts_or_classifications_added'])
        self.assertEqual((baseline, source, joined), before)
        self.assertEqual(result['source_C45_disposition_sha256'], source['disposition_sha256'])
        self.assertEqual(result['source_C45_worksheet_sha256'], hashlib.sha256(disposition.private_json_bytes(source)).hexdigest())
        # Filtering derives its size from the joined disposition, not a fixed47.
        future = copy.deepcopy(joined)
        ident = next(r for r in future['records_PRIVATE'] if r['disposition'] == 'MATERIAL_REVIEW_REMAINS' and r['source_series'] == 'R')
        ident['disposition'] = 'FUTURE_SEALED_SOURCE_PREPARED'
        future['counts']['remaining_material_pending'] -= 1; future['counts']['remaining_material_pending_R'] -= 1
        smaller = disposition.qualified_review_worksheet(source, future, baseline)
        self.assertEqual((smaller['counts']['rows'], smaller['counts']['R'], smaller['counts']['A']), (46, 31, 15))

    def test_qualified_worksheet_wrong_baseline_injected_absent_duplicate_or_edited_rows_fail(self):
        for kind in ('wrong_baseline', 'injected', 'absent', 'duplicate', 'edited_human', 'changed_raw_code'):
            with self.subTest(kind=kind):
                baseline, source, joined = self.qualified_worksheet_fixture()
                pending = [i for i, r in enumerate(joined['records_PRIVATE']) if r['disposition'] == 'MATERIAL_REVIEW_REMAINS']
                if kind == 'wrong_baseline': joined['source_C45_disposition_sha256'] = 'c' * 64
                if kind == 'injected': joined['records_PRIVATE'][pending[0]]['legacy_source_id'] = 999999
                if kind == 'absent': joined['records_PRIVATE'].pop(pending[0])
                if kind == 'duplicate': joined['records_PRIVATE'][pending[1]] = copy.deepcopy(joined['records_PRIVATE'][pending[0]])
                if kind == 'edited_human': source['records_PRIVATE'][0]['confirmed_reason'] = 'invented decision'
                if kind == 'changed_raw_code': joined['records_PRIVATE'][pending[0]]['original_review_codes'] = ['invented replacement']
                with self.assertRaises(GuardError):
                    disposition.qualified_review_worksheet(source, joined, baseline)

    def test_qualified_worksheet_cli_rechecks_baseline_and_authority_before_publication(self):
        for mutation in ('baseline_before', 'baseline_after', 'authority_after'):
            with self.subTest(mutation=mutation):
                baseline, source_worksheet, joined = self.qualified_worksheet_fixture()
                _, source, proof, _, _, spec = self.qualified_fixture('qualified-cli-' + mutation, range(2019, 2262))
                baseline_path = self.root / ('baseline-' + mutation + '.json')
                baseline_path.write_bytes(disposition.private_json_bytes(baseline)); baseline_path.chmod(0o600)
                report, report_sha = self.write('report-' + mutation + '.json', {})
                output = self.root / ('unused-derived-' + mutation + '.json')
                args = ['prepare_4bd_review_disposition.py', '--kit-root=' + str(self.root), '--r10-root=' + str(self.root),
                        '--expected-r10-manifest-sha256=' + 'a' * 64, '--validated-source-report=' + str(report),
                        '--expected-validated-source-report-sha256=' + report_sha, '--output=' + str(output),
                        '--source243-source-json=' + str(source), '--expected-source243-source-sha256=' + spec['source_sha256'],
                        '--source243-pure-proof=' + str(proof), '--expected-source243-pure-proof-sha256=' + spec['proof_sha256'],
                        '--qualified-worksheet-csv=' + str(self.root / ('unused-' + mutation + '.csv')),
                        '--worksheet-disposition=' + str(baseline_path),
                        '--expected-worksheet-disposition-sha256=' + source_worksheet['disposition_sha256']]
                def source_builder(*unused):
                    if mutation == 'baseline_before': baseline_path.write_bytes(baseline_path.read_bytes() + b' ')
                    return source_worksheet
                actual_filter = disposition.qualified_review_worksheet
                def filtering(*values):
                    value = actual_filter(*values)
                    if mutation == 'baseline_after': baseline_path.write_bytes(baseline_path.read_bytes() + b' ')
                    if mutation == 'authority_after':
                        (self.root / 'synthetic-repo' / spec['authority']).write_text('late changed authority')
                    return value
                out = io.StringIO()
                with patch.object(sys, 'argv', args), patch.object(disposition, 'build_review_disposition', return_value=joined), \
                        patch.object(disposition, 'build_review_worksheet', side_effect=source_builder), \
                        patch.object(disposition, 'qualified_review_worksheet', side_effect=filtering), \
                        patch.object(disposition, 'REPO', self.root / 'synthetic-repo'), \
                        patch.object(disposition, 'QUALIFIED_SUPPLEMENTS', {'source243': spec}), redirect_stdout(out):
                    self.assertEqual(disposition.main(), 2)
                expected = {'baseline_before': 'QUALIFIED_WORKSHEET_BASELINE_SHA_DIFFERENT',
                            'baseline_after': 'QUALIFIED_SOURCE_CHANGED_DURING_PREPARATION',
                            'authority_after': 'QUALIFIED_SOURCE_AUTHORITY_CHANGED_BEFORE_OUTPUT'}[mutation]
                self.assertEqual(json.loads(out.getvalue()), {'ok': False, 'code': expected})
                self.assertFalse(output.exists())

    def test_source8_sealed_join_and_dynamic_worksheet_exact_335_39(self):
        groups, r, r_proof, _, _, r_spec = self.qualified_fixture('source243', range(2019, 2262))
        _, a, a_proof, _, _, a_spec = self.qualified_fixture('gift2', range(3001, 3003), 'A')
        _, eight, eight_proof, _, _, eight_spec = self.qualified_fixture(
            'source8', range(2262, 2270), qualification_profile='source8')
        baseline, worksheet, _ = self.qualified_worksheet_fixture()
        before = copy.deepcopy((groups, baseline, worksheet))
        with patch.object(disposition, 'REPO', self.root / 'synthetic-repo'), patch.object(
                disposition, 'QUALIFIED_SUPPLEMENTS', {'source243': r_spec, 'gift2': a_spec, 'source8': eight_spec}):
            supplements = [disposition.qualified_supplement(name, src, spec['source_sha256'], proof,
                                                           spec['proof_sha256'], groups[1])
                           for name, src, proof, spec in [('source243', r, r_proof, r_spec),
                                                         ('gift2', a, a_proof, a_spec),
                                                         ('source8', eight, eight_proof, eight_spec)]]
            no8 = disposition.join_qualified_supplements(baseline, groups[1], supplements[:2])
            final = disposition.join_qualified_supplements(baseline, groups[1], supplements)
            derived = disposition.qualified_review_worksheet(worksheet, final, baseline)
            disposition.recheck_qualified_supplements(supplements)
        self.assertEqual((no8['counts']['source_prepared_total'], no8['counts']['remaining_material_pending']), (327, 47))
        self.assertEqual((final['counts']['source_prepared_total'], final['counts']['remaining_material_pending'],
                          final['counts']['remaining_material_pending_R'], final['counts']['remaining_material_pending_A']),
                         (335, 39, 24, 15))
        self.assertEqual((derived['counts']['rows'], derived['counts']['R'], derived['counts']['A']), (39, 24, 15))
        self.assertEqual(final['counts']['approved_SIF_excluded_preserve_GESTIO'], 121)
        self.assertEqual(final['counts']['raw_review_unchanged'], 310)
        self.assertEqual(final['counts']['previous_material_pending'], 302)
        keep = {r['legacy_source_id'] for r in final['records_PRIVATE'] if r['disposition'] == 'MATERIAL_REVIEW_REMAINS'}
        self.assertEqual(derived['records_PRIVATE'], [r for r in worksheet['records_PRIVATE'] if r['legacy_source_id'] in keep])
        self.assertEqual((groups, baseline, worksheet), before)
        self.assertTrue(all(not r['application_allowed'] and not r['ready_for_import'] for r in final['records_PRIVATE']))

    def test_source8_rejects_overlapping_cohorts_incomplete_cases_wrong_pins_and_admission(self):
        groups, r, r_proof, _, _, r_spec = self.qualified_fixture('source243', range(2019, 2262))
        for kind in ('overlap', 'incomplete', 'wrong_pin', 'admission'):
            with self.subTest(kind=kind):
                ids = range(2254, 2262) if kind == 'overlap' else range(2262, 2269 if kind == 'incomplete' else 2270)
                _, source, proof, src, _, spec = self.qualified_fixture(
                    'source8-' + kind, ids, qualification_profile='source8')
                if kind == 'admission':
                    src['owner_import_admission_tested'] = True
                    _, spec['source_sha256'] = self.write('source8-' + kind + '/source_PRIVATE.json', src)
                with patch.object(disposition, 'REPO', self.root / 'synthetic-repo'), patch.object(
                        disposition, 'QUALIFIED_SUPPLEMENTS', {'source243': r_spec, 'source8': spec}):
                    first = disposition.qualified_supplement('source243', r, r_spec['source_sha256'],
                                                             r_proof, r_spec['proof_sha256'], groups[1])
                    with self.assertRaises(GuardError):
                        added = disposition.qualified_supplement('source8', source,
                            r_spec['source_sha256'] if kind == 'wrong_pin' else spec['source_sha256'],
                            proof, spec['proof_sha256'], groups[1])
                        disposition.join_qualified_supplements(disposition.consolidate(*groups), groups[1], [first, added])


if __name__ == '__main__':
    unittest.main()
