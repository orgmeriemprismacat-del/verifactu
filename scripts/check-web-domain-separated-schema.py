#!/usr/bin/env python3
"""Static safety gate for the proposed WEB split. Never opens a database.

Usage: python3 scripts/check-web-domain-separated-schema.py
Candidate schemas are NOT authorized for phpMyAdmin until application routing is verified.
"""
from pathlib import Path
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
    for identifier in ("SIF_UUID_FACTURA", "SUPERSEDES_ID", "CORRECTION_REASON", "IDEMPOTENCY_KEY", "SYNC_STATE", "IDPAG", "DS_ORDER"):
        if identifier not in new:
            errors.append(f"WEB fact_rels projection column missing: {identifier}")
    if "`FACTURA_RELACIONADA` int DEFAULT NULL" not in new:
        errors.append("WEB fact_rels must accept missing legacy group")
    for identifier in (
        "TIPUS_DOCUMENT", "TIPUS_FACTURA_AEAT", "MODE_RECTIFICACIO",
        "ESTAT_FACTURA_SIF", "ESTAT_COBRAMENT_SIF", "ESTAT_AEAT_SIF",
        "FORMA_PAGAMENT", "SIGNE_EFECTE", "IMPORT_EFECTE_NET",
        "SOURCE_TYPE", "SOURCE_ID", "FACTURA_RELACIONADA", "SIF_UUID_FACTURA",
    ):
        if f"`{identifier}`" not in new:
            errors.append(f"WEB relation projection missing {identifier}")
    for constraint in (
        "chk_web_fact_rels_state", "chk_web_fact_rels_document_type",
        "chk_web_fact_rels_rectification_mode", "chk_web_fact_rels_signed_effect",
    ):
        if f"CONSTRAINT `{constraint}` CHECK" not in new:
            errors.append(f"WEB relation projection missing CHECK: {constraint}")
    if not all(
        f"`SIGNE_EFECTE`='{sign}' AND `IMPORT_EFECTE_NET` IS NOT NULL" in new
        for sign in ("POSITIU", "NEGATIU", "NEUTRE")
    ):
        errors.append("signed effects must reject NULL amount for resolved signs")
    if "('INVOICE','RECTIFICATIVA')" not in new or "('DIFERENCIES','SUBSTITUCIO')" not in new:
        errors.append("document type / rectification mode values changed")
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
