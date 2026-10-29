#!/usr/bin/env python3
"""Synthetic tests: no credentials, production records, or DB connectivity."""
import importlib.util
import contextlib
import copy
import io
import json
import tempfile
import unittest
from pathlib import Path

MODULE = Path(__file__).resolve().parents[1] / "prepare_intra_rbac_backfill.py"
spec = importlib.util.spec_from_file_location("intra_backfill", MODULE)
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


def fixture():
    return {
        "schema": "intra_dev",
        "rols": [{"ID": 1}, {"ID": 2}],
        "usuaris": [{"ID": 7, "ROLS": "1|2"}],
        "apartats": [{"ID": 3, "ROLS_VISUALITZAR": "1|2", "ROLS_EDITAR": "2", "ROLS_ENVIAR_MSG": "1"}],
        "funcionalitats": [{"ID": 9, "ROLS": "2"}],
        "intra_user_role": [{"USUARI_ID": 7, "ROL_ID": 1}],
        "intra_apartat_permission": [{"ROL_ID": 1, "APARTAT_ID": 3, "PERMISSION": "READ"}],
        "intra_role_permission": [],
    }


class BackfillTests(unittest.TestCase):
    def test_cli_does_not_print_per_user_review_identifiers(self):
        with tempfile.TemporaryDirectory() as d:
            source=Path(d)/'snapshot.json';data=fixture();data['usuaris'][0]['ROLS']='1|999'
            source.write_text(json.dumps(data));stdout=io.StringIO();stderr=io.StringIO()
            with contextlib.redirect_stdout(stdout),contextlib.redirect_stderr(stderr):
                self.assertEqual(module.main(['--input',str(source),'--partial-known-only']),0)
                self.assertEqual(module.main(['--input',str(source)]),2)
            self.assertNotIn('usuaris.7',stdout.getvalue()+stderr.getvalue())
            self.assertNotIn('ambiguous_field_review',stdout.getvalue())
    def test_private_outputs_are_new_restricted_and_outside_repository(self):
        with tempfile.TemporaryDirectory() as d:
            source=Path(d)/'snapshot.json';report=Path(d)/'report.json'
            source.write_text(json.dumps(fixture()))
            self.assertEqual(module.main(['--input',str(source),'--report',str(report)]),0)
            self.assertEqual(report.stat().st_mode & 0o777,0o600)
            before=report.read_bytes()
            self.assertEqual(module.main(['--input',str(source),'--report',str(report)]),2)
            self.assertEqual(report.read_bytes(),before)
            self.assertEqual(module.main(['--input',str(source),'--report',str(module.private_io.REPO/'forbidden.json')]),2)
            self.assertEqual(module.main(['--input',str(source),'--report',str(Path(d)/'same'),
                                         '--emit-sql',str(Path(d)/'same')]),2)
            self.assertFalse((Path(d)/'same').exists())
    def test_normalization_and_only_missing(self):
        summary, missing, sources = module.analyze(fixture())
        self.assertEqual(summary["expected_rows"], {
            "intra_user_role": 2,
            "intra_apartat_permission": 4,
            "intra_role_permission": 1,
        })
        self.assertEqual(summary["missing_rows"], {
            "intra_user_role": 1,
            "intra_apartat_permission": 3,
            "intra_role_permission": 1,
        })
        sql = module.generate_sql(missing, sources, summary["snapshot_sha256"], fixture())
        self.assertEqual(sql.count("INSERT INTO "), 4)
        self.assertIn("START TRANSACTION;", sql)
        self.assertIn("ROLLBACK;", sql)
        self.assertNotIn("COMMIT;", sql)
        self.assertIn("SHA2(src.`ROLS`,256)", sql)
        self.assertIn("AND NOT EXISTS", sql)
        self.assertNotIn("`PASSWORD`", sql)
        self.assertNotIn("DELETE FROM", sql)

    def test_noncanonical_tokens_fail_closed(self):
        for raw in ["2|", "1||2", "01", "1 |2", "999", "-1", "1|1", "admin", "1,2", "1|2|"]:
            with self.subTest(raw=raw):
                data = fixture()
                data["usuaris"][0]["ROLS"] = raw
                with self.assertRaises(module.ReviewRequired):
                    module.analyze(data)

    def test_missing_role_fk_fails(self):
        data = fixture()
        data["rols"] = [{"ID": 1}]
        with self.assertRaises(module.ReviewRequired):
            module.analyze(data)

    def test_existing_extra_grant_fails(self):
        data = fixture()
        data["intra_role_permission"].append({"ROL_ID": 1, "FUNCIONALITAT_ID": 9, "PERMISSION": "WRITE"})
        with self.assertRaises(module.ReviewRequired):
            module.analyze(data)

    def test_empty_user_has_no_grants(self):
        data = fixture()
        data["usuaris"][0]["ROLS"] = None
        data["intra_user_role"] = []
        summary, _, _ = module.analyze(data)
        self.assertEqual(summary["expected_rows"]["intra_user_role"], 0)

    def test_rejects_unnecessary_passwords(self):
        with tempfile.TemporaryDirectory() as d:
            f = Path(d) / "snapshot.json"
            data = fixture()
            data["usuaris"][0]["PASSWORD"] = "never-include"
            f.write_text(json.dumps(data))
            with self.assertRaises(module.ReviewRequired):
                module.load_snapshot(f)

    def test_emit_requires_sha_and_meaning_approval(self):
        with tempfile.TemporaryDirectory() as d:
            source = Path(d) / "private.json"
            sql = Path(d) / "prepared.sql"
            source.write_text(json.dumps(fixture()))
            self.assertEqual(module.main(["--input", str(source), "--emit-sql", str(sql)]), 2)
            self.assertFalse(sql.exists())
            report, _, _ = module.analyze(module.load_snapshot(source))
            sha = report["snapshot_sha256"]
            # Approval of a preview SHA produces only a ROLLBACK simulation.
            self.assertEqual(module.main(["--input", str(source), "--emit-sql", str(sql), "--approve-sha256", sha]), 0)
            self.assertTrue(sql.exists())
            payload = sql.read_text()
            self.assertNotIn("INSERT INTO " + chr(96) + "intra_dev" + chr(96) + "." + chr(96) + "intra_role_permission", payload)
            self.assertIn("ROLLBACK;", payload)
            self.assertNotIn("COMMIT;", payload)
            self.assertIn("REVIEW_UNAPPROVED_FUNCTION_READ", payload)

    def test_rejects_wrong_schema_and_empty_table_seed(self):
        with tempfile.TemporaryDirectory() as d:
            f = Path(d) / "snapshot.json"
            data = fixture()
            data["schema"] = "intranet_prisma"
            f.write_text(json.dumps(data))
            with self.assertRaises(module.ReviewRequired):
                module.load_snapshot(f)
            data["schema"] = "intra_dev"
            data["usuaris"] = []
            data["intra_user_role"] = []
            f.write_text(json.dumps(data))
            sha = module.analyze(data)[0]["snapshot_sha256"]
            self.assertEqual(module.main(["--input", str(f), "--emit-sql", str(Path(d)/"x.sql"), "--approve-sha256", sha, "--approve-function-read"]), 2)

    def test_repeat_projection_after_apply_would_be_empty(self):
        data = fixture()
        _, missing, _ = module.analyze(data)
        for user_id, role_id in missing["intra_user_role"]:
            data["intra_user_role"].append({"USUARI_ID": user_id, "ROL_ID": role_id})
        for role, apartat, perm in missing["intra_apartat_permission"]:
            data["intra_apartat_permission"].append({"ROL_ID": role, "APARTAT_ID": apartat, "PERMISSION": perm})
        for role, fun, perm in missing["intra_role_permission"]:
            data["intra_role_permission"].append({"ROL_ID": role, "FUNCIONALITAT_ID": fun, "PERMISSION": perm})
        self.assertEqual(sum(module.analyze(data)[0]["missing_rows"].values()), 0)


    def test_known_subsets_preserved_but_unknown_not_granted(self):
        data = fixture()
        data["usuaris"][0]["ROLS"] = "1||2|72"
        data["apartats"][0]["ROLS_VISUALITZAR"] = "1|2|10"
        data["funcionalitats"][0]["ROLS"] = "2|11"
        with self.assertRaises(module.ReviewRequired):
            module.analyze(data)
        summary, missing, _ = module.analyze(data, allow_partial=True)
        self.assertEqual(summary["ambiguous_field_count"], 3)
        self.assertEqual(summary["rbac_mode"], "KNOWN_ROLE_SUBSET_REVIEW_ONLY")
        self.assertEqual(summary["expected_rows"]["intra_user_role"], 2)
        self.assertEqual(summary["expected_rows"]["intra_apartat_permission"], 4)
        self.assertEqual(summary["expected_rows"]["intra_role_permission"], 1)
        self.assertTrue(all(x["state"] == "REVIEW_REMAINING" for x in summary["ambiguous_field_review"]))
        self.assertNotIn((7, 72), missing["intra_user_role"])

    def test_emit_partial_requires_explicit_confirmation(self):
        with tempfile.TemporaryDirectory() as d:
            data = fixture()
            data["usuaris"][0]["ROLS"] = "1|2|72"
            source = Path(d) / "private.json"
            out = Path(d) / "rbac.sql"
            source.write_text(json.dumps(data))
            sha = module.analyze(data, allow_partial=True)[0]["snapshot_sha256"]
            base = ["--input", str(source), "--partial-known-only",
                    "--approve-sha256", sha, "--approve-function-read",
                    "--emit-sql", str(out)]
            self.assertEqual(module.main(base), 2)
            self.assertFalse(out.exists())
            self.assertEqual(module.main(base + ["--approve-partial-known"]), 0)
            sql = out.read_text()
            self.assertNotIn("SELECT 7, 72", sql)
            self.assertIn("ROLLBACK;", sql)


if __name__ == "__main__":
    unittest.main()
