"""Private SIF delivery formats and explicit fingerprint gates; no DB execution."""
from pathlib import Path
import tempfile
import unittest
import zipfile
import sif_snapshot


class SifSnapshotTests(unittest.TestCase):
    def test_sql_and_single_member_zip_stream_equally_without_extraction(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);plain=root/'sif.sql';archive=root/'sif.zip'
            plain.write_text('-- synthetic\nSELECT 1;\n',encoding='utf8')
            with zipfile.ZipFile(archive,'w') as out:out.write(plain,'nested/sif.sql')
            before=set(root.iterdir())
            with sif_snapshot.open_sql(plain) as stream:expected=list(stream)
            with sif_snapshot.open_sql(archive) as stream:self.assertEqual(list(stream),expected)
            self.assertEqual(set(root.iterdir()),before)

    def test_zip_requires_one_sql_member(self):
        with tempfile.TemporaryDirectory() as tmp:
            archive=Path(tmp)/'sif.zip'
            for names in ([],['one.sql','two.sql']):
                with zipfile.ZipFile(archive,'w') as out:
                    for name in names:out.writestr(name,'-- synthetic\n')
                with self.assertRaisesRegex(ValueError,'EXPECTED_SINGLE_SIF_SQL_MEMBER'):
                    with sif_snapshot.open_sql(archive) as stream:list(stream)

    def test_alternate_delivery_needs_its_own_explicit_fingerprint(self):
        with tempfile.TemporaryDirectory() as tmp:
            plain=Path(tmp)/'sif.sql';plain.write_text('-- synthetic\n')
            record={'filename':'original.zip','sha256':'a'*64}
            self.assertFalse(sif_snapshot.matches_snapshot(plain,record))
            record['accepted_alternatives']=[{'filename':'sif.sql','sha256':sif_snapshot.sha256(plain)}]
            self.assertTrue(sif_snapshot.matches_snapshot(plain,record))
            plain.write_text('-- changed\n')
            self.assertFalse(sif_snapshot.matches_snapshot(plain,record))

    def test_invalid_utf8_and_unsupported_format_fail_closed(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);plain=root/'sif.sql';plain.write_bytes(b'\xff')
            with self.assertRaises(UnicodeDecodeError):
                with sif_snapshot.open_sql(plain) as stream:list(stream)
            with self.assertRaisesRegex(ValueError,'UNSUPPORTED_SIF_SNAPSHOT_FORMAT'):
                with sif_snapshot.open_sql(root/'sif.rar') as stream:list(stream)


if __name__=='__main__':unittest.main()
