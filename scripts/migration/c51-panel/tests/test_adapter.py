#!/usr/bin/env python3
"""Synthetic invocation tests; fake invoice workers, never actual DB connections."""
import unittest,tempfile,os,json,hashlib,subprocess,shutil,sys,time
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1];ADDON=ROOT/'package/panell-c51'
PHP=os.getenv('C51_TEST_PHP','/tmp/c43-docker-native-php-extraction/php')
def digest(p):return hashlib.sha256(Path(p).read_bytes()).hexdigest()
def private(p,value):
 p.write_text(json.dumps(value));p.chmod(0o600);return {'file':str(p),'sha256':digest(p)}
class AdapterTests(unittest.TestCase):
 def setUp(self):
  self.tmp=tempfile.TemporaryDirectory(prefix='c51-adapter-',dir='/dev/shm');self.root=Path(self.tmp.name);self.root.chmod(0o700)
  self.env=dict(os.environ,LD_LIBRARY_PATH='/tmp/c43-docker-native-php-extraction',PYTHONDONTWRITEBYTECODE='1')
 def tearDown(self):self.tmp.cleanup()
 def php(self,file):return subprocess.run([PHP,'-n',str(file)],env=self.env,capture_output=True,text=True)
 def fixture_engine(self):
  p=self.root/'addon';p.mkdir();(p/'support').mkdir();shutil.copy(ADDON/'engine.php',p/'engine.php');shutil.copy(ADDON/'support/start-step.py',p/'support/start-step.py')
  self.config={'private_directory_confirmed':True,'material_root':str(self.root),'allow_database_steps':False,'allow_write_steps':False,'environment':{}}
  self.p=p
  return p
 def config_write(self):
  # JSON is a valid PHP value only via json_decode; no shell/credential interpolation.
  (self.p/'config-private.php').write_text('<?php return json_decode('+repr(json.dumps(self.config))+',true);')
 def manifest(self,steps):
  m={'adapter_files':{'engine.php':digest(self.p/'engine.php'),'support/start-step.py':digest(self.p/'support/start-step.py')},'vendor_files':{},'steps':{}}
  previous=None
  for id,script,db,writes,batch in steps:
   f=self.p/'support'/('step-'+id+'.bash');f.write_text('set -eu\n'+script+'\nprintf "C51_TEST=ok\\n" > "$C51_PANEL_STATE_OUT"\n')
   m['steps'][id]={'file':'support/'+f.name,'sha256':digest(f),'previous':previous,'database':db,'writes':writes,'batch_resume':batch,'final_review':False};previous=id
  (self.p/'steps.json').write_text(json.dumps(m));sha=digest(self.p/'steps.json')
  for id in m['steps']:
   (self.p/(id+'.php')).write_text("<?php define('C51_PANEL_STEPS_SHA256','"+sha+"');require __DIR__.'/engine.php';exit(c51PanelRun('"+id+"'));")
 def run_step(self,id):
  self.config_write();p=self.php(self.p/(id+'.php'));files=sorted((self.p/'resultats').glob('RESULTAT-'+id+'-*.json'),key=lambda x:x.stat().st_mtime_ns);return p,json.loads(files[-1].read_text())
 def test_engine_sequence_repeat_database_write_gates_and_tamper(self):
  self.fixture_engine();self.manifest([('01','true',False,False,False),('02','true',True,True,False)])
  _,r=self.run_step('02');self.assertEqual(r['reason'],'DATABASE_STEPS_NOT_ENABLED')
  _,r=self.run_step('01');self.assertEqual(r['status'],'STEP_FINISHED');self.assertFalse(r['migration_completed'])
  _,r=self.run_step('01');self.assertEqual(r['status'],'STEP_PREVIOUSLY_RECORDED_NO_TARGET_RECHECK')
  self.config['allow_database_steps']=True
  _,r=self.run_step('02');self.assertEqual(r['reason'],'WRITE_STEPS_NOT_ENABLED_AFTER_PREFLIGHT')
  self.config['allow_write_steps']=True
  with (self.p/'support/step-02.bash').open('a') as f:f.write('echo CHANGED\n')
  _,r=self.run_step('02');self.assertEqual(r['reason'],'STEP_CONTENT_CHANGED')
 def test_pause_resume_and_context_tamper(self):
  self.fixture_engine();self.manifest([('01','if ! test -f marker; then touch marker;exit 75;fi',False,False,True),('02','true',False,False,False)])
  _,r=self.run_step('01');self.assertEqual(r['status'],'PAUSED_REPEAT_SAME_PHP')
  self.assertFalse((self.p/'resultats/last-completed.json').exists())
  _,r=self.run_step('01');self.assertEqual(r['status'],'STEP_FINISHED')
  last=json.loads((self.p/'resultats/last-completed.json').read_text());(self.p/'resultats'/last['state_name']).write_text('TAMPERED')
  _,r=self.run_step('02');self.assertEqual(r['reason'],'PREVIOUS_STEP_CONTEXT_CHANGED')
 def test_source_failure_and_uncertain_run_block(self):
  self.fixture_engine();self.manifest([('01','exit 4',False,False,False)])
  _,r=self.run_step('01');self.assertEqual(r['status'],'STOPPED_REVIEW_REQUIRED')
  (self.p/'resultats/active-run.json').write_text('{}')
  _,r=self.run_step('01');self.assertEqual(r['reason'],'INCOMPLETE_RUN_REQUIRES_REVIEW')
 def test_extract_idempotent_conflict_and_traversal(self):
  import zipfile
  z=self.root/'sealed.zip'
  with zipfile.ZipFile(z,'w') as f:f.writestr('source/a.txt','a')
  target=self.root/'out';script=ADDON/'support/extract-sealed.py'
  cmd=[sys.executable,str(script),str(z),digest(z),str(target)]
  self.assertEqual(subprocess.run(cmd,capture_output=True).returncode,0)
  self.assertEqual(subprocess.run(cmd,capture_output=True).returncode,0)
  (target/'source/a.txt').write_text('divergent')
  self.assertNotEqual(subprocess.run(cmd,capture_output=True).returncode,0)
  self.assertEqual((target/'source/a.txt').read_text(),'divergent')
 def import_fixture(self):
  refs=[]
  for n in range(374):
   ref=private(self.root/(str(n)+'.json'),{'id':n});refs.append({'legacy_source_id':n,'source_batch':'C46_FROZEN335' if n<335 else 'C50_NEW39','source_flat_input':ref})
  material=private(self.root/'material.json',{'cases':refs});finite=private(self.root/'finite.json',{'invoices':[{'legacy_id':n} for n in range(335,343)]})
  controls=private(self.root/'controls.json',{'material374_control':material,'immutable_artifacts':{'finite8':finite}})
  permit=private(self.root/'permit.json',{'invoices':[{'legacy_id':n} for n in range(65)]})
  fake=self.root/'fake-php';fake.write_text('''#!/usr/bin/env python3
import sys,json,os,time
from pathlib import Path
args=sys.argv[1:];payload=next(x.split('=',1)[1] for x in args if x.startswith('--payload-file='));n=json.loads(Path(payload).read_text())['id']
assert any(x.startswith('--coexistence-permit-file=') for x in args)==(n<65)
assert any(x.startswith('--finite-archive-permit-file=') for x in args)==(335<=n<343)
if os.getenv('FAKE_FAIL')=='1':sys.exit(4)
time.sleep(float(os.getenv('FAKE_SLEEP','0')))
print(json.dumps({'ok':True,'aeat_status':'NO_VERIFACTU','verifactu_record_created':False,'aeat_queue_created':False,'idempotency_reused':True,'uuid_factura':'synthetic-'+str(n)}))
''');fake.chmod(0o700)
  self.env.update(C51_PANEL_PHP_BINARY=str(fake),C51_PANEL_BATCH_SECONDS='45')
  cmd=[sys.executable,str(ADDON/'support/import-history-batches.py'),str(self.root/'synthetic-code'),controls['file'],controls['sha256'],permit['file'],permit['sha256'],str(self.root/'receipts')]
  return cmd
 def test_374_imports_and_replays_exact_permit_scope_and_tamper(self):
  cmd=self.import_fixture()
  for _ in range(20):
   p=subprocess.run(cmd,env=self.env,capture_output=True,text=True)
   if p.returncode!=75:break
  self.assertEqual(p.returncode,0,p.stderr)
  j=json.loads((self.root/'receipts/panel-invocation-progress.json').read_text());self.assertEqual(len(j['completed']),748)
  receipt=self.root/'receipts'/j['completed'][0]['receipt'];receipt.write_text('{}')
  p=subprocess.run(cmd,env=self.env,capture_output=True);self.assertNotEqual(p.returncode,0)
 def test_import_pause_and_failure_no_false_advance(self):
  cmd=self.import_fixture();self.env.update(C51_PANEL_BATCH_SECONDS='1',FAKE_SLEEP='0.55')
  p=subprocess.run(cmd,env=self.env,capture_output=True);self.assertEqual(p.returncode,75)
  j=self.root/'receipts/panel-invocation-progress.json';before=len(json.loads(j.read_text())['completed']);self.assertGreater(before,0);self.assertLess(before,374)
  self.env['FAKE_FAIL']='1';p=subprocess.run(cmd,env=self.env,capture_output=True);self.assertNotEqual(p.returncode,0);self.assertEqual(len(json.loads(j.read_text())['completed']),before)
 def test_documentary_worker_six_cohorts_resume_and_review_binding(self):
  profile=private(self.root/'profile.json',{'synthetic':True});rows=[]
  for i,count in enumerate([72,10,243,2,8,33]):
   ref=private(self.root/('plan-'+str(i)+'.json'),{'count':count})
   rows.append({'name':'cohort'+str(i),'count':count,'plan_file':ref['file'],'plan_sha256':ref['sha256'],'journal_dir':str(self.root/('journal'+str(i)))})
  review=private(self.root/'review.json',{'format':'C51_DOCUMENTARY_SIX_PLANS_REVIEW_V1','profile_file':profile['file'],'profile_sha256':profile['sha256'],'plans':rows})
  fake=self.root/'fake-worker';fake.write_text('''#!/usr/bin/env python3
import sys,json,time
from pathlib import Path
args=sys.argv[1:];plan=next(x.split('=',1)[1] for x in args if x.startswith('--historical-plan='));count=json.loads(Path(plan).read_text())['count']
if '--mode=preflight' in args:print(json.dumps({'status':'QUALIFIED','case_count':count}));sys.exit(0)
j=Path(next(x.split('=',1)[1] for x in args if x.startswith('--journal-dir=')))
n=int(j.read_text()) if j.exists() else 0
processed=min(20,count-n);n+=processed;j.write_text(str(n))
assert '--max=20' in args
print(json.dumps({'mode':'apply','lease_lost':0,'states':{'REVIEW_REQUIRED':0,'RETRY':0},'scope_remaining':count-n,'outbox_scope_complete':n==count,'processed':processed}))
''');fake.chmod(0o700)
  self.env.update(C51_PANEL_PHP_BINARY=str(fake),C51_WEB_PLAN_APPROVAL_SHA256=review['sha256'],C51_PANEL_BATCH_SECONDS='1')
  cmd=[sys.executable,str(ADDON/'support/project-documentary-batches.py'),str(self.root/'synthetic-code'),review['file']]
  for _ in range(20):
   p=subprocess.run(cmd,env=self.env,capture_output=True,text=True)
   if p.returncode!=75:break
  self.assertEqual(p.returncode,0,p.stderr)
  self.assertEqual(json.loads((self.root/'panel-worker-invocations.json').read_text())['completed_cohorts'],6)
  (self.root/'plan-0.json').write_text('{}');self.assertNotEqual(subprocess.run(cmd,env=self.env,capture_output=True).returncode,0)
if __name__=='__main__':unittest.main(verbosity=2)
