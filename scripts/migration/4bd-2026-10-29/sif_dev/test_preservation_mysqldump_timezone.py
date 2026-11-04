"""Public preservation audit of synthetic native --tz-utc exports; no SQL runs."""
import hashlib
import unittest

import test_audit_baseline58_data as fixtures


SAVE_ZONE = '/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;'
SET_UTC = "/*!40103 SET TIME_ZONE='+00:00' */;"
RESTORE_ZONE = '/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;'
SAVE_MODE = "/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;"
RESTORE_MODE = '/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;'


class NativeTimezonePreservation(unittest.TestCase):
    def setUp(self):
        # Reuse existing dump/schema/row fixtures without inheriting their tests.
        self.fixture = fixtures.PreservationAudit()
        self.fixture.setUp()
        self.addCleanup(self.fixture.doCleanups)
        self.original = self.fixture.dump('original.sql', [self.fixture.row()],
                                          stamp_type='timestamp(6)')

    def current(self, prefix=(SAVE_ZONE, SET_UTC), suffix=(RESTORE_ZONE,),
                *, native_mode=False, rows=None):
        rows = [self.fixture.row()] if rows is None else rows
        path = self.fixture.dump('current.sql', rows, stamp_type='timestamp(6)', timezone=None)
        text = path.read_text()
        mode, body = text.split('\n', 1)
        if native_mode:
            mode = SAVE_MODE
        trailer = list(suffix) + ([RESTORE_MODE] if native_mode else [])
        path.write_text('\n'.join([
            '-- MySQL dump 10.13 Distrib 8.0.40 -- synthetic --tz-utc',
            *prefix, mode, body.rstrip('\n'), *trailer, '-- Dump completed', '',
        ]))
        return path

    def compare_unchanged(self, current):
        before = {p: p.read_bytes() for p in (self.original, current)}
        try:
            return self.fixture.compare(self.original, current)
        finally:
            self.assertEqual({p: p.read_bytes() for p in before}, before)

    def reject_unchanged(self, current):
        with self.assertRaises((ValueError, fixtures.UnsupportedSnapshotContext)):
            self.compare_unchanged(current)

    def test_official_8040_closed_timezone_header_preserves_one_timestamp_row(self):
        result = self.compare_unchanged(self.current())
        self.assertEqual((result['status'], result['matching_rows']), ('PASS', 1))
        self.assertEqual((result['source_rows'], result['destination_rows']), (1, 1))
        self.assertEqual(result['logical_schema'], 'sif_dev')
        self.assertEqual(result['table_count'], 1)
        self.assertEqual(result['tables'][0]['table'], 'sif_audit_event')
        self.assertTrue(result['tables'][0]['original_cells_preserved'])
        self.assertFalse(result['sql_executed'])

    def test_official_timezone_and_existing_native_SQLmode_profiles_compose(self):
        result = self.compare_unchanged(self.current(native_mode=True))
        self.assertEqual((result['status'], result['matching_rows']), ('PASS', 1))
        self.assertFalse(result['sql_executed'])

    def test_native_context_works_as_original_without_rewriting_bytes(self):
        native = self.current(native_mode=True)
        original, current = native, self.original
        before = (original.read_bytes(), current.read_bytes())
        result = fixtures.auditor.audit_preservation(
            original, hashlib.sha256(before[0]).hexdigest(),
            current, hashlib.sha256(before[1]).hexdigest(), tables=['sif_audit_event'])
        self.assertEqual((result['status'], result['matching_rows']), ('PASS', 1))
        self.assertEqual((original.read_bytes(), current.read_bytes()), before)

    def test_known_plain_UTC_profile_and_repetition_remain_compatible(self):
        current = self.fixture.dump('plain-current.sql', [self.fixture.row()],
                                    stamp_type='timestamp(6)')
        current.write_text(current.read_text().replace(
            "SET time_zone = '+00:00';", "SET time_zone = '+00:00';\nSET time_zone = '+00:00';"))
        result = self.compare_unchanged(current)
        self.assertEqual((result['status'], result['matching_rows']), ('PASS', 1))

    def test_plain_UTC_can_reestablish_context_after_closed_native_restore(self):
        current = self.current(prefix=(SAVE_ZONE, SET_UTC, RESTORE_ZONE,
                                      "SET time_zone = '+00:00';"), suffix=())
        result = self.compare_unchanged(current)
        self.assertEqual((result['status'], result['matching_rows']), ('PASS', 1))

    def test_native_restore_is_required_even_after_final_timestamp_row(self):
        self.reject_unchanged(self.current(suffix=()))

    def test_saved_zone_without_utc_and_restore_does_not_prove_context(self):
        self.reject_unchanged(self.current(prefix=(SAVE_ZONE,), suffix=()))

    def test_native_utc_requires_original_zone_save(self):
        self.reject_unchanged(self.current(prefix=(SET_UTC,)))

    def test_native_restore_without_any_open_context_is_rejected(self):
        self.reject_unchanged(self.current(prefix=(RESTORE_ZONE, SAVE_ZONE, SET_UTC)))

    def test_native_save_after_utc_is_not_a_valid_header(self):
        self.reject_unchanged(self.current(prefix=(SET_UTC, SAVE_ZONE)))

    def test_duplicate_native_save_is_rejected(self):
        self.reject_unchanged(self.current(prefix=(SAVE_ZONE, SAVE_ZONE, SET_UTC)))

    def test_duplicate_native_utc_is_rejected(self):
        self.reject_unchanged(self.current(prefix=(SAVE_ZONE, SET_UTC, SET_UTC)))

    def test_duplicate_native_restore_is_rejected(self):
        self.reject_unchanged(self.current(suffix=(RESTORE_ZONE, RESTORE_ZONE)))

    def test_second_complete_native_window_is_rejected(self):
        self.reject_unchanged(self.current(suffix=(RESTORE_ZONE, SAVE_ZONE, SET_UTC, RESTORE_ZONE)))

    def test_restore_before_timestamp_data_is_not_utc(self):
        self.reject_unchanged(self.current(prefix=(SAVE_ZONE, SET_UTC, RESTORE_ZONE), suffix=()))

    def test_timestamp_before_native_utc_is_rejected(self):
        current = self.current(prefix=(SAVE_ZONE,), suffix=(SET_UTC, RESTORE_ZONE))
        self.reject_unchanged(current)

    def test_timestamp_after_restoration_is_rejected(self):
        current = self.current(suffix=(RESTORE_ZONE,
            'INSERT INTO `sif_audit_event` (`ID`, `NOTE`, `AMOUNT`, `STAMP`) VALUES',
            "(2,'synthetic-after-restore',1.0000,'2026-01-02 03:04:05.000000');"))
        self.reject_unchanged(current)

    def test_mid_export_nonUTC_switch_before_another_timestamp_row_is_rejected(self):
        current = self.current(suffix=("SET time_zone = '+02:00';",
            'INSERT INTO `sif_audit_event` (`ID`, `NOTE`, `AMOUNT`, `STAMP`) VALUES',
            "(2,'synthetic-zone-switch',1.0000,'2026-01-02 03:04:05.000000');",
            RESTORE_ZONE))
        self.reject_unchanged(current)

    def test_mid_export_native_utc_reassignment_is_not_a_second_header(self):
        self.reject_unchanged(self.current(suffix=(SET_UTC, RESTORE_ZONE)))

    def test_nonUTC_unknown_default_and_scope_variants_are_rejected(self):
        variants = [
            "/*!40103 SET TIME_ZONE='+02:00' */;",
            "/*!40103 SET TIME_ZONE='UTC' */;",
            "/*!40103 SET TIME_ZONE=DEFAULT */;",
            "/*!40103 SET SESSION TIME_ZONE='+00:00' */;",
            "/*!40103 SET GLOBAL TIME_ZONE='+00:00' */;",
            "/*!40103 SET @@SESSION.TIME_ZONE='+00:00' */;",
            "/*!40103 SET @@GLOBAL.TIME_ZONE='+00:00' */;",
            "/*!40101 SET TIME_ZONE='+00:00' */;",
            "/*!40103 SET TIME_ZONE=CONCAT('+00',':00') */;",
        ]
        for variant in variants:
            with self.subTest(variant=variant):
                self.reject_unchanged(self.current(prefix=(SAVE_ZONE, variant)))

    def test_native_split_and_multistatement_variants_are_rejected(self):
        variants = [
            (SAVE_ZONE, "/*!40103 SET TIME_ZONE=", "'+00:00' */;"),
            ('/*!40103 SET @OLD_TIME_ZONE=', '@@TIME_ZONE */;', SET_UTC),
            (SAVE_ZONE, SET_UTC + ' ' + RESTORE_ZONE),
            (SAVE_ZONE, "/*!40103 SET TIME_ZONE='+00:00', @EXTRA=1 */;"),
            (SAVE_ZONE, "/*!40103 SET TIME_ZONE='+00:00'; SET @EXTRA=1 */;"),
        ]
        for prefix in variants:
            with self.subTest(prefix=prefix):
                self.reject_unchanged(self.current(prefix=prefix))

    def test_unknown_restore_variable_and_scope_are_rejected(self):
        variants = [
            '/*!40103 SET TIME_ZONE=@UNKNOWN_TIME_ZONE */;',
            '/*!40103 SET SESSION TIME_ZONE=@OLD_TIME_ZONE */;',
            '/*!40103 SET GLOBAL TIME_ZONE=@OLD_TIME_ZONE */;',
            '/*!40103 SET TIME_ZONE=@@TIME_ZONE */;',
        ]
        for restore in variants:
            with self.subTest(restore=restore):
                self.reject_unchanged(self.current(suffix=(restore,)))

    def test_plain_directive_cannot_substitute_for_native_footer(self):
        self.reject_unchanged(self.current(suffix=("SET time_zone = '+00:00';",)))

    def test_inert_quoted_native_timezone_text_does_not_prove_utc(self):
        note = "'/*!40103 SET TIME_ZONE=\\'+00:00\\' */;'"
        current = self.fixture.dump('quoted-no-context.sql',
            [self.fixture.row(note=note)], stamp_type='timestamp(6)', timezone=None)
        self.reject_unchanged(current)

    def test_inert_comment_native_timezone_text_does_not_prove_utc(self):
        for comment in ('-- ' + SET_UTC, "/* inert SET TIME_ZONE='+00:00' */"):
            with self.subTest(comment=comment):
                self.reject_unchanged(self.current(prefix=(comment,), suffix=()))

    def test_inert_quoted_directive_is_preserved_inside_valid_native_context(self):
        note = "'/*!40103 SET TIME_ZONE=\\'+00:00\\' */;'"
        self.original = self.fixture.dump('original-quoted.sql',
            [self.fixture.row(note=note)], stamp_type='timestamp(6)')
        result = self.compare_unchanged(self.current(rows=[self.fixture.row(note=note)]))
        self.assertEqual((result['status'], result['matching_rows']), ('PASS', 1))

    def plain_with_comment(self, lines, *, real_utc=True, real_mode=True):
        path = self.fixture.dump('multiline-comment-current.sql', [self.fixture.row()],
                                 stamp_type='timestamp(6)', timezone='+00:00' if real_utc else None)
        text = path.read_text()
        if not real_mode:
            text = text.split('\n', 1)[1]
        marker = 'CREATE TABLE `unrelated`'
        self.assertIn(marker, text)
        text = text.replace(marker, '\n'.join(lines) + '\n' + marker, 1)
        path.write_text(text)
        return path

    def test_multiline_inert_comment_cannot_forge_UTC_context(self):
        current = self.plain_with_comment([
            '/* inert synthetic export note', "SET time_zone = '+00:00';", '*/',
        ], real_utc=False)
        self.reject_unchanged(current)

    def test_multiline_inert_SQLmode_and_timezone_cannot_forge_both_contexts(self):
        current = self.plain_with_comment([
            '/* inert synthetic export note', 'SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";',
            "SET time_zone = '+00:00';", '*/',
        ], real_utc=False, real_mode=False)
        self.reject_unchanged(current)

    def test_known_real_UTC_survives_inert_multiline_nonUTC_text(self):
        current = self.plain_with_comment([
            '/* inert synthetic export note', "SET time_zone = '+02:00';", '*/',
        ])
        result = self.compare_unchanged(current)
        self.assertEqual((result['status'], result['matching_rows']), ('PASS', 1))

    def test_known_real_UTC_survives_inert_multiline_DEFAULT_text(self):
        current = self.plain_with_comment([
            '/* inert synthetic export note', 'SET TIME_ZONE = DEFAULT;', '*/',
        ])
        result = self.compare_unchanged(current)
        self.assertEqual((result['status'], result['matching_rows']), ('PASS', 1))

    def test_known_real_UTC_survives_inert_multiline_native_look_text(self):
        # No nested executable comment delimiters: an inner */ would actually
        # close the outer SQL comment and cannot honestly be called inert.
        current = self.plain_with_comment([
            '/* inert synthetic export note', '40103 SET @OLD_TIME_ZONE=@@TIME_ZONE',
            "40103 SET TIME_ZONE='+00:00'", '40103 SET TIME_ZONE=@OLD_TIME_ZONE', '*/',
        ])
        result = self.compare_unchanged(current)
        self.assertEqual((result['status'], result['matching_rows']), ('PASS', 1))

    def test_unclosed_inert_block_at_EOF_is_rejected(self):
        current = self.fixture.dump('unclosed-comment.sql', [self.fixture.row()],
                                    stamp_type='timestamp(6)')
        current.write_text(current.read_text() + '/* inert synthetic note without closing delimiter\n')
        self.reject_unchanged(current)

    def test_comment_prefix_cannot_hide_active_nonUTC_metadata(self):
        self.reject_unchanged(self.plain_with_comment([
            "/* inert prefix */ SET time_zone = '+02:00';",
        ]))

    def test_comment_suffix_does_not_qualify_an_unknown_metadata_line(self):
        self.reject_unchanged(self.plain_with_comment([
            "SET time_zone = '+02:00'; /* inert suffix */",
        ]))

    def test_inert_block_closure_with_trailing_active_zone_change_is_rejected(self):
        self.reject_unchanged(self.plain_with_comment([
            '/* inert synthetic export note', 'inert text', "*/ SET time_zone = '+02:00';",
        ]))


if __name__ == '__main__':
    unittest.main()
