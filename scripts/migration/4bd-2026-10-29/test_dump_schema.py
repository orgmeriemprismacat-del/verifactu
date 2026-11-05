"""Real phpMyAdmin DDL shapes, without source row data."""
from pathlib import Path
import tempfile
import unittest
import dump_schema


class DumpSchemaTests(unittest.TestCase):
    def test_snapshot_counter_does_not_leave_an_alter_separator(self):
        with tempfile.TemporaryDirectory() as tmp:
            path=Path(tmp)/'dump.sql'
            path.write_text('CREATE TABLE `x` (\n `ID` int NOT NULL\n) ENGINE=InnoDB AUTO_INCREMENT=9;\n'
                            'ALTER TABLE `x`\n MODIFY `ID` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;\n'
                            'INSERT INTO `x` (`ID`) VALUES (8);\n')
            ddl=dump_schema.extract(path)
            self.assertEqual(len(ddl),2)
            self.assertEqual(ddl[1],'ALTER TABLE `x`\n MODIFY `ID` int NOT NULL AUTO_INCREMENT')
            self.assertNotIn('AUTO_INCREMENT=',ddl[0])
            self.assertNotIn('INSERT',str(ddl))

    def test_other_comma_separated_alter_actions_are_preserved(self):
        with tempfile.TemporaryDirectory() as tmp:
            path=Path(tmp)/'dump.sql'
            path.write_text('ALTER TABLE `x`\n ADD PRIMARY KEY (`ID`),\n MODIFY `ID` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=42;\n')
            self.assertIn('ADD PRIMARY KEY (`ID`),\n MODIFY',dump_schema.extract(path)[0])


if __name__=='__main__':unittest.main()
