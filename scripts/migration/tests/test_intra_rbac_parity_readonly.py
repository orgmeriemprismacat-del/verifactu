#!/usr/bin/env python3
"""Static checks for the existing SELECT-only intra_dev RBAC diagnostic.

This test does not execute SQL, apply permissions, or use real user records.
"""
from __future__ import annotations

import re
import unittest
from pathlib import Path

SQL = (Path(__file__).resolve().parents[3] / "intranet" / "database" /
       "diagnostics" / "2026_10_29_intra_dev_rbac_readonly.sql")


class IntraRbacParityContract(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.sql = SQL.read_text(encoding="utf8")
        cls.no_comments = re.sub(r"--[^\n]*", "", cls.sql)

    def test_select_only_no_grants_or_dml(self):
        for statement in self.no_comments.split(";"):
            statement = statement.strip()
            if statement:
                self.assertRegex(statement.upper(), r"^(SELECT|WITH\s+RECURSIVE)\b")
        self.assertNotRegex(self.no_comments,
            r"(?im)^\s*(INSERT|UPDATE|DELETE|CREATE|ALTER|DROP|TRUNCATE|GRANT|REVOKE|COMMIT|ROLLBACK)\b")

    def test_no_old_intranet_or_production_schema(self):
        for forbidden in ("gestio.intranet", "intranet_prisma.", "sif_dev.", "web_dev."):
            self.assertNotIn(forbidden, self.no_comments)
        for relation in ("intra_user_role", "intra_role_permission",
                         "intra_apartat_permission"):
            self.assertIn("intra_dev." + relation, self.sql)

    def test_unknown_duplicate_and_overflow_tokens_remain_review(self):
        for label in ("INVALID_TOKEN", "UNKNOWN_ROLE", "REVIEW_REPEATED_ROLE_TOKEN",
                      "REVIEW_ROLE_TOKEN_OVERFLOW", "REGEXP_LIKE", "ELSE NULL END",
                      "ordinal.n <= 1 + CHAR_LENGTH"):
            self.assertIn(label, self.sql)
        self.assertIn("'^(0|[1-9][0-9]{0,9})$'", self.sql)
        self.assertIn("n < 255", self.sql)

    def test_both_parity_directions_and_unapproved_read(self):
        for label in ("MISSING_CANDIDATE", "EXTRA_EXISTING_GRANT",
                      "MISSING_UNAPPROVED_READ_CANDIDATE",
                      "REVIEW_FUNCTION_READ_SEMANTICS",
                      "ON a.relation_name=c.relation_name"):
            self.assertIn(label, self.sql)
        self.assertIn("WHERE c.role_id IS NULL", self.sql)
        self.assertIn("WHERE a.role_id IS NULL", self.sql)

    def test_empty_base_catalogs_are_explicit_review_blockers(self):
        # An empty target has zero missing grants, but is NOT a successful migration.
        for table in ("ROLS", "USUARIS", "APARTATS", "FUNCIONALITATS"):
            self.assertIn("BASE_" + table + "_EMPTY_BLOCKER", self.sql)
        self.assertIn("IF(COUNT(*)=0, 1, 0)", self.sql)

    def test_role_names_not_configurable_for_notifications_are_counted(self):
        self.assertEqual(self.sql.count("ROLE_NAMES_NOT_CONFIGURABLE_FOR_NOTIFICATIONS"), 1)
        self.assertIn("UPPER(ROL) COLLATE utf8mb4_bin", self.sql)
        self.assertIn("OR OCTET_LENGTH(ROL) <> CHAR_LENGTH(ROL)", self.sql)
        self.assertIn("'^[A-Z0-9_:-]{1,20}$'", self.sql)
        self.assertNotIn("SELECT ROL FROM intra_dev.rols", self.no_comments)

    def test_notification_role_collision_uses_bytewise_identity(self):
        self.assertIn("GROUP BY CAST(UPPER(ROL) AS BINARY)", self.no_comments)
        self.assertNotIn("GROUP BY UPPER(ROL) HAVING", self.no_comments)
        reader = (SQL.parents[2] / "NotificationAudienceResolver.php").read_text(
            encoding="utf8"
        )
        self.assertIn("SELECT DISTINCT CAST(UPPER(r.ROL) AS BINARY)", reader)
        self.assertIn("WHERE CAST(UPPER(r.ROL) AS BINARY) IN (", reader)
        self.assertNotIn("WHERE UPPER(r.ROL) IN (", reader)

    def test_notifications_require_ascii_catalog_names_before_upper(self):
        reader = (SQL.parents[2] / "NotificationAudienceResolver.php").read_text(
            encoding="utf8"
        )
        self.assertEqual(
            reader.count("OCTET_LENGTH(r.ROL) = CHAR_LENGTH(r.ROL)"), 2
        )
        self.assertIn("CAST(UPPER(r.ROL) AS BINARY)", reader)

    def test_notification_fetch_errors_cannot_be_silent_partial_grants(self):
        reader = (SQL.parents[2] / "NotificationAudienceResolver.php").read_text(
            encoding="utf8"
        )
        self.assertEqual(reader.count("$fetched = $stmt->fetch()"), 2)
        self.assertEqual(reader.count("if ($fetched !== true)"), 2)
        self.assertEqual(reader.count("if ($stmt->errno !== 0)"), 2)
        self.assertEqual(reader.count("} finally {"), 2)

    def test_notification_mysql_prepare_bind_and_execute_fail_closed(self):
        reader = (SQL.parents[2] / "NotificationAudienceResolver.php").read_text(
            encoding="utf8"
        )
        self.assertEqual(reader.count("if (!$stmt instanceof mysqli_stmt)"), 2)
        self.assertEqual(reader.count("->execute() !== true"), 2)
        self.assertEqual(reader.count("->bind_param("), 2)
        self.assertIn("|| $stmt->bind_result($role) !== true", reader)
        self.assertIn("|| $stmt->bind_result($userId) !== true", reader)
        self.assertIn("Notification role query preparation failed", reader)
        self.assertIn("Notification recipient query preparation failed", reader)

    def test_secrets_never_projected_as_result_values(self):
        self.assertIn("PASSWORD IS NOT NULL", self.sql)
        self.assertIn("VALOR IS NOT NULL", self.sql)
        self.assertNotRegex(self.no_comments,
            r"(?im)^\s*SELECT\s+(PASSWORD|VALOR)\s*(,|\s+FROM)")

    def test_single_extension_and_no_implicit_cast_of_invalid_role_to_zero(self):
        self.assertEqual(self.sql.count("-- Extended parity/consumer preflight"), 1)
        self.assertEqual(self.sql.count("WITH RECURSIVE"), 2)
        self.assertNotIn("n < 51", self.sql)
        self.assertIn("FROM tokens t LEFT JOIN intra_dev.rols r ON r.ID = CASE", self.sql)
        self.assertIn("THEN CAST(t.role_token AS UNSIGNED) ELSE NULL END", self.sql)

    def test_schema_references_and_no_invented_permissions(self):
        for relation in ("usuaris", "rols", "apartats", "funcionalitats",
                         "intra_user_role", "intra_apartat_permission",
                         "intra_role_permission"):
            self.assertIn("intra_dev." + relation, self.sql)
        self.assertNotIn("THEN 'APPROVE'", self.sql)
        self.assertNotIn("THEN 'ADMIN'", self.sql)


if __name__ == "__main__":
    unittest.main()
