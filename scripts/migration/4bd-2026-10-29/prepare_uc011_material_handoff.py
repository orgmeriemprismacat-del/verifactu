#!/usr/bin/env python3
"""Prepare immutable private source arrays for the existing UC011 owner adapter.

This is an offline evidence handoff, not a fiscal payload builder or importer.
Every item remains REVIEW_REQUIRED and contains the original invoice/relations
plus an empty evidence object. No fiscal lines, parties, payments or documents
are inferred. Repeating preparation verifies exact bytes without overwriting.
"""
from __future__ import annotations

import argparse
from collections import Counter, defaultdict
import hashlib
import json
from pathlib import Path
import re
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


def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source-dump',type=Path,required=True)
    parser.add_argument('--out-private',type=Path,required=True)
    parser.add_argument('--batch-size',type=int,default=100)
    parser.add_argument('--uc011-owner-checkout',type=Path,
                        help='Read-only owner checkout; no PHP is imported or executed')
    parser.add_argument('--uc011-owner-ref',help='Full reviewed owner commit SHA; unknown refs retain UNKNOWN capabilities')
    args=parser.parse_args()
    try:
        print(json.dumps({'ok':True,**prepare(args.source_dump,args.out_private,args.batch_size,
            owner_checkout=args.uc011_owner_checkout,owner_ref=args.uc011_owner_ref)},sort_keys=True))
        return 0
    except Exception as exc:
        code=str(exc) if isinstance(exc,Stop) else 'MATERIAL_HANDOFF_BLOCKED_REVIEW_PRIVATE_INPUTS'
        print(json.dumps({'ok':False,'code':code,'ready_for_import':False}),file=sys.stderr)
        return 2


if __name__=='__main__':raise SystemExit(main())
