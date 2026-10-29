#!/usr/bin/env python3
"""Prepare strictly separated WEB/GESTIO/INTRA non-fiscal SQL from verified V3.

No MySQL connections, no financial rows, no fiscal backfills, no implicit approvals.
Only uses the audited, pinned, already-generated 2026-10-29 V3 package.
"""
from __future__ import annotations
import argparse, csv, hashlib, io, json, os, re, shutil, zipfile
from collections import Counter
from pathlib import Path

V3_SHA = 'c55f31db7e967fc53a13af9bed0522739a5a952af50f5bd0992af1186c872a47'
FISCAL_TABLES = frozenset({
    'gestio_dev.factures', 'gestio_dev.cobraments',
    'gestio_dev.dates_cobraments', 'gestio_dev.bestretes',
})
ACCESS_TABLES = frozenset({
    'gestio_dev.intranet', 'intra_dev.usuaris', 'intra_dev.rols',
    'intra_dev.funcionalitats', 'intra_dev.apartats',
})
BUSINESS_TABLES = frozenset({
    'web_dev.inscripcions', 'web_dev.descomptes',
    'web_dev.descomptes_grup', 'web_dev.preu', 'web_dev.promocions',
    'web_dev.regal', 'web_dev.vals', 'web_dev.packs',
    'web_dev.respGrups', 'web_dev.honoraris',
})
ENGINE_TABLES = frozenset({'gestio_dev.estat'})
APPROVAL = "@PRISMA_MIGRATION_APPROVED='APPROVE_HISTORICAL_COPY_IN_DEV_ONLY'"
V4_APPROVAL = "@PRISMA_NONFISCAL_SCOPE_APPROVED='APPROVE_REVIEWED_NONFISCAL_DEV_ONLY'"
REVIEWS = {
    'access_review': "@PRISMA_ACL_OR_CREDENTIAL_REVIEW_APPROVED='APPROVE_REVIEWED_IDENTITY_COPY_ONLY'",
    'business_review': "@PRISMA_COMMERCIAL_SNAPSHOT_REVIEW_APPROVED='APPROVE_LEGACY_COMMERCIAL_SNAPSHOT_ONLY'",
    'engine_review': "@PRISMA_ENGINE_CONVERSION_REVIEW_APPROVED='APPROVE_GESTIO_DEV_ESTAT_INNODB'",
}
FISCAL_FORBIDDEN_DML = re.compile(
    r'(?im)^\s*(?:INSERT\s+INTO|UPDATE|DELETE\s+FROM|REPLACE\s+INTO)\s+`?(?:sif_dev|factures|sif_pre)`?\.',
)
MANIFEST_NAME = 'PRISMA_NONFISCAL_MIGRATION_20261029_V4'
ALLOWED_TARGETS = frozenset({'web_dev', 'gestio_dev', 'intra_dev'})
EXCLUDED_ORIGINAL = ['calendari_moduls', 'model_calendaris', 'xerrades']

# Pinned canonical WEB files are already in the GitHub repository. The exporter
# on PR #1405 proves their exact blob hashes; never redefine their DDL here.
MISSING_WEB_TABLES = '''course_enrollment_attempt_journal course_enrollment_pricing_snapshot course_enrollment_stacked_coupon_snapshot course_enrollment_temporal_snapshot discount_documentary_acceptance discount_documentary_projection fact_relation_maintenance_event group_enrollment_attempts sif_legacy_summary_history sif_legacy_summary_state uc002_payment_note_command uc002_payment_note_outbox uc020b_pending_enrollment_request uc020b_web_projection_receipt uc091_group_quote_snapshot uc107_confirmation_reissue_audit uc107_enrollment_receipt usoc_affiliate_enrollment_price_snapshot usoc_enrollment_contract_quote usoc_enrollment_quote_revocation usoc_secretary_denial_offer'''.split()
MISSING_WEB_COLUMNS = {
    'descomptes': ['USOC_APPROVAL_REF','USOC_APPROVED_BY','USOC_CONTRACT_REF','USOC_COURSE_YEAR','USOC_PAYMENT_MODEL'],
    'inscripcions': ['PAIS_EMISSOR_DOCUMENT','TIPUS_DOCUMENT','USOC_PAYMENT_MODEL'],
    'web_sif_integration_outbox': ['SOURCE_SNAPSHOT_JSON'],
}


def file_sha(path: Path) -> str:
    h = hashlib.sha256()
    with path.open('rb') as stream:
        for chunk in iter(lambda: stream.read(1 << 20), b''):
            h.update(chunk)
    return h.hexdigest()


def quote_sql(v: str) -> str:
    if not re.fullmatch('[A-Za-z_][A-Za-z0-9_]*', v):
        raise ValueError('INVALID_SCHEMA_IDENTIFIER:'+v)
    return "'"+v+"'"


def select_values(values, column):
    return '\nUNION ALL\n'.join(
        ('SELECT '+quote_sql(value)+ ' AS ' + column)
        if i == 0 else 'SELECT '+quote_sql(value)
        for i, value in enumerate(values)
    )


def schema_web_preflight():
    tables = select_values(MISSING_WEB_TABLES, 'table_name')
    fields = [(t, c) for t, fields in MISSING_WEB_COLUMNS.items() for c in fields]
    cols = '\nUNION ALL\n'.join(
        ("SELECT "+quote_sql(t)+" AS table_name, "+quote_sql(c)+" AS column_name")
        if i == 0 else "SELECT "+quote_sql(t)+", "+quote_sql(c)
        for i, (t, c) in enumerate(fields)
    )
    return '''-- WEB_DEV: READ ONLY; physical DDL snapshot from 28-Oct 2026.
-- 21 missing tables/9 missing fields relative to pinned WEB main schema.
-- Original SQL and blob SHA are in the manifest on PR #1405.
-- MySQL 8 / selected WEB_DEV only. No DML or DDL here.
SELECT DATABASE() AS selected_schema, VERSION() AS mysql_version;
WITH expected AS (
'''+tables+'''
)
SELECT e.table_name, COALESCE(t.ENGINE, 'ABSENT') AS physical_engine,
 CASE WHEN t.TABLE_NAME IS NULL THEN 'CREATE_CANONICAL_SQL_REQUIRED'
 ELSE 'EXISTS_VERIFY_COMPLETE_TABLE_SHAPE' END AS next_action
FROM expected e LEFT JOIN information_schema.TABLES t
 ON t.TABLE_SCHEMA='web_dev' AND t.TABLE_NAME=e.table_name
ORDER BY e.table_name;
WITH expected AS (
'''+cols+'''
)
SELECT e.table_name, e.column_name, c.COLUMN_TYPE,
 CASE WHEN c.COLUMN_NAME IS NULL THEN 'COLUMN_ADDITIVE_PENDING'
 ELSE 'PRESENT_VERIFY_TYPE_CHARSET_CONSTRAINTS' END AS next_action
FROM expected e LEFT JOIN information_schema.COLUMNS c
 ON c.TABLE_SCHEMA='web_dev' AND c.TABLE_NAME=e.table_name
 AND c.COLUMN_NAME=e.column_name
ORDER BY e.table_name,e.column_name;
SELECT TABLE_NAME,ENGINE,TABLE_COLLATION FROM information_schema.TABLES
 WHERE TABLE_SCHEMA='web_dev' AND TABLE_NAME IN
 ('inscripcions','descomptes','web_sif_integration_outbox','idpag_sequence','fact_rels');
'''


def schema_web_postflight():
    return schema_web_preflight().replace('READ ONLY; physical DDL snapshot from 28-Oct 2026',
        'READ ONLY; postflight after canonical review and authorization')


def schema_other_preflight():
    return '''-- GESTIO_DEV / INTRA_DEV / SIF_DEV: READ-ONLY gates, no fiscal data replay.
SELECT DATABASE() AS selected_schema, VERSION() AS mysql_version;
SELECT TABLE_NAME,ENGINE,TABLE_COLLATION FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (
 'estat','intranet','calendaris','factures','cobraments',
 'apartats','usuaris','funcionalitats','rols','intra_user_role',
 'intra_apartat_permission','intra_role_permission',
 'historical_invoice_legacy_coverage','fiscal_sequence','fiscal_chain_state',
 'sif_schema_migration') ORDER BY TABLE_NAME;
SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('estat','usuaris','rols','apartats')
ORDER BY TABLE_NAME,ORDINAL_POSITION;
-- On SIF_DEV only, run the separately versioned SELECT-only 87 ledger
-- inventory; never seed synthetic invoices, hash, AEAT, CHARGE or payments.
'''


def partition(target: str) -> str:
    if target in FISCAL_TABLES:
        return 'excluded_uc011'
    if target in ACCESS_TABLES:
        return 'access_review'
    if target in BUSINESS_TABLES:
        return 'business_review'
    if target in ENGINE_TABLES:
        return 'engine_review'
    return 'nonfiscal_core'


def guarded_sql(sql: str, category: str) -> str:
    if category == 'excluded_uc011':
        raise ValueError('UC011_DML_NOT_ALLOWED')
    if sql.count(APPROVAL) != 1:
        raise ValueError('MISSING_OR_DUPLICATED_V3_APPROVAL')
    guard = ' AND ' + V4_APPROVAL
    if category in REVIEWS:
        guard += '\n AND ' + REVIEWS[category]
    result = sql.replace(' AND ' + APPROVAL, ' AND ' + APPROVAL + '\n' + guard.lstrip(' '), 1)
    if result.count(V4_APPROVAL) != 1:
        raise ValueError('V4_SCOPE_APPROVAL_MISSING')
    if category in REVIEWS:
        if result.count(REVIEWS[category]) != 1:
            raise ValueError('REVIEW_APPROVAL_NOT_UNIQUE')
    if FISCAL_FORBIDDEN_DML.search(result):
        raise ValueError('FISCAL_DATABASE_WRITE_FORBIDDEN')
    if re.search(r'(?im)^\s*(?:UPDATE|DELETE|DROP|TRUNCATE|REPLACE|GRANT|CREATE|ALTER|SET)\s', result):
        raise ValueError('UNSAFE_DDL_OR_MUTATION_IN_DELTA')
    return '-- V4 NONFISCAL CLASS: '+category+'; NOT APPLIED\n' + result


def build(source_zip: Path, output_dir: Path, *, expect_sha=True):
    if source_zip.resolve() == output_dir.resolve() or output_dir.exists():
        raise ValueError('OUTPUT_DIRECTORY_MUST_BE_NEW')
    if expect_sha and file_sha(source_zip) != V3_SHA:
        raise ValueError('V3_INPUT_HASH_MISMATCH')
    with zipfile.ZipFile(source_zip, 'r') as z:
        members=z.namelist()
        if len(members)!=len(set(members)):
            raise ValueError('DUPLICATE_V3_ZIP_MEMBERS')
        meta=json.loads(z.read('manifest.json'))
        if meta.get('kind')!='PRISMA_FROZEN_LEGACY_DIFF_V2' or meta.get('generated')!=88:
            raise ValueError('INCOMPATIBLE_V3_MANIFEST')
        if len(meta.get('scripts', []))!=88:
            raise ValueError('INCOMPLETE_V3_SQL_FILES')
        rows=[];sql_outputs={};mapping=set();categories=Counter()
        for desc in meta['scripts']:
            target=desc['target'];category=partition(target)
            if target in mapping:raise ValueError('DUPLICATE_TARGET:'+target)
            mapping.add(target)
            if target.split('.')[0] not in ALLOWED_TARGETS:
                raise ValueError('UNAPPROVED_TARGET:'+target)
            basename=desc['filename']
            if not re.fullmatch(r'\d{3}_(?:web_dev|gestio_dev|intra_dev)_[A-Za-z_][A-Za-z0-9_]*\.sql',basename):
                raise ValueError('UNTRUSTED_V3_FILENAME:'+basename)
            old=z.read(basename)
            if hashlib.sha256(old).hexdigest()!=desc['sha256']:
                raise ValueError('V3_SQL_SHA_MISMATCH:'+basename)
            cls=category
            entry={**desc,'v4_classification':cls}
            if category != 'excluded_uc011':
                final=guarded_sql(old.decode('utf8'),category).encode('utf8')
                entry['v4_sha256']=hashlib.sha256(final).hexdigest()
                entry['v4_path']='nonfiscal_sql/'+category+'/'+basename
                sql_outputs[entry['v4_path']]=final
            else:
                entry['v4_path']=None
                entry['exclusion_policy']='UC011_IN_OTHER_CHAT_FISCAL_OR_PAYMENT_LEGACY_NO_DML'
            categories[cls]+=1
            rows.append(entry)
        if categories['excluded_uc011']!=4 or sum(categories.values())!=88 or len(sql_outputs)!=84:
            raise ValueError('INCORRECT_FISCAL_SEPARATION:'+str(categories))
        # Read only aggregate reports, no original rows or billing identifiers.
        counts=json.loads(z.read('reports/2026_10_29_missing_primary_keys_all_88.json'))
        raw=json.loads(z.read('reports/2026_10_29_common_pk_raw_text_review_all_88.json'))
        relevant=set(x['target'] for x in rows if x['v4_path'] is not None)
        nonfiscal_counts=[x for x in counts['rows'] if x['target'] in relevant]
        nonfiscal_raw=[x for x in raw['rows'] if x['target'] in relevant]
        if len(nonfiscal_counts)!=84 or len(nonfiscal_raw)!=84:
            raise ValueError('INCOMPLETE_NONFISCAL_RECONCILIATION')
        aggregate={
          'source_only_pks_nonfiscal':sum(x['missing_pk'] for x in nonfiscal_counts),
          'target_only_pks_nonfiscal':sum(x['target_only_pk'] for x in nonfiscal_counts),
          'textual_conflict_candidates_nonfiscal':sum(x['same_pk_different_normalized_dump_text_REVIEW'] for x in nonfiscal_raw),
          'tables_with_missing_pks':sum(x['missing_pk']>0 for x in nonfiscal_counts),
          'tables_with_textual_conflict_candidates':sum(x['same_pk_different_normalized_dump_text_REVIEW']>0 for x in nonfiscal_raw),
          'not_a_mysql_equivalence_test':True,
        }
        output_dir.mkdir(parents=True,mode=0o700)
        for p,contents in sql_outputs.items():
            dest=output_dir/p
            dest.parent.mkdir(parents=True,exist_ok=True)
            dest.write_bytes(contents)
            dest.chmod(0o600)
        (output_dir/'schema').mkdir()
        (output_dir/'schema'/'00_web_preflight_read_only.sql').write_text(schema_web_preflight(),encoding='utf8')
        (output_dir/'schema'/'01_web_postflight_read_only.sql').write_text(schema_web_postflight(),encoding='utf8')
        (output_dir/'schema'/'02_other_domains_preflight_read_only.sql').write_text(schema_other_preflight(),encoding='utf8')
        (output_dir/'reports').mkdir()
        (output_dir/'reports'/'nonfiscal_counts.json').write_text(json.dumps(aggregate,indent=2,ensure_ascii=False)+'\n')
        (output_dir/'reports'/'intra_roles_aggregate.json').write_bytes(z.read('reports/2026_10_29_intra_role_audit.json'))
        (output_dir/'reports'/'nonfiscal_table_results.csv').write_text(
           csv_string(nonfiscal_counts,nonfiscal_raw,rows),encoding='utf8')
        manifest={
         'format':MANIFEST_NAME, 'source_v3_zip_sha256':file_sha(source_zip),
         'status':'PREPARED_OFFLINE_NOT_EXECUTED',
         'baseline_main':'6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7',
         'source_dump_sha256':{k:v['sha256'] for k,v in meta['sources'].items()},
         'scope':'NONFISCAL_WEB_GESTIO_INTRA_ONLY_NO_SIF_WRITE',
         'fiscal_exclusions':sorted(FISCAL_TABLES),
         'original_legacy_exclusions':EXCLUDED_ORIGINAL,
         'source_scripts_reviewed':88,'nonfiscal_prepared':len(sql_outputs),
         'counts_by_category':dict(categories), 'deltas':rows,
         'aggregate_nonfiscal':aggregate,
         'schema':{'web_migration_count':26,'missing_tables_at_dump':len(MISSING_WEB_TABLES),
           'missing_columns_at_dump':sum(map(len,MISSING_WEB_COLUMNS.values())),
           'canonical_manifest_git_path':'scripts/migration/2026_10_29_nonfiscal_web_canonical_additive_manifest.json',
           'canonical_exporter_git_path':'scripts/migration/export_nonfiscal_web_additives_20261029.cjs',
           'status':'CANONICAL_SOURCE_READY_EXPORT_REQUIRES_CHECKOUT_NO_DDL_APPLIED'},
         'no_sql_host_execution':True,
        }
        (output_dir/'manifest.json').write_text(json.dumps(manifest,indent=2,ensure_ascii=False)+'\n',encoding='utf8')
        (output_dir/'RELEASE_NOTES.md').write_text(
          readme_text(categories,aggregate),encoding='utf8')
        return manifest


def csv_string(counts,raw,rows):
    by_raw={x['target']:x for x in raw}
    by_categories={x['target']:x['v4_classification'] for x in rows}
    buf=io.StringIO();w=csv.writer(buf)
    w.writerow(['target','class','source_rows','dest_rows','missing_pk','target_only_pk','raw_text_candidates'])
    for r in counts:
        w.writerow([r['target'],by_categories[r['target']],r['source_rows'],r['target_rows'],r['missing_pk'],r['target_only_pk'],by_raw[r['target']]['same_pk_different_normalized_dump_text_REVIEW']])
    return buf.getvalue()


def readme_text(categories,aggregate):
    return f'''# Migracions addititives i dades no fiscals · PrisMa · V4 (29/10/2026)

**PREPARAT / NO APLICAT.** Versió separada per evitar barrejar UC-011 amb la
reproducció WEB/GESTIO/INTRA no fiscal. El ZIP original V3 continua custodiat,
però no s'ha d'aplicar en bloc. NO executar SQL de `excluded_uc011` perquè
no hi ha cap fitxer de DML en aquest paquet per aquestes taules.

## Abast congelat

- 88 mapatges V3 revisats; 4 taules de GESTIO **excloses**:
  `factures`, `cobraments`, `dates_cobraments`, `bestretes`.
  No s'han copiat ni s'han creat nous deltes fiscals/econòmics.
- {sum(v for k,v in categories.items() if k!='excluded_uc011')} fitxers SQL no fiscals en 4
  subcarpetes: {', '.join(k+'='+str(v) for k,v in sorted(categories.items()) if k!='excluded_uc011')}.
  Tots exigeixen a més l'aprovació independent
  `@PRISMA_NONFISCAL_SCOPE_APPROVED='APPROVE_REVIEWED_NONFISCAL_DEV_ONLY'`.
- Categoria **business_review**: WEB inscripcions, tarifes, packs, descomptes,
  vals/regals/promocions/agrupacions; poden tenir columnes econòmiques legades,
  però cap SQL d'aquest lot escriu al SIF. Exigeix aprovació comercial separada.
- Categoria **access_review**: rols, usuaris, apartats/funcionalitats d'INTRA
  i gestio.intranet amb credencials legades. Importar les files NO concedeix
  de forma automàtica permisos a les taules natives; revisar activació.
- Categoria **engine_review**: `gestio_dev.estat` és MyISAM al dump del
  28/10; el propi SQL exigeix motor InnoDB, per tant 0 INSERT fins a
  conversió revisada, sense modificar producció.

## DDL additiu

Les 21 taules i 9 camps absents a WEB s'han d'obtenir dels **26 fitxers SQL
canònics** de la branca main fixada: mai crear-ne una segona definició nova.
Aquest paquet conté preflight i postflight SELECT-only per cada buit.

Manifest amb SHA dels 26 originals:
`https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/migracions-web-sif-incremental-20261028/scripts/migration/2026_10_29_nonfiscal_web_canonical_additive_manifest.json`

Generador que exporta els originals exactes a un directori privat NO existent:
`node scripts/migration/export_nonfiscal_web_additives_20261029.cjs --mode=plan`
`node scripts/migration/export_nonfiscal_web_additives_20261029.cjs --mode=build --output-dir=/private/web_additive_20261029`

El fitxer `web/database/migrations/2026_10_24_uc087_student_document_type.sql`
és l'únic autoritzat per ampliar el DNI i crear `TIPUS_DOCUMENT` /
`PAIS_EMISSOR_DOCUMENT` després de preflight. El SQL de la UC-106 és
comment-only i no s'ha d'activar. `idpag_sequence` ja existeix: no
reaplicar el seu INSERT original a cegues. Fitxers amb triggers requereixen
revisió MySQL/phpMyAdmin individual i comprovació de cada objecte.

INTRA_DEV té les 17 taules del dump i no cal inventar DDL; el backfill de
permisos continua bloquejat per rols desconeguts. GESTIO_DEV manté
`estat` sota revisió d'InnoDB. La taula de staging
`legacy_facts_rels_snapshot` es deixa **fora d'aquest paquet**, perquè
pertany al flux d'UC-011 i no a les dades no fiscals.

SIF: només diagnòstic de model/ledger i DDL canònic després de contrast
físic; 87 migracions absents del ledger del dump NO són prova que totes
les DDL encara s'hagin d'executar. No hi ha cap DML SIF en aquest lot.

## Fonts i validació

Dump original `gestio (2).sql` SHA256:
`291a0e8c7fb1611296e58cb126c40fc9c9660ca5fd72f1ddc8f6ae9e93a06e9f`
Dump original `intranet_prisma (3).sql` SHA256:
`9bfb0551673f81351d24d172195c7590da2cc9065b7058c12ed36183ec37b80d`

**Diferències non-fiscals offline:** {aggregate['source_only_pks_nonfiscal']}
claus d'origen absents del destí, {aggregate['textual_conflict_candidates_nonfiscal']}
possibles discrepàncies de text amb PK comuna. No són resultats MySQL 8.

Primers passos en un entorn descartable:
1. Backup verificat, restauració privada immutable al mateix MySQL 8,
   i comprovació SHA i INFORMATION_SCHEMA del snapshot i destins.
2. Preflight estructural WEB/GESTIO/INTRA, comparació de ledger i DDL,
   aplicar només migracions canòniques realment necessàries i revisar cada DDL.
3. Preflight de cada taula sense DML: `existing_conflicts=0`, origen congelat,
   PK/índex/motor/charset/DEFAULT verificats, `UNIQUE`/FK actius i writers aturats.
4. Després d'autorització operativa independent, només SQL no fiscals en
   ordre de dependències revisat. Una taula amb conflictes requereix decisió:
   no `UPDATE`, `IGNORE` ni saltar dades existents.
5. Postflight i reexecució idempotent, sense nous INSERT.

El ZIP no contenia les fonts personals SQL ni números de factura, ni
crea CHARGE, REFUND, numeració, hash, AEAT, XML, PDF o cues.
**Encara NO-GO fins a les proves MySQL 8 i aprovació explícita.**
'''


def zip_release(directory:Path,target:Path):
    if target.exists(): raise ValueError('OUTPUT_ZIP_ALREADY_EXISTS')
    files=[p for p in directory.rglob('*') if p.is_file()]
    checks={p.relative_to(directory).as_posix():file_sha(p) for p in files}
    (directory/'FILE_SHA256.json').write_text(json.dumps(checks,indent=2)+'\n')
    with zipfile.ZipFile(target,'w',compression=zipfile.ZIP_DEFLATED,compresslevel=8) as z:
        for file in sorted(directory.rglob('*')):
            if file.is_file():
                z.write(file, file.relative_to(directory).as_posix())
    return {'zip':str(target),'sha256':file_sha(target),'bytes':target.stat().st_size,
      'files':len([p for p in directory.rglob('*') if p.is_file()])}


def main():
    ap=argparse.ArgumentParser(description=__doc__)
    ap.add_argument('--v3-zip',type=Path,required=True)
    ap.add_argument('--out-dir',type=Path,required=True)
    ap.add_argument('--output-zip',type=Path,required=True)
    args=ap.parse_args()
    m=build(args.v3_zip,args.out_dir)
    stats=zip_release(args.out_dir,args.output_zip)
    print(json.dumps({'status':m['status'],'categories':m['counts_by_category'],
      'aggregate':m['aggregate_nonfiscal'],**stats},indent=2))

if __name__=='__main__':main()