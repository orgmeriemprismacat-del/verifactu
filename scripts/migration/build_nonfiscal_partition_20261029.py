#!/usr/bin/env python3
"""Build non-fiscal 2026-10-29 SQL deltas from the pinned V3 reviewed ZIP.

No SQL execution. No personal source rows. No SIF or UC-011 data writes.
Use the original V3 SHA and the explicit partition manifest in this checkout.
"""
from __future__ import annotations
import argparse, hashlib, json, os, re, zipfile
from pathlib import Path

ROOT=Path(__file__).resolve().parents[2]
POLICY=json.loads((Path(__file__).parent/'2026_10_29_nonfiscal_partition_manifest.json').read_text())
ROOTS={'web_dev','gestio_dev','intra_dev'}
CATEGORIES=('nonfiscal_core','business_review','access_review','engine_review','excluded_uc011')
BASE_APPROVAL="@PRISMA_MIGRATION_APPROVED='APPROVE_HISTORICAL_COPY_IN_DEV_ONLY'"
NONFISCAL_APPROVAL="@PRISMA_NONFISCAL_SCOPE_APPROVED='APPROVE_REVIEWED_NONFISCAL_DEV_ONLY'"
CATEGORY_APPROVAL={
 'business_review':"@PRISMA_COMMERCIAL_SNAPSHOT_REVIEW_APPROVED='APPROVE_LEGACY_COMMERCIAL_SNAPSHOT_ONLY'",
 'access_review':"@PRISMA_ACL_OR_CREDENTIAL_REVIEW_APPROVED='APPROVE_REVIEWED_IDENTITY_COPY_ONLY'",
 'engine_review':"@PRISMA_ENGINE_CONVERSION_REVIEW_APPROVED='APPROVE_GESTIO_DEV_ESTAT_INNODB'",
}
def sha(data):
 return hashlib.sha256(data).hexdigest()
def classify(target):
 for key in ('excluded_uc011','business_review','access_review','engine_review'):
  if target in POLICY[key]: return key
 return 'nonfiscal_core'
def scope(outdir):
 out=Path(outdir).resolve()
 if out==ROOT or ROOT in out.parents or out.exists():
  raise ValueError('OUTPUT_MUST_BE_NEW_AND_OUTSIDE_REPOSITORY')
 return out
def safe_name(filename):
 if not re.fullmatch(r'[0-9]{3}_(web_dev|gestio_dev|intra_dev)_[A-Za-z_][A-Za-z0-9_]*\.sql',filename):
  raise ValueError('UNRECOGNIZED_SQL_FILENAME:'+filename)
 return filename
def restricted_sql(sql,category):
 if category=='excluded_uc011': raise ValueError('NO_UC011_SQL')
 if sql.count(BASE_APPROVAL)!=1: raise ValueError('MISSING_V3_APPROVAL')
 reviewed=' AND '+NONFISCAL_APPROVAL
 if category in CATEGORY_APPROVAL: reviewed+='\n AND '+CATEGORY_APPROVAL[category]
 text=sql.replace(' AND '+BASE_APPROVAL,' AND '+BASE_APPROVAL+'\n'+reviewed.lstrip(' '),1)
 if text.count(NONFISCAL_APPROVAL)!=1: raise ValueError('NONFISCAL_SCOPE_ERROR')
 if re.search(r'(?im)^\s*(?:INSERT\s+INTO|UPDATE|DELETE\s+FROM|REPLACE\s+INTO)\s+`?(?:sif_dev|sif_pre|factures)`?\.',text):
  raise ValueError('FISCAL_WRITE_FORBIDDEN')
 if re.search(r'(?im)^\s*(?:DROP|DELETE|UPDATE|ALTER|CREATE|TRUNCATE|REPLACE|SET|GRANT)\s',text):
  raise ValueError('NON_INSERT_DML_OR_DDL_FORBIDDEN')
 return ('-- V4 NONFISCAL CLASS: '+category+'; NOT APPLIED\n'+text).encode('utf8')
def build(v3_path,outdir):
 zip_path=Path(v3_path)
 if sha(zip_path.read_bytes())!=POLICY['source_bundle_v3_sha256']:
  raise ValueError('V3_BUNDLE_HASH_DIFFERENCE')
 dest=scope(outdir)
 with zipfile.ZipFile(zip_path) as archive:
  if len(archive.namelist())!=len(set(archive.namelist())): raise ValueError('DUPLICATE_ZIP_MEMBERS')
  original=json.loads(archive.read('manifest.json'))
  if original.get('generated')!=88 or len(original.get('scripts',[]))!=88:
   raise ValueError('UNEXPECTED_V3_SOURCE_MANIFEST')
  outputs={};counts={k:0 for k in CATEGORIES};rows=[];seen=set()
  for item in original['scripts']:
   name=safe_name(item['filename']);target=item['target']
   if target in seen or target.split('.')[0] not in ROOTS: raise ValueError('INVALID_TARGET')
   seen.add(target)
   content=archive.read(name)
   if sha(content)!=item['sha256']: raise ValueError('SOURCE_SQL_HASH_DIFFERENCE:'+name)
   cls=classify(target);counts[cls]+=1
   if cls=='excluded_uc011':
    rows.append({'target':target,'class':cls,'sql':None});continue
   binary=restricted_sql(content.decode('utf8'),cls)
   pathname=cls+'/'+name
   outputs[pathname]=binary
   rows.append({'target':target,'class':cls,'file':pathname,'sha256':sha(binary)})
  if any(counts.get(k)!=POLICY['allowed_categories'].get(k) for k in CATEGORIES):
   raise ValueError('NONFISCAL_PARTITION_COUNTS_CHANGED')
  dest.mkdir(parents=True,mode=0o700)
  for name,data in sorted(outputs.items()):
   file=dest/name;file.parent.mkdir(parents=True,exist_ok=True)
   with file.open('xb') as f:f.write(data)
   os.chmod(file,0o600)
  (dest/'manifest.json').write_text(json.dumps({
    'status':'NONFISCAL_SQL_PREPARED_NOT_APPLIED',
    'source_sha256':POLICY['source_bundle_v3_sha256'],
    'counts':counts,'script_count':len(outputs),'scripts':rows,
    'uc011_excluded':POLICY['excluded_uc011'],
    'schema_exporter':'scripts/migration/export_nonfiscal_web_additives_20261029.cjs',
    'never_execute_without_mysql8_physical_preflight':True
  },indent=2)+'\n')
  return counts
if __name__=='__main__':
 ap=argparse.ArgumentParser()
 ap.add_argument('--v3-zip',required=True)
 ap.add_argument('--output-dir',required=True)
 args=ap.parse_args()
 print(json.dumps(build(args.v3_zip,args.output_dir),indent=2))
