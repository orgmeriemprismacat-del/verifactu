#!/usr/bin/env python3
"""Preview and emit reviewed *missing-only* INTRA-DEV RBAC rows; never connect to MySQL.

Input comes from the read-only, PRIVATE SQL snapshot query shipped with this tool.
No source data is versioned. By default outputs an aggregate report only.
"""
from __future__ import annotations

import argparse
import hashlib
import json
import re
import sys
from pathlib import Path

# Reuse the migration package's private-artifact policy. These snapshots and
# permission candidates contain person-linked technical identifiers.
sys.path.insert(0, str(Path(__file__).with_name('4bd-2026-10-29')))
import private_io

SOURCE_NAMES = ("rols", "usuaris", "apartats", "funcionalitats")
TARGET_NAMES = ("intra_user_role", "intra_apartat_permission", "intra_role_permission")
PERMISSION_SCOPES = {
    "all": TARGET_NAMES,
    "user-and-apartat": TARGET_NAMES[:2],
}
APARTAT_FIELDS = {
    "ROLS_VISUALITZAR": "READ",
    "ROLS_EDITAR": "WRITE",
    "ROLS_ENVIAR_MSG": "SEND_MESSAGE",
}
VALID_PERMISSIONS = {"READ", "WRITE", "SEND_MESSAGE", "APPROVE", "ADMIN"}
MAX_ID = 2147483647


class ReviewRequired(Exception):
    """Fail closed rather than silently granting/rewriting privileges."""


def row_id(value, where):
    if isinstance(value, bool) or not isinstance(value, int) or value < 0 or value > MAX_ID:
        raise ReviewRequired(f"{where}: invalid signed INT identity")
    return value


def role_tokens(raw, where, known, allow_partial=False, review=None):
    if raw is None or raw == "":
        return []
    if not isinstance(raw, str):
        raise ReviewRequired(f"{where}: role list is not text")
    found = set()
    invalid = 0
    unknown = 0
    repeated = 0
    for token in raw.split("|"):
        # Preserve exact integer tokens and reject any role absent from the
        # actual role catalog. A partial preview may keep *known* roles while
        # excluding the ambiguous members, but never grants unknown roles.
        if not re.fullmatch(r"0|[1-9][0-9]{0,9}", token, re.ASCII):
            invalid += 1
            continue
        role_id = int(token)
        if role_id > MAX_ID or role_id not in known:
            unknown += 1
            continue
        if role_id in found:
            repeated += 1
        found.add(role_id)
    if invalid or unknown or repeated:
        if not allow_partial:
            raise ReviewRequired(f"{where}: ambiguous legacy role tokens")
        if review is not None:
            review.append({
                "resource": where, "invalid": invalid,
                "unknown": unknown, "repeated": repeated,
                "known_kept": len(found), "state": "REVIEW_REMAINING",
            })
    return sorted(found)


def actor_role_lists_are_canonical(users):
    """Qualify the string-actor invariant before dropping blank menu tokens.

    Usuari.setRols/replaceRols consume nonempty decimal-string tokens. The
    native C39 comparison verified that '' matches none of these actors,
    including '0'. Do not extend that proof to an empty, malformed or
    differently typed actor list, or to a snapshot without actors.
    """
    has_actor = False
    for record in users:
        has_actor = True
        raw = record.get("ROLS")
        if not isinstance(raw, str) or not raw:
            return False
        for token in raw.split("|"):
            if not re.fullmatch(r"0|[1-9][0-9]{0,9}", token, re.ASCII) or int(token) > MAX_ID:
                return False
    return has_actor


def apartat_role_projection(raw, where, actors_verified, normalized):
    """Remove only zero-length separators, leaving the source string intact.

    This is scoped to apartats by its caller. Unknown and repeated numeric
    roles still reach the original strict parser; whitespace and other
    noncanonical nonempty tokens are never repaired by this projection.
    """
    if not actors_verified or not isinstance(raw, str) or not raw:
        return raw
    tokens = raw.split("|")
    if "" not in tokens:
        return raw
    kept = [token for token in tokens if token != ""]
    if not kept or any(not re.fullmatch(r"0|[1-9][0-9]{0,9}", token, re.ASCII)
                       or int(token) > MAX_ID for token in kept):
        return raw
    normalized.append({
        "resource": where, "empty_tokens_removed": len(tokens) - len(kept),
        "state": "REPRESENTATION_EQUIVALENT_RAW_SOURCE_PRESERVED",
        "actor_roles_verified_as_nonempty_strings": True,
        "role_zero_preserved": True,
    })
    return "|".join(kept)


def load_snapshot(filename):
    data = json.loads(private_io.outside(Path(filename)).read_text(encoding="utf-8"))
    if not isinstance(data, dict):
        raise ReviewRequired("Snapshot must be a JSON object")
    if data.get("schema") != "intra_dev":
        raise ReviewRequired("Source must explicitly declare schema=intra_dev")
    required = SOURCE_NAMES + TARGET_NAMES
    if set(data) != {"schema", *required}:
        raise ReviewRequired("Snapshot must contain exactly the approved source and target relations")
    allowed_columns = {
        "rols": {"ID"}, "usuaris": {"ID", "ROLS"},
        "apartats": {"ID", "ROLS_VISUALITZAR", "ROLS_EDITAR", "ROLS_ENVIAR_MSG"},
        "funcionalitats": {"ID", "ROLS"},
        "intra_user_role": {"USUARI_ID", "ROL_ID"},
        "intra_apartat_permission": {"ROL_ID", "APARTAT_ID", "PERMISSION"},
        "intra_role_permission": {"ROL_ID", "FUNCIONALITAT_ID", "PERMISSION"},
    }
    for name in required:
        if not isinstance(data[name], list):
            raise ReviewRequired(f"{name} must be an array")
        for record in data[name]:
            if not isinstance(record, dict):
                raise ReviewRequired(f"{name} contains a non-object")
            if set(record) != allowed_columns[name]:
                raise ReviewRequired(f"{name} must contain only approved identity/role fields")
    return data


def analyze(data, allow_partial=False):
    review = []
    normalized = []
    roles = set()
    for row in data["rols"]:
        role_id = row_id(row.get("ID"), "rols.ID")
        if role_id in roles:
            raise ReviewRequired("Duplicate rols.ID")
        roles.add(role_id)

    source_rows = {name: {} for name in SOURCE_NAMES[1:]}
    for name in SOURCE_NAMES[1:]:
        for record in data[name]:
            ident = row_id(record.get("ID"), f"{name}.ID")
            if ident in source_rows[name]:
                raise ReviewRequired(f"Duplicate {name}.ID")
            source_rows[name][ident] = record

    actors_verified = actor_role_lists_are_canonical(source_rows["usuaris"].values())
    expected = {name: set() for name in TARGET_NAMES}
    for ident, record in source_rows["usuaris"].items():
        for role in role_tokens(record.get("ROLS"), f"usuaris.{ident}.ROLS", roles, allow_partial, review):
            expected["intra_user_role"].add((ident, role))
    for ident, record in source_rows["apartats"].items():
        for field, perm in APARTAT_FIELDS.items():
            where = f"apartats.{ident}.{field}"
            projected = apartat_role_projection(record.get(field), where, actors_verified, normalized)
            for role in role_tokens(projected, where, roles, allow_partial, review):
                expected["intra_apartat_permission"].add((role, ident, perm))
    for ident, record in source_rows["funcionalitats"].items():
        for role in role_tokens(record.get("ROLS"), f"funcionalitats.{ident}.ROLS", roles, allow_partial, review):
            # The old ROLS grants access; READ is only a candidate until reviewed.
            expected["intra_role_permission"].add((role, ident, "READ"))

    existing = {name: set() for name in TARGET_NAMES}
    for row in data["intra_user_role"]:
        key = (row_id(row.get("USUARI_ID"), "intra_user_role.USUARI_ID"),
               row_id(row.get("ROL_ID"), "intra_user_role.ROL_ID"))
        if key in existing["intra_user_role"]:
            raise ReviewRequired("Duplicate intra_user_role key")
        existing["intra_user_role"].add(key)
    for name, owner_col in (("intra_apartat_permission", "APARTAT_ID"),
                            ("intra_role_permission", "FUNCIONALITAT_ID")):
        for row in data[name]:
            perm = row.get("PERMISSION")
            if perm not in VALID_PERMISSIONS:
                raise ReviewRequired(f"{name} unexpected permission")
            key = (row_id(row.get("ROL_ID"), f"{name}.ROL_ID"),
                   row_id(row.get(owner_col), f"{name}.{owner_col}"), perm)
            if key in existing[name]:
                raise ReviewRequired(f"Duplicate {name} key")
            existing[name].add(key)

    for name in TARGET_NAMES:
        if existing[name] - expected[name]:
            # ADDITIVE only: never mask previously granted/revoked privileges.
            raise ReviewRequired(f"{name}: existing grants not justified by legacy source")

    missing = {name: sorted(expected[name] - existing[name]) for name in TARGET_NAMES}
    summary = {
        "mode": "PREVIEW_ONLY", "source_schema": data["schema"],
        "source_rows": {name: len(data[name]) for name in SOURCE_NAMES},
        "existing_rows": {name: len(existing[name]) for name in TARGET_NAMES},
        "expected_rows": {name: len(expected[name]) for name in TARGET_NAMES},
        "missing_rows": {name: len(missing[name]) for name in TARGET_NAMES},
        "ambiguous_field_count": len(review),
        "ambiguous_field_review": review,
        "normalized_empty_acl_field_count": len(normalized),
        "normalized_empty_acl_fields": normalized,
        "nonempty_string_actor_roles_verified": actors_verified,
        "rbac_mode": "KNOWN_ROLE_SUBSET_REVIEW_ONLY" if allow_partial else "STRICT",
        "pending_meaning_review": {"intra_role_permission": "READ candidate, no WRITE/APPROVE/ADMIN inferred"},
    }
    # Digest of *all* inspected input, including empty grants, detects changed preview.
    canonical = json.dumps(data, ensure_ascii=False, sort_keys=True, separators=(",", ":"))
    summary["snapshot_sha256"] = hashlib.sha256(canonical.encode("utf-8")).hexdigest()
    return summary, missing, source_rows


def sql_statement(name, record, source_rows):
    # Recheck each source field *by exact SHA2* at execution; no values/PII in SQL.
    if name == "intra_user_role":
        user_id, role_id = record
        source = source_rows["usuaris"][user_id]
        table, key, column, data = "usuaris", user_id, "ROLS", source.get("ROLS")
        columns = ("USUARI_ID", "ROL_ID")
        values = (user_id, role_id)
    elif name == "intra_role_permission":
        role_id, function_id, permission = record
        source = source_rows["funcionalitats"][function_id]
        table, key, column, data = "funcionalitats", function_id, "ROLS", source.get("ROLS")
        columns = ("ROL_ID", "FUNCIONALITAT_ID", "PERMISSION")
        values = (role_id, function_id, permission)
    else:
        role_id, apartat_id, permission = record
        source = source_rows["apartats"][apartat_id]
        field = {v: k for k, v in APARTAT_FIELDS.items()}[permission]
        table, key, column, data = "apartats", apartat_id, field, source.get(field)
        columns = ("ROL_ID", "APARTAT_ID", "PERMISSION")
        values = (role_id, apartat_id, permission)
    digest = hashlib.sha256((data or "").encode("utf-8")).hexdigest()
    col_sql = ", ".join(f"`{c}`" for c in columns)
    val_sql = ", ".join("'" + v + "'" if isinstance(v, str) else str(v) for v in values)
    cond = " AND ".join(f"`{c}`=" + ("'" + v + "'" if isinstance(v, str) else str(v)) for c, v in zip(columns, values))
    return (f"INSERT INTO `intra_dev`.`{name}` ({col_sql})\n"
            f"SELECT {val_sql} FROM DUAL\n"
            f"WHERE EXISTS (SELECT 1 FROM `intra_dev`.`{table}` src\n"
            f"              JOIN `intra_dev`.`rols` r ON r.`ID`={record[1] if name=='intra_user_role' else record[0]}\n"
            f"              WHERE src.`ID`={key} AND SHA2(COALESCE(src.`{column}`,''),256)='{digest}')\n"
            f"  AND NOT EXISTS (SELECT 1 FROM `intra_dev`.`{name}` WHERE {cond});")


def generate_sql(missing, source_rows, digest, *, permission_scope="all"):
    if permission_scope not in PERMISSION_SCOPES:
        raise ReviewRequired("Unknown permission emission scope")
    selected = PERMISSION_SCOPES[permission_scope]
    lines = ["-- PRIVATE DATA MIGRATION: verified snapshot SHA256: " + digest,
             "-- Review/backup first. Only missing role links; never modifies legacy ACLs.",
             "-- STOP if any row was not inserted as expected; rerun preview on fresh source.",
             "USE `intra_dev`;", "START TRANSACTION;"]
    if permission_scope != "all":
        lines.insert(1, "-- Selected targets: " + ", ".join(selected))
        lines.insert(2, "-- intra_role_permission is deferred: functional READ semantics are not approved.")
    for name in selected:
        for record in missing[name]:
            lines.append(sql_statement(name, record, source_rows))
    # Safe by default: phpMyAdmin import of the generated file cannot commit grants.
    postflight = ("-- Re-extract snapshot and rerun preview: expected missing_rows all ZERO."
                  if permission_scope == "all" else
                  "-- Re-extract snapshot and rerun the same scope: selected_missing_rows all ZERO; functional permissions remain deferred.")
    lines.extend(["ROLLBACK;", "-- MANUAL REVIEW: replace ROLLBACK with COMMIT only after live gates pass.",
                  postflight])
    return "\n\n".join(lines) + "\n"


def main(argv=None):
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("--input", required=True, help="PRIVATE JSON snapshot from readonly SQL")
    p.add_argument("--report", help="Private aggregate report path (default: stdout)")
    p.add_argument("--emit-sql", help="Emit missing-only reviewed INSERT file (never execute)")
    p.add_argument("--approve-sha256", default="", help="Exact SHA256 printed in preview")
    p.add_argument("--partial-known-only", action="store_true",
                   help="Retain only verified role tokens; report anomalies; no role inventions")
    p.add_argument("--approve-partial-known", action="store_true",
                   help="Explicit confirmation when emitting partial-known candidate SQL")
    p.add_argument("--approve-function-read", action="store_true",
                   help="Acknowledge READ semantics of funcionalitats.ROLS")
    p.add_argument("--permission-scope", choices=tuple(PERMISSION_SCOPES), default="all",
                   help="Select SQL targets only; all source and existing grant domains remain inspected")
    a = p.parse_args(argv)
    try:
        outputs=[private_io.outside(Path(p)) for p in (a.report,a.emit_sql) if p]
        if len(outputs)!=len(set(outputs)) or any(p.exists() for p in outputs):
            raise ReviewRequired('PRIVATE_OUTPUT_EXISTS_OR_ALIASED')
        data = load_snapshot(a.input)
        summary, missing, rows = analyze(data, allow_partial=a.partial_known_only)
        selected = PERMISSION_SCOPES[a.permission_scope]
        deferred = tuple(name for name in TARGET_NAMES if name not in selected)
        includes_functions = "intra_role_permission" in selected
        if a.approve_function_read and not includes_functions:
            raise ReviewRequired("Functional READ approval does not belong to the selected scope")
        summary.update({
            "permission_scope": a.permission_scope,
            "selected_target_domains": list(selected),
            "deferred_target_domains": list(deferred),
            "selected_missing_rows": {name: len(missing[name]) for name in selected},
            "deferred_missing_rows": {name: len(missing[name]) for name in deferred},
            "sql_emitted_target_domains": [],
            "function_read_semantics_approved": False,
        })
        if a.emit_sql:
            if not all(data[name] for name in ("rols", "usuaris", "apartats", "funcionalitats")):
                raise ReviewRequired("Cannot emit SQL before legacy roles/users/menus/functions are populated")
            if (a.approve_sha256 != summary["snapshot_sha256"]
                or (includes_functions and not a.approve_function_read)
                or (a.partial_known_only and not a.approve_partial_known)) :
                raise ReviewRequired("SQL emission requires matching digest and reviews for the selected scope")
            private_io.write(Path(a.emit_sql),generate_sql(missing, rows, summary["snapshot_sha256"],
                                                        permission_scope=a.permission_scope))
            summary["mode"] = "REVIEWED_SQL_GENERATED_NOT_EXECUTED"
            summary["sql_emitted_target_domains"] = list(selected)
            summary["function_read_semantics_approved"] = includes_functions and a.approve_function_read
            if summary["function_read_semantics_approved"]:
                # This acknowledgement resolves only the selected function
                # meaning. Quarantined role references and live application
                # checks remain separate reviews.
                summary["pending_meaning_review"] = dict(summary["pending_meaning_review"])
                summary["pending_meaning_review"].pop("intra_role_permission", None)
                summary["reviewed_permission_meaning"] = {
                    "intra_role_permission": "READ_NAVIGATION_EXACT_ROLE_IDS",
                }
        report = json.dumps(summary, ensure_ascii=False, indent=2) + "\n"
        if a.report:
            private_io.write(Path(a.report),report)
        else:
            # Resource-level review and normalization stay in a private report.
            private_fields = {"ambiguous_field_review", "normalized_empty_acl_fields"}
            public={key:value for key,value in summary.items() if key not in private_fields}
            print(json.dumps(public,ensure_ascii=False,indent=2))
        return 0
    except (ReviewRequired, ValueError, OSError, json.JSONDecodeError) as exc:
        # Never print record contents, passwords or complete input paths.
        print("NO-GO: RBAC_REVIEW_REQUIRED", file=sys.stderr)
        return 2


if __name__ == "__main__":
    raise SystemExit(main())
