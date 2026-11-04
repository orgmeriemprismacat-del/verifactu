#!/usr/bin/env python3
"""Boundary tests for UC130's offline review package using synthetic Git repos."""

import hashlib
import json
import os
from pathlib import Path
import subprocess
import tarfile
import tempfile
import unittest


BUILDER = Path(__file__).resolve().parents[1] / "scripts/build-uc130-review-package.py"
WORK = Path("/workspace/work")
MANIFEST = "intranet/config/uc130-deployment-manifest.json"
PREFIX = "UC130-REVIEW-NOT-A-RELEASE/"


class PackageBoundaryTest(unittest.TestCase):
    def setUp(self):
        WORK.mkdir(parents=True, exist_ok=True)
        self.temporary = tempfile.TemporaryDirectory(prefix="uc130-package-test-", dir=WORK)
        self.addCleanup(self.temporary.cleanup)
        self.root = Path(self.temporary.name) / "repository"
        self.root.mkdir()
        self.git("init", "--quiet")
        self.write("intranet/public/js/uc130-groups.js", "'use strict';\n")
        self.write("sif/src/Service/Uc130ReceiptFence.php", "<?php // synthetic fixture\n")
        self.entries = [
            self.entry("intranet/public/js/uc130-groups.js", "public-intranet/public/js/uc130-groups.js", "public-intranet"),
            self.entry("sif/src/Service/Uc130ReceiptFence.php", "private-sif/src/Service/Uc130ReceiptFence.php", "private-sif"),
            self.entry(MANIFEST, "review-config/uc130-deployment-manifest.json", "review-config"),
        ]
        self.manifest = {"schema_version": 1, "status": "REVIEW_ONLY_NOT_DEPLOYMENT",
                         "activation_authorized": False, "entries": self.entries,
                         "dependencies": [{"id": "hosting", "status": "NOT_VERIFIED",
                             "required_for": "activation", "description": "No hosting fixture."}]}
        self.write_manifest()
        self.git("add", ".")
        self.git("-c", "user.name=UC130 fixture", "-c", "user.email=fixture@example.invalid",
                 "commit", "--quiet", "--no-gpg-sign", "-m", "Synthetic fixture")

    @staticmethod
    def entry(source, destination, category):
        return {"source": source, "destination": destination, "category": category,
                "role": "fixture", "owner": "UC130"}

    def git(self, *args):
        return subprocess.run(["git", "-C", str(self.root), *args], check=True,
                              stdout=subprocess.PIPE, stderr=subprocess.PIPE)

    def write(self, relative, content):
        path = self.root / relative
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text(content, encoding="utf-8")

    def write_manifest(self):
        self.write(MANIFEST, json.dumps(self.manifest))

    def run_builder(self, *args):
        environment = dict(os.environ)
        environment["UC130_TEST_SECRET"] = "must-never-appear-in-package-output"
        result = subprocess.run(["python3", str(BUILDER), "--repository", str(self.root), *args],
                                stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True, env=environment)
        self.assertNotIn(environment["UC130_TEST_SECRET"], result.stdout + result.stderr)
        self.assertEqual(result.stderr, "")
        return result, json.loads(result.stdout)

    def expect_failure(self, *args):
        result, plan = self.run_builder(*args)
        self.assertEqual(result.returncode, 1)
        self.assertEqual(plan["status"], "FAIL")
        self.assertFalse(plan["safe_to_deploy"])
        return plan

    def test_default_inventory_does_not_write(self):
        before = sorted(str(path.relative_to(self.root)) for path in self.root.rglob("*"))
        result, plan = self.run_builder()
        self.assertEqual(result.returncode, 0)
        self.assertEqual(plan["mode"], "dry-run")
        self.assertTrue(plan["working_tree_clean"])
        self.assertFalse(plan["safe_to_deploy"])
        self.assertFalse(plan["activation_authorized"])
        self.assertNotIn("archive", plan)
        self.assertEqual(len(plan["entries"]), 3)
        self.assertEqual(before, sorted(str(path.relative_to(self.root)) for path in self.root.rglob("*")))

    def test_dry_run_cannot_refresh_the_git_index(self):
        self.git("config", "diff.autoRefreshIndex", "true")
        source = self.root / "intranet/public/js/uc130-groups.js"
        metadata = source.stat()
        os.utime(source, (metadata.st_atime + 1, metadata.st_mtime + 1))
        index = self.root / ".git/index"
        before = index.read_bytes()
        result, plan = self.run_builder()
        self.assertEqual(result.returncode, 0)
        self.assertTrue(plan["working_tree_clean"])
        self.assertEqual(index.read_bytes(), before)

    def test_dry_run_cannot_execute_git_clean_filters_or_fsmonitor(self):
        marker = Path(self.temporary.name) / "filter-or-fsmonitor-executed"
        hook = Path(self.temporary.name) / "must-not-run.py"
        hook.write_text("from pathlib import Path\nimport sys\nPath(" + repr(str(marker))
                        + ").write_text('executed')\nsys.stdout.buffer.write(sys.stdin.buffer.read())\n")
        self.write(".gitattributes", "*.js filter=uc130fixture\n")
        self.git("config", "filter.uc130fixture.clean", "python3 " + str(hook))
        self.git("config", "core.fsmonitor", "python3 " + str(hook))
        source = self.root / "intranet/public/js/uc130-groups.js"
        metadata = source.stat()
        os.utime(source, (metadata.st_atime + 1, metadata.st_mtime + 1))
        before = (self.root / ".git/index").read_bytes()
        result, plan = self.run_builder()
        self.assertEqual(result.returncode, 0)
        self.assertTrue(plan["working_tree_clean"])
        self.assertFalse(marker.exists())
        self.assertEqual((self.root / ".git/index").read_bytes(), before)

    def test_untracked_file_refused_then_staged_new_file_accepted(self):
        self.write("intranet/uc130-groups.php", "<?php // synthetic fixture\n")
        self.entries.append(self.entry("intranet/uc130-groups.php", "public-intranet/uc130-groups.php", "public-intranet"))
        self.write_manifest()
        self.expect_failure()
        self.git("add", "intranet/uc130-groups.php", MANIFEST)
        result, plan = self.run_builder()
        self.assertEqual(result.returncode, 0)
        self.assertFalse(plan["working_tree_clean"])
        self.assertTrue(plan["entries"][-1]["index_differs_from_head"])

    def test_unmerged_index_source_is_refused(self):
        source = "intranet/public/js/uc130-groups.js"
        object_id = self.git("rev-parse", "HEAD:" + source).stdout.decode().strip()
        records = "0 " + "0" * len(object_id) + "\t" + source + "\n"
        records += "".join(f"100644 {object_id} {stage}\t{source}\n" for stage in (1, 2, 3))
        subprocess.run(["git", "-C", str(self.root), "update-index", "--index-info"],
                       input=records.encode(), check=True, stdout=subprocess.PIPE, stderr=subprocess.PIPE)
        self.expect_failure()

    def test_archive_contains_exact_allowlist_and_verifiable_hashes(self):
        output = Path(self.temporary.name) / "review.tar.gz"
        result, plan = self.run_builder("--archive", str(output))
        self.assertEqual(result.returncode, 0)
        self.assertEqual(plan["archive"]["sha256"], hashlib.sha256(output.read_bytes()).hexdigest())
        with tarfile.open(output, "r:gz") as tar:
            expected = {PREFIX + entry["destination"] for entry in self.entries}
            expected.update({PREFIX + "REVIEW-PLAN.json", PREFIX + "SHA256SUMS"})
            self.assertEqual(set(tar.getnames()), expected)
            for info in tar.getmembers():
                self.assertTrue(info.isfile())
                self.assertEqual(info.mode, 0o644)
            sums = tar.extractfile(PREFIX + "SHA256SUMS").read().decode().splitlines()
            for line in sums:
                digest, name = line.split("  ", 1)
                self.assertEqual(digest, hashlib.sha256(tar.extractfile(PREFIX + name).read()).hexdigest())
            packaged_plan = json.load(tar.extractfile(PREFIX + "REVIEW-PLAN.json"))
            self.assertFalse(packaged_plan["safe_to_deploy"])
            self.assertFalse(packaged_plan["operational_changes"])

    def test_archive_reproducible_for_identical_snapshot(self):
        paths = [Path(self.temporary.name) / name for name in ("first.tar.gz", "second.tar.gz")]
        for output in paths:
            result, _ = self.run_builder("--archive", str(output))
            self.assertEqual(result.returncode, 0)
        self.assertEqual(paths[0].read_bytes(), paths[1].read_bytes())

    def test_modified_tracked_content_is_hashed_and_marked(self):
        content = "console.log('changed synthetic fixture');\n"
        self.write("intranet/public/js/uc130-groups.js", content)
        result, plan = self.run_builder()
        self.assertEqual(result.returncode, 0)
        self.assertTrue(plan["entries"][0]["worktree_differs_from_index"])
        self.assertEqual(plan["entries"][0]["sha256"], hashlib.sha256(content.encode()).hexdigest())
        self.assertFalse(plan["working_tree_clean"])

    def test_traversal_absolute_and_ambiguous_paths_refused(self):
        for field in ("source", "destination"):
            original = self.entries[0][field]
            for value in ("../outside.php", "/tmp/source.php", "intranet//file.php", "intranet/./file.php", "intranet\\file.php"):
                with self.subTest(field=field, value=value):
                    self.entries[0][field] = value
                    self.write_manifest()
                    self.expect_failure()
            self.entries[0][field] = original

    def test_forbidden_sources_cannot_be_reclassified(self):
        for source in ("original/fixture.php", "codi-drive/fixture.php", "intranet/tests/fixture.php",
                       "intranet/prototypes/fixture.php", "intranet/.env", "intranet/credentials.php"):
            with self.subTest(source=source):
                self.write(source, "<?php // fixture\n")
                self.git("add", "--", source)
                self.entries[0]["source"] = source
                self.write_manifest()
                self.expect_failure()

    def test_legacy_browser_assets_cannot_reenter_review_package(self):
        source = "intranet/js/uc130-groups.js"
        self.write(source, "'use strict';\\n")
        self.git("add", "--", source)
        self.entries[0]["source"] = source
        self.write_manifest()
        self.expect_failure()

    def test_private_template_sql_or_cli_tool_cannot_enter_public_zone(self):
        for source in ("intranet/uc130/runtime.example.php", "intranet/uc130/pay-runtime.example.php", "intranet/scripts/check.php",
                       "intranet/database/schema-candidates/schema.sql", "intranet/config/runtime.php"):
            with self.subTest(source=source):
                self.write(source, "<?php // fixture\n")
                self.git("add", "--", source)
                self.entries[0]["source"] = source
                self.write_manifest()
                self.expect_failure()

    def test_only_two_explicit_private_runtime_examples_are_allowed(self):
        for source in ("intranet/uc130/runtime.example.php", "intranet/uc130/pay-runtime.example.php"):
            self.write(source, "<?php // synthetic unconfigured example\n")
            self.git("add", "--", source)
            self.entries.append(self.entry(source, "private-config-example/" + Path(source).name, "private-config-example"))
        self.write_manifest()
        result, plan = self.run_builder()
        self.assertEqual(result.returncode, 0)
        self.assertEqual(len(plan["entries"]), 5)
        source = "intranet/uc130/another-runtime.example.php"
        self.write(source, "<?php // must not be packaged\n")
        self.git("add", "--", source)
        self.entries.append(self.entry(source, "private-config-example/" + Path(source).name, "private-config-example"))
        self.write_manifest()
        self.expect_failure()

    def test_destination_layout_cannot_promote_a_public_source_into_tests_or_config(self):
        for destination in ("public-intranet/tests/fixture.js", "public-intranet/.env",
                            "public-intranet/config.php", "public-intranet/wrong-name.js"):
            with self.subTest(destination=destination):
                self.entries[0]["destination"] = destination
                self.write_manifest()
                self.expect_failure()

    def test_duplicate_source_or_destination_refused(self):
        self.entries.append(dict(self.entries[0]))
        self.write_manifest()
        self.expect_failure()
        self.entries[-1] = dict(self.entries[1], destination=self.entries[0]["destination"], category="public-intranet")
        self.write_manifest()
        self.expect_failure()

    def test_leaf_source_symlink_refused_even_inside_repository(self):
        source = self.root / "intranet/public/js/uc130-groups.js"
        source.unlink()
        source.symlink_to(self.root / "sif/src/Service/Uc130ReceiptFence.php")
        self.expect_failure()

    def test_directory_source_symlink_refused(self):
        source = self.root / "intranet/public/js"
        moved = self.root / "moved-js"
        source.rename(moved)
        source.symlink_to(moved, target_is_directory=True)
        self.expect_failure()

    def test_non_utf8_and_nul_text_refused(self):
        source = self.root / "intranet/public/js/uc130-groups.js"
        for content in (b"\xff\xfe", b"text\x00text"):
            with self.subTest(content=content):
                source.write_bytes(content)
                self.expect_failure()

    def test_archive_outside_work_is_refused(self):
        self.expect_failure("--archive", "/tmp/uc130-must-not-be-created.tar.gz")
        self.assertFalse(Path("/tmp/uc130-must-not-be-created.tar.gz").exists())

    def test_archive_parent_symlink_is_refused(self):
        destination = Path(self.temporary.name) / "symlink-parent"
        destination.symlink_to("/tmp", target_is_directory=True)
        self.expect_failure("--archive", str(destination / "uc130-must-not-be-created.tar.gz"))
        self.assertFalse(Path("/tmp/uc130-must-not-be-created.tar.gz").exists())

    def test_archive_existing_output_is_never_overwritten(self):
        output = Path(self.temporary.name) / "existing.tar.gz"
        output.write_bytes(b"preserve existing artifact")
        self.expect_failure("--archive", str(output))
        self.assertEqual(output.read_bytes(), b"preserve existing artifact")

    def test_invalid_arguments_do_not_echo_values(self):
        plan = self.expect_failure("--unknown", "must-never-appear-in-package-output")
        self.assertEqual(plan["code"], "INVALID_ARGUMENTS")

    def test_activation_authorized_manifest_is_refused(self):
        self.manifest["activation_authorized"] = True
        self.write_manifest()
        self.expect_failure()

    def test_malformed_category_is_reported_without_traceback(self):
        self.entries[0]["category"] = ["public-intranet"]
        self.write_manifest()
        self.expect_failure()


if __name__ == "__main__":
    unittest.main(verbosity=2)
