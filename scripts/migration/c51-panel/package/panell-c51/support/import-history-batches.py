#!/usr/bin/env python3
"""Bounded invocation of the existing UC011 CLI. No SQL or payload construction."""
from pathlib import Path
import hashlib,json,os,subprocess,sys,time

os.umask(0o077)
code=Path(sys.argv[1]);controls_path=Path(sys.argv[2])
def sha(path):
    with Path(path).open('rb') as stream:return hashlib.file_digest(stream,'sha256').hexdigest()
def checked(ref):
    p=Path(ref['file'])
    assert p.is_absolute() and p.resolve()==p and p.is_file() and not p.is_symlink()
    assert p.stat().st_mode&0o077==0 and sha(p)==ref['sha256']
    return json.loads(p.read_bytes())
controls=checked({'file':str(controls_path),'sha256':sys.argv[3]})
permit_path=Path(sys.argv[4]);permit=checked({'file':str(permit_path),'sha256':sys.argv[5]})
coex={row['legacy_id'] for row in permit['invoices']};assert len(coex)==65
material=checked(controls['material374_control'])
finite_ref=controls['immutable_artifacts']['finite8'];finite=checked(finite_ref)
finite_ids={row['legacy_id'] for row in finite['invoices']}
cases=([row for row in material['cases'] if row['source_batch']=='C46_FROZEN335']
       +[row for row in material['cases'] if row['source_batch']=='C50_NEW39'])
assert len(cases)==374 and len({row['legacy_source_id'] for row in cases})==374
assert sum(row['source_batch']=='C46_FROZEN335' for row in cases[:335])==335
assert len(finite_ids)==8 and not coex.intersection(finite_ids)
assert coex.issubset({row['legacy_source_id'] for row in cases[:335]})
result_dir=Path(sys.argv[6]);result_dir.mkdir(mode=0o700,exist_ok=True)
assert result_dir.resolve()==result_dir and result_dir.stat().st_mode&0o077==0
journal=result_dir/'panel-invocation-progress.json'
binding={'controls_sha256':sys.argv[3],'coexistence_permit_sha256':sys.argv[5],
         'source_root':str(code),'helper_sha256':sha(__file__)}
if journal.exists():
    progress=json.loads(journal.read_bytes());assert progress['binding']==binding
else:progress={'format':'C51_UC011_CLI_INVOCATION_PROGRESS_V1','binding':binding,'completed':[]}
assert isinstance(progress['completed'],list) and len(progress['completed'])<=748
for index,entry in enumerate(progress['completed']):
    row=cases[index%374];round_name='apply' if index<374 else 'replay'
    assert entry['legacy_id']==row['legacy_source_id'] and entry['round']==round_name
    assert entry['input_sha256']==row['source_flat_input']['sha256']
    assert sha(result_dir/entry['receipt'])==entry['receipt_sha256']
def save():
    temp=journal.with_suffix('.partial')
    with temp.open('w',encoding='utf8') as stream:
        json.dump(progress,stream);stream.write('\n');stream.flush();os.fsync(stream.fileno())
    temp.replace(journal)
budget=min(45,max(1,int(os.getenv('C51_PANEL_BATCH_SECONDS','20'))))
started=time.monotonic()
while len(progress['completed'])<748:
    index=len(progress['completed']);row=cases[index%374]
    round_name='apply' if index<374 else 'replay';ident=row['legacy_source_id']
    checked(row['source_flat_input'])
    argv=[os.environ['C51_PANEL_PHP_BINARY'],str(code/'sif/scripts/process-historical-invoice-migration.php'),
          '--payload-file='+row['source_flat_input']['file'],
          '--confirm=IMPORT_HISTORICAL_ONLY_TO_SIF_DEV']
    if ident in coex:argv+=['--coexistence-permit-file='+str(permit_path),'--coexistence-permit-sha256='+sys.argv[5]]
    if ident in finite_ids:argv+=['--finite-archive-permit-file='+finite_ref['file'],
                                 '--finite-archive-permit-sha256='+finite_ref['sha256']]
    attempt=str(time.time_ns())
    receipt=result_dir/(round_name+'-'+str(ident)+'-'+attempt+'.json')
    with receipt.open('xb') as stream:
        done=subprocess.run(argv,stdout=stream,check=False,timeout=25)
    assert done.returncode==0,'CANONICAL_IMPORT_STOPPED_REVIEW_RECEIPT'
    result=json.loads(receipt.read_bytes())
    assert result['ok'] is True and result['aeat_status']=='NO_VERIFACTU'
    assert result['verifactu_record_created'] is False and result['aeat_queue_created'] is False
    if round_name=='replay':
        old=progress['completed'][index-374]
        assert result['idempotency_reused'] is True and result['uuid_factura']==old['uuid_factura']
    progress['completed'].append({'round':round_name,'legacy_id':ident,
        'input_sha256':row['source_flat_input']['sha256'],'uuid_factura':result['uuid_factura'],
        'receipt':receipt.name,'receipt_sha256':sha(receipt)})
    save()
    if time.monotonic()-started>=budget and len(progress['completed'])<748:
        print(json.dumps({'status':'PAUSED_REPEAT_SAME_PHP','completed':len(progress['completed']),
                          'total':748,'migration_completed':False}));sys.exit(75)
print(json.dumps({'status':'374_IMPORTS_AND_374_REPLAYS_VERIFIED','completed':748,
                  'global_postflight_required':True,'ready_for_cutover':False}))
