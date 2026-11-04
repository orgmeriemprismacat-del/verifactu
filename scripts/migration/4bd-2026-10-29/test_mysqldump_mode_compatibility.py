#!/usr/bin/env python3
"""Closed SQL-mode metadata compatibility; no database or native process runs."""
import io
import unittest

import prepare_uc011_student_history_handoff as history


# Exact save/restore and surrounding metadata observed in the official
# mysqldump 8.0.40 no-data probe. No database names or generated row data copied.
SAVE = "/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;\n"
RESTORE = "/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;\n"
PREFIX = """-- MySQL dump 10.13  Distrib 8.0.40, for Linux (x86_64)
/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
"""
FOOTER = """/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;
-- Dump completed
"""
ROWS = "INSERT INTO `synthetic` (`id`, `note`) VALUES\n(1,'SET SQL_MODE is text, not metadata');\n"


def checked(text):
    return list(history._mode_lines(io.StringIO(text)))


class MySQLDumpModeCompatibility(unittest.TestCase):
    def assert_blocked(self, text):
        with self.assertRaisesRegex(history.Stop, 'HISTORY_HANDOFF_SQL_MODE_UNSUPPORTED'):
            checked(text)

    def test_exact_official_8_0_40_metadata_has_qualified_plain_declaration(self):
        source = PREFIX + SAVE + ROWS + RESTORE + FOOTER
        lines = checked(source)
        self.assertIn("SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n", lines)
        self.assertNotIn(SAVE, lines)
        self.assertIn(RESTORE, lines)
        self.assertEqual(''.join(lines), source.replace(SAVE, "SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n"))

    def test_plain_phpmyadmin_modes_remain_byte_identical(self):
        for modes in ('', 'NO_AUTO_VALUE_ON_ZERO', 'STRICT_TRANS_TABLES,NO_ZERO_DATE',
                      ',NO_AUTO_VALUE_ON_ZERO,,NO_AUTO_VALUE_ON_ZERO,'):
            for quote in ("'", '"'):
                text = 'SET SQL_MODE = ' + quote + modes + quote + ';\n' + ROWS
                with self.subTest(modes=modes, quote=quote):
                    self.assertEqual(''.join(checked(text)), text)

    def test_plain_old_safe_mode_can_be_restored_for_following_rows(self):
        text = 'SET SQL_MODE="STRICT_TRANS_TABLES";\n' + SAVE + ROWS + RESTORE + ROWS
        self.assertEqual(''.join(checked(text)), text.replace(SAVE, "SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n"))

    def test_unknown_old_mode_cannot_decode_rows_after_restore(self):
        for later in (ROWS, 'CREATE TABLE `synthetic` (`id` int);\n', 'SELECT 1;\n'):
            with self.subTest(later=later):
                self.assert_blocked(SAVE + ROWS + RESTORE + later)

    def test_new_safe_plain_set_reestablishes_context_after_unknown_restore(self):
        checked(SAVE + ROWS + RESTORE + 'SET SQL_MODE="";\n' + ROWS)

    def test_missing_or_duplicate_save_restore_is_rejected(self):
        for text in (SAVE + ROWS, RESTORE, SAVE + SAVE + RESTORE,
                     SAVE + RESTORE + RESTORE, SAVE + RESTORE + SAVE + RESTORE):
            with self.subTest(text=text):
                self.assert_blocked(text)

    def test_unknown_native_versions_modes_variables_or_syntax_are_rejected(self):
        variants = (SAVE.replace('40101', '99999'), SAVE.replace('40101', ''),
                    SAVE.replace('NO_AUTO_VALUE_ON_ZERO', 'NO_BACKSLASH_ESCAPES'),
                    SAVE.replace('NO_AUTO_VALUE_ON_ZERO', 'NO_AUTO_VALUE_ON_ZERO,UNKNOWN'),
                    SAVE.replace('NO_AUTO_VALUE_ON_ZERO', 'STRICT_TRANS_TABLES'),
                    SAVE.replace('@OLD_SQL_MODE', '@SAVED_SQL_MODE'),
                    SAVE.replace('@@SQL_MODE', '@@GLOBAL.SQL_MODE'),
                    SAVE.replace("'NO_AUTO_VALUE_ON_ZERO'", 'DEFAULT'),
                    SAVE.replace("'NO_AUTO_VALUE_ON_ZERO'", "'NO_AUTO_VALUE_ON_ZERO,NO_AUTO_VALUE_ON_ZERO'"),
                    RESTORE.replace('@OLD_SQL_MODE', '@SAVED_SQL_MODE'),
                    'SET SQL_MODE=@OLD_SQL_MODE;\n')
        for text in variants:
            with self.subTest(text=text):
                self.assert_blocked(text)

    def test_unsafe_plain_modes_remain_rejected_inside_or_outside_native_pair(self):
        for mode in ('NO_BACKSLASH_ESCAPES', 'ANSI_QUOTES', 'UNKNOWN_MODE'):
            text = 'SET SQL_MODE="' + mode + '";\n'
            for wrapped in (text, SAVE + text + RESTORE):
                with self.subTest(mode=mode, native=wrapped != text):
                    self.assert_blocked(wrapped)

    def test_truncated_multiline_or_displaced_mode_metadata_is_rejected(self):
        for text in (SAVE.rstrip().removesuffix('*/;') + '\n',
                     SAVE.replace(', SQL_MODE=', ',\nSQL_MODE='),
                     'SET\nSQL_MODE="NO_BACKSLASH_ESCAPES";\n',
                     'SET\n@@SESSION.SQL_MODE="NO_BACKSLASH_ESCAPES";\n',
                     'SET\nSESSION SQL_MODE="NO_BACKSLASH_ESCAPES";\n',
                     '/* prefix */ ' + SAVE,
                     '/* prefix */ SET SQL_MODE="NO_BACKSLASH_ESCAPES"; /* tail */\n',
                     'SELECT 1; SET SQL_MODE="NO_BACKSLASH_ESCAPES";\n',
                     SAVE.rstrip() + ' SET SQL_MODE="NO_BACKSLASH_ESCAPES";\n',
                     RESTORE.rstrip() + ' SELECT 1;\n'):
            with self.subTest(text=text):
                self.assert_blocked(text)

    def test_mode_words_inside_rows_columns_and_inert_comments_are_preserved(self):
        text = ('-- SET SQL_MODE="NO_BACKSLASH_ESCAPES"; is documentation\n'
                '# SQL_MODE\n'
                '/* SET SQL_MODE="NO_BACKSLASH_ESCAPES"; is inert */\n'
                '  `SQL_MODE` varchar(100) DEFAULT \'SET SQL_MODE=words\',\n' + ROWS)
        self.assertEqual(''.join(checked(text)), text)

    def test_native_plain_safe_changes_do_not_replace_saved_mode(self):
        checked('SET SQL_MODE="STRICT_TRANS_TABLES";\n' + SAVE +
                'SET SQL_MODE="NO_ZERO_DATE";\n' + ROWS + RESTORE + ROWS)

    def test_empty_saved_plain_mode_is_known_and_not_confused_with_unknown(self):
        checked('SET SQL_MODE="";\n' + SAVE + ROWS + RESTORE + ROWS)


if __name__ == '__main__':
    unittest.main()
