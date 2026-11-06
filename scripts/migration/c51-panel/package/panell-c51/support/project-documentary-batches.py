#!/usr/bin/env python3
"""Resume canonical documentary worker calls; never build or modify SIF invoices."""
from pathlib import Path
import hashlib,json,os,subprocess,sys,time
os.umask(0o077)
def sha(path):
    with Path(path).open('rb') as stream:return hashlib.file_digest(stream,'sha256').hexdigest()
code=Path(sys.argv[1]);review_path=Path(sys.argv[2]);expected=os.environ['C51_WEB_PLAN_APPROVAL_SHA256']
assert sha(review_path)==expected,'REVIEW_THE_SIX_CURRENT_PLANS_BEFORE_APPLY'
review=json.loads(review_path.read_bytes());rows=review['plans']
assert review['format']=='C51_DOCUMENTARY_SIX_PLANS_REVIEW_V1'
assert len(rows)==6 and sum(row['count'] for row in rows)==368
profile=Path(review['profile_file']);assert sha(profile)==review['profile_sha256']
for row in rows:
    assert sha(row['plan_file'])==row['plan_sha256'],'REVIEWED_PLAN_CHANGED'
folder=review_path.parent
journal=folder/'panel-worker-invocations.json'
binding={'review_sha256':expected,'helper_sha256':sha(__file__),'source_root':str(code)}
progress=json.loads(journal.read_text()) if journal.exists() else {'binding':binding,'completed_cohorts':0,'preflight':None,'attempt':0}
assert progress['binding']==binding and 0<=progress['completed_cohorts']<=6
def save():
    tmp=journal.with_suffix('.partial')
    with tmp.open('w') as out:json.dump(progress,out);out.flush();os.fsync(out.fileno())
    tmp.replace(journal)
def run(argv,name):
    file=folder/(name+'-'+str(time.time_ns())+'.json')
    with file.open('xb') as out:done=subprocess.run(argv,stdout=out,check=False,timeout=25)
    assert done.returncode==0,'CANONICAL_DOCUMENTARY_WORKER_STOPPED'
    return json.loads(file.read_text()),{'file':file.name,'sha256':sha(file)}
start=time.monotonic();budget=min(45,max(1,int(os.getenv('C51_PANEL_BATCH_SECONDS','20'))))
while progress['completed_cohorts']<6:
    row=rows[progress['completed_cohorts']];assert sha(row['plan_file'])==row['plan_sha256']
    worker=[os.environ['C51_PANEL_PHP_BINARY'],str(code/'sif/scripts/sync-web-invoice-relations.php'),
        '--historical-plan='+row['plan_file'],'--historical-sha256='+row['plan_sha256'],
        '--journal-dir='+row['journal_dir']]
    if progress['preflight'] is None:
        checked,ref=run(worker+['--mode=preflight'],row['name']+'-apply-preflight')
        assert checked['status']=='QUALIFIED' and checked['case_count']==row['count']
        progress['preflight']=ref;save()
    else:assert sha(folder/progress['preflight']['file'])==progress['preflight']['sha256']
    result,ref=run(worker+['--mode=apply','--max=20'],row['name']+'-apply')
    assert result['mode']=='apply' and result['lease_lost']==0
    assert result['states']['REVIEW_REQUIRED']==0 and result['states']['RETRY']==0
    progress['attempt']+=1;progress['last_worker_receipt']=ref
    if result['scope_remaining']==0 and result['outbox_scope_complete'] is True:
        progress['completed_cohorts']+=1;progress['preflight']=None
    else:assert result['processed']>0,'NO_PROGRESS_REQUIRES_REVIEW'
    save()
    if time.monotonic()-start>=budget and progress['completed_cohorts']<6:
        print(json.dumps({'status':'PAUSED_REPEAT_SAME_PHP','completed_cohorts':progress['completed_cohorts'],
                          'total_cohorts':6,'ready_for_cutover':False}));sys.exit(75)
print(json.dumps({'status':'SIX_DOCUMENTARY_COHORTS_COMPLETED_POSTFLIGHT_REQUIRED','case_count':368,
                  'ready_for_cutover':False}))
