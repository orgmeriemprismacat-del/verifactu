#!/usr/bin/env python3
"""Build an invocation-only panel addon from the pinned reviewed execution guide."""
import hashlib,json,re,shutil,subprocess,sys,zipfile
from pathlib import Path
ROOT=Path(__file__).resolve().parent
P=ROOT/'package/panell-c51'
if len(sys.argv)!=3:raise SystemExit('Usage: python3 build.py PINNED_GUIDE.md pymysql-1.1.2-py3-none-any.whl')
GUIDE=Path(sys.argv[1]);wheel=Path(sys.argv[2])
assert hashlib.sha256(wheel.read_bytes()).hexdigest()=='e6b1d89711dd51f8f74b1631fe08f039e7d76cf67a42a323d3178f0f25762ed9'
(P/'vendor').mkdir(exist_ok=True)
with zipfile.ZipFile(wheel) as archive:
    for item in archive.infolist():
        assert not item.filename.startswith('/') and '..' not in Path(item.filename).parts
    archive.extractall(P/'vendor')
EXPECTED='0813550b6e82f4c5a0c9b55a82278d048e606509a1300476ca9e61f262f92e6d'
assert hashlib.sha256(GUIDE.read_bytes()).hexdigest()==EXPECTED
prefix='set -euo pipefail\numask 077\ndeclare -A panel_overrides=()\nwhile IFS= read -r panel_key; do\n  case "$panel_key" in C51_*) panel_overrides["$panel_key"]="${!panel_key}" ;; esac\ndone < <(compgen -e)\nif test -n "${C51_PANEL_STATE_IN:-}"; then source "$C51_PANEL_STATE_IN"; fi\nfor panel_key in "${!panel_overrides[@]}"; do export "$panel_key=${panel_overrides[$panel_key]}"; done\nunset panel_overrides panel_key\n'
suffix='\n# Only successful steps publish context. No database migration ledger is written here.\n{\n  while IFS= read -r panel_var; do declare -p "$panel_var"; done < <(compgen -A variable C51_)\n  while IFS= read -r panel_func; do declare -f "$panel_func"; done < <(compgen -A function c51_)\n} > "$C51_PANEL_STATE_OUT"\n'
blocks=re.findall(r'```sh\n(.*?)\n```',GUIDE.read_text(),re.S)
assert len(blocks)==32
b={f'{i:02}':text.rstrip()+'\n' for i,text in enumerate(blocks,1)}
b['14A']='python3 -B "$C51_TOOLS/nonfiscal_batch_runner.py" --mode apply --execute \\\n  --bundle "$C51_ADMIN_COPY" --administrative-invoice-copy \\\n  --expected-administrative-manifest-sha256 "$C51_ADMIN_MANIFEST_SHA256" \\\n  --confirm APPLY_REVIEWED_ADMINISTRATIVE_INVOICE_COPY\npython3 -B "$C51_TOOLS/nonfiscal_batch_runner.py" --mode verify \\\n  --bundle "$C51_ADMIN_COPY" --administrative-invoice-copy \\\n  --expected-administrative-manifest-sha256 "$C51_ADMIN_MANIFEST_SHA256"\n'
b['01']=re.sub(r"python3 - \"\$C51_DELIVERY/runtime-c51.zip\" .*?<<'PY_RUNTIME_EXTRACT'\n.*?\nPY_RUNTIME_EXTRACT",'python3 "$C51_PANEL_ADAPTER_ROOT/support/extract-sealed.py" "$C51_DELIVERY/runtime-c51.zip" 76ecf74acb8bfee812ec9eea6135d30aeeac8c91bd34850776f0c465d21b3cde "$C51_KIT_ROOT"',b['01'],flags=re.S)
b['01']=b['01'].replace('mkdir -m 700 "$C51_WORK"','mkdir -p -m 700 "$C51_WORK"\ntest "$(stat -c %a "$C51_WORK")" = 700')
b['02']='''php -r '\nforeach (["PDO","pdo_mysql","ctype","mbstring","Phar"] as $e) {\n if (!extension_loaded($e)) { fwrite(STDERR,"PHP_OPERATIONAL_EXTENSION_MISSING\\n");exit(2); }\n}\necho "Operational PHP extensions present; source-only verification does not connect to databases.\\n";\n'\npython3 -c 'import sys,importlib.metadata;import pymysql;assert sys.version_info >= (3,11);assert importlib.metadata.version("PyMySQL")=="1.1.2";print("Vendored PyMySQL import verified")'\n'''
b['04']=re.sub(r"python3 - .*?<<'PY_PREPARED_EXTRACT'\n.*?\nPY_PREPARED_EXTRACT",'python3 "$C51_PANEL_ADAPTER_ROOT/support/extract-sealed.py" "$C51_KIT_ROOT/prepared/prepared-c51.zip" c0f9f86dcd43c561a48f04bf87e85be33a22537e593ca48cf57a8fc8de9cd539 "$C51_WORK"',b['04'],flags=re.S)
b['04A']=b.pop('23').split('"${C51_PHP_OFFLINE[@]}"',1)[0]+'''C51_GLOBAL_BINDINGS="$C51_CONTROLS/global-local-bindings_PRIVATE.json"
C51_GLOBAL_BINDINGS_SHA256="$(c51_sha "$C51_GLOBAL_BINDINGS")"
php "$C51_CODE/sif/scripts/postflight-uc011-historical-source-closure.php" \\
 "--bindings-file=$C51_GLOBAL_BINDINGS" "--bindings-sha256=$C51_GLOBAL_BINDINGS_SHA256"
php "$C51_PANEL_ADAPTER_ROOT/support/source-control-check.php" "$C51_CODE" \\
 "$C51_CONTROLS/local-controls_PRIVATE.json" "$C51_LOCAL_CONTROL_SHA256"
'''
b['04B']=b.pop('24')
b['04C']='''C51_WEB_HISTORICAL_TARGET_PROFILE="$C51_WORK/documentary-target-profile.json"
C51_UC011_READONLY_PROFILE="$C51_WORK/global-readonly-target-profile.json"
php "$C51_PANEL_ADAPTER_ROOT/support/prepare-target-profiles.php" "$C51_CODE" \\
 "$C51_GLOBAL_BINDINGS" "$C51_GLOBAL_BINDINGS_SHA256" \\
 "$C51_WEB_HISTORICAL_TARGET_PROFILE" "$C51_UC011_READONLY_PROFILE"
C51_WEB_HISTORICAL_TARGET_PROFILE_SHA256="$(c51_sha "$C51_WEB_HISTORICAL_TARGET_PROFILE")"
C51_UC011_READONLY_PROFILE_SHA256="$(c51_sha "$C51_UC011_READONLY_PROFILE")"
'''
b['08']+='printf \'C51_STRUCTURE_REVIEW_APPROVAL_SHA256=%s\\n\' "$C51_PREFIX_REVIEW_SHA256"\n'
b['09A']=''' C51_DEV_PERMIT="$C51_WORK/sif-dev-approved-permit.json"
php "$C51_PANEL_ADAPTER_ROOT/support/approve-specific-permit.php" "$C51_CODE" \\
 "$C51_PREFIX_REVIEW" "$C51_WORK/sif-dev-permit-proposal.json" "$C51_DEV_PERMIT"
C51_DEV_PERMIT_SHA256="$(c51_sha "$C51_DEV_PERMIT")"
'''
b['13'],tail=b['13'].split('c51_capture_nonfiscal copy-apply',1)
b['13A']='c51_capture_nonfiscal copy-apply'+tail
b['18']+='C51_RBAC_ROLLBACK_SHA256="$(c51_sha "$C51_WORK/intra-rbac-reviewed-rollback.sql")"\n'
b['19']+='C51_RBAC_COMMIT_SHA256="$(c51_sha "$C51_WORK/intra-rbac-reviewed-commit.sql")"\n'
b['20']='''php "$C51_PANEL_ADAPTER_ROOT/support/apply-intra-rbac.php" "$C51_CODE" \\
 "$C51_WORK/intra-rbac-reviewed-rollback.sql" "$C51_RBAC_ROLLBACK_SHA256" \\
 "$C51_WORK/intra-rbac-reviewed-commit.sql" "$C51_RBAC_COMMIT_SHA256"
'''
b['20A']=''': "${C51_INTRA_POST_DUMP:?Export privat posterior a aplicar permisos}"
: "${C51_INTRA_POST_DUMP_SHA256:?SHA revisat de l’export posterior}"
python3 -B "$C51_TOOLS/export_intra_rbac_snapshot.py" \\
 --current-target-dump "$C51_INTRA_POST_DUMP" --expected-sha256 "$C51_INTRA_POST_DUMP_SHA256" \\
 --source-schema intra_dev --out-private "$C51_WORK/intra-rbac-post.json" \\
 --private-report "$C51_WORK/intra-rbac-post-export-report.json"
python3 "$C51_PANEL_ADAPTER_ROOT/support/verify-rbac-post.py" "$C51_CODE" "$C51_WORK/intra-rbac-post.json"
'''
b['27']='''python3 "$C51_PANEL_ADAPTER_ROOT/support/import-history-batches.py" "$C51_CODE" \\
 "$C51_CONTROLS/local-controls_PRIVATE.json" "$C51_LOCAL_CONTROL_SHA256" \\
 "$C51_COEX65_PERMIT" "$C51_COEX65_PERMIT_SHA256" "$C51_WORK/uc011-import374-results"
'''
raw=b['30']
raw=raw.replace("output=Path(sys.argv[6]);output.mkdir(mode=0o700)","output=Path(sys.argv[6]);output.mkdir(mode=0o700)\nreview_plans=[]")
start=raw.index('    complete=False')
end=raw.index('PY_WEB_PROJECTION',start)
raw=raw[:start]+'''    review_plans.append({'name':name,'count':row['count'],'plan_file':str(plan),'plan_sha256':plan_sha,'journal_dir':str(journal)})
review={'format':'C51_DOCUMENTARY_SIX_PLANS_REVIEW_V1','profile_file':str(profile),'profile_sha256':sys.argv[5],'plans':review_plans}
review_path=output/'plans-review.json'
with os.fdopen(os.open(review_path,os.O_WRONLY|os.O_CREAT|os.O_EXCL,0o600),'w',encoding='utf8') as stream:
    json.dump(review,stream,indent=2);stream.write('\\n')
print('REVIEW_PLANS_SHA256='+hashlib.sha256(review_path.read_bytes()).hexdigest())
'''+raw[end:]
b['30']=raw
b['30A']='''python3 "$C51_PANEL_ADAPTER_ROOT/support/project-documentary-batches.py" "$C51_CODE" \\
 "$C51_WORK/documentary-projection/plans-review.json"
'''
order=['01','02','03','04','04A','04B','04C','05','06','07','08','09','09A','10','11','12','13','13A','14','14A','15','16','17','18','19','20','20A','21','22','25','26','27','28','29','30','30A','31','32']
titles={}
section=''
index=0
for line in GUIDE.read_text().splitlines():
    if line.startswith('## '):section=line.lstrip('# ').strip()
    if line=='```sh':
        index+=1;titles[f'{index:02}']=section
vendor={str(f.relative_to(P/'vendor')):hashlib.sha256(f.read_bytes()).hexdigest() for f in sorted((P/'vendor').rglob('*')) if f.is_file() and '__pycache__' not in f.parts}
manifest={'format':'C51_PANEL_STEPS_V1','source_guide_sha256':EXPECTED,'runtime_source_changed':False,'vendor_files':vendor,'adapter_files':{},'steps':{}}
write={'07','10','12','13A','14A','16','20','22','26','27','29','30A'}
no_db={'01','02','03','04','04A','04B','04C','09','09A','17','18','19','20A','32'}
prev=None
for n in order:
    f=P/'support'/f'step-{n}.bash'
    f.write_text(prefix+'python3() { command \"$C51_PANEL_PYTHON_BINARY\" \"$@\"; }\nphp() { \"$C51_PANEL_PHP_BINARY\" \"$@\"; }\n'+b[n].replace("['php',","[os.environ['C51_PANEL_PHP_BINARY'],")+suffix)
    subprocess.run(['/bin/bash','-n',str(f)],check=True)
    row={'title':titles.get(n,{'04A':'Validar totes les fonts sense connexió a BD','04B':'Vincular entrades privades','04C':'Preparar perfils de destí','09A':'Aprovar pla concret de substitucions','13A':'Aplicar còpia no fiscal revisada','20A':'Reconciliar permisos després de l’aplicació','30A':'Projectar plans documentals revisats'}.get(n,n)),
         'file':'support/'+f.name,'sha256':hashlib.sha256(f.read_bytes()).hexdigest(),'previous':prev,'database':n not in no_db,'writes':n in write,'batch_resume':n in {'27','30A'},'final_review':n=='32'}
    manifest['steps'][n]=row;prev=n
for stale in ['23','24']:
    for path in [P/f'{stale}-executa.php',P/'support'/f'step-{stale}.bash']:
        if path.exists(): path.unlink()
for f in sorted([P/'engine.php',*list((P/'support').glob('*.php')),*list((P/'support').glob('*.py'))]):
    manifest['adapter_files'][str(f.relative_to(P))]=hashlib.sha256(f.read_bytes()).hexdigest()
(P/'steps.json').write_text(json.dumps(manifest,indent=2,ensure_ascii=False)+'\n')
sha=hashlib.sha256((P/'steps.json').read_bytes()).hexdigest()
for n in order:
    (P/f'{n}-executa.php').write_text("<?php\nif (PHP_SAPI!=='cli') { http_response_code(403);exit(2); }\ndefine('C51_PANEL_STEPS_SHA256', '"+sha+"');\nrequire __DIR__.'/engine.php';\nexit(c51PanelRun('"+n+"'));\n")
(P/'00-inici.php').write_text("<?php\nif (PHP_SAPI!=='cli') { http_response_code(403);exit(2); }\ndefine('C51_PANEL_STEPS_SHA256', '"+sha+"');\nrequire __DIR__.'/support/bootstrap.php';\nexit(c51PanelBootstrap());\n")
for filename,call in [('executa-seguent.php',"c51PanelNext()"),('executa-cli.php',"count($argv)>1 ? c51PanelRun($argv[1]) : c51PanelNext()")]:
    (P/filename).write_text("<?php\nif (PHP_SAPI!=='cli') { http_response_code(403);exit(2); }\ndefine('C51_PANEL_STEPS_SHA256', '"+sha+"');\nrequire __DIR__.'/engine.php';\nrequire __DIR__.'/support/select-next.php';\nexit("+call+");\n")
print(json.dumps({'steps':len(order),'manifest_sha256':sha,'database_executed':False}))
