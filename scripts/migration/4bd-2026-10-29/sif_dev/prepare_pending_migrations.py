#!/usr/bin/env python3
"""Prepare the reviewed SIF migration phase from canonical repository sources.

The original snapshot has 58 registered / 88 pending sources. Reviewed
extensions form one ordered, content-pinned append. A later extension cannot
be selected without its predecessor; other inventory changes require review.

No database connectivity, no DDL execution, no ledger writes, no fiscal data.
The existing MigrationRunner and canonical SQL under sif/database/migrations
remain the ONLY execution implementation. This command is a planning gate.
"""
from __future__ import annotations

import argparse
import hashlib
import json
import sys
from pathlib import Path

from audit_dump_ledger import compare as audit_dump
from sif_snapshot import matches_snapshot, sha256

EXPECTED_BASELINE = Path(__file__).resolve().parents[1] / "source_snapshots_2026_10_29.json"

# The source snapshot/ledger and the original 146 SQL are not rewritten when
# adding ordinary, versioned repairs. This is an inventory pin,
# never permission to execute a migration or substitute a recorded SHA.
REVIEWED_EXTENSIONS = {
    "2026_10_30_000001_widen_uc090_reviewer_action_code.sql":
        "e40fe65af1e689937f9ccf2dd93c77e8c92b82680276163fe5b6937564de7089",
    "2026_10_30_000002_reconcile_registered_baseline_checks.sql":
        "56b70f3d9160944dfb18a65951ea32d6ffb3308057ce27a2f6d5f3a35e356987",
}
BASELINE_CHECK_EXTENSION = "2026_10_30_000002_reconcile_registered_baseline_checks.sql"
COEXISTENCE_HOLD_EXTENSION = "2026_11_04_000001_add_historical_invoice_coexistence_hold.sql"
C43_REVIEWED_EXTENSIONS = {
    **REVIEWED_EXTENSIONS,
    COEXISTENCE_HOLD_EXTENSION:
        "ff53933b62e3653a448c343c985d1acd9fdb19b1e0e49020f3d20df5c427890c",
}
C43_REVIEW_PROFILE = "current91-c43"

class Stop(Exception):
    pass

def validate_reviewed_inventory(checkout, report, original_pending, *, review_profile="current90"):
    """Retain the snapshot gate while admitting a closed append-only prefix.

    Original146 and the prior exact147 extension remain reproducible. No
    caller-supplied allowlist, source count adjustment, ledger edit or generic
    future migration is accepted. Extension90 depends on extension89.
    """
    if review_profile not in ("current90", C43_REVIEW_PROFILE):
        raise Stop("Unknown reviewed migration inventory profile")
    extensions = C43_REVIEWED_EXTENSIONS if review_profile == C43_REVIEW_PROFILE else REVIEWED_EXTENSIONS
    names = {record["name"] for record in report["pending"]}
    original = set(original_pending)
    appended = names - original
    if (report["applied_count"] != 58
        or len(original_pending) != 88 or len(original) != 88
        or len(report["pending"]) != len(names)
        or not original.issubset(names)
        or appended != set(list(extensions)[:len(appended)])
        or (review_profile == C43_REVIEW_PROFILE and appended != set(extensions))
        or report["canonical_count"] != 146 + len(appended)):
        raise Stop("Unexpected migration inventory drift: new review required")
    source_dir = Path(checkout) / "sif/database/migrations"
    for name in appended:
        path = source_dir / name
        if path.is_symlink() or not path.is_file() or sha256(path) != extensions[name]:
            raise Stop("Reviewed migration extension SHA256 drift: " + name)

def prepare(checkout, sif_zip, report_path, *, strict_baseline=True, review_profile="current90"):
    if review_profile not in ("current90", C43_REVIEW_PROFILE):
        raise Stop("Unknown reviewed migration inventory profile")
    baseline = json.loads(EXPECTED_BASELINE.read_text())
    if strict_baseline:
        if not matches_snapshot(sif_zip, baseline["sources"]["sif_dev"]):
            raise Stop("SIF physical SQL dump has changed since the reviewed snapshot")
    report=audit_dump(checkout, sif_zip)
    names=[r["name"] for r in report["pending"]]
    if len(names)!=len(set(names)):
        raise Stop("Duplicate pending migration filenames")
    expected=json.loads((Path(__file__).with_name("migration_ledger_gap_2026_10_28.json")).read_text())
    if strict_baseline:
        validate_reviewed_inventory(checkout, report, expected["pending_unregistered_filenames"],
                                    review_profile=review_profile)
    source_dir=checkout/"sif/database/migrations"
    if not report["canonical_course_change_event"]:
        raise Stop("Canonical course_change_event schema is absent/unknown")
    if report["mismatches"]:
        raise Stop("Applied migration SHA256 differs from canonical source")
    ordered=sorted(names)
    manifest=[]
    for i,name in enumerate(ordered,1):
        path=source_dir/name
        if not path.is_file():
            raise Stop("Missing canonical source " + name)
        corresponding=next(x for x in report["pending"] if x["name"]==name)
        with path.open("rb") as f:
            digest=hashlib.sha256(f.read()).hexdigest()
        manifest.append({
            "step": i, "migration_file": name,
            "canonical_path": "sif/database/migrations/"+name,
            "sha256": digest,
            "existing_create_names": corresponding["existing_create_names"],
            "already_present_added_columns": corresponding["already_present_added_columns"],
            "missing_alter_targets": corresponding["alter_targets_absent"],
            "data_write_targets":corresponding["data_write_targets"],
            "foreign_key_collation_issues":corresponding["foreign_key_collation_issues"],
            "prohibited_in_current_task":bool(corresponding["contains_drop_or_truncate"] or corresponding["contains_data_writes"]),
            "requires_review": bool(corresponding["existing_create_names"]
                 or corresponding["already_present_added_columns"]
                 or corresponding["alter_targets_absent"]
                 or corresponding["contains_nonadditive_ddl"] or corresponding["contains_data_writes"]
                 or corresponding["foreign_key_collation_issues"]
                 or name in (BASELINE_CHECK_EXTENSION, COEXISTENCE_HOLD_EXTENSION)),
        })
    blocked=[x["migration_file"] for x in manifest if x["requires_review"]]
    deliverable={
        "release":"4bd-2026-10-29",
        "source_sif_sha256":sha256(sif_zip),
        "source_applied_count":report["applied_count"],
        "pending_migration_count":len(manifest),
        "canonical_files_sha_verified":not report["mismatches"],
        "preexisting_schema_and_destructive_migration_reviews":blocked,
        "prohibited_in_current_task":[x["migration_file"] for x in manifest if x["prohibited_in_current_task"]],
        "canonical_runner":"sif/src/Database/MigrationRunner.php",
        "required_db":"sif_dev",
        "application_allowed":False,
        "requires_mysql8_clone_before_execution":True,
        "files":manifest,
    }
    if review_profile == C43_REVIEW_PROFILE:
        deliverable["review_profile"] = C43_REVIEW_PROFILE
    report_path.parent.mkdir(parents=True, exist_ok=True)
    report_path.write_text(json.dumps(deliverable,ensure_ascii=False,indent=2)+"\n")
    return deliverable

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("--checkout",type=Path,required=True)
    p.add_argument("--sif-dump", "--sif-dump-zip", dest="sif_dump",type=Path,required=True)
    p.add_argument("--out-manifest",type=Path,required=True)
    p.add_argument("--review-profile", choices=("current90", C43_REVIEW_PROFILE), default="current90",
                   help="C43 explicitly admits only the exact149-source ordered append; no execution authority.")
    a=p.parse_args()
    try:
        r=prepare(a.checkout,a.sif_dump,a.out_manifest,review_profile=a.review_profile)
        print(json.dumps({"pending":r["pending_migration_count"],
                          "requires_review":len(r["preexisting_schema_and_destructive_migration_reviews"]),
                          "status":"PREPARED_ONLY_NOT_APPLIED"}))
        return 2 if r["preexisting_schema_and_destructive_migration_reviews"] else 0
    except (Stop,OSError,ValueError,KeyError,RuntimeError) as exc:
        print("NO-GO "+str(exc),file=sys.stderr)
        return 3

if __name__=="__main__":
    raise SystemExit(main())
