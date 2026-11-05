#!/usr/bin/env python3
"""Prepare private source material for the existing UC011 owner tools.

Default mode preserves original invoice/relations and empty adapter evidence.
The explicit C40 source-archive-candidates mode projects the original archive
and pinned historical renderer into inputs for the existing pure owner builder;
it neither approves nor imports invoices. Both modes verify exact bytes on
replay. No legacy PHP, database connection or fiscal writer is invoked here.
"""
from __future__ import annotations

import argparse
from collections import Counter, defaultdict
from datetime import datetime
from decimal import Decimal, InvalidOperation
import hashlib
import json
from pathlib import Path
import re
import os
import stat
import subprocess
import sys

import generate_private_commercial_delta as source
from nonfiscal_batch_runner import decode_sql
import private_io

HERE=Path(__file__).resolve().parent
REPO=HERE.parents[2]
SNAPSHOTS=HERE/'source_snapshots_2026_10_29.json'
OWNER_ADAPTER=REPO/'sif/src/Service/HistoricalInvoiceLegacyPayloadAdapter.php'
OWNER_ADAPTER_PATH='sif/src/Service/HistoricalInvoiceLegacyPayloadAdapter.php'
REVIEWED_OWNER_REF='335c85c77541dc80586561a6a064de3296dec27f'
REVIEWED_CLAIMS_OWNER_REF='90b2a1e20dba4ef2d6188da97973ea9b986df0ce'
REVIEWED_PDO_R_OWNER_REF='126b54e3f1051af3ef550e44be46d2d2eb60da3c'
# Provenance for a source/decision/test review, not an import approval or a claim
# that the owner's tests were executed here. No owner PHP is loaded or run.
REVIEWED_OWNER_FILES={
    OWNER_ADAPTER_PATH:'5e0a3230529f17177470ed8e5d349ef722e7076c066c71e502f6617a8fba4fa3',
    'sif/src/Service/HistoricalInvoicePayloadBuilder.php':'2bcfeff90900cec2cc636607cba200d6be59daecc996ecc866058ea7b91263fa',
    'sif/src/Service/HistoricalInvoiceDecimal.php':'1482e0362487d234c2293bc0225480eae17ac3a2ad4811be17e4d0f8a888445d',
    'sif/src/Service/HistoricalRectificationEvidence.php':'46094ccc2f5f1009a36a6c50b349cec289ebebbdbf46e966197f46a4d1f70fea',
    'sif/src/Repository/HistoricalInvoiceRectificationLinkRepository.php':'385b24fc504c57b2a1f600de581078aeebeaea61385d2dc3b17dd9264d58e852',
    'sif/src/Service/HistoricalInvoiceMigrationService.php':'3dc6a08329eff15b3a20d4f5a4a1ebe671980d796c2edc4dc3813fc880c4ec74',
    'sif/src/Repository/HistoricalInvoiceMigrationRepository.php':'2a3c62cd911e83567e3ada40093cd651e739b452a5095e6de315d4560abb10ea',
    'sif/src/Service/HistoricalInvoiceTargetReconciliationIndex.php':'a0e157bff61d3c7452798abd306696ee02bd51d5a4199e5fa9479ae6d6fe026e',
    'sif/tests/run-uc011-rectification-evidence-no-db.php':'cef0cb9ecc298132beeefeff9a9033bec74545299e9b910e3924f33ac189c7be',
    'sif/tests/run-uc011-identity-first-aliases-no-db.php':'124a3235f083b799cd563ae2113cc4829b4b7de988bc71d7359b280fe8443082',
    'sif/tests/run-uc011-decimal-idempotency-no-db.php':'0b17107160a35e00156a3b3f42557c82a2b7067cfd8003bfadf7b501e915230c',
    '00-control/01-governanca/EXEC-UC011-RECTIFICATIVES-2026-10-29-02.md':'8fe93f4fcdfa8f916eebc6ab552d58a070936bd0fdc9366947b951559dc5e1da',
}
REVIEWED_OWNER_PROFILES={
    REVIEWED_OWNER_REF:REVIEWED_OWNER_FILES,
    # Claims/ledger readiness and direct CLI hardening reviewed at this ref.
    # This is source provenance only: material/readiness/import gates stay false.
    REVIEWED_CLAIMS_OWNER_REF:{
        'sif/src/Service/HistoricalInvoiceLegacyPayloadAdapter.php':'5e0a3230529f17177470ed8e5d349ef722e7076c066c71e502f6617a8fba4fa3',
        'sif/src/Service/HistoricalInvoicePayloadBuilder.php':'2bcfeff90900cec2cc636607cba200d6be59daecc996ecc866058ea7b91263fa',
        'sif/src/Service/HistoricalInvoiceDecimal.php':'1482e0362487d234c2293bc0225480eae17ac3a2ad4811be17e4d0f8a888445d',
        'sif/src/Service/HistoricalRectificationEvidence.php':'46094ccc2f5f1009a36a6c50b349cec289ebebbdbf46e966197f46a4d1f70fea',
        'sif/src/Repository/HistoricalInvoiceRectificationLinkRepository.php':'385b24fc504c57b2a1f600de581078aeebeaea61385d2dc3b17dd9264d58e852',
        'sif/src/Service/HistoricalInvoiceMigrationService.php':'ff94feb01e132783546cdf37984237356423d766b34d06e09c8c778efff250a3',
        'sif/src/Repository/HistoricalInvoiceMigrationRepository.php':'2a3c62cd911e83567e3ada40093cd651e739b452a5095e6de315d4560abb10ea',
        'sif/src/Service/HistoricalInvoiceTargetReconciliationIndex.php':'a0e157bff61d3c7452798abd306696ee02bd51d5a4199e5fa9479ae6d6fe026e',
        'sif/tests/run-uc011-rectification-evidence-no-db.php':'cef0cb9ecc298132beeefeff9a9033bec74545299e9b910e3924f33ac189c7be',
        'sif/tests/run-uc011-identity-first-aliases-no-db.php':'124a3235f083b799cd563ae2113cc4829b4b7de988bc71d7359b280fe8443082',
        'sif/tests/run-uc011-decimal-idempotency-no-db.php':'0b17107160a35e00156a3b3f42557c82a2b7067cfd8003bfadf7b501e915230c',
        '00-control/01-governanca/EXEC-UC011-RECTIFICATIVES-2026-10-29-02.md':'8fe93f4fcdfa8f916eebc6ab552d58a070936bd0fdc9366947b951559dc5e1da',
        'sif/src/Service/HistoricalInvoiceLegacyCoveragePreflight.php':'9d1219ec2188511def6d38c472ac36c4a639d3e06f825439c461126cc6ef189b',
        'sif/scripts/process-historical-invoice-migration.php':'48337cda227b6b35a538ec804c1c36ea7952da2e63eb884b767e20059d5ec54c',
        'sif/scripts/uc011-historical-dev-trial.php':'5f8d012938d04ce77c4333ab1b109a920013171aa3583ae21233b26cc441cfa4',
        'sif/tests/run-uc011-coverage-readiness-no-db.php':'ba886a569d5d4bc3b038e9944bab11b9c544ce4e1ec8df536b814d2e76b043f4',
        'sif/tests/run-uc011-coverage-inspect-fake-pdo.php':'18615440df8c5d110ebb92dd198827a7051f1434f4f7fa269b4c918ded8b73ed',
        'scripts/migration/tests/test_uc011_direct_cli_negative.py':'f40553ff021d15a6b8f239533e1590e80bd696d34923319983ebf90d340c61f0',
        'documentacio/04-casos-us/UC-011/10-preflight-claims-entrades-cli-2026-10-29.md':'8987e252d4a9a5c11e292521705bc20cda0fda8958de7e522f7b3197c8d35123',
        'sif/database/migrations/2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql':'04459db5d2da8145ea59eb5419155c7c0f81c57db7eb682314188580f93233b7',
    },
    # Silent-PDO failure handling and the owner R-review builder are source-pinned.
    # This does not approve R originals, fiscal mode/reason or an import.
    REVIEWED_PDO_R_OWNER_REF:{
        'sif/src/Service/HistoricalInvoiceLegacyPayloadAdapter.php':'5e0a3230529f17177470ed8e5d349ef722e7076c066c71e502f6617a8fba4fa3',
        'sif/src/Service/HistoricalInvoicePayloadBuilder.php':'2bcfeff90900cec2cc636607cba200d6be59daecc996ecc866058ea7b91263fa',
        'sif/src/Service/HistoricalInvoiceDecimal.php':'1482e0362487d234c2293bc0225480eae17ac3a2ad4811be17e4d0f8a888445d',
        'sif/src/Service/HistoricalRectificationEvidence.php':'46094ccc2f5f1009a36a6c50b349cec289ebebbdbf46e966197f46a4d1f70fea',
        'sif/src/Repository/HistoricalInvoiceRectificationLinkRepository.php':'f09dd754d6b887d635f686e3543460ffdb925ebb5ed0ad225f2590eee4b85740',
        'sif/src/Service/HistoricalInvoiceMigrationService.php':'ff94feb01e132783546cdf37984237356423d766b34d06e09c8c778efff250a3',
        'sif/src/Repository/HistoricalInvoiceMigrationRepository.php':'3fe3c8b0e0679298b0b0d0c4e736a015c1cc91d054e16f28611025fe272b4bc2',
        'sif/src/Service/HistoricalInvoiceTargetReconciliationIndex.php':'a0e157bff61d3c7452798abd306696ee02bd51d5a4199e5fa9479ae6d6fe026e',
        'sif/tests/run-uc011-rectification-evidence-no-db.php':'cef0cb9ecc298132beeefeff9a9033bec74545299e9b910e3924f33ac189c7be',
        'sif/tests/run-uc011-identity-first-aliases-no-db.php':'124a3235f083b799cd563ae2113cc4829b4b7de988bc71d7359b280fe8443082',
        'sif/tests/run-uc011-decimal-idempotency-no-db.php':'0b17107160a35e00156a3b3f42557c82a2b7067cfd8003bfadf7b501e915230c',
        '00-control/01-governanca/EXEC-UC011-RECTIFICATIVES-2026-10-29-02.md':'8fe93f4fcdfa8f916eebc6ab552d58a070936bd0fdc9366947b951559dc5e1da',
        'sif/src/Service/HistoricalInvoiceLegacyCoveragePreflight.php':'dae4b2fbf237bbb7044c89c4ac4127ee4cd227adcc8eaad0c2392d40cb1f1541',
        'sif/scripts/process-historical-invoice-migration.php':'48337cda227b6b35a538ec804c1c36ea7952da2e63eb884b767e20059d5ec54c',
        'sif/scripts/uc011-historical-dev-trial.php':'5f8d012938d04ce77c4333ab1b109a920013171aa3583ae21233b26cc441cfa4',
        'sif/tests/run-uc011-coverage-readiness-no-db.php':'ba886a569d5d4bc3b038e9944bab11b9c544ce4e1ec8df536b814d2e76b043f4',
        'sif/tests/run-uc011-coverage-inspect-fake-pdo.php':'0f269b828d19db71adceb04dc4e286fb39de49225de02b155be1466ef5db06e9',
        'scripts/migration/tests/test_uc011_direct_cli_negative.py':'f40553ff021d15a6b8f239533e1590e80bd696d34923319983ebf90d340c61f0',
        'documentacio/04-casos-us/UC-011/10-preflight-claims-entrades-cli-2026-10-29.md':'8987e252d4a9a5c11e292521705bc20cda0fda8958de7e522f7b3197c8d35123',
        'sif/database/migrations/2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql':'04459db5d2da8145ea59eb5419155c7c0f81c57db7eb682314188580f93233b7',
        'sif/src/Repository/HistoricalInvoiceLegacyCoverageRepository.php':'26b72a3ded5f02eaad7f15d436117f32d4b32975a5678ab2968152ac6921321c',
        'sif/src/Service/HistoricalInvoiceMigrationPreflight.php':'9def9c3acd16caaf010851eea788b170a64476ae6e6b7a312ab5ac385f7e0e6f',
        'sif/src/Service/HistoricalRectificationCandidateIndex.php':'1f8a0ac3f2b2ff6609ede8e4c2435c95fe2c65867a5a6c33defbf5d5d67efe72',
        'scripts/migration/build_uc011_r_review_bundle.py':'d894d7e8bf4f8f410b443e42eeade2c992ce9482380aed12b53d5b63b8a37dd8',
        'scripts/migration/build_uc011_target_review_bundle.py':'17ba4da44f955af0909c443ab4cc840f7aaacbcc33f0670faee13161bf333526',
        'scripts/migration/tests/test_build_uc011_r_review_bundle.py':'d27b20b9674f552f4f02ab49f31532d582d2b3555991b22b8c5aa01353aac5e3',
        'sif/scripts/preview-uc011-rectification-candidates.php':'07b39d50433a861af8cee81723adc45f3207bcd9dcf97a9994634d2a556b5e21',
        'sif/tests/run-uc011-pdo-false-returns-no-db.php':'e3853bd8c65ced3315050f8c96ff7f1b95969dde165d9582a783014bf05811b9',
        'sif/tests/run-uc011-rectification-candidates-no-db.php':'d7dd66160b62ca72725ee79b8a5312b33e691d081422e242bf26c0924960d97c',
        'gestio/database/diagnostics/2026_10_29_uc011_r_candidate_sources_readonly.sql':'822b0324068006e45050f5fe881708ecd060936e7e1379d23f9d268eb3eb7679',
        'sif/database/diagnostics/2026_10_29_uc011_r_candidate_originals_readonly.sql':'a05b43188c08560354d30a6052c8c08ebe164a80a93d77de5485126d67c00eb8',
        'documentacio/04-casos-us/UC-011/11-errors-silenciosos-pdo-i-proves-2026-10-29.md':'7c50ad313735e283dd179cfd462c4347f9b817c56a26d6919b116ad3dce32025',
    },
    # Earlier reviewed owner snapshot: these three capabilities already existed,
    # before the later exact-decimal hardening. No decimal/runtime readiness claim.
    '3cd6e2c6a6872690b854cee0f30de59d1784895e':{
        OWNER_ADAPTER_PATH:'5e0a3230529f17177470ed8e5d349ef722e7076c066c71e502f6617a8fba4fa3',
        'sif/src/Service/HistoricalInvoicePayloadBuilder.php':'0e5aea5c9def40f9b8bea3030b09a775c66bb55bd81de54be90a62087fcf3250',
        'sif/src/Service/HistoricalRectificationEvidence.php':'46094ccc2f5f1009a36a6c50b349cec289ebebbdbf46e966197f46a4d1f70fea',
        'sif/src/Repository/HistoricalInvoiceRectificationLinkRepository.php':'385b24fc504c57b2a1f600de581078aeebeaea61385d2dc3b17dd9264d58e852',
        'sif/src/Service/HistoricalInvoiceMigrationService.php':'3dc6a08329eff15b3a20d4f5a4a1ebe671980d796c2edc4dc3813fc880c4ec74',
        'sif/src/Repository/HistoricalInvoiceMigrationRepository.php':'c8b1ca2edeed430719c240542c490d8bd65b02124520c634fe7d8e288f2a8297',
        'sif/src/Service/HistoricalInvoiceTargetReconciliationIndex.php':'e0e6ce0faae0432edfc907203f6371cef2c96364b833674f451913cb5a46b096',
        'sif/tests/run-uc011-rectification-evidence-no-db.php':'cef0cb9ecc298132beeefeff9a9033bec74545299e9b910e3924f33ac189c7be',
        'sif/tests/run-uc011-identity-first-aliases-no-db.php':'124a3235f083b799cd563ae2113cc4829b4b7de988bc71d7359b280fe8443082',
    },
}
CAPABILITY_NAMES=('historical_r_series_rectification_linkage',
                  'legacy_data_pagament_forwarding','source_id_uuid_first_reconciliation')
FORMAT='PRISMA_UC011_MATERIAL_HANDOFF_V1'
INVOICE_COLUMNS=('id','factura_relacionada','tipus','any','ordre','num','data','data_pagament',
    'num_comanda','generada','rao','cif','adreca','cp','poblacio','concepte1','concepte2',
    'import','entitat','forma_pagament','curs','hores','observacions','E_FACT')
LINK_COLUMNS=('ID','FACTURA_RELACIONADA','TIPUS','ANY','ORDRE','ENTITAT','FORMA_PAGAMENT',
              'OBS','ESTAT','E_FACT')
EVIDENCE_GROUPS=('original_invoice_verified','non_verifactu_verified','fiscal_details_verified',
    'reviewer_id','review_reference','emesa_abans_cobrament','issuer_mapping_verified',
    'issuer_legacy_entity','fiscal_type','issuer','billing','totals','lines')

# Opt-in C40 archive projection. It does not change the default adapter handoff
# or reinterpret its missing evidence as permission to import.
SOURCE_ARCHIVE_PROFILE='ORIGINAL_GESTIO_INVOICE_ARCHIVE_V1'
SOURCE_ARCHIVE_SIF_GAPS_PROFILE='ORIGINAL_GESTIO_SIF_ID_GAPS_ARCHIVE_V1'
SOURCE_ARCHIVE_RENDERER='original/intranet/Intranet.php'
SOURCE_ARCHIVE_RENDERER_REF='b1f26f630d5b2bd07c189bf09fa98b54512c8f62'
SOURCE_ARCHIVE_RENDERER_SHA256='99c08b27a1ea1a44c58106e477cf8035cfca5f34bd3e20d27910d80857c99096'
SOURCE_ARCHIVE_DECISION='00-control/01-governanca/EXEC-MIGRACIO-QUARANTENA-ROLS-I-REVISIO-FACTURES-2026-11-04-40.md'
SOURCE_ARCHIVE_SIF_GAPS_DECISION='00-control/01-governanca/EXEC-MIGRACIO-COBERTURA-HISTORICA-I-ASSAIG-COMPLET-2026-11-04-41.md'
SOURCE_ARCHIVE_FORMAT='PRISMA_UC011_SOURCE_ARCHIVE_CANDIDATES_V1'

class Stop(RuntimeError):
    pass


def json_text(value):
    return json.dumps(value,ensure_ascii=False,sort_keys=True,separators=(',',':'))+'\n'


def sha_bytes(value):
    return hashlib.sha256(value).hexdigest()


def decoded(record):
    result={}
    for key,raw in record.items():
        value=decode_sql(raw)
        # Source numeric literals keep decimal precision; textual zeroes stay
        # textual. IDs exported as integer SQL literals retain integer shape.
        if raw=='NULL':result[key]=None
        elif re.fullmatch(r'-?\d+',raw):result[key]=int(raw)
        elif not raw.startswith("'"):result[key]=str(value)
        else:result[key]=value
    return result


def rows(path):
    for table,raw in source.dump_rows(path,{'factures','facts_rels'}):
        expected=INVOICE_COLUMNS if table=='factures' else LINK_COLUMNS
        if set(raw)!=set(expected):raise Stop('SOURCE_MATERIAL_COLUMN_SET_CHANGED')
        values=decoded(raw)
        yield table,{key:values[key] for key in expected}


def join_key(row,*,link=False):
    fields=('TIPUS','ANY','ORDRE','ENTITAT') if link else ('tipus','any','ordre','entitat')
    series,year,order,entity=(row[key] for key in fields)
    # Same technical components used by the owner's SELECT/strcasecmp checks.
    # This only gathers original relation candidates, never establishes an
    # invoice claim, tax interpretation or entitlement.
    return (str(series).strip().upper() if series is not None else None,
            year,order,str(entity).strip().upper() if entity is not None else None)


def _owner_path(checkout, relative):
    root=Path(checkout).resolve();path=root/relative
    if path.is_symlink() or root not in path.resolve().parents or not path.is_file():
        raise Stop('OWNER_REFERENCE_FILE_MISSING_OR_UNSAFE:'+relative)
    return path


def owner_contract(owner_checkout=None, owner_ref=None):
    """Bind claims to a reviewed set of exact source bytes, never a class name."""
    if owner_ref is not None and not re.fullmatch(r'[a-f0-9]{40}',owner_ref):
        raise Stop('OWNER_REFERENCE_REQUIRES_FULL_COMMIT_SHA')
    if owner_ref is not None and owner_checkout is None:
        raise Stop('OWNER_REFERENCE_REQUIRES_EXPLICIT_CHECKOUT')
    checkout=Path(owner_checkout).resolve() if owner_checkout is not None else REPO
    adapter=_owner_path(checkout,OWNER_ADAPTER_PATH)
    files={OWNER_ADAPTER_PATH:source.sha256(adapter)}
    profile=REVIEWED_OWNER_PROFILES.get(owner_ref) if owner_checkout is not None else None
    known=profile is not None
    if known:
        files={relative:source.sha256(_owner_path(checkout,relative))
               for relative in profile}
        for relative,expected in profile.items():
            if files[relative]!=expected:
                raise Stop('REVIEWED_OWNER_SOURCE_SHA_MISMATCH:'+relative)
        capabilities={
            'historical_r_series_rectification_linkage':'IMPLEMENTED_REQUIRES_INDEPENDENT_RECTIFICATION_EVIDENCE',
            'legacy_data_pagament_forwarding':'IMPLEMENTED_STRICT_DATE_VALIDATION_NO_PAYMENT_INFERENCE',
            'source_id_uuid_first_reconciliation':'IMPLEMENTED_TECHNICAL_REVIEW_ONLY'}
    else:
        capabilities={name:'UNKNOWN_REQUIRES_OWNER_CONTRACT_REVIEW' for name in CAPABILITY_NAMES}
    return {'adapter':{'class':'Prisma\\Sif\\Service\\HistoricalInvoiceLegacyPayloadAdapter',
        'method':'prepare','arguments':['invoice','links','evidence'],
        'source_path':OWNER_ADAPTER_PATH,'source_sha256':files[OWNER_ADAPTER_PATH],
        'owner_pr':870,'owner_ref':owner_ref,
        'owner_contract_status':'REVIEWED_SOURCE_PROFILE_MATCH' if known else 'UNKNOWN_OWNER_CONTRACT',
        'checkout_selection':'EXPLICIT_OWNER_CHECKOUT' if owner_checkout is not None else 'LOCAL_CHECKOUT'},
        'reviewed_owner_files':files,'capabilities':capabilities,
        'owner_tests_executed_by_exporter':False,
        'main_or_hosting_integration_verified':False,
        'ready_for_import':False}


def evidence_contract(owner=None):
    owner=owner_contract() if owner is None else owner
    reviewed=owner['adapter']['owner_contract_status']=='REVIEWED_SOURCE_PROFILE_MATCH'
    return {'format':'PRISMA_UC011_REQUIRED_ORIGINAL_EVIDENCE_V2',
      **owner,
      'required_evidence_groups':list(EVIDENCE_GROUPS),
      'requirements':{
        'original_invoice_verified':'Explicit independently reviewed original document proof; no generated flag.',
        'non_verifactu_verified':'Explicit historical non-VERIFACTU proof; never inferred from date/number.',
        'fiscal_details_verified':'Explicit original fiscal/line/tax review.',
        'reviewer_id':'Original review actor, nonblank; not filled by the exporter.',
        'review_reference':'Documentary reference, nonblank; not a source-group guess.',
        'emesa_abans_cobrament':'Explicit binary evidence independent of E_FACT.',
        'issuer_mapping_verified':'Explicit reviewed mapping from legacy entity code to original issuer.',
        'issuer_legacy_entity':'Must agree with source invoice.entitat.',
        'fiscal_type':'Explicit independently reviewed fiscal type; an R needs its original link, mode and reason. Export does not classify it.',
        'issuer':'Original reviewed issuer object, including nif/name.',
        'billing':'Original reviewed billing object, including name/nif; original nonblank cif must agree.',
        'totals':'Original reviewed fiscal totals; source import alone does not establish tax/base/discount.',
        'lines':'Original structured fiscal lines and allocations; never inferred from concept text or student count.'},
      'optional_conditional_evidence':{
        'verified_inscription_ids':'Explicit per-document enrollment proof; empty source group does not supply it.',
        'per_document_inscriptions_verified':'Required true if verified inscription IDs are supplied.',
        'document':'Verified original document metadata/bytes only; no PDF rendering or guessed path/hash.',
        'rectification':{
            'contract_status':'REVIEWED_OWNER_REQUIREMENTS' if reviewed else 'UNKNOWN_REQUIRES_OWNER_CONTRACT_REVIEW',
            'applies_to':'Historical R only; never infer an original or mode from group/amount.',
            'required_fields':['original_link_verified','mode_verified','reason_verified',
                'original_legacy_id','original_uuid_factura','original_num_visible',
                'mode','reason','review_reference'] if reviewed else [],
            'allowed_modes':['DIFERENCIES','SUBSTITUCIO'] if reviewed else [],
            'archive_d_parent':{
                'required_fields':['archive_alias_audit_verified','archive_alias_decision'],
                'decision':'DEC-DATA-HISTORICAL-D-ARCHIVE-2026-10-14-01',
                'immutable_sif_audit_verification_required':True} if reviewed else None},
        'missing_original_links':{
            'contract_status':'REVIEWED_OWNER_REQUIREMENTS' if reviewed else 'UNKNOWN_REQUIRES_OWNER_CONTRACT_REVIEW',
            'required_fields':['legacy_relation_absence_verified','independent_document_source_reviewed',
                               'source_dump_sha256'] if reviewed else [],
            'source_dump_sha256':'Must match the reviewed source snapshot in manifest; exporter never supplies review flags.'}},
      'source_field_semantics':{
        'E_FACT':'Electronic-document flag, never invoice-before-payment evidence.',
        'data_pagament':'Preserved original metadata; forwarding depends on the selected reviewed owner contract. Never CHARGE or PAID evidence.',
        'num_comanda':'Original legacy order integer, not a signed Redsys intent/notification.',
        'concepte1/concepte2':'Unmodified original text, not automatically parsed into fiscal lines.',
        'import':'Original exported decimal literal retained as text; never binary floating-point conversion.'},
      'material_evidence_file':'Evidence must be supplied and reviewed separately; immutable source bundle remains unchanged.',
      'ready_for_import':False,'fiscal_payload_generated':False}


def implementation_hashes():
    paths=(Path(__file__),HERE/'generate_private_commercial_delta.py',
           HERE/'nonfiscal_batch_runner.py',HERE/'private_io.py')
    return {str(path.relative_to(REPO)):source.sha256(path) for path in paths}


def _emit(output,name,text,files,*,existing,records,kind):
    data=text.encode('utf8');path=output/name
    if existing:
        if not path.is_file() or path.is_symlink() or path.read_bytes()!=data:
            raise Stop('EXISTING_MATERIAL_ARTIFACT_DIFFERS')
    else:
        private_io.write(path,text)
    files.append({'file':name,'sha256':sha_bytes(data),'bytes':len(data),'records':records,'kind':kind})


def prepare(source_dump, out_private, batch_size=100, *, owner_checkout=None, owner_ref=None):
    source_dump=private_io.outside(Path(source_dump))
    output=private_io.outside(Path(out_private))
    if not source_dump.is_file():raise Stop('PRIVATE_SOURCE_FILE_REQUIRED')
    if not 1<=batch_size<=1000:raise Stop('MATERIAL_BATCH_SIZE_OUT_OF_RANGE')
    pin=json.loads(SNAPSHOTS.read_text())['sources']['legacy_gestio']
    input_hash=source.sha256(source_dump)
    if input_hash!=pin['sha256']:raise Stop('SOURCE_SNAPSHOT_SHA_MISMATCH')
    code_hashes=implementation_hashes()
    owner=owner_contract(owner_checkout,owner_ref)
    contract=evidence_contract(owner);contract_text=json_text(contract)
    existing=output.exists()
    if existing:
        if not output.is_dir() or not (output/'manifest.json').is_file():
            raise Stop('EXISTING_MATERIAL_BUNDLE_INCOMPLETE')
    else:output=private_io.directory(output)

    invoices=Counter();documents=Counter();relations=defaultdict(list);all_relations=[]
    count_invoices=0
    for table,row in rows(source_dump):
        if table=='factures':
            invoices[row['id']]+=1;documents[join_key(row)]+=1;count_invoices+=1
        else:
            key=join_key(row,link=True)
            relations[key].append(row);all_relations.append((key,row))
    if count_invoices==0:raise Stop('NO_SOURCE_INVOICE_ROWS')
    files=[]
    _emit(output,'evidence-required.json',contract_text,files,existing=existing,records=1,kind='ADAPTER_EVIDENCE_CONTRACT')
    codes=Counter();batch=[];emitted=0;batch_no=0;matched=Counter()
    for table,row in rows(source_dump):
        if table!='factures':continue
        key=join_key(row);links=relations.get(key,[])
        review=['MATERIAL_EVIDENCE_NOT_PROVIDED']
        if not links:review.append('ORIGINAL_RELATION_ROWS_NOT_FOUND')
        else:matched[key]+=1
        if invoices[row['id']]!=1:review.append('SOURCE_INVOICE_ID_DUPLICATED')
        if documents[key]!=1:review.append('SOURCE_DOCUMENT_COMPONENTS_DUPLICATED')
        relation_ids=[link['ID'] for link in links]
        if len(relation_ids)!=len(set(relation_ids)):
            review.append('ORIGINAL_RELATION_IDS_DUPLICATED')
        codes.update(review)
        item={'format':FORMAT,'source':{'legacy_id':row['id'],'invoice':row,'links':links},
          'adapter_arguments':{'invoice':'source.invoice','links':'source.links','evidence':'evidence'},
          'evidence':{},'evidence_requirements':{name:'NOT_PROVIDED_REQUIRES_REVIEW' for name in EVIDENCE_GROUPS},
          'conditional_requirements':'evidence-required.json#optional_conditional_evidence',
          'review_codes':review,'status':'REVIEW_REQUIRED','ready_for_import':False,
          'eligible_for_import':False,'fully_reconciled':False,'fiscal_payload_generated':False,
          'owner_adapter_validation':'NOT_RUN_MATERIAL_EVIDENCE_MISSING'}
        batch.append(json_text(item));emitted+=1
        if len(batch)==batch_size:
            batch_no+=1
            _emit(output,f'items/batch-{batch_no:05}.jsonl',''.join(batch),files,
                  existing=existing,records=len(batch),kind='ORIGINAL_ADAPTER_ARGUMENTS')
            batch=[]
    if batch:
        batch_no+=1
        _emit(output,f'items/batch-{batch_no:05}.jsonl',''.join(batch),files,
              existing=existing,records=len(batch),kind='ORIGINAL_ADAPTER_ARGUMENTS')
    unmatched=[{'source_link':row,'status':'REVIEW_REQUIRED','review_code':'ORIGINAL_RELATION_WITHOUT_SOURCE_INVOICE'}
               for key,row in all_relations if not matched[key]]
    _emit(output,'unmatched-original-relations.jsonl',''.join(json_text(row) for row in unmatched),files,
          existing=existing,records=len(unmatched),kind='ORIGINAL_UNMATCHED_RELATIONS')
    if emitted!=count_invoices:raise Stop('SOURCE_INVOICE_COUNT_CHANGED')
    if source.sha256(source_dump)!=input_hash:raise Stop('SOURCE_CHANGED_DURING_MATERIAL_PREPARATION')
    if code_hashes!=implementation_hashes() or owner_contract(owner_checkout,owner_ref)!=owner:
        raise Stop('IMPLEMENTATION_CHANGED_DURING_MATERIAL_PREPARATION')
    manifest={'format':FORMAT,'status':'REVIEW_REQUIRED_NOT_IMPORTABLE','owner_pr':870,
      'source_sha256':input_hash,'source_tables':['gestio.factures','gestio.facts_rels'],
      'source_column_contract':{'factures':list(INVOICE_COLUMNS),'facts_rels':list(LINK_COLUMNS)},
      'implementation_sha256':code_hashes,'owner_adapter':contract['adapter'],
      'owner_capabilities':owner['capabilities'],'reviewed_owner_files':owner['reviewed_owner_files'],
      'evidence_contract_sha256':sha_bytes(contract_text.encode()),'batch_size':batch_size,
      'source_invoice_rows':count_invoices,'source_relation_rows':len(all_relations),
      'unmatched_original_relation_rows':len(unmatched),'material_items':emitted,'item_batches':batch_no,
      'status_counts':{'REVIEW_REQUIRED':emitted},'review_code_counts':dict(sorted(codes.items())),
      'files':files,'ready_for_import':False,'eligible_for_import':False,'fully_reconciled':False,
      'fiscal_payload_generated':False,'database_connections_made':False,'invoice_payment_aeat_fiscal_hash_writes':0}
    manifest_text=json_text(manifest)
    if existing:
        if (output/'manifest.json').is_symlink() or (output/'manifest.json').read_text()!=manifest_text:
            raise Stop('EXISTING_MATERIAL_MANIFEST_DIFFERS')
        expected={row['file'] for row in files}|{'manifest.json'}
        actual={str(path.relative_to(output)) for path in output.rglob('*') if path.is_file() or path.is_symlink()}
        if actual!=expected:raise Stop('UNEXPECTED_MATERIAL_ARTIFACT')
    else:private_io.write(output/'manifest.json',manifest_text)
    return {'format':FORMAT,'status':'EXISTING_PACKAGE_VERIFIED' if existing else 'PREPARED_REVIEW_ONLY',
      'source_sha256':input_hash,'source_invoice_rows':count_invoices,'source_relation_rows':len(all_relations),
      'unmatched_original_relation_rows':len(unmatched),'material_items':emitted,'item_batches':batch_no,
      'status_counts':manifest['status_counts'],'review_code_counts':manifest['review_code_counts'],
      'manifest_sha256':sha_bytes(manifest_text.encode()),'evidence_contract_sha256':manifest['evidence_contract_sha256'],
      'owner_adapter':contract['adapter'],'ready_for_import':False,'fiscal_payload_generated':False,
      'owner_capabilities':owner['capabilities'],
      'owner_contract_status':owner['adapter']['owner_contract_status'],
      'database_connections_made':False,'invoice_payment_aeat_fiscal_hash_writes':0}


def _archive_json(raw):
    def unique(pairs):
        result={}
        for key,value in pairs:
            if key in result:raise Stop('ARCHIVE_DUPLICATE_JSON_KEY')
            result[key]=value
        return result
    return json.loads(raw,object_pairs_hook=unique)


def _archive_input_identity(path):
    if path.is_symlink() or any(p.is_symlink() for p in path.absolute().parents):
        raise Stop('ARCHIVE_INPUT_SYMLINK_REFUSED')
    info=path.stat()
    if not stat.S_ISREG(info.st_mode) or info.st_nlink!=1:
        raise Stop('ARCHIVE_REGULAR_BOUNDED_INPUT_REQUIRED')
    return (info.st_dev,info.st_ino,info.st_size,info.st_mtime_ns)


def _archive_file(path,expected_sha=None,maximum=128*1024*1024,*,identity_bindings=None):
    if not isinstance(expected_sha,str) or re.fullmatch(r'[a-f0-9]{64}',expected_sha) is None:
        raise Stop('ARCHIVE_EXPLICIT_EXTERNAL_SHA_REQUIRED')
    raw_path=Path(path)
    if raw_path.is_symlink() or any(p.is_symlink() for p in raw_path.absolute().parents):
        raise Stop('ARCHIVE_INPUT_SYMLINK_REFUSED')
    path=private_io.outside(raw_path)
    info=path.stat()
    if not stat.S_ISREG(info.st_mode) or info.st_nlink!=1 or info.st_size>maximum:
        raise Stop('ARCHIVE_REGULAR_BOUNDED_INPUT_REQUIRED')
    raw=path.read_bytes();digest=sha_bytes(raw)
    after=path.stat()
    if (info.st_dev,info.st_ino,info.st_size,info.st_mtime_ns)!=(
            after.st_dev,after.st_ino,after.st_size,after.st_mtime_ns):
        raise Stop('ARCHIVE_INPUT_CHANGED_DURING_READ')
    if digest!=expected_sha:
        raise Stop('ARCHIVE_EXTERNAL_INPUT_SHA_DIFFERS')
    if _archive_input_identity(raw_path)!=(info.st_dev,info.st_ino,info.st_size,info.st_mtime_ns):
        raise Stop('ARCHIVE_INPUT_CHANGED_DURING_READ')
    if identity_bindings is not None:
        identity_bindings[path]=(info.st_dev,info.st_ino,info.st_size,info.st_mtime_ns)
    return path,raw,digest


def _source_archive_renderer(renderer_path=None):
    """Read the reviewed source code as evidence; never invoke legacy PHP."""
    path=Path(renderer_path) if renderer_path is not None else REPO/SOURCE_ARCHIVE_RENDERER
    if path.is_file():
        if path.is_symlink():raise Stop('ARCHIVE_RENDERER_SYMLINK_REFUSED')
        raw=path.read_bytes()
    elif renderer_path is None:
        # A sparse checkout may omit this immutable reference. No lazy fetching,
        # shell invocation, PHP evaluation or runtime application dependency.
        try:
            raw=subprocess.check_output(['git','-C',str(REPO),'show',
                SOURCE_ARCHIVE_RENDERER_REF+':'+SOURCE_ARCHIVE_RENDERER],
                env={**os.environ,'GIT_NO_LAZY_FETCH':'1'},stderr=subprocess.DEVNULL)
        except (OSError,subprocess.CalledProcessError) as error:
            raise Stop('ARCHIVE_REVIEWED_RENDERER_SOURCE_UNAVAILABLE') from error
    else:raise Stop('ARCHIVE_REVIEWED_RENDERER_SOURCE_UNAVAILABLE')
    if sha_bytes(raw)!=SOURCE_ARCHIVE_RENDERER_SHA256:
        raise Stop('ARCHIVE_RENDERER_SOURCE_SHA_DIFFERS')
    return {'path':SOURCE_ARCHIVE_RENDERER,'reference_commit':SOURCE_ARCHIVE_RENDERER_REF,
            'sha256':sha_bytes(raw),'legacy_code_executed':False}


def _archive_number(row):
    value=row.get('num')
    match=re.fullmatch(r'([AR])(\d{4})/0*([1-9][0-9]*)',value.strip(),re.I) if isinstance(value,str) else None
    return (match[1].upper(),int(match[2]),int(match[3])) if match else None


def _archive_sif_exclusion_policy():
    """Approved custody scope, independent of fiscal import eligibility."""
    path=REPO/SOURCE_ARCHIVE_SIF_GAPS_DECISION
    if not path.is_file() or path.is_symlink():
        raise Stop('ARCHIVE_SIF_EXCLUSION_AUTHORITY_UNAVAILABLE')
    return {'code':'SL_2015_ORIGINAL_ARCHIVE_GESTIO_ONLY',
        'authority_decision':SOURCE_ARCHIVE_SIF_GAPS_DECISION,
        'authority_sha256':source.sha256(path)}


def _archive_sif_excluded(row):
    # The pinned original archive fixes the scope to the reviewed 2015 SL
    # cohort, including its two literal 'sl' spellings and its documented
    # number-component discrepancy. Exclusion is custody, not validation of
    # those components. Preserve their raw values, without case-folding other
    # issuer tokens or extending the decision to future SL invoices.
    return row.get('entitat') in ('SL','sl') and row.get('tipus')=='A' and \
        type(row.get('any')) is int and row['any']==2015


def _archive_sif_id_gaps(technical_dir,expected_handoff_sha256,original_pin):
    """Select original IDs without explicit historical links or claims.

    This is a lossless identity-gap inventory, not the owner's fiscal/number
    reconciler. Its results still require that reconciler: an absent link can
    describe an approved exclusion or a number discrepancy, not a new invoice.
    Reuse the existing four-CSV contract and parser; never infer an invoice ID
    from a group, enrolment, name, number alias or an idempotency-key substring.
    """
    import prepare_uc011_rectification_handoff as technical
    raw_root=Path(technical_dir).absolute();root=private_io.outside(raw_root)
    if any(p.is_symlink() for p in (raw_root,*raw_root.parents)) or not root.is_dir() or stat.S_IMODE(root.stat().st_mode)!=0o700:
        raise Stop('ARCHIVE_TECHNICAL_PRIVATE_DIRECTORY_REQUIRED')
    identities={}
    descriptor_path,raw,digest=_archive_file(root/'handoff.json',expected_handoff_sha256,16*1024*1024,identity_bindings=identities)
    descriptor=_archive_json(raw)
    snapshots=_archive_json(SNAPSHOTS.read_bytes())['sources']['sif_dev']
    allowed_sif={x['sha256'] for x in (snapshots,*snapshots.get('accepted_alternatives',[]))}
    names=set(technical.TECHNICAL_FIELDS)
    if descriptor.get('format')!='PRISMA_UC011_CSV_HANDOFF_V1' or \
            descriptor.get('source_sha256',{}).get('legacy_gestio')!=original_pin or \
            descriptor.get('source_sha256',{}).get('sif_dev') not in allowed_sif or \
            set(descriptor.get('source_sha256',{}))!={'legacy_gestio','sif_dev'} or \
            descriptor.get('ready_for_import') is not False or descriptor.get('fiscal_writes_allowed') is not False or \
            descriptor.get('implementation_sha256')!={technical.EXPORTER:source.sha256(REPO/technical.EXPORTER)} or \
            set(descriptor.get('files_sha256',{}))!=names or set(descriptor.get('row_counts',{}))!=names:
        raise Stop('ARCHIVE_TECHNICAL_HANDOFF_PROVENANCE_DIFFERS')
    bound={descriptor_path:digest};data={}
    for name,fields in technical.TECHNICAL_FIELDS.items():
        path,raw,digest=_archive_file(root/(name+'.csv'),descriptor['files_sha256'][name],technical.MAX_CSV_BYTES,identity_bindings=identities)
        try:rows=technical._csv_rows(raw,fields)
        except (ValueError,TypeError,technical.Stop) as error:
            raise Stop('ARCHIVE_TECHNICAL_CSV_CONTRACT_DIFFERS') from error
        if type(descriptor['row_counts'][name]) is not int or len(rows)!=descriptor['row_counts'][name]:
            raise Stop('ARCHIVE_TECHNICAL_CSV_COUNT_DIFFERS')
        bound[path]=digest;data[name]=rows
    if {p.relative_to(root).as_posix() for p in root.rglob('*') if p.is_file() or p.is_symlink()}!={'handoff.json',*(name+'.csv' for name in names)}:
        raise Stop('ARCHIVE_TECHNICAL_FILE_SET_DIFFERS')
    legacy={}
    for row in data['legacy']:
        ident=row['id']
        if not isinstance(ident,str) or re.fullmatch(r'[1-9][0-9]*',ident) is None or int(ident) in legacy:
            raise Stop('ARCHIVE_TECHNICAL_LEGACY_ID_AMBIGUOUS')
        legacy[int(ident)]=row
    invoices={}
    for row in data['sif']:
        ident=row['UUID_FACTURA']
        if not ident or ident in invoices:
            raise Stop('ARCHIVE_TECHNICAL_SIF_UUID_AMBIGUOUS')
        invoices[ident]=row
    occupied={};uuid_origins={};historical_links=0;historical_claims=0
    def bind_origin(row):
        ident=row['SOURCE_ID'];uuid=row['UUID_FACTURA']
        if re.fullmatch(r'[1-9][0-9]*',ident) is None or int(ident) not in legacy or uuid not in invoices:
            raise Stop('ARCHIVE_TECHNICAL_HISTORICAL_ORIGIN_UNRESOLVED')
        ident=int(ident)
        if ident in occupied and occupied[ident]!=uuid:
            raise Stop('ARCHIVE_TECHNICAL_HISTORICAL_ORIGIN_CONFLICT')
        if uuid in uuid_origins and uuid_origins[uuid]!=ident:
            raise Stop('ARCHIVE_TECHNICAL_HISTORICAL_UUID_HAS_MULTIPLE_SOURCE_IDS')
        occupied[ident]=uuid;uuid_origins[uuid]=ident
    for row in data['relations']:
        if row['SOURCE_TYPE'].strip().upper()!='HISTORIC_WEB_FACTURES':continue
        if row['SOURCE_TYPE']!='HISTORIC_WEB_FACTURES' or row['RELATION_TYPE']!='HISTORIC_LINK':
            raise Stop('ARCHIVE_TECHNICAL_HISTORICAL_RELATION_TYPE_REVIEW')
        historical_links+=1;bind_origin(row)
    for row in data['claims']:
        if row['SOURCE_TYPE'].strip().upper()!='HISTORIC_WEB_FACTURES':continue
        if row['SOURCE_TYPE']!='HISTORIC_WEB_FACTURES':
            raise Stop('ARCHIVE_TECHNICAL_HISTORICAL_CLAIM_TYPE_REVIEW')
        historical_claims+=1;bind_origin(row)
        if row['IDEMPOTENCY_KEY']!=invoices[row['UUID_FACTURA']]['IDEMPOTENCY_KEY']:
            raise Stop('ARCHIVE_TECHNICAL_CLAIM_IDEMPOTENCY_DIFFERS')
    return {'wanted':set(legacy)-set(occupied),'legacy':legacy,'bound':bound,'input_identities':identities,
        'root':root,'directory_identity':(root.stat().st_dev,root.stat().st_ino),
        'descriptor':{'scope':'ORIGINAL_IDS_WITHOUT_EXPLICIT_SIF_HISTORICAL_LINK_OR_CLAIM',
            'technical_handoff_sha256':expected_handoff_sha256,
            'technical_source_sha256':descriptor['source_sha256'],
            'source_invoice_rows':len(legacy),'SIF_invoice_rows':len(invoices),
            'historical_link_rows':historical_links,'historical_claim_rows':historical_claims,
            'original_ids_with_existing_binding':len(occupied),
            'identity_gap_rows':len(legacy)-len(occupied),
            'canonical_number_or_material_reconciliation_performed':False,
            'identity_gap_is_import_approval':False}}


def _archive_candidate(row):
    """Faithful one-amount archive representation, not new fiscal qualification."""
    if row['tipus']=='R':return None,['RECTIFICATION_TYPE_MODE_REASON_REQUIRED']
    problems=[];number=_archive_number(row)
    if row['tipus']!='A' or row['entitat']!='Asso':problems.append('ARCHIVE_SOURCE_SCOPE_REVIEW')
    if type(row['any']) is not int or type(row['ordre']) is not int or number!=('A',row['any'],row['ordre']) or not 0<row['ordre']<=2147483647:
        problems.append('ARCHIVE_NUMBER_COMPONENTS_REVIEW')
    try:
        issue=datetime.strptime(row['data'],'%Y-%m-%d %H:%M:%S')
        payment=datetime.strptime(row['data_pagament'],'%Y-%m-%d %H:%M:%S')
        if issue.strftime('%Y-%m-%d %H:%M:%S')!=row['data'] or payment.strftime('%Y-%m-%d %H:%M:%S')!=row['data_pagament'] or issue.year!=row['any']:
            problems.append('ARCHIVE_DOCUMENTARY_DATE_REVIEW')
        if payment>issue:problems.append('ARCHIVE_BEFORE_PAYMENT_EVIDENCE_REVIEW')
    except (ValueError,TypeError):problems.append('ARCHIVE_DOCUMENTARY_DATE_REVIEW')
    if type(row['E_FACT']) is not int or row['E_FACT']!=0:problems.append('ARCHIVE_BEFORE_PAYMENT_CLASSIFICATION_REVIEW')
    amount=row['import']
    try:
        value=Decimal(str(amount))
        if isinstance(amount,(float,bool)) or not value.is_finite() or value<=0 or value>=Decimal('10000000000') or value!=value.quantize(Decimal('.01')):
            problems.append('ARCHIVE_AMOUNT_REVIEW')
    except (InvalidOperation,ValueError,TypeError):problems.append('ARCHIVE_AMOUNT_REVIEW')
    for field,limit,required in [('rao',180,True),('cif',20,True),('adreca',180,False),
            ('cp',10,False),('poblacio',120,False),('concepte1',180,True)]:
        text=row[field]
        if text is not None and (not isinstance(text,str) or len(text)>limit):
            problems.append('ARCHIVE_TEXT_REPRESENTATION_REVIEW:'+field)
        elif required and (not isinstance(text,str) or not text.strip()):
            problems.append('ARCHIVE_REQUIRED_SOURCE_FIELD_REVIEW:'+field)
    detail=row['concepte2']
    if detail is not None and (not isinstance(detail,str) or len(detail.encode('utf8'))>65535):
        problems.append('ARCHIVE_TEXT_REPRESENTATION_REVIEW:concepte2')
    if problems:return None,sorted(set(problems))
    tax={'iva_regim':'EXEMPT','iva_pct':'0.00','iva_import':'0.00'}
    # The legacy template prints one amount against two description paragraphs.
    # One archival unit preserves that amount, not a count of students/courses.
    line={'concept':row['concepte1'],'detail':detail,'quantity':'1.00',
          'unit_price':amount,'import_base':amount,'taxable_base':amount,'total':amount,
          'source_type':'HISTORIC_WEB_FACTURES','source_id':row['id'],**tax}
    return {'legacy_id':row['id'],'num_visible':row['num'],'series':'A','year':row['any'],
        'num_seq':row['ordre'],'idempotency_key':'HISTORIC|LEGACY:ASSO:'+str(row['id']),
        'issue_date':row['data'],'payment_date':row['data_pagament'],'E_FACT':row['E_FACT'],
        'emesa_abans_cobrament':0,'payment_status':'UNKNOWN','actor_type':'PROCESS',
        'issuer':{'nif':'G17881988','name':'Associació per al Desenvolupament Infantil i Familiar PrisMa'},
        'billing':{'name':row['rao'],'nif':row['cif'],'address':row['adreca'],
                   'cp':row['cp'],'city':row['poblacio']},
        'operation_description':row['observacions'],
        'totals':{'import_base':amount,'taxable_base':amount,'total':amount,**tax},'lines':[line],
        'relations':[{'source_type':'HISTORIC_WEB_FACTURES','source_id':row['id'],
            'relation_type':'HISTORIC_LINK','factura_relacionada':row['factura_relacionada'],
            'visible_alumne':0}]},[]


def prepare_source_archive_candidates(material_dir,expected_material_manifest_sha256,
        administrative_report,expected_administrative_report_sha256,out_private,*,
        owner_checkout=None,owner_ref=None,source_authority_profile=None,renderer_path=None,
        technical_handoff_dir=None,expected_technical_handoff_sha256=None):
    """Opt-in C40 projection into inputs for the existing pure historical builder.

    Original GESTIO is the authorized archive source. No second invoice book,
    invented HUMAN reviewer, legacy-adapter flags, import or fiscal writer.
    """
    if source_authority_profile not in (SOURCE_ARCHIVE_PROFILE,SOURCE_ARCHIVE_SIF_GAPS_PROFILE):
        raise Stop('ARCHIVE_EXPLICIT_ORIGINAL_SOURCE_PROFILE_REQUIRED')
    global_gaps=source_authority_profile==SOURCE_ARCHIVE_SIF_GAPS_PROFILE
    if global_gaps!=(technical_handoff_dir is not None and expected_technical_handoff_sha256 is not None) or \
            (not global_gaps and (technical_handoff_dir is not None or expected_technical_handoff_sha256 is not None)):
        raise Stop('ARCHIVE_SIF_GAPS_EXPLICIT_TECHNICAL_HANDOFF_REQUIRED')
    owner=owner_contract(owner_checkout,owner_ref)
    if owner_ref!=REVIEWED_PDO_R_OWNER_REF or owner['adapter']['owner_contract_status']!='REVIEWED_SOURCE_PROFILE_MATCH':
        raise Stop('ARCHIVE_REVIEWED_OWNER_SOURCE_REQUIRED')
    renderer=_source_archive_renderer(renderer_path)
    raw_root=Path(material_dir).absolute();root=private_io.outside(raw_root)
    if any(p.is_symlink() for p in (raw_root,*raw_root.parents)) or not root.is_dir() or stat.S_IMODE(root.stat().st_mode)!=0o700:
        raise Stop('ARCHIVE_PRIVATE_MATERIAL_DIRECTORY_REQUIRED')
    identities={}
    manifest_path,raw,material_sha=_archive_file(root/'manifest.json',expected_material_manifest_sha256,16*1024*1024,identity_bindings=identities)
    manifest=_archive_json(raw)
    admin_path,raw,admin_sha=_archive_file(administrative_report,expected_administrative_report_sha256,16*1024*1024,identity_bindings=identities)
    admin=_archive_json(raw)
    pin=_archive_json(SNAPSHOTS.read_bytes())['sources']['legacy_gestio']['sha256']
    if manifest.get('format')!=FORMAT or manifest.get('source_sha256')!=pin or admin.get('format')!='PRISMA_ADMINISTRATIVE_INVOICE_HISTORY_RECONCILIATION_V1' or admin.get('source_sha256',{}).get('legacy_gestio')!=pin or tuple(admin.get('original_columns',[]))!=INVOICE_COLUMNS or admin.get('original_pk')!=['id']:
        raise Stop('ARCHIVE_MATERIAL_ADMIN_SOURCE_CONTRACT_DIFFERS')
    if manifest.get('source_column_contract')!={'factures':list(INVOICE_COLUMNS),'facts_rels':list(LINK_COLUMNS)} or manifest.get('source_relation_rows')!=0:
        raise Stop('ARCHIVE_ORIGINAL_COLUMN_OR_EMPTY_RELATION_PROFILE_DIFFERS')
    descriptor=admin.get('private_review_jsonl',{})
    if descriptor.get('file')!='administrative_invoice_history_review.jsonl':
        raise Stop('ARCHIVE_BOUND_MISSING_CASE_INDEX_REQUIRED')
    case_path,case_raw,case_sha=_archive_file(admin_path.parent/descriptor['file'],descriptor.get('sha256'),identity_bindings=identities)
    if len(case_raw)!=descriptor.get('bytes') or case_raw.count(b'\n')!=descriptor.get('records'):
        raise Stop('ARCHIVE_MISSING_CASE_INDEX_COUNTS_DIFFER')
    wanted=set()
    for text in case_raw.splitlines():
        case=_archive_json(text)
        if case.get('review_kind')!='ORIGINAL_ID_ABSENT_IN_TARGET':continue
        key=case.get('raw_pk')
        if not isinstance(key,dict) or set(key)!= {'id'} or not isinstance(key['id'],str) or re.fullmatch(r'[1-9][0-9]*',key['id']) is None:
            raise Stop('ARCHIVE_MISSING_CASE_PRIMARY_KEY_INVALID')
        ident=int(key['id'])
        if ident in wanted:raise Stop('ARCHIVE_MISSING_CASE_DUPLICATE_ID')
        wanted.add(ident)
    if len(wanted)!=admin.get('totals',{}).get('missing_rows') or (not wanted and not global_gaps):
        raise Stop('ARCHIVE_MISSING_CASE_SCOPE_DIFFERS')
    bound={manifest_path:material_sha,admin_path:admin_sha,case_path:case_sha}
    administrative_ids=set(wanted);selection=None
    if global_gaps:
        selection=_archive_sif_id_gaps(technical_handoff_dir,expected_technical_handoff_sha256,pin)
        wanted=selection['wanted'];bound.update(selection['bound'])
        identities.update(selection['input_identities'])
    selected={};ids=Counter();documents=Counter();numbers=Counter();seen_files=set();total=0
    for entry in manifest.get('files',[]):
        name=entry.get('file')
        if not isinstance(name,str) or not name or Path(name).is_absolute() or any(part in ('','.','..') for part in name.split('/')) or name in seen_files:
            raise Stop('ARCHIVE_MATERIAL_RELATIVE_FILE_INVALID')
        seen_files.add(name);path,data,digest=_archive_file(root/name,entry.get('sha256'),identity_bindings=identities)
        if len(data)!=entry.get('bytes'):raise Stop('ARCHIVE_MATERIAL_ARTIFACT_BYTES_DIFFER')
        bound[path]=digest
        if entry.get('kind')!='ORIGINAL_ADAPTER_ARGUMENTS':continue
        lines=data.splitlines()
        if len(lines)!=entry.get('records'):raise Stop('ARCHIVE_MATERIAL_ROW_COUNTS_DIFFER')
        for text in lines:
            item=_archive_json(text);source_item=item.get('source',{});row=source_item.get('invoice',{})
            if set(row)!=set(INVOICE_COLUMNS) or type(row.get('id')) is not int or row['id']<=0 or source_item.get('legacy_id')!=row['id'] or not isinstance(source_item.get('links'),list):
                raise Stop('ARCHIVE_ORIGINAL_SOURCE_ROW_CONTRACT_DIFFERS')
            total+=1
            if total>1_000_000:raise Stop('ARCHIVE_SOURCE_ROW_LIMIT_EXCEEDED')
            ids[row['id']]+=1;documents[join_key(row)]+=1;numbers[_archive_number(row)]+=1
            if selection is not None and {key:str(row[key]) if row[key] is not None else '' for key in ('id','num','tipus','any','ordre')}!=selection['legacy'].get(row['id']):
                raise Stop('ARCHIVE_TECHNICAL_AND_MATERIAL_SOURCE_IDENTITIES_DIFFER')
            if row['id'] in wanted:
                if row['id'] in selected:raise Stop('ARCHIVE_SELECTED_SOURCE_ID_DUPLICATED')
                selected[row['id']]=source_item
    actual={p.relative_to(root).as_posix() for p in root.rglob('*') if p.is_file() or p.is_symlink()}
    if actual!=seen_files|{'manifest.json'} or total!=manifest.get('material_items') or total!=manifest.get('source_invoice_rows') or set(selected)!=wanted:
        raise Stop('ARCHIVE_FULL_MATERIAL_SET_OR_SELECTION_DIFFERS')
    if selection is not None and (set(ids)!=set(selection['legacy']) or
            any(count!=1 for count in ids.values()) or total!=len(selection['legacy'])):
        raise Stop('ARCHIVE_TECHNICAL_AND_MATERIAL_SOURCE_ID_SET_DIFFERS')
    code_hashes=implementation_hashes();candidates=[];reviews=[];exclusions=[]
    exclusion_policy=_archive_sif_exclusion_policy() if global_gaps else None
    for ident,item in sorted(selected.items()):
        row=item['invoice'];number=_archive_number(row)
        ambiguous=ids[ident]!=1 or documents[join_key(row)]!=1 or number is None or numbers[number]!=1
        if ambiguous and not global_gaps:
            raise Stop('ARCHIVE_SELECTED_SOURCE_IDENTITY_AMBIGUOUS')
        if ambiguous:
            candidate,codes=None,['ARCHIVE_SOURCE_IDENTITY_REQUIRES_OWNER_REVIEW']
        elif item['links']:
            candidate,codes=None,['ARCHIVE_PROFILE_EXPECTS_VERIFIED_EMPTY_RELATION_SOURCE']
        else:candidate,codes=_archive_candidate(row)
        record={'format':SOURCE_ARCHIVE_FORMAT,'source':item,
            'source_authority_profile':source_authority_profile,'reviewer_or_human_approval_invented':False,
            'new_fiscal_eligibility_asserted':False,'ready_for_import':False,'fully_reconciled':False,
            'application_allowed':False,'target_presence_requires_existing_owner_preflight':True}
        if global_gaps and _archive_sif_excluded(row):
            exclusions.append({**record,'status':'EXCLUDED_FROM_SIF_KEEP_GESTIO',
                'exclusion_code':exclusion_policy['code'],
                'exclusion_authority_decision':exclusion_policy['authority_decision'],
                'exclusion_authority_sha256':exclusion_policy['authority_sha256'],
                'gestio_custody_action':'PRESERVE_ORIGINAL_RECORD_WITH_EXISTING_ADMINISTRATIVE_MIGRATOR'})
        elif candidate is None:
            reviews.append({**record,'status':'SOURCE_FIELDS_REVIEW_REQUIRED','review_codes':codes})
        else:
            candidates.append({**record,'status':'SOURCE_DERIVED_INPUT_FOR_EXISTING_OWNER_BUILDER',
                'candidate_input':candidate,'source_tax_declaration_preserved':True,
                'candidate_input_file':f'payload-inputs/case-{len(candidates)+1:05}.json',
                'original_second_description_preserved_in_detail':True,
                'AEAT_exemption_code_not_in_source_not_invented':True})
    raw_output=Path(out_private).absolute();output=private_io.outside(raw_output);existing=output.exists()
    if global_gaps and (any(output==base or output.is_relative_to(base) or base.is_relative_to(output)
            for base in (root,selection['root'])) or admin_path.is_relative_to(output)):
        raise Stop('ARCHIVE_OUTPUT_OVERLAPS_INPUT_DIRECTORY')
    if any(p.is_symlink() for p in (raw_output,*raw_output.parents)) or (existing and (not output.is_dir() or stat.S_IMODE(output.stat().st_mode)!=0o700)):
        raise Stop('ARCHIVE_OUTPUT_UNSAFE')
    if not existing:output=private_io.directory(output)
    output_identity=(output.stat().st_dev,output.stat().st_ino)
    files=[]
    for name,items,kind in [('source-archive-candidates.jsonl',candidates,'SOURCE_DERIVED_CANONICAL_BUILDER_INPUT'),
            ('source-archive-review.jsonl',reviews,'ORIGINAL_REVIEW_ONLY_NO_DEFAULT_RECTIFICATION')]:
        _emit(output,name,''.join(json_text(x) for x in items),files,existing=existing,records=len(items),kind=kind)
    if global_gaps:
        _emit(output,'source-archive-exclusions.jsonl',''.join(json_text(x) for x in exclusions),files,
            existing=existing,records=len(exclusions),kind='APPROVED_SIF_EXCLUSION_KEEP_GESTIO')
    # The existing owner CLI consumes one flat JSON object via --payload-file.
    # Export exactly that object alongside its auditable raw-source wrapper;
    # do not add another importer or require an unbound extraction step.
    for item in candidates:
        _emit(output,item['candidate_input_file'],json_text(item['candidate_input']),files,
            existing=existing,records=1,kind='SOURCE_DERIVED_CANONICAL_BUILDER_INPUT_FILE')
    if any(p.is_symlink() for p in (output,*output.parents)) or (output.stat().st_dev,output.stat().st_ino)!=output_identity:
        raise Stop('ARCHIVE_OUTPUT_DIRECTORY_CHANGED')
    if selection is not None and (selection['root'].stat().st_dev,selection['root'].stat().st_ino)!=selection['directory_identity']:
        raise Stop('ARCHIVE_TECHNICAL_DIRECTORY_CHANGED')
    if selection is not None and {p.relative_to(selection['root']).as_posix() for p in selection['root'].rglob('*') if p.is_file() or p.is_symlink()}!={'handoff.json',*(name+'.csv' for name in ('legacy','sif','claims','relations'))}:
        raise Stop('ARCHIVE_TECHNICAL_FILE_SET_CHANGED')
    if any(_archive_input_identity(path)!=identity for path,identity in identities.items()) or \
            any(source.sha256(path)!=digest for path,digest in bound.items()) or code_hashes!=implementation_hashes() or owner!=owner_contract(owner_checkout,owner_ref) or renderer!=_source_archive_renderer(renderer_path) or \
            (global_gaps and exclusion_policy!=_archive_sif_exclusion_policy()):
        raise Stop('ARCHIVE_INPUT_OR_IMPLEMENTATION_CHANGED_DURING_PREPARATION')
    report={'format':SOURCE_ARCHIVE_FORMAT,'status':'PREPARED_SOURCE_ARCHIVE_CANDIDATES_NOT_IMPORT_APPROVAL',
        'source_authority_profile':source_authority_profile,
        'source_authority_decision':SOURCE_ARCHIVE_SIF_GAPS_DECISION if global_gaps else SOURCE_ARCHIVE_DECISION,
        'source_sha256':pin,'material_manifest_sha256':material_sha,'administrative_report_sha256':admin_sha,
        'missing_case_index_sha256':case_sha,'source_rows_in_material':total,'selected_missing_rows':len(wanted),
        'ordinary_candidate_rows':len(candidates),'review_rows':len(reviews),
        'rectification_review_rows':sum(x['source']['invoice']['tipus']=='R' for x in reviews),
        'ordinary_review_rows':sum(x['source']['invoice']['tipus']!='R' for x in reviews),
        'renderer':renderer,'owner_source_profile':owner,'implementation_sha256':code_hashes,'files':files,
        'existing_owner_CLI_input':'Each candidate_input_file is one flat JSON object for the existing owner --payload-file contract; no importer is executed.',
        'source_line_representation':'CONCEPTE1_TO_CONCEPT_CONCEPTE2_TO_DETAIL_ONE_ORIGINAL_AMOUNT',
        'tax_treatment':'SOURCE_DECLARED_EXEMPT_ARTICLE_20_1_9_NOT_NEW_LEGAL_QUALIFICATION',
        'AEAT_cause_code_invented':False,'country_province_email_or_inscription_links_inferred':False,
        'owner_PHP_executed_by_generator':False,'legacy_PHP_executed':False,
        'new_parallel_fiscal_importer':False,'reviewer_or_human_approval_invented':False,
        'new_fiscal_record_or_hash_created':False,'database_connections':0,'source_rows_modified':False,
        'ready_for_import':False,'fully_reconciled':False,'application_allowed':False}
    if selection is not None:
        report['excluded_from_SIF_rows']=len(exclusions)
        report['approved_exclusion_policy']=exclusion_policy
        report['SIF_identity_gap_selection']=selection['descriptor']|{
            'administrative_missing_ids_in_scope':len(wanted&administrative_ids),
            'identity_gaps_outside_administrative_missing':len(wanted-administrative_ids),
            'approved_exclusions_or_existing_number_aliases_not_automatically_imported':True}
    report_text=json_text(report);report_file=output/'source-archive-candidates-report.json'
    if existing:
        if report_file.is_symlink() or not report_file.is_file() or report_file.read_text()!=report_text:
            raise Stop('ARCHIVE_EXISTING_REPORT_DIFFERS')
        if {p.relative_to(output).as_posix() for p in output.rglob('*') if p.is_file() or p.is_symlink()}!={x['file'] for x in files}|{report_file.name}:
            raise Stop('ARCHIVE_EXISTING_OUTPUT_SET_DIFFERS')
        if any(stat.S_IMODE(p.stat().st_mode)!=(0o700 if p.is_dir() else 0o600) or (p.is_file() and p.stat().st_nlink!=1) for p in output.rglob('*')):
            raise Stop('ARCHIVE_EXISTING_OUTPUT_PRIVATE_MODES_REQUIRED')
    else:private_io.write(report_file,report_text)
    summary={key:report[key] for key in ('format','status','source_authority_profile','source_authority_decision',
        'source_sha256','material_manifest_sha256','administrative_report_sha256','missing_case_index_sha256',
        'selected_missing_rows','ordinary_candidate_rows','review_rows','rectification_review_rows','ordinary_review_rows',
        'implementation_sha256','ready_for_import','fully_reconciled','application_allowed')}|{
        'report_file':report_file.name,'report_sha256':sha_bytes(report_text.encode()),'files':files,
        'owner_PHP_executed_by_generator':False,'database_connections':0,'source_rows_modified':False}
    if global_gaps:
        summary['excluded_from_SIF_rows']=len(exclusions)
        summary['approved_exclusion_policy']=exclusion_policy
    return summary


def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--mode',choices=('prepare','source-archive-candidates'),default='prepare')
    parser.add_argument('--source-dump',type=Path)
    parser.add_argument('--out-private',type=Path,required=True)
    parser.add_argument('--batch-size',type=int,default=100)
    parser.add_argument('--uc011-owner-checkout',type=Path,
                        help='Read-only owner checkout; no PHP is imported or executed')
    parser.add_argument('--uc011-owner-ref',help='Full reviewed owner commit SHA; unknown refs retain UNKNOWN capabilities')
    parser.add_argument('--material-private',type=Path)
    parser.add_argument('--expected-material-manifest-sha256')
    parser.add_argument('--administrative-report',type=Path)
    parser.add_argument('--expected-administrative-report-sha256')
    parser.add_argument('--source-authority-profile')
    parser.add_argument('--renderer-source',type=Path)
    parser.add_argument('--technical-handoff-dir',type=Path)
    parser.add_argument('--expected-technical-handoff-sha256')
    args=parser.parse_args()
    try:
        if args.mode=='source-archive-candidates':
            if args.source_dump is not None or args.material_private is None or args.administrative_report is None:
                raise Stop('ARCHIVE_EXPLICIT_MATERIAL_AND_ADMIN_REPORT_REQUIRED')
            result=prepare_source_archive_candidates(args.material_private,args.expected_material_manifest_sha256,
                args.administrative_report,args.expected_administrative_report_sha256,args.out_private,
                owner_checkout=args.uc011_owner_checkout,owner_ref=args.uc011_owner_ref,
                source_authority_profile=args.source_authority_profile,renderer_path=args.renderer_source,
                technical_handoff_dir=args.technical_handoff_dir,
                expected_technical_handoff_sha256=args.expected_technical_handoff_sha256)
            print(json.dumps({'ok':True,**result},sort_keys=True));return 0
        if args.source_dump is None:raise Stop('PRIVATE_SOURCE_FILE_REQUIRED')
        if any(value is not None for value in (args.material_private,args.expected_material_manifest_sha256,
                args.administrative_report,args.expected_administrative_report_sha256,args.source_authority_profile,args.renderer_source,
                args.technical_handoff_dir,args.expected_technical_handoff_sha256)):
            raise Stop('ARCHIVE_OPTIONS_REQUIRE_EXPLICIT_SOURCE_ARCHIVE_MODE')
        print(json.dumps({'ok':True,**prepare(args.source_dump,args.out_private,args.batch_size,
            owner_checkout=args.uc011_owner_checkout,owner_ref=args.uc011_owner_ref)},sort_keys=True))
        return 0
    except Exception as exc:
        code=str(exc) if isinstance(exc,Stop) else 'MATERIAL_HANDOFF_BLOCKED_REVIEW_PRIVATE_INPUTS'
        print(json.dumps({'ok':False,'code':code,'ready_for_import':False}),file=sys.stderr)
        return 2


if __name__=='__main__':raise SystemExit(main())
