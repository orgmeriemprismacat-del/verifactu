#!/usr/bin/env python3
"""UC-011 offline review manifest gate. Never authorizes a fiscal import."""
from __future__ import annotations
import argparse
import json
import re
from pathlib import Path

class ReviewManifestError(ValueError):
    pass

def inspect(report: dict) -> dict:
    """Validate accounting of a private frozen-snapshot report, fail-closed."""
    if not isinstance(report,dict) or report.get('uc')!='UC-011' or report.get('mode')!='OFFLINE_READ_ONLY':
        raise ReviewManifestError('INVALID_REPORT_IDENTITY')
    if any(report.get(k) is not False for k in ('ready_for_import','fully_reconciled','production_authorized')):
        raise ReviewManifestError('UNAUTHORIZED_READY_STATUS')
    for k in ('source_snapshot_sha256','sif_zip_snapshot_sha256'):
        if not isinstance(report.get(k),str) or re.fullmatch('[0-9a-f]{64}',report[k]) is None:
            raise ReviewManifestError('INVALID_SOURCE_SHA')
    counts=report.get('counts');index=report.get('document_index');cases=report.get('case_counts')
    decisions=report.get('decisions');gates=report.get('gates');schema=report.get('schema')
    if any(not isinstance(v,dict) for v in (counts,index,cases,decisions,gates,schema)):
        raise ReviewManifestError('INCOMPLETE_REPORT')
    required=('gestio_factures','sif_factura','gestio_facts_rels','sif_fact_rels','sif_historical_claim_rows','sif_factura_documents')
    if any(type(counts.get(k)) is not int or counts[k]<0 for k in required):
        raise ReviewManifestError('INVALID_COUNTS')
    if type(index.get('only_sif_document_keys')) is not int:
        raise ReviewManifestError('INVALID_COUNTS')
    if any(type(v) is not int or v<0 for v in cases.values()):
        raise ReviewManifestError('INVALID_CASE_COUNTS')
    if sum(cases.values()) != counts['gestio_factures'] + cases.get('SIF_ONLY_REVIEW',0):
        raise ReviewManifestError('CASE_ACCOUNTING_MISMATCH')
    review_rows=sum(v for k,v in cases.items() if k!='TECHNICALLY_LINKED_MATERIAL_REVIEW_REQUIRED')
    if report.get('case_rows_review_only') != review_rows:
        raise ReviewManifestError('REVIEW_QUEUE_COUNT_MISMATCH')
    if any(decisions.get(k) != 0 for k in ('automatic_import_rows','fiscal_queue_records_created','payments_created')):
        raise ReviewManifestError('UNAUTHORIZED_SIDE_EFFECTS')
    if decisions.get('sql_executed') is not False:
        raise ReviewManifestError('UNAUTHORIZED_SIDE_EFFECTS')
    blockers=['MATERIAL_REVIEW_NOT_VERIFIED','CROSS_SNAPSHOT_ATOMICITY_NOT_PROVEN']
    if schema.get('sif_historical_claim_table_present') is not True:
        blockers.append('SIF_HISTORICAL_CLAIM_SCHEMA_NOT_READY')
    if counts['gestio_facts_rels']==0:
        blockers.append('LEGACY_INVOICE_RELATIONS_NOT_AVAILABLE')
    if counts['sif_factura_documents']==0:
        blockers.append('SIF_DOCUMENT_CUSTODY_NOT_EVIDENCED_IN_DUMP')
    if review_rows:
        blockers.append('HISTORIC_DOCUMENT_CONFLICTS_PRESENT')
    return {
        'ok':True, 'read_only':True, 'ready_for_import':False,
        'fully_reconciled':False, 'production_authorized':False,
        'legacy_invoice_rows':counts['gestio_factures'],
        'sif_invoice_rows':counts['sif_factura'],
        'review_queue_rows':review_rows,
        'technically_linked_needing_material_review':cases.get('TECHNICALLY_LINKED_MATERIAL_REVIEW_REQUIRED',0),
        'blockers':blockers,
        'source_snapshot_sha256':report['source_snapshot_sha256'],
        'sif_zip_snapshot_sha256':report['sif_zip_snapshot_sha256'],
    }

def main(argv=None):
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('review_aggregate_json',type=Path)
    args=p.parse_args(argv)
    try:
        if not args.review_aggregate_json.is_file() or args.review_aggregate_json.stat().st_size>1024*1024:
            raise ReviewManifestError('INVALID_INPUT_FILE')
        report=json.loads(args.review_aggregate_json.read_text(encoding='utf-8'))
        print(json.dumps(inspect(report),sort_keys=True,ensure_ascii=False))
        return 0
    except (OSError,UnicodeError,ValueError,TypeError,KeyError) as e:
        code=str(e) if isinstance(e,ReviewManifestError) else 'INVALID_REVIEW_REPORT'
        print(json.dumps({'ok':False,'ready_for_import':False,'error_code':code}))
        return 2

if __name__=='__main__':raise SystemExit(main())
