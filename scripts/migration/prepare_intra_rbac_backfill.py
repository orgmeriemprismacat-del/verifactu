#!/usr/bin/env python3
"""Preview and emit reviewed *missing-only* INTRA-DEV RBAC rows; never connect to MySQL.

Input comes from the read-only, PRIVATE SQL snapshot query shipped with this tool.
No source data is versioned. By default outputs an aggregate report only.
"""
from __future__ import annotations

import argparse
import hashlib
import hmac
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
APARTAT_FIELDS = {
    "ROLS_VISUALITZAR": "READ",
    "ROLS_EDITAR": "WRITE",
    "ROLS_ENVIAR_MSG": "SEND_MESSAGE",
}
VALID_PERMISSIONS = {"READ", "WRITE", "SEND_MESSAGE", "APPROVE", "ADMIN"}
MAX_ID = 2147483647
PRIMARY = {
    'rols': ('ID',), 'usuaris': ('ID',), 'apartats': ('ID',),
    'funcionalitats': ('ID',), 'intra_user_role': ('USUARI_ID','ROL_ID'),
    'intra_apartat_permission': ('ROL_ID','APARTAT_ID','PERMISSION'),
    'intra_role_permission': ('ROL_ID','FUNCIONALITAT_ID','PERMISSION'),
}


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


def _reject_duplicate_json_keys(pairs):
    """No JSON parser last-key-wins for role/ACL snapshots."""
    result = {}
    for key, value in pairs:
        if key in result:
            raise ReviewRequired("RBAC_SNAPSHOT_DUPLICATE_JSON_PROPERTY")
        result[key] = value
    return result


def load_snapshot(filename):
    data = json.loads(
        private_io.outside(Path(filename)).read_text(encoding="utf-8"),
        object_pairs_hook=_reject_duplicate_json_keys,
        parse_constant=lambda _: (_ for _ in ()).throw(
            ReviewRequired("RBAC_SNAPSHOT_NONFINITE_JSON_NUMBER")
        ),
    )
    return validate_snapshot_contract(data)


def validate_snapshot_contract(data):
    """Validate private projection before writing or consuming an RBAC snapshot."""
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
            permitted = allowed_columns[name]
            if name == "rols":
                # V1 snapshots had IDs only. V2 additionally pins exact role names
                # because NotificationAudienceResolver authorizes by rols.ROL.
                permitted = ({"ID"}, {"ID", "ROL"})
                if set(record) not in permitted:
                    raise ReviewRequired("rols: unexpected role catalog columns")
            elif set(record) != permitted:
                raise ReviewRequired(f"{name} must contain only approved identity/role fields")
    return data


def analyze(data, allow_partial=False):
    # Direct module users must not bypass the shape/secret allowlist.
    allowed = {
        "rols": {"ID"}, "usuaris": {"ID", "ROLS"},
        "apartats": {"ID", "ROLS_VISUALITZAR", "ROLS_EDITAR", "ROLS_ENVIAR_MSG"},
        "funcionalitats": {"ID", "ROLS"},
        "intra_user_role": {"USUARI_ID", "ROL_ID"},
        "intra_apartat_permission": {"ROL_ID", "APARTAT_ID", "PERMISSION"},
        "intra_role_permission": {"ROL_ID", "FUNCIONALITAT_ID", "PERMISSION"},
    }
    if not isinstance(data, dict) or data.get("schema") != "intra_dev" or set(data) != {"schema", *allowed}:
        raise ReviewRequired("INVALID_RBAC_SNAPSHOT_CONTRACT")
    for name, columns in allowed.items():
        if not isinstance(data[name], list) or any(
            not isinstance(row, dict) or (
                set(row) not in ({"ID"}, {"ID", "ROL"}) if name == "rols"
                else set(row) != columns
            ) for row in data[name]
        ):
            raise ReviewRequired("INVALID_RBAC_SNAPSHOT_ROWS")
    review = []
    roles = set()
    # Reject mixed V1/V2 catalogs. Never accept a partial name digest as proof
    # of current notification-policy semantics.
    role_name_coverage = {("ROL" in row) for row in data["rols"]}
    if len(role_name_coverage) > 1:
        raise ReviewRequired("ROLE_CATALOG_NAME_COVERAGE_PARTIAL")
    names_pinned = role_name_coverage == {True}
    canonical_role_names = set()
    nonconfigurable_role_name_count = 0
    for row in data["rols"]:
        if names_pinned and (not isinstance(row["ROL"], str) or not row["ROL"]
                             or len(row["ROL"]) > 20):
            raise ReviewRequired("ROLE_CATALOG_NAME_INVALID")
        if names_pinned:
            # NotificationAudienceResolver requests UPPER(ROL) by name. Never
            # silently assign ambiguous uppercase aliases to distinct IDs.
            normalized = row["ROL"].upper()
            if normalized in canonical_role_names:
                raise ReviewRequired("ROLE_CATALOG_UPPER_NAME_COLLISION")
            canonical_role_names.add(normalized)
            if not re.fullmatch(r"[A-Z0-9_:-]{1,20}", normalized, re.ASCII):
                nonconfigurable_role_name_count += 1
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

    expected = {name: set() for name in TARGET_NAMES}
    for ident, record in source_rows["usuaris"].items():
        for role in role_tokens(record.get("ROLS"), f"usuaris.{ident}.ROLS", roles, allow_partial, review):
            expected["intra_user_role"].add((ident, role))
    for ident, record in source_rows["apartats"].items():
        for field, perm in APARTAT_FIELDS.items():
            for role in role_tokens(record.get(field), f"apartats.{ident}.{field}", roles, allow_partial, review):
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
        "rbac_mode": "KNOWN_ROLE_SUBSET_REVIEW_ONLY" if allow_partial else "STRICT",
        "pending_meaning_review": {"intra_role_permission": "READ candidate; recorded approval not evidenced"},
        "permission_grants_applied": False,
        "application_authorized": False,
        "preview_has_open_reviews": bool(review) or bool(expected["intra_role_permission"])
            or not names_pinned or nonconfigurable_role_name_count > 0,
        "role_catalog_names_pinned": names_pinned,
        "role_catalog_name_policy_review_required": not names_pinned
            or nonconfigurable_role_name_count > 0,
        "role_catalog_names_not_configurable_count": nonconfigurable_role_name_count
            if names_pinned else None,
    }
    # Digest of *all* inspected input, including empty grants, detects changed preview.
    # JSON_ARRAYAGG can reorder rows, but the logical snapshot must not drift.
    canonical_rows = {"schema": "intra_dev"}
    for relation in SOURCE_NAMES + TARGET_NAMES:
        canonical_rows[relation] = sorted(data[relation], key=lambda x: tuple(x[c] for c in PRIMARY[relation]))
    canonical = json.dumps(canonical_rows, ensure_ascii=False, sort_keys=True, separators=(",", ":"))
    summary["snapshot_sha256"] = hashlib.sha256(canonical.encode("utf-8")).hexdigest()
    return summary, missing, source_rows


def _approved_sql_schema(schema):
    """Only a known review schema or an explicitly named isolated lab."""
    if schema == "intra_dev":
        return
    # MySQL schema identifiers are at most 64 characters. The prefix is
    # allowed only for isolated review labs; reject even syntactically safe
    # identifiers if MySQL could not address them unambiguously.
    if (not isinstance(schema, str) or len(schema) > 64 or not re.fullmatch(
        r"migration_lab_intra_rbac_[a-z0-9_]{8,48}", schema, re.ASCII
    )):
        raise ReviewRequired("RBAC_SQL_SCHEMA_NOT_APPROVED")


def _sql_id(column):
    return chr(96) + column + chr(96)


def _sql_scalar(value):
    if isinstance(value, int) and not isinstance(value, bool):
        return str(value)
    if isinstance(value, str) and value in VALID_PERMISSIONS:
        return "'" + value + "'"
    raise ReviewRequired("Unsafe RBAC SQL scalar")


def _sql_equal(column, value, qualifier=""):
    field = qualifier + _sql_id(column)
    if value is None:
        return field + " IS NULL"
    if isinstance(value, str):
        # NULL and empty text do NOT have the same fingerprint.
        digest = hashlib.sha256(value.encode("utf-8")).hexdigest()
        return "(" + field + " IS NOT NULL AND SHA2(" + field + ",256)='" + digest + "')"
    return field + "=" + _sql_scalar(value)


def _source_and_grants_gate(data, schema="intra_dev"):
    """Compare the whole source/target snapshot; counts alone do not suffice."""
    _approved_sql_schema(schema)
    columns = {
        "rols": ("ID", "ROL") if all("ROL" in x for x in data["rols"]) else ("ID",),
        "usuaris": ("ID", "ROLS"),
        "apartats": ("ID", "ROLS_VISUALITZAR", "ROLS_EDITAR", "ROLS_ENVIAR_MSG"),
        "funcionalitats": ("ID", "ROLS"),
        "intra_user_role": ("USUARI_ID", "ROL_ID"),
        "intra_apartat_permission": ("ROL_ID", "APARTAT_ID", "PERMISSION"),
        "intra_role_permission": ("ROL_ID", "FUNCIONALITAT_ID", "PERMISSION"),
    }
    checks = []
    for table in SOURCE_NAMES + TARGET_NAMES:
        qualified = _sql_id(schema) + "." + _sql_id(table)
        checks.append("(SELECT COUNT(*) FROM " + qualified + ")=" + str(len(data[table])))
        for row in data[table]:
            where = " AND ".join(_sql_equal(col, row[col]) for col in columns[table])
            checks.append("EXISTS (SELECT 1 FROM " + qualified + " WHERE " + where + ")")
    return "\n  AND ".join(checks)


def _planned_post_state(data, missing, include_function):
    result = {"schema": "intra_dev"}
    for table in SOURCE_NAMES + TARGET_NAMES:
        result[table] = [record.copy() for record in data[table]]
    for table in TARGET_NAMES:
        if table == "intra_role_permission" and not include_function:
            continue
        for record in missing[table]:
            result[table].append(dict(zip(PRIMARY[table], record)))
    return result


def require_fresh_snapshot(reviewed, fresh, *, allow_partial=False):
    """Offline reexport comparison; never a claim of live concurrency locking."""
    old = analyze(reviewed, allow_partial=allow_partial)[0]["snapshot_sha256"]
    now = analyze(fresh, allow_partial=allow_partial)[0]["snapshot_sha256"]
    if not hmac.compare_digest(old, now):
        raise ReviewRequired("CURRENT_TARGET_CHANGED_SINCE_REVIEW")
    return old


def sql_statement(name, record, source_rows, schema="intra_dev"):
    _approved_sql_schema(schema)
    if name == "intra_user_role":
        user_id, role_id = record
        source_table, source_id, field = "usuaris", user_id, "ROLS"
    elif name == "intra_role_permission":
        role_id, function_id, permission = record
        source_table, source_id, field = "funcionalitats", function_id, "ROLS"
    elif name == "intra_apartat_permission":
        role_id, apartat_id, permission = record
        source_table, source_id = "apartats", apartat_id
        field = {v: k for k, v in APARTAT_FIELDS.items()}[permission]
    else:
        raise ReviewRequired("UNAPPROVED_RBAC_RELATION")
    column_names = PRIMARY[name]
    cols = ", ".join(_sql_id(x) for x in column_names)
    values = ", ".join(_sql_scalar(v) for v in record)
    equals = " AND ".join(_sql_id(x) + "=" + _sql_scalar(v)
                          for x, v in zip(column_names, record))
    role_id = record[1] if name == "intra_user_role" else record[0]
    src = _sql_id(schema) + "." + _sql_id(source_table)
    dst = _sql_id(schema) + "." + _sql_id(name)
    role_catalog = _sql_id(schema) + "." + _sql_id("rols")
    source_acl = _sql_equal(field, source_rows[source_table][source_id][field], "src.")
    return ("INSERT INTO " + dst + " (" + cols + ")\n"
            "SELECT " + values + " FROM DUAL\n"
            "WHERE @rbac_snapshot_ok = 1 AND EXISTS (SELECT 1 FROM " + src + " src\n"
            " JOIN " + role_catalog + " r ON r." + _sql_id("ID") + "=" + str(role_id) + "\n"
            " WHERE src." + _sql_id("ID") + "=" + str(source_id) + " AND " + source_acl + ")\n"
            "AND NOT EXISTS (SELECT 1 FROM " + dst + " WHERE " + equals + ");")


def generate_sql(missing, source_rows, digest, snapshot, *, include_function_read_candidate=False,
                 lab_schema=None):
    """ROLLBACK-only SQL review simulation; no permission execution path."""
    schema = "intra_dev" if lab_schema is None else lab_schema
    _approved_sql_schema(schema)
    if lab_schema is not None and schema == "intra_dev":
        raise ReviewRequired("LAB_SCHEMA_MUST_BE_ISOLATED")
    if not isinstance(digest, str) or not re.fullmatch("[a-f0-9]{64}", digest):
        raise ReviewRequired("INVALID_REVIEW_DIGEST")
    summary, actual_missing, actual_sources = analyze(snapshot, allow_partial=True)
    if digest != summary["snapshot_sha256"] or missing != actual_missing or source_rows != actual_sources:
        raise ReviewRequired("CANDIDATE_INPUT_NOT_MATCHING_SNAPSHOT")
    selected = {
        name: records for name, records in missing.items()
        if include_function_read_candidate or name != "intra_role_permission"
    }
    expected_count = sum(len(rows) for rows in selected.values())
    post = _planned_post_state(snapshot, missing, include_function_read_candidate)
    lines = [
        "-- PRIVATE REVIEW ONLY: NEVER APPLY OR SUBSTITUTE ROLLBACK FOR COMMIT.",
        "-- TARGET_SCHEMA " + schema + " - lab mode never changes permissions in intra_dev.",
        "-- Functional READ is an unapproved candidate; unknown ACLs remain REVIEW.",
        "-- SQL produces a simulation report; it cannot certify actual grants.",
        "-- Snapshot SHA256: " + digest,
        "USE " + _sql_id(schema) + ";",
        "SET NAMES utf8mb4;",
        "START TRANSACTION;",
        "SET @rbac_snapshot_ok := (" + _source_and_grants_gate(snapshot, schema) + ");",
        "SET @rbac_inserted := 0;",
        "SET @rbac_unexpected_zero := 0;",
        "SET @rbac_unexpected_multiple := 0;",
    ]
    for table in TARGET_NAMES:
        for key in selected.get(table, []):
            lines.extend([
                sql_statement(table, key, source_rows, schema),
                "SET @rbac_last_row_count := ROW_COUNT();",
                "SET @rbac_inserted := @rbac_inserted + IF(@rbac_last_row_count=1,1,0);",
                "SET @rbac_unexpected_zero := @rbac_unexpected_zero + IF(@rbac_last_row_count=0,1,0);",
                "SET @rbac_unexpected_multiple := @rbac_unexpected_multiple + IF(@rbac_last_row_count NOT IN (0,1),1,0);",
            ])
    lines.extend([
        "SET @rbac_post_snapshot_ok := (" + _source_and_grants_gate(post, schema) + ");",
        "SELECT CASE WHEN @rbac_snapshot_ok<>1 THEN 'REVIEW_SNAPSHOT_DRIFT' "
        "WHEN @rbac_inserted<>" + str(expected_count) +
        " OR @rbac_unexpected_zero<>0 OR @rbac_unexpected_multiple<>0 THEN 'REVIEW_INSERT_COUNT' "
        "WHEN @rbac_post_snapshot_ok<>1 THEN 'REVIEW_POST_SNAPSHOT' "
        "WHEN " + str(int(bool(summary["ambiguous_field_count"]))) +
        "=1 THEN 'REVIEW_UNKNOWN_LEGACY_ACL' "
        "WHEN " + str(int(bool(summary["expected_rows"]["intra_role_permission"]))) +
        "=1 THEN 'REVIEW_UNAPPROVED_FUNCTION_READ' "
        "WHEN " + str(int(not summary["role_catalog_names_pinned"])) +
        "=1 THEN 'REVIEW_ROLE_CATALOG_NAMES_UNPINNED' "
        "WHEN " + str(int(bool(summary["role_catalog_names_not_configurable_count"]))) +
        "=1 THEN 'REVIEW_NOTIFICATION_ROLE_NAMES' "
        "ELSE 'SIMULATED_ONLY_ROLLBACK_NOT_APPLIED' END AS simulation_status, "
        "@rbac_inserted AS inserted_for_simulation, " + str(expected_count) +
        " AS expected_insertions, " + str(int(summary["role_catalog_names_pinned"])) +
        " AS role_catalog_names_pinned, " +
        str(summary["role_catalog_names_not_configurable_count"] or 0) +
        " AS role_catalog_names_not_configurable, " +
        "@rbac_unexpected_zero AS zero_insertions_require_review, "
        "@rbac_unexpected_multiple AS invalid_insertions_require_review;",
        "ROLLBACK;",
        "-- Do not manually replace ROLLBACK with COMMIT.",
        "-- A future controlled apply requires new recorded semantic authority,",
        "-- writer quiescence, physical target proof, exact postflight and consumer tests.",
    ])
    return "\n\n".join(lines) + "\n"


def main(argv=None):
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("--input", required=True, help="PRIVATE current INTRA target snapshot")
    p.add_argument("--report", help="Private review report")
    p.add_argument("--emit-sql", help="Rollback-only review SQL, never for live application")
    p.add_argument("--approve-sha256", default="", help="Preview digest; not permissions approval")
    p.add_argument("--partial-known-only", action="store_true", help="Unknown roles remain REVIEW")
    p.add_argument("--approve-partial-known", action="store_true", help="Partial proposal acknowledgement")
    p.add_argument("--include-function-read-candidate", action="store_true",
                   help="Include unapproved READ hypothesis in ROLLBACK simulation")
    p.add_argument("--approve-function-read", action="store_true",
                   help="Legacy alias, NOT a recorded semantic approval")
    p.add_argument("--compare-current", help="Second private current-target export; refuse drift")
    p.add_argument("--lab-schema", help="Optional migration_lab_intra_rbac_* isolated schema, ROLLBACK simulation only")
    a = p.parse_args(argv)
    try:
        outputs = [private_io.outside(Path(x)) for x in (a.report,a.emit_sql) if x]
        if len(outputs) != len(set(outputs)) or any(path.exists() for path in outputs):
            raise ReviewRequired("PRIVATE_OUTPUT_EXISTS_OR_ALIASED")
        data = load_snapshot(a.input)
        report, missing, source_rows = analyze(data, allow_partial=a.partial_known_only)
        if a.compare_current:
            require_fresh_snapshot(data, load_snapshot(a.compare_current),
                                   allow_partial=a.partial_known_only)
            report["current_snapshot_checked_same"] = True
        if a.emit_sql:
            if not all(data[name] for name in SOURCE_NAMES):
                raise ReviewRequired("BASE_CATALOGS_NOT_POPULATED")
            if a.approve_sha256 != report["snapshot_sha256"] or (
                a.partial_known_only and not a.approve_partial_known
            ):
                raise ReviewRequired("REVIEWED_SNAPSHOT_REQUIRED")
            include_function = a.approve_function_read or a.include_function_read_candidate
            private_io.write(Path(a.emit_sql),
                generate_sql(missing, source_rows, report["snapshot_sha256"], data,
                             include_function_read_candidate=include_function, lab_schema=a.lab_schema))
            report["mode"] = "ROLLBACK_ONLY_REVIEW_SQL_NOT_EXECUTED"
            report["function_read_candidates_included_in_simulation"] = bool(include_function)
        if a.report:
            private_io.write(Path(a.report), json.dumps(report, ensure_ascii=False, indent=2) + "\n")
        else:
            public = {k:v for k,v in report.items() if k != "ambiguous_field_review"}
            print(json.dumps(public, ensure_ascii=False, indent=2))
        return 0
    except (ReviewRequired, ValueError, OSError, json.JSONDecodeError, KeyError, TypeError):
        print("NO-GO: RBAC_REVIEW_REQUIRED", file=sys.stderr)
        return 2


if __name__ == "__main__":
    raise SystemExit(main())
