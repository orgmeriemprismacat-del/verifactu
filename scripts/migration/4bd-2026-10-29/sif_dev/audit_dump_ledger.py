#!/usr/bin/env python3
"""Read-only: compare registered SIF migration hashes to the canonical checkout.

Requires the user's own SIF SQL export ZIP and the PR #1410 checkout. No DB,
network, migration execution or file mutation except an optional JSON report.
"""
import argparse
import hashlib
import json
import re
import zipfile
from pathlib import Path

HEADER = re.compile(r"^INSERT INTO \x60sif_schema_migration\x60 \((.*?)\) VALUES\s*$")
CREATE = re.compile(r"CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?\x60?([A-Za-z0-9_]+)", re.I)
ALTER = re.compile(r"ALTER\s+TABLE\s+\x60?([A-Za-z0-9_]+)", re.I)
ADDCOL = re.compile(r"ADD\s+(?:COLUMN\s+)?\x60?([A-Za-z0-9_]+)\x60?\s+(?:BIGINT|INT|TINYINT|CHAR|VARCHAR|TEXT|DECIMAL|DATETIME|JSON|LONGTEXT)\b", re.I)


def read_export(path):
    with zipfile.ZipFile(path) as archive:
        names = [name for name in archive.namelist() if name.lower().endswith(".sql")]
        if len(names) != 1:
            raise RuntimeError("Expected one SQL in SIF ZIP")
        ledger, tables, columns = {}, set(), {}
        in_ledger = False
        cols = []
        defining = None
        with archive.open(names[0]) as data:
            for line_bytes in data:
                line = line_bytes.decode("utf-8", "replace").rstrip("\r\n")
                if line.startswith("CREATE TABLE \x60"):
                    found = re.match(r"CREATE TABLE \x60([^\x60]+)\x60", line)
                    if found:
                        defining = found.group(1)
                        tables.add(defining)
                        columns.setdefault(defining, set())
                if defining is not None:
                    cm = re.match(r"^  \x60([^\x60]+)\x60\s+", line)
                    if cm:
                        columns[defining].add(cm.group(1))
                    if line.startswith(") ") and line.endswith(";"):
                        defining = None
                if not in_ledger:
                    head = HEADER.match(line)
                    if head:
                        cols = re.findall(r"\x60([^\x60]+)\x60", head.group(1))
                        in_ledger = True
                    continue
                if line.startswith("(") and line.endswith((",", ";")):
                    vals = re.findall(r"'((?:\\.|[^'\\])*)'", line)
                    if len(vals) >= 2:
                        record = dict(zip(cols, vals))
                        name = record.get("MIGRATION_FILE")
                        digest = record.get("SHA256", "")
                        if not name or "/" in name or "\\" in name or not re.fullmatch(r"[a-f0-9]{64}", digest):
                            raise RuntimeError("Malformed migration identity")
                        if name in ledger:
                            raise RuntimeError("Duplicated migration identity")
                        ledger[name] = digest
                    if line.endswith(";"):
                        in_ledger = False
                elif line.endswith(";"):
                    in_ledger = False
    return ledger, tables, columns


def compare(repo, zip_path):
    ledger, tables, columns = read_export(zip_path)
    sources = sorted((repo / "sif/database/migrations").glob("*.sql"))
    if not sources:
        raise RuntimeError("Canonical migrations directory is empty")
    canon = {p.name: p for p in sources}
    mismatches = []
    for name, digest in ledger.items():
        if name not in canon:
            mismatches.append({"file": name, "status": "NOT_IN_CANONICAL"})
        elif hashlib.sha256(canon[name].read_bytes()).hexdigest() != digest:
            mismatches.append({"file": name, "status": "HASH_CHANGED"})
    pending = []
    for name, source in canon.items():
        if name in ledger:
            continue
        raw_sql = source.read_text(encoding="utf-8")
        # Do not treat comments or explanatory strings as DDL effects.
        sql = re.sub(r"(?m)^\s*--[^\n]*$", "", raw_sql)
        sql = re.sub(r"/\*.*?\*/", "", sql, flags=re.S)
        creates = CREATE.findall(sql)
        alters = ALTER.findall(sql)
        already = [table for table in creates if table in tables]
        missing_alters = [table for table in alters if table not in tables]
        added = []
        for m in re.finditer(r"\bALTER\s+TABLE\s+\x60?([A-Za-z0-9_]+)\x60?\s+([^;]+);", sql, re.I | re.S):
            for column in ADDCOL.findall(m.group(2)):
                if column in columns.get(m.group(1), set()):
                    added.append({"table": m.group(1), "column": column})
        writes=sorted(set(re.findall(r'(?mi)^\s*(?:INSERT\s+(?:IGNORE\s+)?INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+`?([A-Za-z0-9_]+)',sql)))
        pending.append({
            "name": name, "existing_create_names": already,
            "alter_targets_absent": missing_alters,
            "already_present_added_columns": added,
            "data_write_targets":writes,
            "contains_data_writes":bool(writes),
            "contains_drop_or_truncate":bool(re.search(r"(?mi)^\s*(?:DROP|TRUNCATE)\b",sql)),
            "contains_nonadditive_ddl": bool(re.search(r"\b(?:DROP|RENAME|MODIFY|CHANGE)\b", sql, re.I))
        })
    potential = [x for x in pending if
                 x["existing_create_names"] or x["alter_targets_absent"] or x["already_present_added_columns"]]
    return {
        "applied_count": len(ledger), "canonical_count": len(canon),
        "pending_count": len(pending), "mismatches": mismatches,
        "potential_replay_conflicts_count": len(potential),
        "potential_replay_conflicts": potential,
        "pending": pending,
        "canonical_course_change_event": {"UUID_EVENT", "SOURCE_ENROLLMENT_ID", "STATUS"}.issubset(columns.get("course_change_event", set())),
        "approved_to_apply": False,
        "operation": "OFFLINE_READ_ONLY"
    }


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--checkout", required=True, type=Path)
    parser.add_argument("--sif-zip", required=True, type=Path)
    parser.add_argument("--report", required=True, type=Path)
    args = parser.parse_args()
    try:
        result = compare(args.checkout, args.sif_zip)
        args.report.write_text(json.dumps(result, ensure_ascii=False, indent=2) + "\n")
        print(json.dumps({k: result[k] for k in (
            "applied_count", "canonical_count", "pending_count",
            "potential_replay_conflicts_count", "mismatches",
            "canonical_course_change_event")}, ensure_ascii=False))
        return 2 if result["mismatches"] or result["potential_replay_conflicts_count"] else 0
    except (OSError, RuntimeError, ValueError) as exc:
        print("NO-GO:", str(exc))
        return 3


if __name__ == "__main__":
    raise SystemExit(main())
