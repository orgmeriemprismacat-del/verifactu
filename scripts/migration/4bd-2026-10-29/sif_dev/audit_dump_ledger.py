#!/usr/bin/env python3
"""Read-only: compare registered SIF migration hashes to the canonical checkout.

Requires the user's own SIF SQL export or ZIP and the PR #1410 checkout. No DB,
network, migration execution or file mutation except an optional JSON report.
"""
import argparse
import hashlib
import json
import re
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from sif_snapshot import open_sql

HEADER = re.compile(r"^INSERT INTO \x60sif_schema_migration\x60 \((.*?)\) VALUES\s*$")
CREATE = re.compile(r"CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?\x60?([A-Za-z0-9_]+)", re.I)
ALTER = re.compile(r"ALTER\s+TABLE\s+\x60?([A-Za-z0-9_]+)", re.I)
ADDCOL = re.compile(r"ADD\s+(?:COLUMN\s+)?\x60?([A-Za-z0-9_]+)\x60?\s+(?:BIGINT|INT|TINYINT|CHAR|VARCHAR|TEXT|DECIMAL|DATETIME|JSON|LONGTEXT)\b", re.I)


def read_export_details(path):
    ledger, tables, columns, physical = {}, set(), {}, {}
    in_ledger = False
    cols = []
    defining = None
    with open_sql(path) as data:
        for line_text in data:
            line = line_text.rstrip("\r\n")
            if line.startswith("CREATE TABLE \x60"):
                found = re.match(r"CREATE TABLE \x60([^\x60]+)\x60", line)
                if found:
                    defining = found.group(1)
                    tables.add(defining)
                    columns.setdefault(defining, set())
                    physical.setdefault(defining, {"columns": {}})
            if defining is not None:
                cm = re.match(r"^  \x60([^\x60]+)\x60\s+", line)
                if cm:
                    columns[defining].add(cm.group(1))
                    type_match = re.match(r"^  `[^`]+`\s+(char|varchar)\((\d+)\)", line, re.I)
                    if type_match:
                        collation = re.search(r"\bCOLLATE\s+([A-Za-z0-9_]+)", line, re.I)
                        charset = re.search(r"\bCHARACTER\s+SET\s+([A-Za-z0-9_]+)", line, re.I)
                        physical[defining]["columns"][cm.group(1)] = {
                            "type": type_match.group(1).lower(), "length": int(type_match.group(2)),
                            "collation": collation.group(1) if collation else None,
                            "inherits_table_collation": charset is None}

                if line.startswith(") ") and line.endswith(";"):
                    collation = re.search(r"\bCOLLATE\s*=\s*([A-Za-z0-9_]+)", line, re.I)
                    physical[defining]["collation"] = collation.group(1) if collation else None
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
    return ledger, tables, columns, physical


def read_export(path):
    # Preserve the existing three-value API for other offline consumers.
    return read_export_details(path)[:3]


def inherited_foreign_key_collation_issues(sql, physical):
    """Check single-column text FKs added to existing tables before executing DDL.

    Omitted COLLATE is not proof of compatibility: charset/server defaults can
    differ from the referenced UUID. Unknown metadata is REVIEW too; only a
    live canonical guard can resolve it without guessing an effective default.
    """
    issues=[]
    for alter in re.finditer(r"\bALTER\s+TABLE\s+`?([A-Za-z0-9_]+)`?\s+([^;]+);",sql,re.I|re.S):
        table,body=alter.group(1),alter.group(2)
        parent=physical.get(table,{})
        additions={}
        for added in re.finditer(r"\bADD\s+(?:COLUMN\s+)?`?([A-Za-z0-9_]+)`?\s+(CHAR|VARCHAR)\((\d+)\)([^,]*)",body,re.I):
            collation=re.search(r"\bCOLLATE\s+([A-Za-z0-9_]+)",added.group(4),re.I)
            charset=re.search(r"\bCHARACTER\s+SET\s+([A-Za-z0-9_]+)",added.group(4),re.I)
            additions[added.group(1)]={
                "type":added.group(2).lower(),"length":int(added.group(3)),
                "collation":collation.group(1) if collation else
                    (parent.get('collation') if charset is None else None)}
        for fk in re.finditer(r"\bFOREIGN\s+KEY\s*\(\s*`?([A-Za-z0-9_]+)`?\s*\)\s*REFERENCES\s+`?([A-Za-z0-9_]+)`?\s*\(\s*`?([A-Za-z0-9_]+)`?\s*\)",body,re.I):
            column,parent_table,parent_column=fk.groups()
            child=additions.get(column)
            target_table=physical.get(parent_table,{})
            target=target_table.get('columns',{}).get(parent_column)
            if not child:continue
            target_collation=(target or {}).get('collation')
            if target and not target_collation and target.get('inherits_table_collation',True):
                target_collation=target_table.get('collation')
            unknown=[]
            if not child['collation']:unknown.append('ADDED_COLUMN_COLLATION_NOT_EXPLICIT_IN_DUMP')
            if not target:unknown.append('REFERENCED_TEXT_COLUMN_NOT_PROVEN_IN_DUMP')
            elif not target_collation:unknown.append('REFERENCED_COLLATION_NOT_EXPLICIT_IN_DUMP')
            issue={'table':table,'column':column,'column_collation':child['collation'],
                'referenced_table':parent_table,'referenced_column':parent_column,
                'referenced_collation':target_collation}
            if unknown:
                issues.append({'code':'TEXT_FOREIGN_KEY_COLLATION_UNPROVEN',**issue,'review_reasons':unknown})
            elif child['collation']!=target_collation:
                issues.append({'code':'TEXT_FOREIGN_KEY_COLLATION_MISMATCH',**issue})
    return issues


def compare(repo, zip_path):
    ledger, tables, columns, physical = read_export_details(zip_path)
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
        fk_issues=inherited_foreign_key_collation_issues(sql,physical)
        pending.append({
            "name": name,"foreign_key_collation_issues":fk_issues, "existing_create_names": already,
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
        "foreign_key_collation_issue_count":sum(len(row["foreign_key_collation_issues"]) for row in pending),
        "canonical_course_change_event": {"UUID_EVENT", "SOURCE_ENROLLMENT_ID", "STATUS"}.issubset(columns.get("course_change_event", set())),
        "approved_to_apply": False,
        "operation": "OFFLINE_READ_ONLY"
    }


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--checkout", required=True, type=Path)
    parser.add_argument("--sif-dump", "--sif-zip", dest="sif_dump", required=True, type=Path)
    parser.add_argument("--report", required=True, type=Path)
    args = parser.parse_args()
    try:
        result = compare(args.checkout, args.sif_dump)
        args.report.write_text(json.dumps(result, ensure_ascii=False, indent=2) + "\n")
        print(json.dumps({k: result[k] for k in (
            "applied_count", "canonical_count", "pending_count",
            "potential_replay_conflicts_count", "mismatches", "foreign_key_collation_issue_count",
            "canonical_course_change_event")}, ensure_ascii=False))
        return 2 if (result["mismatches"] or result["potential_replay_conflicts_count"]
                     or result["foreign_key_collation_issue_count"]) else 0
    except (OSError, RuntimeError, ValueError) as exc:
        print("NO-GO:", str(exc))
        return 3


if __name__ == "__main__":
    raise SystemExit(main())
