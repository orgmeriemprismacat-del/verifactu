#!/usr/bin/env python3
"""Synthetic tests: no credentials, production records, or DB connectivity."""
import importlib.util
import contextlib
import copy
import io
import json
import tempfile
import unittest
from unittest.mock import patch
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

    def test_analyze_reuses_canonical_shape_validator(self):
        # Deny any future split between loader and direct analyze() callers.
        with patch.object(module, "validate_snapshot_contract",
                          side_effect=module.ReviewRequired("SINGLE_OWNER_REJECTION")):
            with self.assertRaisesRegex(module.ReviewRequired, "SINGLE_OWNER_REJECTION"):
                module.analyze(fixture())

    def test_canonical_contract_accepts_in_memory_projection_before_writing(self):
        data = fixture()
        self.assertIs(module.validate_snapshot_contract(data), data)
        modified = copy.deepcopy(data)
        modified["usuaris"][0]["PASSWORD"] = "do-not-persist"
        with self.assertRaises(module.ReviewRequired):
            module.validate_snapshot_contract(modified)
        modified = copy.deepcopy(data)
        del modified["funcionalitats"][0]["ROLS"]
        with self.assertRaises(module.ReviewRequired):
            module.validate_snapshot_contract(modified)

    def test_snapshot_duplicate_json_property_fails_closed(self):
        with tempfile.TemporaryDirectory() as folder:
            source = Path(folder) / "duplicate.json"
            payload = json.dumps(fixture())
            payload = payload.replace('"schema": "intra_dev"',
                                      '"schema": "intra_dev", "schema": "intra_dev"', 1)
            source.write_text(payload, encoding="utf-8")
            with self.assertRaisesRegex(module.ReviewRequired, "DUPLICATE_JSON_PROPERTY"):
                module.load_snapshot(source)
            # A nested duplicate ACL must also be refused, even if the two
            # values are identical and the resulting row shape looks valid.
            payload = json.dumps(fixture()).replace(
                '"ROLS": "1|2"', '"ROLS": "1|2", "ROLS": "1|2"', 1)
            source.write_text(payload, encoding="utf-8")
            with self.assertRaisesRegex(module.ReviewRequired, "DUPLICATE_JSON_PROPERTY"):
                module.load_snapshot(source)

    def test_snapshot_nonfinite_json_number_is_rejected(self):
        with tempfile.TemporaryDirectory() as folder:
            source = Path(folder) / "invalid.json"
            payload = json.dumps(fixture()).replace('"ID": 7', '"ID": NaN', 1)
            source.write_text(payload, encoding="utf-8")
            with self.assertRaisesRegex(module.ReviewRequired, "NONFINITE_JSON_NUMBER"):
                module.load_snapshot(source)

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

    def test_order_independent_digest_of_same_snapshot(self):
        original = fixture()
        reordered = copy.deepcopy(original)
        reordered["rols"].reverse()
        self.assertEqual(module.analyze(original)[0]["snapshot_sha256"],
                         module.analyze(reordered)[0]["snapshot_sha256"])
        module.require_fresh_snapshot(original, reordered)

    def test_reexport_detects_acl_and_target_grant_drift(self):
        source = fixture()
        changed = copy.deepcopy(source)
        changed["apartats"][0]["ROLS_EDITAR"] = "1"
        with self.assertRaises(module.ReviewRequired):
            module.require_fresh_snapshot(source, changed)
        changed = copy.deepcopy(source)
        changed["intra_user_role"].append({"USUARI_ID": 7, "ROL_ID": 2})
        with self.assertRaises(module.ReviewRequired):
            module.require_fresh_snapshot(source, changed)

    def test_acl_null_and_empty_are_distinct_in_sql(self):
        data = fixture()
        data["funcionalitats"][0]["ROLS"] = None
        report, missing, sources = module.analyze(data)
        sql_null = module.generate_sql(missing, sources, report["snapshot_sha256"], data)
        self.assertIn(chr(96) + "ROLS" + chr(96) + " IS NULL", sql_null)
        data["funcionalitats"][0]["ROLS"] = ""
        report, missing, sources = module.analyze(data)
        sql_empty = module.generate_sql(missing, sources, report["snapshot_sha256"], data)
        self.assertIn("SHA2(" + chr(96) + "ROLS" + chr(96) + ",256)", sql_empty)
        self.assertNotEqual(sql_null, sql_empty)

    def test_covers_all_source_and_existing_target_rows(self):
        data = fixture()
        report, missing, sources = module.analyze(data)
        sql = module.generate_sql(missing, sources, report["snapshot_sha256"], data)
        for table, count in (("rols", 2), ("usuaris", 1), ("apartats", 1),
                             ("funcionalitats", 1), ("intra_user_role", 1),
                             ("intra_apartat_permission", 1), ("intra_role_permission", 0)):
            expected = "(SELECT COUNT(*) FROM " + chr(96) + "intra_dev" + chr(96) + "." + chr(96) + table + chr(96) + ")=" + str(count)
            self.assertIn(expected, sql)
        self.assertIn("SET @rbac_snapshot_ok := (", sql)
        self.assertIn("SET @rbac_post_snapshot_ok := (", sql)
        self.assertIn("WHERE @rbac_snapshot_ok = 1", sql)

    def test_zero_row_insert_cannot_be_silent_success(self):
        data = fixture()
        report, missing, sources = module.analyze(data)
        sql = module.generate_sql(missing, sources, report["snapshot_sha256"], data)
        self.assertIn("ROW_COUNT();", sql)
        self.assertIn("@rbac_unexpected_zero", sql)
        self.assertIn("REVIEW_INSERT_COUNT", sql)
        self.assertIn("REVIEW_SNAPSHOT_DRIFT", sql)
        self.assertIn("ROLLBACK;", sql)
        self.assertNotIn("COMMIT;", sql)

    def test_unapproved_function_read_review_only(self):
        data=fixture()
        report, missing, sources=module.analyze(data)
        default=module.generate_sql(missing, sources, report["snapshot_sha256"], data)
        optional=module.generate_sql(missing, sources, report["snapshot_sha256"], data,
                                     include_function_read_candidate=True)
        name="INSERT INTO " + chr(96) + "intra_dev" + chr(96) + "." + chr(96) + "intra_role_permission"
        self.assertNotIn(name, default)
        self.assertIn(name, optional)
        self.assertIn("ROLLBACK;", optional)
        self.assertNotIn("COMMIT;", optional)

    def test_cli_detects_stale_target_before_emitting(self):
        with tempfile.TemporaryDirectory() as d:
            old=Path(d)/"old.json";new=Path(d)/"current.json";sql=Path(d)/"candidate.sql"
            a=fixture();b=copy.deepcopy(a);b["usuaris"][0]["ROLS"]="2"
            old.write_text(json.dumps(a));new.write_text(json.dumps(b))
            digest=module.analyze(a)[0]["snapshot_sha256"]
            self.assertEqual(module.main(["--input",str(old),"--compare-current",str(new),
                                          "--approve-sha256",digest,"--emit-sql",str(sql)]),2)
            self.assertFalse(sql.exists())

    def test_already_present_function_read_stays_semantically_pending(self):
        data=fixture()
        data["intra_role_permission"]=[{"ROL_ID":2,"FUNCIONALITAT_ID":9,"PERMISSION":"READ"}]
        info,missing,sources=module.analyze(data)
        self.assertEqual(info["missing_rows"]["intra_role_permission"],0)
        self.assertTrue(info["preview_has_open_reviews"])
        sql=module.generate_sql(missing,sources,info["snapshot_sha256"],data)
        self.assertIn("REVIEW_UNAPPROVED_FUNCTION_READ",sql)
        self.assertIn("ROLLBACK;",sql)

    def test_full_catalog_names_pin_exact_review_digest_and_sql_guard(self):
        data=fixture()
        data["rols"]=[{"ID":1,"ROL":"SECRETARIA"},{"ID":2,"ROL":"FACTURACIO"}]
        info,missing,source=module.analyze(data)
        self.assertTrue(info["role_catalog_names_pinned"])
        sql=module.generate_sql(missing,source,info["snapshot_sha256"],data)
        self.assertIn("SHA2("+chr(96)+"ROL"+chr(96)+",256)",sql)
        self.assertNotIn("'SECRETARIA'",sql)
        updated=copy.deepcopy(data)
        updated["rols"][0]["ROL"]="ADMINISTRACIO"
        self.assertNotEqual(info["snapshot_sha256"],
                            module.analyze(updated)[0]["snapshot_sha256"])
        with self.assertRaises(module.ReviewRequired):
            module.require_fresh_snapshot(data,updated)

    def test_legacy_id_only_catalog_is_explicitly_review_not_approval(self):
        info,_,_=module.analyze(fixture())
        self.assertFalse(info["role_catalog_names_pinned"])
        self.assertTrue(info["preview_has_open_reviews"])
        self.assertTrue(info["role_catalog_name_policy_review_required"])

    def test_mixed_named_and_unnamed_roles_refused(self):
        data=fixture()
        data["rols"][0]["ROL"]="SECRETARIA"
        with self.assertRaises(module.ReviewRequired):
            module.analyze(data)

    def test_empty_or_oversized_catalog_name_refused_without_disclosure(self):
        for name in ("", "x"*21, None, 123):
            data=fixture()
            data["rols"]=[{"ID":1,"ROL":name},{"ID":2,"ROL":"OK"}]
            with self.subTest(kind=type(name).__name__):
                with self.assertRaises(module.ReviewRequired):
                    module.analyze(data)

    def test_uppercase_role_catalog_name_collision_requires_review(self):
        data=fixture()
        data["rols"]=[{"ID":1,"ROL":"SECRETARIA"},
                      {"ID":2,"ROL":"secretaria"}]
        with self.assertRaises(module.ReviewRequired):
            module.analyze(data)
        data["rols"][1]["ROL"]="FACTURACIO"
        self.assertTrue(module.analyze(data)[0]["role_catalog_names_pinned"])

    def test_accented_role_catalog_requires_notification_review_without_renaming(self):
        data=fixture()
        data["rols"]=[{"ID":1,"ROL":"Gestió"},{"ID":2,"ROL":"FACTURACIO"}]
        info,missing,source=module.analyze(data)
        self.assertTrue(info["role_catalog_names_pinned"])
        self.assertEqual(info["role_catalog_names_not_configurable_count"],1)
        self.assertTrue(info["role_catalog_name_policy_review_required"])
        sql=module.generate_sql(missing,source,info["snapshot_sha256"],data)
        self.assertIn("REVIEW_NOTIFICATION_ROLE_NAMES",sql)
        self.assertIn(" AS role_catalog_names_not_configurable",sql)
        self.assertNotIn("Gestió",sql)
        self.assertIn("ROLLBACK;",sql)

    def test_unicode_uppercase_folding_does_not_whitelist_non_ascii_raw_role(self):
        data=fixture()
        # Unicode U+017F is not ASCII but Python upper() turns it into ASCII S.
        raw="\u017fECRETARIA"
        self.assertEqual(raw.upper(),"SECRETARIA")
        self.assertFalse(raw.isascii())
        data["rols"]=[{"ID":1,"ROL":raw},{"ID":2,"ROL":"FACTURACIO"}]
        info,missing,source=module.analyze(data)
        self.assertTrue(info["role_catalog_names_pinned"])
        self.assertEqual(info["role_catalog_names_not_configurable_count"],1)
        self.assertTrue(info["role_catalog_name_policy_review_required"])
        sql=module.generate_sql(missing,source,info["snapshot_sha256"],data)
        self.assertIn("REVIEW_NOTIFICATION_ROLE_NAMES",sql)
        self.assertNotIn(raw,sql)
        self.assertIn("ROLLBACK;",sql)

    def test_catalog_name_coverage_is_explicit_in_candidate_status(self):
        data=fixture()
        info,missing,source=module.analyze(data)
        self.assertFalse(info["role_catalog_names_pinned"])
        sql=module.generate_sql(missing,source,info["snapshot_sha256"],data)
        self.assertIn("REVIEW_ROLE_CATALOG_NAMES_UNPINNED",sql)
        self.assertIn(" AS role_catalog_names_pinned",sql)

    def test_direct_owner_analyze_rejects_secret_columns(self):
        data=fixture()
        data["usuaris"][0]["PASSWORD"]="NEVER_COPY"
        with self.assertRaises(module.ReviewRequired):
            module.analyze(data)



if __name__ == "__main__":
    unittest.main()
