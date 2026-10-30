#!/usr/bin/env python3
"""Build private INTRA_DEV base-data deltas and delegate the RBAC review.

No SQL is sent to any server. Generated data files MUST stay outside Git.
Input: intranet_prisma export with rows + intra_dev existing export.
Permission candidates are produced only by prepare_intra_rbac_backfill.py from
a fresh export of the actual target after the base data is applied and verified.
"""
from __future__ import annotations
import argparse
import json
import re
import sys
from collections import Counter
from pathlib import Path
import private_io

from generate_private_commercial_delta import (dump_rows, sql_insert, sha256, Stop,
    dump_column_metadata, records_match)

BUSINESS = ("rols", "apartats", "funcionalitats", "codis_errors_intranet",
            "entitats", "entitats_resp", "pendents", "xarxes_dates", "motiu_canvi")
ALL = set(BUSINESS) | {"usuaris", "params"}
EXCLUDED = {"apartats_", "calendari_moduls", "model_calendaris"}
RBAC = {
    "intra_user_role": ("USUARI_ID", "ROL_ID"),
    "intra_apartat_permission": ("ROL_ID", "APARTAT_ID", "PERMISSION"),
    "intra_role_permission": ("ROL_ID", "FUNCIONALITAT_ID", "PERMISSION"),
}
RBAC_REVIEW_GENERATOR = "scripts/migration/prepare_intra_rbac_backfill.py"
RBAC_TARGET_EXPORTER = "scripts/migration/4bd-2026-10-29/export_intra_rbac_snapshot.py"

def sql_value(raw):
    if raw == "NULL":
        return None
    if raw.startswith("'") and raw.endswith("'"):
        # Preserve the SQL text; only scalar_id validates identities here.
        return raw[1:-1]
    return raw

def scalar_id(raw):
    value = sql_value(raw)
    if not isinstance(value, str) or not re.fullmatch(r"0|[1-9][0-9]*", value):
        raise Stop("Expected nonnegative integer source ID")
    return int(value)

def prepare_sources(src, target):
    rows = {table: {} for table in ALL}
    existing = {table: {} for table in ALL}
    for source, mapping in ((src, rows), (target, existing)):
        for table, record in dump_rows(source, ALL):
            if "ID" not in record:
                raise Stop("Missing intra table ID " + table)
            pk = scalar_id(record["ID"])
            if pk in mapping[table]:
                raise Stop("Duplicate intra primary key " + table)
            mapping[table][pk] = record
    return rows, existing

def emit(out, name, statements, commit=False):
    path = out / name
    private_io.write(path,"\n".join([
        "-- PRIVATE GENERATED SQL / no secrets uploaded to GitHub.",
        "-- Review schema, target and complete counts; preview on isolated MySQL 8.",
        "USE `intra_dev`;",
        "SET NAMES utf8mb4;",
        "SET SESSION time_zone='+00:00';",
        "SET SESSION sql_mode='STRICT_ALL_TABLES,NO_AUTO_VALUE_ON_ZERO';",
        "START TRANSACTION;",
        *statements,
        "COMMIT;" if commit else "ROLLBACK;",
        "-- Review before applying to DEV. MySQL DDL is NOT rollbackable.",
    ]) + "\n")
    return path

def build(src_path, dest_path, output, allow_zero_dates=False, *, on_conflict=None):
    private_io.outside(src_path);private_io.outside(dest_path)
    private_io.outside(output)
    if output.exists():raise Stop("PRIVATE_OUTPUT_ALREADY_EXISTS")
    rows, existing = prepare_sources(src_path, dest_path)
    source_metadata=dump_column_metadata(src_path)
    target_metadata=dump_column_metadata(dest_path)
    output=private_io.directory(output)
    core, users, params, review = [], [], [], []
    stats = Counter()
    for table in BUSINESS + ("usuaris", "params"):
        for key, rec in sorted(rows[table].items()):
            # Compare the intended DEV projection, not the production password/config.
            rec=dict(rec)
            if table=='usuaris':rec['PASSWORD']="''"
            if table=='params':rec['VALOR']="''"
            old = existing[table].get(key)
            if old is not None:
                # INTRA retains its existing conservative policy for all other
                # scalar conversions; only the temporal metadata is supplied.
                matching=(not set(rec)-set(old) and records_match(rec,old,list(rec),{},{},
                    source_metadata.get(table,{}),target_metadata.get(table,{}))[0])
                if not matching:
                    stats[table + ":existing_conflict_review"] += 1
                    if on_conflict is not None:
                        on_conflict('intra_dev', table, dict(rec), ['ID'],
                                    'existing_conflict_review')
                else:
                    stats[table + ":already_present"] += 1
                continue
            if table == "usuaris":
                safe = dict(rec)
                # Do NOT copy the reversible legacy password container.
                safe["PASSWORD"] = "''"
                users.append(sql_insert(table, safe, ["ID"]))
                stats["usuaris:inert"] += 1
            elif table == "params":
                safe = dict(rec)
                # All production VALOR/keys/URLs are withheld pending DEV config.
                if "VALOR" not in safe:
                    raise Stop("Missing params.VALOR")
                safe["VALOR"] = "''"
                params.append(sql_insert(table, safe, ["ID"]))
                stats["params:disabled"] += 1
            else:
                if not allow_zero_dates and any("0000-00-00" in x for x in rec.values()):
                    review.append({"table": table, "pk": key, "reason": "ZERO_DATE_REVIEW"})
                    stats[table + ":zero_date_review"] += 1
                    continue
                core.append(sql_insert(table, rec, ["ID"]))
                stats[table + ":missing"] += 1

    emitted_sql_files = []
    emitted_sql_files.append(emit(output, "01_legacy_business_missing.sql", core, commit=False))
    emitted_sql_files.append(emit(output, "02_users_inert.sql", users, commit=False))
    emitted_sql_files.append(emit(output, "03_params_disabled.sql", params, commit=False))
    summary = {
        "mode": "OFFLINE_GENERATED_NOT_EXECUTED",
        "source_sha256": sha256(src_path), "target_sha256": sha256(dest_path),
        # None means "not inspected", never "no anomalies". The old source-side
        # parser and 04_* candidate SQL were superseded by the target-side owner
        # tool, which also checks already-existing grants and permission meaning.
        "review_anomalous_role_fields": None,
        "rbac_handoff": {
            "status": "DELEGATED_TO_CURRENT_TARGET_REVIEW",
            "review_generator": RBAC_REVIEW_GENERATOR,
            "current_target_exporter": RBAC_TARGET_EXPORTER,
            "target_tables": sorted(RBAC),
            "acl_analysis_performed": False,
            "grant_sql_emitted": False,
            "source_original_is_not_grant_authority": True,
            "requires": [
                "base_data_applied_and_verified",
                "fresh_actual_target_snapshot",
                "known_roles_and_existing_grants_review",
                "permission_meaning_review",
                "exact_snapshot_digest_approval",
            ],
            "legacy_candidate_files_policy": "OLD_04_CANDIDATE_SQL_NOT_IN_CURRENT_PACKAGE",
            "authorization_applied": False,
            "ready_for_cutover": False,
        },
        "zero_date_and_other_review": review,
        "counts": dict(stats),
        "source_rows_by_table": {k:len(v) for k,v in sorted(rows.items())},
        "destination_rows_by_table": {k:len(v) for k,v in sorted(existing.items())},
        "excluded_tables": sorted(EXCLUDED),
        "not_backfilled_from_legacy": ["intra_sif_action_journal", "notificacions", "notificacions_usuaris"],
        "sql_files_sha256": {f.relative_to(output).as_posix(): sha256(f)
                              for f in sorted(emitted_sql_files)},
        "perms_not_authoritative_until_cutover": True,
        "original_passwords_written": False,
        "original_params_values_written": False,
        "allowed_to_deploy_without_review": False,
    }
    private_io.write(output / "review_report.json",json.dumps(summary, ensure_ascii=False, indent=2)+"\n")
    return summary

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("--intranet-original", type=Path, required=True)
    p.add_argument("--intra-dev", type=Path, required=True)
    p.add_argument("--out-private", type=Path, required=True)
    p.add_argument("--confirm-private-output", action="store_true")
    p.add_argument("--allow-historical-zero-dates", action="store_true")
    args=p.parse_args()
    if not args.confirm_private_output:
        p.error("Private output requires explicit confirmation")
    if args.out_private.resolve()==private_io.REPO or private_io.REPO in args.out_private.resolve().parents:
        p.error("Never write sensitive SQL under repository checkout")
    manifest = json.loads((Path(__file__).with_name("source_snapshots_2026_10_29.json")).read_text())
    pairs = [("intranet_original", args.intranet_original), ("intra_dev", args.intra_dev)]
    for source_name, source_path in pairs:
        wanted = manifest["sources"][source_name]["sha256"]
        if sha256(source_path) != wanted:
            p.error("Input SHA256 differs from pinned reviewed snapshot: " + source_name)
    try:
        report=build(args.intranet_original, args.intra_dev, args.out_private,
                     args.allow_historical_zero_dates)
        print(json.dumps(report["counts"],ensure_ascii=False))
        return 0
    except (OSError,Stop,ValueError,KeyError) as exc:
        print("NO-GO " + str(exc),file=sys.stderr)
        return 2
if __name__=="__main__":
    raise SystemExit(main())
