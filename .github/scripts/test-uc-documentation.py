#!/usr/bin/env python3
"""Exercise format guard against isolated valid and broken UC dossiers."""
import copy
import hashlib
import importlib.util
import json
import tempfile
import unittest
from pathlib import Path

import sys
sys.dont_write_bytecode = True

spec = importlib.util.spec_from_file_location('uc_docs', Path(__file__).with_name('check-uc-documentation.py'))
guard = importlib.util.module_from_spec(spec)
spec.loader.exec_module(guard)
prepare_spec = importlib.util.spec_from_file_location('prepare_uc_docs', Path(__file__).with_name('prepare-uc-dossiers.py'))
preparer = importlib.util.module_from_spec(prepare_spec)
prepare_spec.loader.exec_module(preparer)


class DocumentationGuardTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory(prefix='uc-doc-format-')
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.folder = self.root / 'documentacio/04-casos-us/UC-999'
        self.folder.mkdir(parents=True)
        self.data = {
            'format_version': 1, 'uc': 'UC-999', 'title': 'Fixture de format',
            'navigation_date': '2026-10-16', 'profile': 'index-v1',
            'catalogue_id': 'UC-999',
            'scope_note': 'Contingut pendent de revisió.',
            'pending_note': 'Cal revisar el contingut i les fonts.',
            'artifacts': {key: {'path': None, 'status': 'PENDENT', 'note': 'No revisat.'}
                          for key in ['fitxa', *(k for k, _, _ in guard.KINDS)]},
            'evidence': [], 'documents': [], 'previous_readme': None,
        }
        self.save()
        self.catalogue(['UC-999'])

    def catalogue(self, ids, shared=None):
        source = self.root / 'catalogue-source.json'
        source.write_text(json.dumps({'rows': [{'id': uc} for uc in ids]}), encoding='utf-8')
        data = {'expected_count': len(ids), 'cases': [{'id': uc, 'title': 'Fixture', 'dossier': uc + '/README.md'} for uc in ids],
                'shared_dossiers': shared or [], 'sources': [{'path': source.name, 'kind': 'reconciliation_rows', 'sha256_lf': guard.sha256_lf(source)}]}
        (self.folder.parent / 'cataleg.json').write_text(json.dumps(data), encoding='utf-8')

    def clone_dossier(self, uc):
        folder = self.folder.parent / uc
        folder.mkdir()
        data = copy.deepcopy(self.data)
        data.update(uc=uc, catalogue_id=uc)
        (folder / 'dossier.json').write_text(json.dumps(data), encoding='utf-8')
        (folder / 'README.md').write_text(guard.render_index(data), encoding='utf-8')
        return folder

    def save(self):
        (self.folder / 'dossier.json').write_text(json.dumps(self.data), encoding='utf-8')
        (self.folder / 'README.md').write_text(guard.render_index(self.data), encoding='utf-8')

    def assertRejected(self, message):
        errors = guard.validate_dossier(self.folder)
        self.assertTrue(errors, message)
        self.assertIn(message, '\n'.join(errors))

    def rendered_fixture(self):
        self.data['profile'] = 'rendered-v1'
        self.data['render_manifest'] = 'render.json'
        self.rows = []
        fitxa = self.folder / '00-fitxa-funcional.md'
        fitxa.write_text('\n\n'.join(f'## {i}. {label}\n\nFixture.' for i, label in enumerate(guard.FITXA_SECTIONS, 1)), encoding='utf-8')
        self.data['artifacts']['fitxa'] = {'path': fitxa.name, 'status': 'REVISAT_PARCIAL', 'note': 'Fixture de les setze seccions.'}
        style = self.folder.parent.parent / '00-governanca-documental/mermaid-config.json'
        style.parent.mkdir(exist_ok=True)
        style.write_text('{}\n', encoding='utf-8')
        self.style_hash = guard.sha256(style)
        (self.folder / 'uml').mkdir()
        for key, _, stem in guard.KINDS:
            lines = []
            for view in ('actual', 'final'):
                name = stem + '-' + view
                source = self.folder / 'uml' / (name + '.mmd')
                svg = self.folder / 'uml' / (name + '.svg')
                source.write_text('flowchart TD\n A-->B\n', encoding='utf-8')
                svg.write_text('<svg xmlns="http://www.w3.org/2000/svg"><text>Fixture</text></svg>', encoding='utf-8')
                row = {'stem': name, 'source': 'uml/' + source.name, 'svg': 'uml/' + svg.name,
                       'source_sha256': guard.sha256(source), 'svg_sha256': guard.sha256(svg)}
                self.rows.append(row)
                lines.append(f'![Fixture]({row["svg"]})\n[Font]({row["source"]})\n')
            doc = self.folder / (stem + '.md')
            doc.write_text(''.join(lines), encoding='utf-8')
            self.data['artifacts'][key] = {'path': doc.name, 'status': 'REVISAT_PARCIAL', 'note': 'Fixture amb dues vistes.'}
        self.write_render_manifest()
        self.save()

    def write_render_manifest(self):
        (self.folder / 'render.json').write_text(json.dumps({'uc': 'UC-999', 'style_profile': 'uc-v1', 'style_config_sha256': self.style_hash, 'diagrams': self.rows}), encoding='utf-8')

    def test_explicit_gaps_are_valid_but_do_not_claim_completion(self):
        self.assertEqual([], guard.validate_dossier(self.folder))

    def test_new_uc_without_manifest_is_not_silently_exempted(self):
        other = self.folder.parent / 'UC-998'
        other.mkdir()
        errors, count = guard.check_all(self.root)
        self.assertEqual(2, count)
        self.assertTrue(any('UC-998' in error for error in errors))

    def test_readme_drift_is_rejected(self):
        p = self.folder / 'README.md'
        p.write_text(p.read_text(encoding='utf-8').replace('## UML', '## Diagrames'), encoding='utf-8')
        self.assertRejected('README differs')

    def test_missing_link_target_is_rejected(self):
        self.data['artifacts']['fitxa']['path'] = 'missing.md'
        self.save()
        self.assertRejected('Missing file')

    def test_referenced_status_needs_a_document(self):
        self.data['artifacts']['fitxa']['status'] = 'REFERENCIA_NO_REVALIDADA'
        self.save()
        self.assertRejected('document required')

    def test_pending_and_not_applicable_need_a_reason(self):
        for status in ('PENDENT', 'NO_APLICA'):
            with self.subTest(status=status):
                self.data['artifacts']['fitxa'].update(status=status, note='')
                self.save()
                self.assertRejected('missing reason')

    def test_paths_cannot_escape_dossier(self):
        (self.folder.parent / 'outside.md').write_text('Fixture', encoding='utf-8')
        self.data['artifacts']['fitxa']['path'] = '../outside.md'
        self.save()
        self.assertRejected('outside dossier')

    def test_external_paths_are_rejected_without_network(self):
        self.data['artifacts']['fitxa']['path'] = 'https://example.invalid/fitxa.md'
        self.save()
        self.assertRejected('Remote/absolute')

    def test_localhost_dependency_is_rejected(self):
        self.data['scope_note'] = 'Consultar http://127.0.0.1:8768/ per llegir la fitxa.'
        self.save()
        self.assertRejected('local machine')

    def test_uc_identity_must_match_folder(self):
        self.data['uc'] = 'UC-998'
        self.save()
        self.assertRejected('identity differs')

    def test_previous_readme_custody_is_checked(self):
        p = self.folder / 'previous.md'
        p.write_bytes(b'Original exact\r\n')
        self.data['previous_readme'] = {'path': p.name, 'sha256': guard.sha256(p)}
        self.save()
        self.assertEqual([], guard.validate_dossier(self.folder))
        p.write_bytes(b'Edited')
        self.assertRejected('custody hash mismatch')

    def test_missing_uml_type_slot_is_rejected(self):
        (self.folder / 'dossier.json').write_text(json.dumps({**self.data, 'artifacts': {}}), encoding='utf-8')
        self.assertRejected('seven artifact slots')

    def test_rendered_profile_accepts_complete_static_assets(self):
        self.rendered_fixture()
        self.assertEqual([], guard.validate_dossier(self.folder))

    def test_missing_final_or_duplicate_view_is_rejected(self):
        self.rendered_fixture()
        self.rows[-1] = copy.deepcopy(self.rows[0])
        self.write_render_manifest()
        self.assertRejected('Missing/duplicate')

    def test_source_change_requires_new_render_evidence(self):
        self.rendered_fixture()
        (self.folder / self.rows[0]['source']).write_text('Changed', encoding='utf-8')
        self.assertRejected('hash mismatch')

    def test_svg_is_linked_from_its_type_document(self):
        self.rendered_fixture()
        (self.folder / self.data['artifacts']['classes']['path']).write_text('No image', encoding='utf-8')
        self.assertRejected('not linked')

    def test_nonportable_or_active_svg_is_rejected_even_with_valid_hash(self):
        self.rendered_fixture()
        cases = [
            ('<foreignObject/>', '', 'nonportable'),
            ('<script>alert(1)</script>', '', 'nonportable'),
            ('<image href="https://example.invalid/a.png"/>', '', 'external'),
            ('<text>Fixture</text>', 'onload="alert(1)"', 'external'),
        ]
        p = self.folder / self.rows[0]['svg']
        for inside, attrs, expected in cases:
            with self.subTest(inside=inside):
                p.write_text(f'<svg xmlns="http://www.w3.org/2000/svg" {attrs}>{inside}</svg>', encoding='utf-8')
                self.rows[0]['svg_sha256'] = guard.sha256(p)
                self.write_render_manifest()
                self.assertRejected(expected)

    def test_invalid_svg_xml_is_rejected(self):
        self.rendered_fixture()
        p = self.folder / self.rows[0]['svg']
        p.write_text('<svg><broken></svg>', encoding='utf-8')
        self.rows[0]['svg_sha256'] = guard.sha256(p)
        self.write_render_manifest()
        self.assertTrue(guard.validate_dossier(self.folder))

    def test_common_style_drift_requires_explicit_regeneration(self):
        self.rendered_fixture()
        style = self.folder.parent.parent / '00-governanca-documental/mermaid-config.json'
        style.write_text('{"theme":"different"}\n', encoding='utf-8')
        self.assertRejected('Common render style changed')

    def test_rendered_profile_requires_common_card_sections(self):
        self.rendered_fixture()
        (self.folder / '00-fitxa-funcional.md').write_text('# Només un títol\n', encoding='utf-8')
        self.assertRejected('sixteen common sections')

    def test_catalogue_covers_all_cases_and_preserves_variant_ids(self):
        self.clone_dossier('UC-999a')
        self.catalogue(['UC-999', 'UC-999a'])
        errors, count = guard.check_all(self.root)
        self.assertEqual([], errors)
        self.assertEqual(2, count)

    def test_catalogue_missing_dossier_is_rejected(self):
        self.catalogue(['UC-999', 'UC-999a'])
        errors, _ = guard.check_all(self.root)
        self.assertTrue(any('coverage mismatch' in error for error in errors))

    def test_catalogue_duplicates_are_rejected(self):
        self.catalogue(['UC-999', 'UC-999'])
        errors, _ = guard.check_all(self.root)
        self.assertTrue(any('duplicate mismatch' in error for error in errors))

    def test_shared_dossier_does_not_increase_canonical_case_count(self):
        self.clone_dossier('UC-998-999')
        self.catalogue(['UC-999'], shared=['UC-998-999'])
        errors, count = guard.check_all(self.root)
        self.assertEqual([], errors)
        self.assertEqual(2, count)

    def test_catalogue_identity_cannot_be_substituted(self):
        self.data['catalogue_id'] = 'UC-998'
        self.save()
        errors, _ = guard.check_all(self.root)
        self.assertTrue(any('identity differs' in error for error in errors))

    def test_catalogue_source_change_requires_reconciliation(self):
        (self.root / 'catalogue-source.json').write_text('{"rows":[]}', encoding='utf-8')
        errors, _ = guard.check_all(self.root)
        self.assertTrue(any('source hash mismatch' in error for error in errors))

    def scaffold_fixture(self):
        self.rendered_fixture()
        self.data['profile'] = 'scaffold-v1'
        historical = self.root / 'documentacio-pendent-validacio/fixture.md'
        historical.parent.mkdir()
        historical.write_text('Historical fixture\n', encoding='utf-8')
        self.data['historical_sources'] = [{'path': 'documentacio-pendent-validacio/fixture.md', 'label': 'Historical fixture', 'status': 'NO_REVALIDAT', 'sha256_lf': guard.sha256_lf(historical)}]
        for item in self.data['artifacts'].values():
            item['status'] = 'PENDENT'
        for key, _, _ in guard.KINDS:
            (self.folder / self.data['artifacts'][key]['path']).write_text('## DESENVOLUPAT\n\nPENDENT\n\n## FINAL\n\nPENDENT\n', encoding='utf-8')
        self.save()

    def test_scaffold_keeps_explicit_pending_views_and_historical_sources(self):
        self.scaffold_fixture()
        self.assertEqual([], guard.validate_dossier(self.folder))

    def test_scaffold_cannot_claim_a_reviewed_artifact(self):
        self.scaffold_fixture()
        self.data['artifacts']['classes']['status'] = 'REVISAT_PARCIAL'
        self.save()
        self.assertRejected('must not claim')

    def test_scaffold_must_keep_developed_and_final_distinct(self):
        self.scaffold_fixture()
        (self.folder / self.data['artifacts']['classes']['path']).write_text('## FINAL\nPENDENT\n', encoding='utf-8')
        self.assertRejected('separate pending')

    def test_historical_prefix_does_not_absorb_child_variant(self):
        sheets = self.root / 'documentacio-pendent-validacio/06-fitxes-funcionals'
        uml = self.root / 'documentacio-pendent-validacio/07-uml-integrat'
        sheets.mkdir(parents=True)
        uml.mkdir(parents=True)
        (sheets / 'uc-999.md').write_text('Parent', encoding='utf-8')
        (uml / 'uc-999-one.md').write_text('Parent UML', encoding='utf-8')
        (uml / 'uc-999a-one.md').write_text('Variant UML', encoding='utf-8')
        sources = preparer.historical_sources(self.root, {'id': 'UC-999', 'historical_sheet': 'documentacio-pendent-validacio/06-fitxes-funcionals/uc-999.md'})
        self.assertEqual(2, len(sources))
        self.assertFalse(any('uc-999a' in source['path'] for source in sources))

    def reference_fixture(self):
        self.data['profile'] = 'reference-v1'
        source = self.root / 'documentacio-pendent-validacio/06-fitxes-funcionals/uc-999.md'
        source.parent.mkdir(parents=True)
        source.write_text('# Existing functional card\n', encoding='utf-8')
        relative = source.relative_to(self.root).as_posix()
        self.data['historical_sources'] = [{'path': relative, 'label': 'Existing card', 'status': 'NO_REVALIDAT', 'sha256_lf': guard.sha256_lf(source)}]
        self.data['artifacts']['fitxa'] = {'path': None, 'source_path': relative, 'status': 'REFERENCIA_NO_REVALIDADA', 'note': 'Already exists; currency pending review.'}
        self.save()

    def test_reference_profile_opens_existing_card_without_local_duplicate(self):
        self.reference_fixture()
        self.assertEqual([], guard.validate_dossier(self.folder))
        readme = (self.folder / 'README.md').read_text(encoding='utf-8')
        self.assertIn('../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-999.md', readme)
        self.assertFalse((self.folder / '00-fitxa-funcional.md').exists())

    def test_reference_source_must_be_registered(self):
        self.reference_fixture()
        self.data['artifacts']['fitxa']['source_path'] = 'documentacio-pendent-validacio/other.md'
        self.save()
        self.assertRejected('registered historical')

    def test_existing_reference_does_not_claim_reviewed_content(self):
        self.reference_fixture()
        self.data['artifacts']['fitxa']['status'] = 'REVISAT_PARCIAL'
        self.save()
        self.assertRejected('does not establish a reviewed status')

    def test_reference_profile_rejects_duplicate_local_template(self):
        self.reference_fixture()
        (self.folder / 'duplicate.md').write_text('Empty template', encoding='utf-8')
        self.data['artifacts']['classes']['path'] = 'duplicate.md'
        self.save()
        self.assertRejected('without duplicate local templates')

    def test_reference_mapping_prefers_dedicated_class_document(self):
        self.reference_fixture()
        uml = self.root / 'documentacio-pendent-validacio/07-uml-integrat'
        uml.mkdir()
        sources = self.data['historical_sources'][:]
        for name in ['uc-999-aaa-integrated.md', 'uc-999-classes-actual-final.md']:
            p = uml / name
            p.write_text('```mermaid\nclassDiagram\n class Existing\n```\n', encoding='utf-8')
            sources.append({'path': p.relative_to(self.root).as_posix(), 'label': name, 'status': 'NO_REVALIDAT', 'sha256_lf': guard.sha256_lf(p)})
        artifacts = preparer.reference_artifacts(self.root, sources)
        self.assertTrue(artifacts['classes']['source_path'].endswith('uc-999-classes-actual-final.md'))

    def test_reference_can_use_retained_documentation_folder(self):
        self.reference_fixture()
        current = self.root / 'documentacio/06-fitxes-funcionals/uc-999.md'
        current.parent.mkdir(parents=True)
        current.write_text('# Retained existing card\n', encoding='utf-8')
        relative = current.relative_to(self.root).as_posix()
        self.data['existing_sources'] = [{'path': relative, 'label': 'Retained card', 'status': 'NO_REVALIDAT', 'sha256_lf': guard.sha256_lf(current)}]
        self.data['artifacts']['fitxa']['source_path'] = relative
        self.save()
        self.assertEqual([], guard.validate_dossier(self.folder))
        mapped = preparer.reference_artifacts(self.root, self.data['existing_sources'] + self.data['historical_sources'])
        self.assertEqual(relative, mapped['fitxa']['source_path'])


if __name__ == '__main__':
    unittest.main(verbosity=2)
