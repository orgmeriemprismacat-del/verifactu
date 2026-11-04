"""Independent regressions for lossless technical invoice-gap selection.

Use the existing synthetic source/CSV fixtures. No owner classifier, importer,
database or production data is invoked; the default C40 profile is unchanged.
"""
import json
from unittest.mock import patch
import unittest

import prepare_uc011_material_handoff as material
from test_source_archive_sif_gaps import full_archive_fixture
from test_uc011_rectification_handoff import relation, sif_row
from test_source_archive_invoice_candidates import digest


class SourceArchiveGapIntegrityReview(unittest.TestCase):
    def test_two_original_invoice_ids_cannot_be_hidden_by_one_existing_uuid(self):
        links = [relation(source_id='7', RELATION_TYPE='HISTORIC_LINK'),
                 relation(source_id='8', RELATION_TYPE='HISTORIC_LINK')]
        with full_archive_fixture(relations=links) as (_, args, kwargs):
            # A source-ID map alone accepts both IDs as occupied and silently
            # removes the second invoice from the gap/review partition.
            with self.assertRaises(material.Stop):
                material.prepare_source_archive_candidates(*args, **kwargs)
            self.assertFalse(args[4].exists())

    def test_noncanonical_protocol_token_is_not_evidence_of_invoice_presence(self):
        links = [relation(source_id='7', RELATION_TYPE='HISTORIC_LINK'),
                 relation('other', source_id='8', RELATION_TYPE='HISTORIC_LINK',
                          SOURCE_TYPE='HISTORIC_WEB_FACTURES\t')]
        with full_archive_fixture(relations=links,
                                  sif=[sif_row(), sif_row('other')]) as (_, args, kwargs):
            # Trimming the TAB invents an exact protocol token that the export
            # did not contain. Keep malformed provenance for explicit review.
            with self.assertRaises(material.Stop):
                material.prepare_source_archive_candidates(*args, **kwargs)
            self.assertFalse(args[4].exists())

    def test_material_multiplicity_must_match_even_for_ids_outside_selected_gaps(self):
        with full_archive_fixture() as (_, original_args, kwargs):
            args = list(original_args)
            manifest_path = args[0] / 'manifest.json'
            manifest = json.loads(manifest_path.read_text())
            entry = next(item for item in manifest['files']
                         if item['kind'] == 'ORIGINAL_ADAPTER_ARGUMENTS')
            path = args[0] / entry['file']
            # The first invoice already has a SIF binding. Duplicating it keeps
            # the ID set unchanged, while the full material is no longer the
            # same one-row-per-original-identity source as the technical CSV.
            first = path.read_bytes().splitlines(keepends=True)[0]
            path.write_bytes(path.read_bytes() + first)
            entry.update(bytes=path.stat().st_size, records=entry['records'] + 1,
                         sha256=digest(path))
            manifest['material_items'] += 1
            manifest['source_invoice_rows'] += 1
            manifest_path.write_text(json.dumps(manifest))
            args[1] = digest(manifest_path)
            with self.assertRaises(material.Stop):
                material.prepare_source_archive_candidates(*args, **kwargs)
            self.assertFalse(args[4].exists())

    def test_late_byte_identical_csv_symlink_prevents_success_report(self):
        with full_archive_fixture() as (root, args, kwargs):
            target = kwargs['technical_handoff_dir'] / 'relations.csv'
            safe_copy = root / 'reviewed_relations_copy.csv'
            safe_copy.write_bytes(target.read_bytes())
            original_emit = material._emit
            replaced = False

            def replace_after_first_output(*emit_args, **emit_kwargs):
                nonlocal replaced
                result = original_emit(*emit_args, **emit_kwargs)
                if not replaced:
                    target.unlink()
                    target.symlink_to(safe_copy)
                    replaced = True
                return result

            with patch.object(material, '_emit', side_effect=replace_after_first_output):
                with self.assertRaises(material.Stop):
                    material.prepare_source_archive_candidates(*args, **kwargs)
            self.assertTrue(replaced)
            self.assertEqual(digest(target), digest(safe_copy))
            self.assertFalse((args[4] / 'source-archive-candidates-report.json').exists())


if __name__ == '__main__':
    unittest.main()
