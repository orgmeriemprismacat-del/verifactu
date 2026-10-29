#!/usr/bin/env python3
"""Prepare the FULL 88-file SIF migration phase from canonical repository sources.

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

class Stop(Exception):
    pass

def prepare(checkout, sif_zip, report_path, *, strict_baseline=True):
    baseline = json.loads(EXPECTED_BASELINE.read_text())
    if strict_baseline:
        if not matches_snapshot(sif_zip, baseline["sources"]["sif_dev"]):
            raise Stop("SIF physical SQL dump has changed since the reviewed snapshot")
    report=audit_dump(checkout, sif_zip)
    names=[r["name"] for r in report["pending"]]
    if len(names)!=len(set(names)):
        raise Stop("Duplicate pending migration filenames")
    expected=json.loads((Path(__file__).with_name("migration_ledger_gap_2026_10_28.json")).read_text())
    if strict_baseline and (
      report["applied_count"] != 58 or report["canonical_count"] != 146
      or set(names) != set(expected["pending_unregistered_filenames"])
    ):
        raise Stop("Unexpected migration inventory drift: new review required")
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
                 or corresponding["foreign_key_collation_issues"]),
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
    report_path.parent.mkdir(parents=True, exist_ok=True)
    report_path.write_text(json.dumps(deliverable,ensure_ascii=False,indent=2)+"\n")
    return deliverable

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("--checkout",type=Path,required=True)
    p.add_argument("--sif-dump", "--sif-dump-zip", dest="sif_dump",type=Path,required=True)
    p.add_argument("--out-manifest",type=Path,required=True)
    a=p.parse_args()
    try:
        r=prepare(a.checkout,a.sif_dump,a.out_manifest)
        print(json.dumps({"pending":r["pending_migration_count"],
                          "requires_review":len(r["preexisting_schema_and_destructive_migration_reviews"]),
                          "status":"PREPARED_ONLY_NOT_APPLIED"}))
        return 2 if r["preexisting_schema_and_destructive_migration_reviews"] else 0
    except (Stop,OSError,ValueError,KeyError,RuntimeError) as exc:
        print("NO-GO "+str(exc),file=sys.stderr)
        return 3

if __name__=="__main__":
    raise SystemExit(main())
