#!/usr/bin/env python3
"""Synthetic tests: no credentials, production records, or DB connectivity."""
import importlib.util
import contextlib
import io
import json
import hashlib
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
        sql = module.generate_sql(missing, sources, summary["snapshot_sha256"])
        self.assertEqual(sql.count("INSERT INTO "), 5)
        self.assertIn("START TRANSACTION;", sql)
        self.assertIn("ROLLBACK;", sql)
        self.assertNotIn("COMMIT;", sql)
        self.assertIn("SHA2(COALESCE(src.`ROLS`,''),256)", sql)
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
            self.assertEqual(module.main(["--input", str(source), "--emit-sql", str(sql), "--approve-sha256", sha]), 2)
            self.assertFalse(sql.exists())
            self.assertEqual(module.main(["--input", str(source), "--emit-sql", str(sql), "--approve-sha256", sha, "--approve-function-read"]), 0)
            self.assertTrue(sql.exists())
            self.assertIn("-- MANUAL REVIEW", sql.read_text())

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
            report = Path(d) / "reviewed-report.json"
            self.assertEqual(module.main(base + ["--approve-partial-known", "--report", str(report)]), 0)
            sql = out.read_text()
            self.assertNotIn("SELECT 7, 72", sql)
            self.assertIn("ROLLBACK;", sql)
            approved = json.loads(report.read_text())
            self.assertEqual(approved["pending_meaning_review"], {})
            self.assertEqual(approved["reviewed_permission_meaning"],
                             {"intra_role_permission": "READ_NAVIGATION_EXACT_ROLE_IDS"})
            self.assertTrue(approved["function_read_semantics_approved"])
            self.assertEqual(approved["ambiguous_field_count"], 1)
            # A review acknowledgement does not mutate the unapproved
            # analyzer projection reused by other callers.
            self.assertIn("intra_role_permission", module.analyze(data, allow_partial=True)[0]["pending_meaning_review"])

    def test_apartat_blank_separators_preserve_zero_grants_and_raw_snapshot(self):
        data = fixture()
        data["rols"].append({"ID": 0})
        data["usuaris"][0]["ROLS"] = "0|1|2"
        raw = "0||1|2|"
        data["apartats"][0]["ROLS_VISUALITZAR"] = raw
        before = json.dumps(data, ensure_ascii=False, sort_keys=True, separators=(",", ":"))
        summary, missing, source = module.analyze(data)
        self.assertEqual(summary["normalized_empty_acl_field_count"], 1)
        self.assertTrue(summary["nonempty_string_actor_roles_verified"])
        self.assertEqual(summary["ambiguous_field_count"], 0)
        self.assertIn((0, 3, "READ"), missing["intra_apartat_permission"])
        self.assertEqual(source["apartats"][3]["ROLS_VISUALITZAR"], raw)
        row_sql = module.sql_statement("intra_apartat_permission", (0, 3, "READ"), source)
        self.assertIn(hashlib.sha256(raw.encode()).hexdigest(), row_sql)
        self.assertEqual(json.dumps(data, ensure_ascii=False, sort_keys=True, separators=(",", ":")), before)
        self.assertEqual(summary["snapshot_sha256"], hashlib.sha256(before.encode()).hexdigest())
        self.assertTrue(summary["normalized_empty_acl_fields"][0]["role_zero_preserved"])
        canonical = json.loads(before)
        canonical["apartats"][0]["ROLS_VISUALITZAR"] = "0|1|2"
        self.assertEqual(missing, module.analyze(canonical)[1])

    def test_apartat_normalization_does_not_accept_unknown_roles(self):
        data = fixture()
        data["apartats"][0]["ROLS_VISUALITZAR"] = "1||2|72"
        with self.assertRaises(module.ReviewRequired):
            module.analyze(data)
        summary, missing, _ = module.analyze(data, allow_partial=True)
        self.assertEqual(summary["normalized_empty_acl_field_count"], 1)
        self.assertEqual(summary["ambiguous_field_count"], 1)
        self.assertEqual(summary["ambiguous_field_review"][0]["invalid"], 0)
        self.assertEqual(summary["ambiguous_field_review"][0]["unknown"], 1)
        self.assertNotIn((72, 3, "READ"), missing["intra_apartat_permission"])

    def test_unsafe_actor_lists_block_apartat_normalization(self):
        for raw in (None, "", "1||2", "01|2", "1 |2", "2147483648", 0, ["1"]):
            with self.subTest(raw=raw):
                data = fixture()
                data["usuaris"][0]["ROLS"] = raw
                data["intra_user_role"] = []
                data["apartats"][0]["ROLS_VISUALITZAR"] = "1||2"
                with self.assertRaises(module.ReviewRequired):
                    module.analyze(data)
                if raw is None or isinstance(raw, str):
                    summary, _, _ = module.analyze(data, allow_partial=True)
                    self.assertFalse(summary["nonempty_string_actor_roles_verified"])
                    self.assertEqual(summary["normalized_empty_acl_field_count"], 0)
                    self.assertTrue(any(row["resource"] == "apartats.3.ROLS_VISUALITZAR"
                                        for row in summary["ambiguous_field_review"]))

    def test_noncanonical_nonempty_menu_tokens_are_not_repaired(self):
        for raw in ("1|| 2", "01||2", "1||2e0", "1||-2", "1||2147483648", "||"):
            with self.subTest(raw=raw):
                data = fixture()
                data["apartats"][0]["ROLS_VISUALITZAR"] = raw
                data["intra_apartat_permission"] = []
                with self.assertRaises(module.ReviewRequired):
                    module.analyze(data)
                summary, _, _ = module.analyze(data, allow_partial=True)
                self.assertEqual(summary["normalized_empty_acl_field_count"], 0)
                self.assertGreater(summary["ambiguous_field_count"], 0)

    def test_generic_and_function_parsers_remain_strict(self):
        with self.assertRaises(module.ReviewRequired):
            module.role_tokens("1||2", "generic", {1, 2})
        data = fixture()
        data["funcionalitats"][0]["ROLS"] = "1||2"
        with self.assertRaises(module.ReviewRequired):
            module.analyze(data)
        summary, _, _ = module.analyze(data, allow_partial=True)
        self.assertEqual(summary["normalized_empty_acl_field_count"], 0)
        self.assertEqual(summary["ambiguous_field_count"], 1)

    def test_no_actor_snapshot_does_not_qualify_empty_menu_projection(self):
        data = fixture()
        data["usuaris"] = []
        data["intra_user_role"] = []
        data["apartats"][0]["ROLS_VISUALITZAR"] = "1||2"
        with self.assertRaises(module.ReviewRequired):
            module.analyze(data)

    def test_formatted_apartat_does_not_bypass_function_read_approval(self):
        with tempfile.TemporaryDirectory() as folder:
            data = fixture()
            data["apartats"][0]["ROLS_VISUALITZAR"] = "1||2"
            source = Path(folder) / "source.json"
            out = Path(folder) / "candidate.sql"
            source.write_text(json.dumps(data))
            summary = module.analyze(data)[0]
            self.assertEqual(summary["normalized_empty_acl_field_count"], 1)
            with contextlib.redirect_stderr(io.StringIO()):
                self.assertEqual(module.main(["--input", str(source), "--emit-sql", str(out),
                                              "--approve-sha256", summary["snapshot_sha256"]]), 2)
            self.assertFalse(out.exists())

    def test_cli_normalization_details_stay_in_private_report(self):
        with tempfile.TemporaryDirectory() as folder:
            data = fixture()
            data["apartats"][0]["ROLS_VISUALITZAR"] = "1||2"
            source = Path(folder) / "source.json"
            report = Path(folder) / "report.json"
            source.write_text(json.dumps(data))
            stdout = io.StringIO()
            with contextlib.redirect_stdout(stdout):
                self.assertEqual(module.main(["--input", str(source)]), 0)
            self.assertNotIn("apartats.3", stdout.getvalue())
            self.assertNotIn("normalized_empty_acl_fields", stdout.getvalue())
            self.assertEqual(json.loads(stdout.getvalue())["normalized_empty_acl_field_count"], 1)
            self.assertEqual(module.main(["--input", str(source), "--report", str(report)]), 0)
            self.assertEqual(json.loads(report.read_text())["normalized_empty_acl_fields"][0]["resource"],
                             "apartats.3.ROLS_VISUALITZAR")

    def test_selected_user_and_apartat_scope_never_emits_function_permissions(self):
        with tempfile.TemporaryDirectory() as folder:
            data = fixture()
            data["usuaris"][0]["ROLS"] = "1|2|72"
            data["funcionalitats"][0]["ROLS"] = "2|10"
            source = Path(folder) / "source.json"
            output = Path(folder) / "selected.sql"
            report = Path(folder) / "report.json"
            source.write_text(json.dumps(data))
            original = source.read_bytes()
            preview = module.analyze(data, allow_partial=True)[0]
            args = ["--input", str(source), "--partial-known-only", "--approve-partial-known",
                    "--permission-scope", "user-and-apartat", "--approve-sha256",
                    preview["snapshot_sha256"], "--emit-sql", str(output), "--report", str(report)]
            self.assertEqual(module.main(args), 0)
            summary = json.loads(report.read_text())
            sql = output.read_text()
            self.assertEqual(source.read_bytes(), original)
            self.assertEqual(summary["snapshot_sha256"], preview["snapshot_sha256"])
            self.assertEqual(summary["selected_missing_rows"],
                             {"intra_user_role": 1, "intra_apartat_permission": 3})
            self.assertEqual(summary["deferred_missing_rows"], {"intra_role_permission": 1})
            self.assertEqual(summary["deferred_target_domains"], ["intra_role_permission"])
            self.assertEqual(summary["sql_emitted_target_domains"],
                             ["intra_user_role", "intra_apartat_permission"])
            self.assertFalse(summary["function_read_semantics_approved"])
            self.assertIn("intra_role_permission", summary["pending_meaning_review"])
            self.assertNotIn("reviewed_permission_meaning", summary)
            self.assertEqual(summary["ambiguous_field_count"], 2)
            self.assertEqual(sql.count("INSERT INTO "), 4)
            self.assertNotIn("INSERT INTO `intra_dev`.`intra_role_permission`", sql)
            self.assertNotIn("SELECT 7, 72", sql)
            self.assertNotIn("SELECT 10, 9, 'READ'", sql)
            self.assertIn("functional READ semantics are not approved", sql)
            self.assertIn("selected_missing_rows all ZERO", sql)
            self.assertIn("ROLLBACK;", sql)
            self.assertNotIn("COMMIT;", sql)
            self.assertEqual(output.stat().st_mode & 0o777, 0o600)

    def test_selected_scope_still_requires_matching_snapshot_and_partial_approval(self):
        with tempfile.TemporaryDirectory() as folder:
            data = fixture()
            data["usuaris"][0]["ROLS"] = "1|2|72"
            source = Path(folder) / "source.json"
            source.write_text(json.dumps(data))
            digest = module.analyze(data, allow_partial=True)[0]["snapshot_sha256"]
            attempts = [[], ["--approve-sha256", digest],
                        ["--approve-sha256", "0" * 64, "--approve-partial-known"]]
            for index, flags in enumerate(attempts):
                output = Path(folder) / f"blocked-{index}.sql"
                with contextlib.redirect_stderr(io.StringIO()):
                    result = module.main(["--input", str(source), "--partial-known-only",
                                          "--permission-scope", "user-and-apartat",
                                          "--emit-sql", str(output), *flags])
                self.assertEqual(result, 2)
                self.assertFalse(output.exists())

    def test_deferred_function_domain_is_still_inspected_without_reinterpreting_grants(self):
        with tempfile.TemporaryDirectory() as folder:
            for case in ("unexpected_existing_grant", "ambiguous_function", "empty_function_source"):
                with self.subTest(case=case):
                    data = fixture()
                    if case == "unexpected_existing_grant":
                        data["intra_role_permission"] = [
                            {"ROL_ID": 1, "FUNCIONALITAT_ID": 9, "PERMISSION": "ADMIN"}]
                    elif case == "ambiguous_function":
                        data["funcionalitats"][0]["ROLS"] = "2|10"
                    else:
                        data["funcionalitats"] = []
                    source = Path(folder) / (case + ".json")
                    source.write_text(json.dumps(data))
                    output = Path(folder) / (case + ".sql")
                    # The digest does not waive source or existing-grant checks.
                    canonical = json.dumps(data, ensure_ascii=False, sort_keys=True, separators=(",", ":"))
                    digest = hashlib.sha256(canonical.encode()).hexdigest()
                    with contextlib.redirect_stderr(io.StringIO()):
                        result = module.main(["--input", str(source), "--permission-scope",
                                              "user-and-apartat", "--approve-sha256", digest,
                                              "--emit-sql", str(output)])
                    self.assertEqual(result, 2)
                    self.assertFalse(output.exists())

    def test_function_review_flag_cannot_be_claimed_by_a_scope_that_defers_functions(self):
        with tempfile.TemporaryDirectory() as folder:
            source = Path(folder) / "source.json"
            source.write_text(json.dumps(fixture()))
            output = Path(folder) / "blocked.sql"
            digest = module.analyze(fixture())[0]["snapshot_sha256"]
            with contextlib.redirect_stderr(io.StringIO()):
                result = module.main(["--input", str(source), "--permission-scope", "user-and-apartat",
                                      "--approve-sha256", digest, "--approve-function-read",
                                      "--emit-sql", str(output)])
            self.assertEqual(result, 2)
            self.assertFalse(output.exists())

    def test_default_all_scope_retains_the_function_review_gate(self):
        data = fixture()
        summary, missing, rows = module.analyze(data)
        self.assertEqual(module.generate_sql(missing, rows, summary["snapshot_sha256"]),
                         module.generate_sql(missing, rows, summary["snapshot_sha256"], permission_scope="all"))
        with tempfile.TemporaryDirectory() as folder:
            source = Path(folder) / "source.json"
            source.write_text(json.dumps(data))
            for explicit in ([], ["--permission-scope", "all"]):
                output = Path(folder) / ("explicit.sql" if explicit else "default.sql")
                with contextlib.redirect_stderr(io.StringIO()):
                    result = module.main(["--input", str(source), "--approve-sha256",
                                          summary["snapshot_sha256"], "--emit-sql", str(output), *explicit])
                self.assertEqual(result, 2)
                self.assertFalse(output.exists())
        with self.assertRaises(module.ReviewRequired):
            module.generate_sql(missing, rows, summary["snapshot_sha256"], permission_scope="functions")

    def test_selected_scope_replay_keeps_function_candidates_deferred(self):
        data = fixture()
        _, missing, _ = module.analyze(data)
        for user, role in missing["intra_user_role"]:
            data["intra_user_role"].append({"USUARI_ID": user, "ROL_ID": role})
        for role, apartat, permission in missing["intra_apartat_permission"]:
            data["intra_apartat_permission"].append({"ROL_ID": role, "APARTAT_ID": apartat,
                                                    "PERMISSION": permission})
        summary, remaining, rows = module.analyze(data)
        sql = module.generate_sql(remaining, rows, summary["snapshot_sha256"],
                                  permission_scope="user-and-apartat")
        self.assertEqual(remaining["intra_user_role"], [])
        self.assertEqual(remaining["intra_apartat_permission"], [])
        self.assertEqual(len(remaining["intra_role_permission"]), 1)
        self.assertNotIn("INSERT INTO ", sql)
        self.assertIn("ROLLBACK;", sql)


if __name__ == "__main__":
    unittest.main()
