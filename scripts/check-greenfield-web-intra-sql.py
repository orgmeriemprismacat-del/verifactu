#!/usr/bin/env python3
"""Static guard for PrisMa schema-next after MySQL #1253.

Usage: python3 scripts/check-greenfield-web-intra-sql.py
Never opens a database, never executes SQL, no external Python packages.
"""
from pathlib import Path
import re
import sys

ROOT = Path(__file__).resolve().parents[1]
SCHEMAS = {
    "web/database/schema-next/web_dev_greenfield_2026-10-10.sql":
        ("web_dev", 81, {"calendari_moduls"}),
    "web/database/schema-next/web_pre_greenfield_2026-10-10.sql":
        ("web_pre", 81, {"calendari_moduls"}),
    "intranet/database/schema-next/intra_dev_greenfield_2026-10-10.sql":
        ("intra_dev", 15, {"apartats_", "calendari_moduls", "model_calendaris"}),
    "intranet/database/schema-next/intra_pre_greenfield_2026-10-10.sql":
        ("intra_pre", 15, {"apartats_", "calendari_moduls", "model_calendaris"}),
}


def inspect(path: str, target: str, count: int, excluded: set[str]) -> list[str]:
    sql = (ROOT / path).read_text(encoding="utf-8")
    errors = []
    create_names = re.findall(r"(?m)^CREATE TABLE `([^`]+)`", sql)
    uses = re.findall(r"(?m)^USE `([^`]+)`;", sql)
    if uses != [target]:
        errors.append(f"USE {uses} != {[target]}")
    if len(create_names) != count or len(set(create_names)) != count:
        errors.append(f"table count/uniqueness {len(create_names)} != {count}")
    if target.startswith("intra_"):
        required = {"motiu_canvi", "intra_user_role", "intra_role_permission",
                    "intra_apartat_permission", "intra_sif_action_journal"}
        if not required.issubset(create_names):
            errors.append(f"missing mandatory INTRA tables {sorted(required - set(create_names))}")
        trace = {"SIF_UUID_EVENT", "ID_INSC_DESTI", "ACTOR_ID",
                 "CORRELATION_ID", "REASON_CODE", "OCCURRED_AT",
                 "uq_motiu_canvi_sif_event"}
        if any(term not in sql for term in trace):
            errors.append("course-change reason traceability is incomplete")
        if len(re.findall(r"\\bFOREIGN KEY \\(", sql)) != 7:
            errors.append("expected 7 intranet foreign keys")
    if excluded.intersection(create_names):
        errors.append(f"obsolete CREATE {sorted(excluded.intersection(create_names))}")
    for table in excluded:
        if re.search(rf"(?m)^ALTER TABLE `{re.escape(table)}`", sql):
            errors.append(f"obsolete ALTER TABLE {table}")
    for m in re.finditer(
        r"\bENGINE=(\w+)\s+DEFAULT CHARSET=(\w+)\s+COLLATE=(\w+)",
        sql, flags=re.I
    ):
        engine, charset, collation = m.groups()
        if engine.lower() != "innodb":
            errors.append(f"legacy engine {engine}")
        if charset.lower() != "utf8mb4" or not collation.lower().startswith("utf8mb4_"):
            errors.append(f"charset/collation conflict {charset}/{collation}")
    engine_count = len(re.findall(r"\bENGINE=InnoDB\b", sql))
    if engine_count != count:
        errors.append(f"engine declarations {engine_count} != {count}")
    if re.search(r"\bCOLLATE(?:\s+|=)(?:latin1|utf8mb3)_", sql, re.I):
        errors.append("legacy column/table collation")
    if re.search(r"\bCHARACTER SET (?:latin1|utf8mb3)\b", sql, re.I):
        errors.append("legacy CHARACTER SET")
    if re.search(r"(?im)^\s*(?:DROP|INSERT|UPDATE|DELETE|TRUNCATE|GRANT|CREATE DATABASE)\b", sql):
        errors.append("unexpected destructive/production DDL or DML")
    return errors


def main() -> int:
    all_ok = True
    for p, (database, count, excluded) in SCHEMAS.items():
        errors = inspect(p, database, count, excluded)
        print(f"{'PASS' if not errors else 'FAIL'} {p}: {count} expected tables")
        for error in errors:
            print(f"  - {error}")
        all_ok &= not errors
    print("NOTE: static check only. Real MySQL/phpMyAdmin import remains unverified.")
    return 0 if all_ok else 1


if __name__ == "__main__":
    sys.exit(main())
