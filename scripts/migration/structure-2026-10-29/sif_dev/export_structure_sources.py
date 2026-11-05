#!/usr/bin/env python3
"""Export pinned SIF structure sources for review; never connect or apply SQL.

The manifest covers ALL pending files, including changes that cannot be split
from data/backfill or DROP operations under the current authorization.
"""
from __future__ import annotations

import argparse
import hashlib
import json
from pathlib import Path
import re

HERE = Path(__file__).resolve().parent
REPO = HERE.parents[3]
UUID_MIGRATION = "2026_10_26_000001_scope_usoc_course_change_fund_transfers.sql"
NAME = r"`?([A-Za-z0-9_]+)`?"
DDL_START = re.compile(r"(?mi)^[ \t]*(?:CREATE\s+TABLE\b|ALTER\s+TABLE\b|CREATE\s+(?:UNIQUE\s+)?INDEX\b)")


def sha(data):
    return hashlib.sha256(data).hexdigest()


def code_mask(sql, *, strings=True):
    """Mask comments/quoted contents, preserving every character position."""
    out = list(sql)
    i = 0
    while i < len(sql):
        if sql.startswith("--", i) and (i + 2 == len(sql) or sql[i+2].isspace()):
            end = sql.find("\n", i)
            end = len(sql) if end < 0 else end
        elif sql.startswith("/*", i):
            end = sql.find("*/", i+2)
            if end < 0:
                raise ValueError("Unterminated comment")
            end += 2
        elif sql[i] in "'\"`":
            quote = sql[i]
            start = i
            i += 1
            while i < len(sql):
                if sql[i] == "\\":
                    i += 2
                    continue
                if sql[i] == quote:
                    if i+1 < len(sql) and sql[i+1] == quote:
                        i += 2
                        continue
                    i += 1
                    break
                i += 1
            else:
                raise ValueError("Unterminated quote")
            if strings and quote != "`":
                for j in range(start, i):
                    if sql[j] != "\n":
                        out[j] = " "
            continue
        else:
            i += 1
            continue
        for j in range(i, end):
            if sql[j] != "\n":
                out[j] = " "
        i = end
    return "".join(out)


def ddl_blocks(sql):
    """Only direct table/index DDL; trigger programs stay referenced, unsplit."""
    masked = code_mask(sql)
    blocks = []
    for match in DDL_START.finditer(masked):
        end = masked.find(";", match.start())
        if end < 0:
            raise ValueError("Unterminated direct DDL")
        start = match.start()
        blocks.append({"sql": sql[start:end+1].strip(),
                       "line_start": sql[:start].count("\n")+1,
                       "line_end": sql[:end].count("\n")+1})
    return blocks


def literal_ddl_blocks(sql):
    """Inventory complete literal ALTER statements used by prepared DDL.

    CONCAT fragments are intentionally not promoted to statements. Their
    effective metadata-dependent operation is documented separately.
    """
    blocks=[]
    for match in re.finditer(r"'((?:[^'\\]|\\.|'')*)'", sql):
        literal=match[1].replace("''", "'")
        if re.match(r"^ALTER\s+TABLE\b",literal,re.I) and re.search(r"\bADD\s+CONSTRAINT\b",literal,re.I) and literal.rstrip().endswith(")"):
            blocks.append({"sql":literal.rstrip(";")+";",
                           "line_start":sql[:match.start()].count("\n")+1,
                           "line_end":sql[:match.end()].count("\n")+1})
    return blocks


def describe(block, baseline):
    sql = block["sql"]
    code = code_mask(sql)
    create = re.match(r"CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?"+NAME, code, re.I)
    alter = re.match(r"ALTER\s+TABLE\s+"+NAME, code, re.I)
    index = re.match(r"CREATE\s+(?:UNIQUE\s+)?INDEX\s+"+NAME+r"\s+ON\s+"+NAME, code, re.I)
    table = create[1] if create else alter[1] if alter else index[2] if index else None
    if table is None:
        raise ValueError("Unknown direct DDL")
    columns = []
    if create:
        columns = re.findall(r"(?mi)^\s*`?([A-Za-z0-9_]+)`?\s+(?:BIGINT|INT|INTEGER|SMALLINT|MEDIUMINT|TINYINT|CHAR|VARCHAR|DECIMAL|DATE|DATETIME|TIMESTAMP|JSON|TEXT|MEDIUMTEXT|LONGTEXT|FLOAT|DOUBLE|BINARY|VARBINARY|ENUM)\b", code)
    else:
        columns = re.findall(r"\b(?:ADD|MODIFY)\s+(?:COLUMN\s+)?`?([A-Za-z0-9_]+)`?\s+(?:BIGINT|INT|INTEGER|SMALLINT|MEDIUMINT|TINYINT|CHAR|VARCHAR|DECIMAL|DATE|DATETIME|TIMESTAMP|JSON|TEXT|MEDIUMTEXT|LONGTEXT|FLOAT|DOUBLE|BINARY|VARBINARY|ENUM)\b", code, re.I)
    existing = baseline["tables"].get(table)
    return {"kind": "CREATE_TABLE" if create else "ALTER_TABLE" if alter else "CREATE_INDEX",
            "table": table, "table_in_snapshot": existing is not None,
            "declared_columns": columns,
            "declared_columns_absent_in_snapshot": [c for c in columns if not existing or c not in existing["columns"]],
            "named_constraints": re.findall(r"\bCONSTRAINT\s+"+NAME, code, re.I),
            "named_indexes": ([index[1]] if index else [])+re.findall(r"\b(?:UNIQUE\s+)?(?:KEY|INDEX)\s+"+NAME+r"\s*\(", code, re.I),
            "has_primary_key": bool(re.search(r"\bPRIMARY\s+KEY\b", code, re.I)),
            "references": re.findall(r"\bREFERENCES\s+"+NAME, code, re.I),
            "contains_drop": bool(re.search(r"\bDROP\b", code, re.I)),
            "contains_modify": bool(re.search(r"\b(?:MODIFY|CHANGE)\b", code, re.I)),
            "source_lines": [block["line_start"], block["line_end"]],
            "statement_sha256": sha(sql.encode())}


def export(repo=REPO):
    baseline_plan = json.loads((HERE/"pending_baseline.json").read_text())
    snapshot = json.loads((HERE/"snapshot_structure.json").read_text())
    if snapshot["source_sha256"] != baseline_plan["source_sif_sha256"]:
        raise ValueError("Snapshot baseline SHA differs")
    generated = {}
    entries = []
    for record in baseline_plan["files"]:
        path = repo/record["canonical_path"]
        raw = path.read_bytes()
        if sha(raw) != record["sha256"]:
            raise ValueError("Canonical source changed: "+record["migration_file"])
        sql = raw.decode("utf8")
        pure_lab = not record["requires_review"] or record["migration_file"] == UUID_MIGRATION
        group = "59_additive_sources" if pure_lab else "29_review_fragments"
        reasons = []
        if record["prohibited_in_current_task"]:
            reasons.append("CANONICAL_FILE_CONTAINS_DATA_WRITES_OR_DROP")
        if record["existing_create_names"]:
            reasons.append("PREEXISTING_TABLES_REQUIRE_PHYSICAL_CONTRACT")
        if record["already_present_added_columns"]:
            reasons.append("COLUMNS_ALREADY_EXIST_REQUIRE_PHYSICAL_CONTRACT")
        if record["missing_alter_targets"]:
            reasons.append("ALTER_PREREQUISITES_REQUIRE_ORDER_AND_CONTRACT_REVIEW")
        if record["foreign_key_collation_issues"]:
            reasons.append("UUID_COLLATION_REQUIRES_CANONICAL_GUARD")
        if record["requires_review"] and not reasons:
            reasons.append("NONADDITIVE_OR_DYNAMIC_DDL_REQUIRES_REVIEW")
        blocks = ddl_blocks(sql)
        objects = [describe(block, snapshot) for block in blocks]
        dynamic_objects = [describe(block,snapshot) for block in literal_ddl_blocks(sql)]
        safe_blocks = [block for block, obj in zip(blocks, objects) if not obj["contains_drop"]]
        code = code_mask(sql)
        if pure_lab:
            # SET/PREPARE must be inspected too: no hidden write/drop string is
            # allowed in exported additive source, even if never executed here.
            without_comments = code_mask(sql, strings=False)
            if re.search(r"(?mi)^\s*(?:DROP|TRUNCATE|INSERT\s+INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\b", code) or re.search(r"['\"]\s*(?:DROP|TRUNCATE|INSERT\s+INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\b", without_comments, re.I):
                raise ValueError("Unexpected write/drop in additive file")
            body = sql
        else:
            # Never turn a DROP+ADD replacement into an ADD-only operation.
            # The entire mixed ALTER remains only a referenced review item.
            body = "\n\n".join("-- Canonical source lines %d-%d\n%s" %
                                  (b["line_start"], b["line_end"], b["sql"]) for b in safe_blocks)
        relative = None
        if body.strip():
            relative = f"{group}/{record['step']:03d}_{record['migration_file']}"
            header = ("-- SOURCE ONLY: structure review, NOT an execution entrypoint.\n"
                      "-- Do not import this file into a database or mark its ledger manually.\n"
                      "-- Canonical runner integration and file-level preflight remain required.\n"
                      f"-- Canonical source: {record['canonical_path']}\n"
                      f"-- Canonical SHA256: {record['sha256']}\n"
                      f"-- Review group: {group}\n\n")
            generated[relative] = header+body.rstrip()+"\n"
        entry = {**record,
                 "classification": "ADDITIVE_EMPTY_LAB_REHEARSED_SOURCE_ONLY" if pure_lab else "CANONICAL_FILE_REVIEW_REQUIRED",
                 "application_allowed": False,
                 "exported_sql": relative,
                 "review_reasons": reasons,
                 "direct_structure_objects": objects,
                 "literal_prepared_structure_objects": dynamic_objects,
                 "metadata_dependent_structure_change": (
                     {"table":"commercial_operation_party", "column":"NIF_CIF",
                      "operation":"WIDEN_VARCHAR_TO_AT_LEAST_30_PRESERVE_EXISTING_METADATA",
                      "canonical_guard":"source SQL preflight checks engine/type/nullability/charset/collation/default/comment/extra/sql_mode"}
                     if record["migration_file"]=="2026_10_26_000002_uc087_academic_participant_capacity.sql" else None),
                 "trigger_definitions_referenced_only": re.findall(r"\bCREATE\s+TRIGGER\s+"+NAME, code, re.I),
                 "drop_operations_omitted": len(re.findall(r"\bDROP\s+(?:CHECK|TRIGGER|TABLE|INDEX)\b", code, re.I)),
                 "dynamic_ddl_requires_canonical_source_review": bool(re.search(r"\bPREPARE\b", code, re.I)),
                 "exported_sql_sha256": sha(generated[relative].encode()) if relative else None}
        entries.append(entry)
    if len(entries) != 88 or sum(e["classification"].startswith("ADDITIVE") for e in entries) != 59:
        raise ValueError("Reviewed 88/59 baseline changed")
    manifest = {"format": "PRISMA_SIF_STRUCTURE_REVIEW_V1", "application_allowed": False,
                "source_snapshot_sha256": snapshot["source_sha256"],
                "source_table_count": snapshot["table_count"],
                "source_ledger_count": baseline_plan["source_applied_count"],
                "pending_canonical_files": len(entries), "additive_lab_rehearsed_files": 59,
                "canonical_review_files": 29,
                "exported_additive_source_files":sum(e["exported_sql"] is not None and e["classification"].startswith("ADDITIVE") for e in entries),
                "exported_review_fragment_files":sum(e["exported_sql"] is not None and not e["classification"].startswith("ADDITIVE") for e in entries),
                "review_files_without_separable_export":sum(e["exported_sql"] is None for e in entries),
                "execution_gate": "NO_CANONICAL_STRUCTURAL_SUBSET_WITHOUT_SEEDS; DO_NOT_EXECUTE_MIGRATE_OR_EXPORTED_SQL",
                "files": entries}
    generated["structure_manifest.json"] = json.dumps(manifest, ensure_ascii=False, indent=2)+"\n"
    lines = ["# SIF: canvis estructurals pendents del dump", "",
             "88 fitxers canònics pendents: 59 amb assaig additiu en un esquema buit de laboratori; 29 amb revisió separada. Tot aquest paquet és SOURCE ONLY. Cap fitxer s'ha d'importar directament.", "",
             "Els objectes següents provenen de tot el SQL pendent, inclosos els fitxers mixtos. `Absent al dump` no significa que continuï absent després de migracions anteriors de la mateixa sèrie. La presència d'una columna tampoc acredita tipus, índexs, FK o CHECK correctes.", "",
             "| Pas | Fitxer | Grup | Taules definides o alterades | Columnes declarades absents al dump |", "| --- | --- | --- | --- | --- |"]
    for e in entries:
        objs=e["direct_structure_objects"]+e["literal_prepared_structure_objects"]
        tables=", ".join(sorted({x["table"] for x in objs})) or "triggers / SQL dinàmic: veure font"
        if e["metadata_dependent_structure_change"]:
            tables=e["metadata_dependent_structure_change"]["table"]
        columns="; ".join(x["table"]+": "+", ".join(x["declared_columns_absent_in_snapshot"]) for x in objs if x["declared_columns_absent_in_snapshot"]) or "—"
        if e["metadata_dependent_structure_change"]:
            columns="NIF_CIF: ampliar VARCHAR fins a mínim30 preservant metadades"
        lines.append(f"| {e['step']} | `{e['migration_file']}` | {'59 additius' if e['classification'].startswith('ADDITIVE') else '29 revisió'} | {tables} | {columns} |")
    lines += ["", "## Els 29 fitxers amb revisió separada", ""]
    for e in entries:
        if e["classification"].startswith("ADDITIVE"):
            continue
        lines += ["### "+e["migration_file"], "", "Font: `"+e["canonical_path"]+"`; SHA256 `"+e["sha256"]+"`.", "",
                  "Motiu: "+", ".join(e["review_reasons"])+".", ""]
        for obj in e["direct_structure_objects"]:
            lines.append("- `"+obj["table"]+"`: "+obj["kind"]+"; columnes declarades "+(", ".join(obj["declared_columns"]) or "cap")+"; restriccions "+(", ".join(obj["named_constraints"]) or "cap")+"; índexs "+(", ".join(obj["named_indexes"]) or "cap")+(". ALTER amb DROP exclòs íntegrament del SQL exportat." if obj["contains_drop"] else "."))
        if e["trigger_definitions_referenced_only"]:
            lines.append("- Triggers només referenciats: "+", ".join(e["trigger_definitions_referenced_only"])+".")
        if e["dynamic_ddl_requires_canonical_source_review"]:
            lines.append("- SQL dinàmic: revisar la font canònica completa; no inferir-ne el resultat amb regex.")
        if e["metadata_dependent_structure_change"]:
            lines.append("- `commercial_operation_party.NIF_CIF`: ampliar a VARCHAR mínim30, conservar amplades superiors, charset/collation, nul·labilitat, default i comentari. El SQL canònic exigeix metadades compatibles abans de PREPARE.")
        lines += ["", "Fragment SQL exportat: "+("`"+e["exported_sql"]+"` (SOURCE ONLY)." if e["exported_sql"] else "cap; el canvi no es pot separar del programa/DDL bloquejat."), ""]
    generated["STRUCTURE.md"] = "\n".join(lines).rstrip()+"\n"
    return generated


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("--check",action="store_true")
    args=p.parse_args()
    expected=export()
    problems=[]
    for relative, content in expected.items():
        path=HERE/relative
        if args.check:
            if not path.is_file() or path.read_text()!=content:
                problems.append(relative)
        else:
            path.parent.mkdir(parents=True,exist_ok=True)
            path.write_text(content)
    actual={str(p.relative_to(HERE)) for folder in ("59_additive_sources","29_review_fragments") for p in (HERE/folder).glob("*.sql")}
    extra=actual-set(expected)
    if problems or extra:
        raise SystemExit("NO-GO exports missing, changed or stale: "+", ".join(sorted(set(problems)|extra)))
    print(json.dumps({"operation":"OFFLINE_SOURCE_CHECK" if args.check else "OFFLINE_SOURCE_EXPORT", "canonical_files":88, "additive_lab_rehearsed":59,"review_files":29,"exported_files":len(expected),"application_allowed":False}))


if __name__=="__main__":
    main()
