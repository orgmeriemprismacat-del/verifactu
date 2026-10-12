#!/usr/bin/env python3
"""Static safety gate for the proposed WEB split. Never opens a database.

Usage: python3 scripts/check-web-domain-separated-schema.py
Candidate schemas are NOT authorized for phpMyAdmin until application routing is verified.
"""
from pathlib import Path
import json
import re
import sys

ROOT = Path(__file__).resolve().parents[1]
BASE = ROOT / "web/database/schema-next"
CANDIDATES = ROOT / "web/database/schema-candidates"
GESTIO_ONLY = {
    "aobservacions", "bestretes", "calendaris", "calendari_moduls",
    "cobraments", "dates_cobraments", "estat", "informe_tutor", "intranet",
    "mailing_centres", "mailing_trobades", "mesos",
    "revisio_tutor", "suspesos",
}
INVOICE_LEGACY = {"factures", "facts_rels"}
DEPRECATED = {"model_calendaris"}
ABSENT = GESTIO_ONLY | INVOICE_LEGACY | DEPRECATED
BRIDGES = {"web_sif_integration_outbox", "web_sif_resource_link"}
SCHEMA_RE = re.compile(r"(?m)^CREATE TABLE `([^`]+)`")
ALTER_RE = re.compile(r"(?m)^ALTER TABLE `([^`]+)`")
REF_RE = re.compile(r"\bREFERENCES\s+`([^`]+)`", re.I)

def inspect(environment: str) -> list[str]:
    errors = []
    old = (BASE / f"{environment}_greenfield_2026-10-10.sql").read_text()
    new = (CANDIDATES / f"{environment}_separated_candidate_2026-10-11.sql").read_text()
    old_names = SCHEMA_RE.findall(old)
    new_names = SCHEMA_RE.findall(new)
    expected = (set(old_names) - ABSENT) | {'fact_rels'}
    if len(old_names) != 81:
        errors.append(f"compatibility baseline changed: {len(old_names)} != 81")
    if len(expected) != 66 or len(new_names) != 66 or len(set(new_names)) != 66:
        errors.append(f"target counts changed: expected={len(expected)} created={len(new_names)}")
    if set(new_names) != expected:
        errors.append(f"missing={sorted(expected-set(new_names))} unexpected={sorted(set(new_names)-expected)}")
    if "mailing" not in new_names:
        errors.append("mailing must remain in WEB")
    if "fact_rels" not in new_names or "facts_rels" in new_names or "factures" in new_names:
        errors.append("new WEB fact_rels projection missing or legacy invoice tables present")
    # WEB owns ONE row per commercial group x issued SIF invoice. A single
    # group may have many inscriptions; exact source/line attribution stays SIF.
    group_match = re.search(
        r"(?ms)^CREATE TABLE `fact_rels` \([\s\S]*?^\) ENGINE=InnoDB [^;]*;",
        new,
    )
    if group_match is None:
        errors.append("WEB group-to-invoice bridge DDL is missing")
    else:
        bridge = group_match.group(0)
        expected_fields = {
            "ID", "FACTURA_RELACIONADA", "SIF_UUID_FACTURA", "TIPUS_DOCUMENT",
            "FORMA_PAGAMENT", "SYNC_STATE", "IDEMPOTENCY_KEY",
            "CREATED_AT", "UPDATED_AT",
        }
        fields = set(re.findall(r"(?m)^  `([A-Z_]+)`\s", bridge))
        if fields != expected_fields:
            errors.append(f"WEB fact_rels unexpected columns: {sorted(fields ^ expected_fields)}")
        if "`FACTURA_RELACIONADA` int NOT NULL" not in bridge:
            errors.append("WEB invoice group must be non-null for group-based linking")
        if "`SIF_UUID_FACTURA` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL" not in bridge:
            errors.append("WEB group relation must reference an issued SIF invoice UUID")
        for required in (
            "chk_web_fact_rels_group_positive",
            "chk_web_fact_rels_document_type",
            "chk_web_fact_rels_state",
            "uq_web_fact_rels_idempotency",
            "idx_web_fact_rels_group",
            "idx_web_fact_rels_invoice",
        ):
            if required not in bridge:
                errors.append(f"WEB bridge constraint/index absent: {required}")
        if "`TIPUS_DOCUMENT` IN ('INVOICE','RECTIFICATIVA')" not in bridge:
            errors.append("WEB invoice/rectification type constraint absent")
        forbidden = ("IMPORT_EFECTE_NET", "SIGNE_EFECTE", "SOURCE_ID", "SUPERSEDES_ID", "CORRECTION_REASON", "ACTOR_ID")
        if any(f"`{name}`" in bridge for name in forbidden):
            errors.append("WEB bridge must not store money, per-enrollment IDs or correction audit fields")
        if "chk_web_fact_rels_state" not in bridge or "SUPERSEDED" in bridge or "PENDING\x27,\x27VERIFIED\x27,\x27REVIEW_REQUIRED" not in bridge:
            errors.append("WEB bridge must have exactly the three agreed sync states")
        if "SUPERSEDED" in bridge or "idx_web_fact_rels_supersedes" in bridge or "fk_web_fact_rels_supersedes" in bridge:
            errors.append("Legacy supersedes links must not be present in WEB fact_rels")
    if BRIDGES - set(new_names):
        errors.append("WEB/SIF integration bridge absent")
    if ABSENT.intersection(ALTER_RE.findall(new)):
        errors.append("ALTER TABLE of excluded table found")
    if ABSENT.intersection(REF_RE.findall(new)):
        errors.append("FK references excluded table")
    if not re.search(r"(?m)^USE `" + environment + r"`;", new):
        errors.append(f"unexpected/missing USE {environment}")
    if len(re.findall(r"(?m)^USE `", new)) != 1:
        errors.append("more than one USE statement")
    if re.search(r"(?im)^\s*(?:DROP|TRUNCATE|DELETE|REPLACE|UPDATE|INSERT)\b", new):
        errors.append("unexpected DML/destructive statement")
    if len(re.findall(r"(?m)^\) ENGINE=InnoDB ", new)) != 66:
        errors.append("CREATE TABLE engine count is not 66")
    postflight = (ROOT / "web/database/diagnostics/2026_10_11_web_domain_split_66_postflight_readonly.sql").read_text()
    manifests = re.findall(r"'(\[[^\n]*\])'", postflight)
    if len(manifests) != 2:
        errors.append("WEB postflight must contain two expected-table JSON manifests")
    else:
        for ordinal, literal in enumerate(manifests, 1):
            try:
                parsed = json.loads(literal)
            except ValueError:
                errors.append(f"WEB postflight manifest {ordinal} invalid JSON")
                continue
            if parsed != new_names:
                errors.append(f"WEB postflight manifest {ordinal} differs from 66-table candidate")
    if "NO-GO" not in new or "mailing" not in new or "SIF" not in new:
        errors.append("missing explicit staged-use and mailing routing caution")
    return errors

def inspect_gestio() -> list[str]:
    errors = []
    path = ROOT / "gestio/database/schema-candidates/gestio_dev_admin_historic_candidate_2026-10-11.sql"
    schema = path.read_text()
    tables = SCHEMA_RE.findall(schema)
    expected = (GESTIO_ONLY - {"calendari_moduls"}) | {"factures"}
    if len(tables) != 14 or len(set(tables)) != 14 or set(tables) != expected:
        errors.append(f"gestio_dev must have exactly 14 expected tables: {sorted(set(tables)^expected)}")
    if any(x in tables for x in ("facts_rels", "fact_rels", "mailing", "model_calendaris")):
        errors.append("gestio_dev must not duplicate invoice relationship, mailing or unused calendar model")
    if len(re.findall(r"(?m)^\) ENGINE=InnoDB ", schema)) != 14:
        errors.append("gestio_dev schema must define 14 InnoDB tables")
    if set(ALTER_RE.findall(schema)) - set(tables):
        errors.append("gestio_dev ALTER TABLE targets do not exist")
    if not re.search(r"(?m)^USE `gestio_dev`;", schema):
        errors.append("gestio_dev script has wrong or missing USE")
    if re.search(r"(?im)^\s*(?:DROP|TRUNCATE|DELETE|REPLACE|UPDATE|INSERT)\b", schema):
        errors.append("gestio_dev script has destructive/data-writing statements")
    return errors

def main() -> int:
    fail = False
    for env in ("web_dev", "web_pre"):
        errors = inspect(env)
        print(("FAIL" if errors else "PASS") + f" {env}: 66-table segregated DDL candidate (STATIC only)")
        for error in errors:
            print("  - " + error)
        fail |= bool(errors)
    gestio_errors = inspect_gestio()
    print(("FAIL" if gestio_errors else "PASS") + " gestio_dev: 14-table admin + historical invoice schema (STATIC only)")
    for error in gestio_errors:
        print("  - " + error)
    fail |= bool(gestio_errors)
    print("NO-GO for application cutover: PHP consumers and invoice bridge services require runtime tests.")
    return 1 if fail else 0

if __name__ == "__main__":
    sys.exit(main())
