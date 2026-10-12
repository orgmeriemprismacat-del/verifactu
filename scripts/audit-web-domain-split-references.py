#!/usr/bin/env python3
"""Read-only code reference inventory for the proposed WEB/gestio/SIF split.

Local use from repository root:
  python3 scripts/audit-web-domain-split-references.py

Outputs a JSON object to stdout without code lines or customer data.
Heuristic grep for STATIC SQL. Dynamic SQL, includes and runtime behavior
require subsequent manual review; zero hits != proof of no use.
"""
import json
from pathlib import Path
import re
import sys

ROOT = Path(__file__).resolve().parents[1]
DIRS = (
    "codi-drive/web-actual",
    "codi-drive/intranet-actual",
    "codi-drive/intranet-alumne-actual",
    "codi-drive/intranet-collaboradors",
    "web",
    "intranet",
    "sif/src",
)
TABLES_TO_AUDIT = (
    "aobservacions", "bestretes", "calendaris", "calendari_moduls",
    "cobraments", "dates_cobraments", "informe_tutor", "intranet",
    "mailing", "mailing_centres", "mailing_trobades", "mesos",
    "revisio_tutor", "suspesos", "factures", "facts_rels", "fact_rels",
)
# SQL command immediately followed by a table name (quoted or unquoted).
LITERAL_SQL = re.compile(
    r"(?i)\b(FROM|JOIN|INTO|UPDATE|TABLE|TRUNCATE)\s+`?([a-z_]+)`?\b"
)
DIRECT_TABLE = re.compile(
    r"(?i)\b(?:FROM|JOIN|INTO|UPDATE|TABLE)\s+`?([a-z_]+)`?\b"
)
SQL_KEYWORD = re.compile(r"(?i)\b(SELECT|INSERT|UPDATE|DELETE|REPLACE|JOIN|FROM)\b")

def main() -> int:
    entries = []
    examined = 0
    unreadable = 0
    for dirname in DIRS:
        directory = ROOT / dirname
        if not directory.is_dir():
            print(f"WARNING: missing source tree {dirname}", file=sys.stderr)
            continue
        for path in sorted(directory.rglob("*")):
            if path.suffix.lower() not in {".php", ".js", ".ts"}:
                continue
            if not path.is_file() or path.stat().st_size > 2_000_000:
                continue
            examined += 1
            try:
                data = path.read_text(encoding="utf-8", errors="replace")
            except OSError:
                unreadable += 1
                continue
            for line_number, line in enumerate(data.splitlines(), 1):
                lower = line.lower()
                named = [
                    table for table in TABLES_TO_AUDIT
                    if re.search(r"(?i)\b" + re.escape(table) + r"\b", lower)
                ]
                if not named:
                    continue
                direct = {m.group(2).lower(): m.group(1).upper()
                          for m in LITERAL_SQL.finditer(line)}
                for table in named:
                    match = direct.get(table)
                    entries.append({
                        "file": str(path.relative_to(ROOT)).replace("\\\\", "/"),
                        "line": line_number,
                        "table": table,
                        "classification": "sql_table_token" if match else
                                          ("sql_related_mention" if SQL_KEYWORD.search(line)
                                           else "mention_only"),
                        "sql_token": match,
                    })
    grouped = {name: {"sql_table_token": 0, "sql_related_mention": 0,
                       "mention_only": 0, "files": []}
               for name in TABLES_TO_AUDIT}
    for row in entries:
        obj = grouped[row["table"]]
        obj[row["classification"]] += 1
        if row["file"] not in obj["files"]:
            obj["files"].append(row["file"])
    for obj in grouped.values():
        obj["files"].sort()
    print(json.dumps({
        "checked_source_files": examined,
        "unreadable_source_files": unreadable,
        "warning": "Audits both retained WEB mailing and excluded legacy tables. Heuristic only; not authorization to delete, import or change DSNs.",
        "tables": grouped,
        "occurrences": entries,
    }, indent=2, ensure_ascii=False))
    return 1 if unreadable else 0

if __name__ == "__main__":
    sys.exit(main())
