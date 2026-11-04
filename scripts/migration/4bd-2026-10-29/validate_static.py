#!/usr/bin/env python3
"""Static coverage gate for all four DEV DB migration deliverables.

Run from any directory; no MySQL, FTP, network or user data required.
Does NOT claim that DDL is executable or compatible with a live MySQL instance.
"""
from __future__ import annotations

import ast
import hashlib
import json
import re
import sys
from pathlib import Path

ROOT=Path(__file__).resolve().parent
REPO=ROOT.parents[2]
ISSUES=[]
def need(condition, code):
    if not condition:ISSUES.append(code)

python_files=[
 ROOT/"generate_private_commercial_delta.py",
 ROOT/"generate_private_intra_delta.py",
 ROOT/"test_private_delta_generators.py",
 ROOT/"nonfiscal_batch_runner.py",
 ROOT/"test_nonfiscal_batch_runner.py",
 ROOT/"verify_nonfiscal_batch_bundle.py",
 ROOT/"test_verify_nonfiscal_batch_bundle.py",
 ROOT/"reconcile_nonfiscal_source_lineage.py",
 ROOT/"test_reconcile_nonfiscal_source_lineage.py",
 ROOT/"verify_uc011_handoff_schema.py",
 ROOT/"test_verify_uc011_handoff_schema.py",
 ROOT/"test_mysql_lab.py",
 ROOT/"additive_schema_runner.py",
 ROOT/"build_web_schema_contract.py",
 ROOT/"build_intra_schema_contract.py",
 ROOT/"private_io.py",
 ROOT/"dump_schema.py",
 ROOT/"prepare_four_db_migration.py",
 ROOT/"audit_existing_bridges.py",
 ROOT/"test_additive_web_schema.py",
 ROOT/"test_preparation_pipeline.py",
 ROOT/"test_private_intra_mysql.py",
 ROOT/"test_existing_bridges.py",
 ROOT/"test_temporal_migration.py",
 ROOT/"reconcile_idpag_highwater.py",
 ROOT/"test_idpag_highwater.py",
 ROOT/"sif_dev/audit_dump_ledger.py",
 ROOT/"sif_dev/prepare_pending_migrations.py",
 ROOT/"sif_dev/generate_private_uc011_review.py",
 ROOT/"sif_dev/test_audit_dump_ledger.py",
 ROOT/"sif_snapshot.py", ROOT/"test_sif_snapshot.py", ROOT/"test_sif_pending_snapshot.py",
 ROOT/"test_dump_schema.py", ROOT/"test_legacy_physical_keys.py",
 ROOT/"prepare_idpag_sequence_schema.py", ROOT/"test_idpag_sequence_schema.py",
 ROOT/"prepare_gestio_estat_engine.py", ROOT/"test_gestio_estat_engine.py",
 ROOT/"test_private_four_db_mysql.py",
 ROOT/"build_table_migration_plan.py",ROOT/"test_table_migration_plan.py",
 ROOT/"prepare_commercial_history_review.py",ROOT/"test_commercial_history_review.py",
 ROOT/"prepare_uc011_material_handoff.py",ROOT/"test_uc011_material_handoff.py",
 ROOT/"export_intra_rbac_snapshot.py",ROOT/"test_export_intra_rbac_snapshot.py",
 ROOT/"test_administrative_source_classification.py",
 ROOT/"test_target_table_coverage.py",ROOT/"test_target_coverage_artifacts.py",
 ROOT/"test_nonfiscal_schema_routing.py",ROOT/"test_prepared_package_verification.py",
 ROOT/"sif_dev/prepare_execution_effect_matrix.py",ROOT/"test_sif_effect_matrix_c33.py",
 ROOT/"test_ddl_target_identity.py",ROOT/"test_sif_effect_matrix_c34.py",
 ROOT/"test_sif_effect_matrix_c35.py",
 ROOT/"test_sif_effect_matrix_c36.py",ROOT/"test_nonfiscal_global_identity.py",
 ROOT/"test_mysql_server_identity.py",
 ROOT/"source_authoritative_updates.py",ROOT/"prepare_private_authoritative_updates.py",
 ROOT/"test_source_authoritative_updates.py",ROOT/"test_private_authoritative_updates.py",
 ROOT/"test_authoritative_update_pipeline.py",ROOT/"test_nonfiscal_source_updates_mysql.py",
 ROOT/"test_sif_effect_matrix_c37.py",
 ROOT/"test_sif_effect_matrix_c38.py",
 ROOT/"test_sif_effect_matrix_c39.py",
 ROOT/"test_sif_effect_matrix_c40.py",
 ROOT/"test_admin_invoice_copy.py",ROOT/"test_admin_invoice_copy_mysql.py",
 ROOT/"test_source_archive_invoice_candidates.py",ROOT/"test_invoice_preparation_pipeline.py",
 ROOT/"test_uc118_group_contact_schema.py",
 ROOT/"test_preservation_pipeline_integration.py",
 ROOT/"sif_dev/audit_baseline58_data.py",ROOT/"sif_dev/test_audit_baseline58_data.py",
 ROOT/"reconcile_administrative_invoice_history.py",ROOT/"test_administrative_invoice_history.py",
 ROOT/"test_unified_current_postflight.py",
]
for path in python_files:
    need(path.exists(),"missing_python:"+str(path.relative_to(ROOT)))
    if path.exists():
        try:ast.parse(path.read_text(encoding="utf-8"),filename=str(path))
        except SyntaxError as e:ISSUES.append("syntax:"+str(path.relative_to(ROOT))+":"+str(e.lineno))
web=[ROOT/"web_dev"/x for x in (
 "01_additive_new_tables_core.sql","02_additive_new_tables_commercial.sql",
 "03_additive_group_quote_snapshot.sql","04_additive_columns.sql",
 "05_temporal_snapshot_immutable_triggers_REVIEW.sql",
 "06_uc091_group_tier_index_REVIEW.sql")]
for p in web:need(p.exists(),"missing_web:"+p.name)
if all(p.exists() for p in web):
    n=sum(len(re.findall(r"(?m)^\s*CREATE TABLE\s+",p.read_text())) for p in web[:3])
    need(n==21,"expected_21_web_create")
    need("ADD COLUMN" in web[3].read_text(),"missing_web_columns")
    need(web[4].read_text().count("CREATE TRIGGER ")==2,"missing_immutability_triggers")
    need("ADD INDEX ix_uc091_group_tier_lookup" in web[5].read_text(),"missing_uc091_index")
intra=ROOT/"intra_dev/09_uc130_10_tables_ADDITIVE_REVIEW_ONLY.sql"
need(intra.exists(),"missing_uc130_tables")
if intra.exists():
    names=re.findall(r"(?m)^CREATE TABLE\s+(uc130_[a-zA-Z0-9_]+)\s*\(",intra.read_text())
    need(len(names)==10 and len(set(names))==10,"expected_ten_uc130_tables")

handoff=ROOT/"uc011_handoff_nonfiscal_contract.json"
need(handoff.exists(),"missing_uc011_contract")
if handoff.exists():
    terms=json.loads(handoff.read_text(encoding="utf8"))
    need(terms.get("format")=="PRISMA_UC011_FOUR_DB_HANDOFF_20261029_V1","invalid_uc011_contract")
    need(len(terms.get("source_to_target",[]))>=10,"missing_source_lineage")
    need(terms.get("readiness")=="SOURCES_MAPPED_NOT_FISCALLY_RECONCILED","accidental_uc011_ready_flag")
    need(not any("SIF_WRITE" in str(x) for x in terms.get("source_to_target",[])),"fiscal_writer_mixed_in")
readonly=(
 ROOT/"web_dev/10_idpag_singleton_schema_prepostflight_readonly.sql",
 ROOT/"gestio_dev/04_estat_engine_prepostflight_readonly.sql",
 ROOT/"sif_dev/06_uuid_scope_collation_prepostflight_readonly.sql",
 ROOT/"web_dev/09_idpag_highwater_prepostflight_readonly.sql",
 ROOT/"01_schema_catalog_readonly.sql",
 ROOT/"web_dev/07_nonfiscal_integrity_prepostflight_readonly.sql",
 ROOT/"gestio_dev/02_nonfiscal_integrity_prepostflight_readonly.sql",
 ROOT/"intra_dev/10_nonfiscal_integrity_prepostflight_readonly.sql",
 ROOT/"uc011_source_legacy_web_export_readonly.sql",
 ROOT/"uc011_source_intranet_changes_export_readonly.sql",
)
for file in readonly:
    need(file.exists(),"missing_readonly:"+file.name)
    if file.exists():
        active="\n".join(x for x in file.read_text(encoding="utf8").splitlines()
                         if not x.lstrip().startswith("--"))
        need(bool(re.search(r"\bSELECT\b",active,re.I)),"missing_SELECT:"+file.name)
        need(not bool(re.search(r"(?m)^\s*(?:INSERT|UPDATE|DELETE|DROP|TRUNCATE|ALTER|REPLACE|GRANT|CREATE|SET)\b",active,re.I)),
             "unexpected_write:"+file.name)

sif=REPO/"sif/database/migrations"
migrations=sorted(sif.glob("*.sql"))
need(len(migrations)==149,"expected_149_sif_migrations_branch")
coexistence=sif/"2026_11_04_000001_add_historical_invoice_coexistence_hold.sql"
need(coexistence.is_file(),"missing_c43_historical_coexistence_hold_source")
if coexistence.is_file():
    need(hashlib.sha256(coexistence.read_bytes()).hexdigest()=="ff53933b62e3653a448c343c985d1acd9fdb19b1e0e49020f3d20df5c427890c",
         "c43_historical_coexistence_hold_source_drift")
fix=sif/"2026_10_29_000001_reconcile_existing_dashboard_checks.sql"
need(fix.exists(),"missing_sif_dashboard_correction")
if fix.exists():
    required={"chk_sif_panel_notification_severity","chk_sif_panel_notification_status",
              "chk_sif_panel_target_channel","chk_sif_panel_target_type",
              "chk_sif_panel_target_all","chk_sif_panel_user_state_channel",
              "chk_sif_dashboard_alert_operator","chk_sif_dashboard_alert_severity"}
    sql=fix.read_text()
    need(all(x in sql for x in required),"eight_missing_dashboard_checks")
ledger=ROOT/"sif_dev/migration_ledger_gap_2026_10_28.json"
if ledger.exists():
    data=json.loads(ledger.read_text())
    need(len(data["pending_unregistered_filenames"])==88,"expected_88_pending_sif")
    need(all((sif/name).exists() for name in data["pending_unregistered_filenames"]),"pending_source_missing")
else:ISSUES.append("missing_sif_ledger_manifest")
for p in ["source_snapshots_2026_10_29.json","verified_pk_map.json"]:
    need((ROOT/p).exists(),"missing_manifest:"+p)
source=ROOT/"source_snapshots_2026_10_29.json"
if source.exists():
    need(len(json.loads(source.read_text())["sources"])==6,"six_pinned_sources_required")
for p in ROOT.glob("**/*.sql"):
    # No real individual data INSERTs may be committed in the repo.
    sql=p.read_text(encoding="utf-8")
    if re.search(r"(?mi)^\s*INSERT\s+INTO\s+`(?:usuaris|factures|factura|inscripcions|params)`",sql):
        ISSUES.append("possible_private_data:"+str(p.relative_to(ROOT)))
for domain,expected in (('web',36),('intra',15)):
    path=ROOT/(domain+'_schema_contract.json')
    need(path.exists(),'missing_schema_contract:'+domain)
    if path.exists():
        import hashlib
        contract=json.loads(path.read_text())
        need(len(contract['operations'])==expected,'schema_operation_count:'+domain)
        for op in contract['operations']:
            src=REPO/op['source']
            need(src.is_file() and hashlib.sha256(src.read_bytes()).hexdigest()==op['source_sha256'],
                 'schema_canonical_source_drift:'+op['id'])
transforms=ROOT/'data_transformations.json'
need(transforms.exists(),'missing_transformations')
if transforms.exists():
    rules=json.loads(transforms.read_text())['source_table_rules']
    need(len(rules)==95 and len({r['source'] for r in rules})==95,'expected_81_plus_14_source_table_rules')
    need(not any(r['automatic_data_write'] for r in rules if r['source'] in
         ('gestio.factures','gestio.facts_rels')),
         'economic_history_mixed_into_nonfiscal_import')
    need(all(next((r for r in rules if r['source']=='gestio.'+name),{}).get('policy')=='PRESERVE_PK_ADMINISTRATIVE_EVIDENCE'
             for name in ('cobraments','dates_cobraments','bestretes')),'administrative_source_misclassified')
    legacy=next((r for r in rules if r['source']=='gestio.intranet'),{})
    need(legacy.get('target') is None and legacy.get('policy')=='EXCLUDED_OTHER_SYSTEM'
         and legacy.get('automatic_data_write') is False,'retired_intranet_must_stay_out_of_circuit')
    keys=json.loads((ROOT/'verified_pk_map.json').read_text())['target_primary_keys']
    need(all('intranet' not in tables for tables in keys.values()),'retired_intranet_active_pk_allowlist')
report={"passed":not ISSUES,"issues":ISSUES,
        "python_files_checked":len(python_files),"sif_canonical_count":len(migrations),
        "web_structural_files":len(web),
        "uc130_sql_present":intra.exists(),"mode":"STATIC_ONLY_NO_DATABASE"}
print(json.dumps(report,ensure_ascii=False,indent=2))
sys.exit(0 if not ISSUES else 2)
