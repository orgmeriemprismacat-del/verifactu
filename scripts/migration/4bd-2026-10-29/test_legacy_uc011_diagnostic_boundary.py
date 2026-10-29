"""The retained number-only diagnostic cannot masquerade as UC011 reconciliation."""
import contextlib
import io
import json
from pathlib import Path
import stat
import sys
import tempfile
import unittest
from unittest.mock import patch
import zipfile

HERE=Path(__file__).resolve().parent
sys.path.insert(0,str(HERE/'sif_dev'))
import generate_private_uc011_review as legacy


def private_sources(root):
    source=root/'source.sql';archive=root/'sif.zip'
    source.write_text("INSERT INTO `factures` (`id`, `tipus`, `any`, `ordre`, `import`, `entitat`, `num`, `E_FACT`) VALUES\n"
                      "(7,'A',2026,7,125.50,'Asso','A2026/7',0);\n")
    target=("INSERT INTO `factura` (`UUID_FACTURA`, `TIPUS_SERIE`, `ANY_FACT`, `NUM_SEQ`, `TOTAL`, `ESTAT_FACTURA`, `ESTAT_AEAT`) VALUES\n"
            "('synthetic-uuid','D',2026,2,125.50,'HISTORICAL','NO_VERIFACTU');\n")
    with zipfile.ZipFile(archive,'w') as stream:stream.writestr('sif.sql',target)
    return source,archive


class LegacyDiagnosticBoundaryTests(unittest.TestCase):
    def test_cli_requires_explicit_legacy_mode_before_any_source_read(self):
        args=['diagnostic','--legacy-gestio','/private/nonexistent-source.sql',
              '--sif-dump-zip','/private/nonexistent-sif.zip',
              '--out-private','/private/nonexistent-output','--confirm-private-output']
        with patch.object(sys,'argv',args),patch.object(legacy,'digest') as digest,\
             patch.object(legacy,'work') as work,patch.object(Path,'open') as opened,\
             contextlib.redirect_stderr(io.StringIO()) as error:
            with self.assertRaises(SystemExit) as stopped:legacy.main()
            self.assertEqual(stopped.exception.code,2)
            self.assertIn('--legacy-number-diagnostic-only',error.getvalue())
            digest.assert_not_called();work.assert_not_called();opened.assert_not_called()

    def test_api_rejects_output_anywhere_in_checkout_before_parsing(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source,archive=private_sources(root)
            for folder in ('web','documentacio','scripts','sif'):
                with self.subTest(folder=folder),patch.object(legacy,'stream_rows') as parser:
                    with self.assertRaisesRegex(legacy.private_io.PrivatePathError,'PRIVATE_PATH_INSIDE_REPOSITORY'):
                        legacy.work(source,archive,legacy.private_io.REPO/folder/'private-uc011-output')
                    parser.assert_not_called()

    def test_api_rejects_checkout_input_before_parsing(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);_,archive=private_sources(root)
            with patch.object(legacy,'stream_rows') as parser:
                with self.assertRaisesRegex(legacy.private_io.PrivatePathError,'PRIVATE_PATH_INSIDE_REPOSITORY'):
                    legacy.work(legacy.private_io.REPO/'README.md',archive,root/'out')
                parser.assert_not_called()

    def test_symlink_parent_into_checkout_does_not_evade_boundary(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source,archive=private_sources(root)
            (root/'repo-link').symlink_to(legacy.private_io.REPO,target_is_directory=True)
            with self.assertRaisesRegex(legacy.private_io.PrivatePathError,'PRIVATE_PATH_INSIDE_REPOSITORY'):
                legacy.work(source,archive,root/'repo-link'/'private-uc011-output')

    def test_number_only_alias_mismatch_is_explicitly_superseded_and_never_importable(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source,archive=private_sources(root);out=root/'out'
            with patch.object(legacy,'MINIMUM_HISTORY_KEYS',1):report=legacy.work(source,archive,out)
            self.assertEqual(report['status'],'REVIEW_ONLY_NOT_IMPORTABLE')
            self.assertEqual(report['diagnostic_kind'],'SUPERSEDED_NUMBER_TUPLE_DIAGNOSTIC')
            self.assertEqual(report['comparison_identity'],['series','year','order'])
            self.assertEqual(report['only_legacy_keys'],1)
            self.assertTrue(report['approved_d_archive_aliases_may_appear_missing'])
            self.assertFalse(report['source_id_uuid_identity_checked'])
            self.assertFalse(report['number_only_absence_is_import_eligibility'])
            self.assertFalse(report['ready_for_import']);self.assertFalse(report['eligible_for_import'])
            self.assertIn('PR #870',report['recommended_owner_reconciler'])
            self.assertEqual(stat.S_IMODE(out.stat().st_mode),0o700)
            for path in out.iterdir():self.assertEqual(stat.S_IMODE(path.stat().st_mode),0o600)
            summary=json.loads((out/'UC011_review_summary.json').read_text())
            self.assertEqual(summary,report)
            self.assertIn(',NO\n',(out/'UC011_missing_documents_REVIEW_ONLY.csv').read_text())

    def test_existing_private_output_is_not_parsed_or_overwritten(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source,archive=private_sources(root);out=root/'out';out.mkdir()
            keep=out/'keep.csv';keep.write_text('do not overwrite\n');before=(keep.read_bytes(),keep.stat().st_mtime_ns)
            with patch.object(legacy,'stream_rows') as parser:
                with self.assertRaisesRegex(legacy.private_io.PrivatePathError,'PRIVATE_OUTPUT_ALREADY_EXISTS'):
                    legacy.work(source,archive,out)
                parser.assert_not_called()
            self.assertEqual((keep.read_bytes(),keep.stat().st_mtime_ns),before)

    def test_cli_checks_whole_checkout_before_sha_read(self):
        args=['diagnostic','--legacy-gestio','/private/nonexistent-source.sql',
              '--sif-dump-zip','/private/nonexistent-sif.zip',
              '--out-private',str(legacy.private_io.REPO/'web'/'private-uc011-output'),
              '--confirm-private-output','--legacy-number-diagnostic-only']
        with patch.object(sys,'argv',args),patch.object(legacy,'digest') as digest,\
             contextlib.redirect_stderr(io.StringIO()) as error:
            self.assertEqual(legacy.main(),2)
            self.assertIn('PRIVATE_PATH_INSIDE_REPOSITORY',error.getvalue())
            digest.assert_not_called()


if __name__=='__main__':unittest.main()
