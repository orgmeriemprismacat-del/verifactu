#!/usr/bin/env python3
"""Loopback only: real PHP route/runtime/orchestrator/HMAC client; fixture session/read/SIF responses. No DB."""
import hashlib,hmac,http.cookiejar,http.server,json,os,shutil,socket,subprocess,tempfile,threading,time,urllib.error,urllib.request
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
U='11111111-1111-4111-8111-111111111111';P='22222222-2222-4222-8222-222222222222';D='33333333-3333-4333-8333-333333333333';R='44444444-4444-4444-8444-444444444444'
SECRET='synthetic-workflow-only-secret-0000000000'
calls=[];nonces=set();phase='NONE';checks=0
class Sif(http.server.BaseHTTPRequestHandler):
 def log_message(self,*args):pass
 def do_POST(self):
  global phase
  raw=self.rfile.read(int(self.headers['Content-Length']));p=json.loads(raw)
  roles=self.headers.get('X-SIF-Actor-Roles','');nonce=self.headers.get('X-SIF-Request-Id','')
  canonical='\n'.join(['POST',self.path,self.headers.get('X-SIF-Timestamp',''),nonce,self.headers.get('X-SIF-Actor-Id',''),roles,hashlib.sha256(raw).hexdigest()])
  valid=self.path=='/api/factures/rectify.php' and self.headers.get('X-SIF-Key-Id')=='fixture' and hmac.compare_digest(hmac.new(SECRET.encode(),canonical.encode(),hashlib.sha256).hexdigest(),self.headers.get('X-SIF-Signature','')) and nonce not in nonces and self.headers.get('X-SIF-Actor-Id')=='fixture-writer' and roles=='FACTURACIO'
  if not valid:self.send_response(401);self.end_headers();return
  nonces.add(nonce);calls.append(p)
  base={'ok':True,'proposal_uuid':P,'classification':{'invoice_type':'R4','rectification_mode':'SUBSTITUCIO'},'totals':{'total':'120.00'}}
  if p['action']=='propose_recipient_correction':phase='PROPOSED'
  elif p['action']=='approve_proposal':
   assert p['proposal_uuid']==P and p['confirmed'] is True
   phase='APPROVED'
  elif p['action']=='preview':
   assert p['classification_event_uuid']==D and p['correction']['amount']=='120.00'
   base.update(uuid_factura_rectificada=U,fingerprint='a'*64)
  elif p['action']=='confirm':
   assert p['expected_fingerprint']=='a'*64 and p['correction']['amount']=='120.00'
   base.update(uuid_factura_rectificada=U,uuid_factura=R,num_visible='R2026/1',document_status='PENDING')
  elif p['action']=='approved_rectification_context':
   phase='APPROVED';base.update(context_kind='APPROVED_RECTIFICATION',approval_context_uuid=D);base.pop('proposal_uuid',None)
   assert 'classification_event_uuid' not in p or p['classification_event_uuid']==D
  elif p['action']!='proposal_status':raise AssertionError('Unexpected gateway action')
  base['state']=phase
  if phase=='APPROVED':base.update(decision_event_uuid=D,correction={'amount':'120.00','reason':'RECIPIENT_CORRECTION','mode':'SUBSTITUCIO','billing':{'name':'Corrected','nif':'12345678Z'},'fiscal':{'total':'120.00'}})
  self.send_response(200);self.send_header('Content-Type','application/json');self.end_headers();self.wfile.write(json.dumps(base).encode())
def main():
 global checks
 sif=http.server.ThreadingHTTPServer(('127.0.0.1',0),Sif);thread=threading.Thread(target=sif.serve_forever,daemon=True);thread.start()
 try:
  with tempfile.TemporaryDirectory(prefix='uc005-workflow-http-') as temp:
   root=Path(temp)
   for f in ['InvoiceTreatmentWorkflow.php','InvoiceTreatmentWorkflowRuntime.php','SifRectificationAccess.php','LegacyInvoiceMutationAuthorization.php','SifAuthenticatedActor.php','SifInternalUsocClient.php','ajax/alumnes/sifTractamentFacturaAccio.php']:
    (root/f).parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(ROOT/f,root/f)
   (root/'InvoiceTreatmentReviewRuntime.php').write_text('''<?php
require_once __DIR__.'/LegacyInvoiceMutationAuthorization.php';require_once __DIR__.'/SifAuthenticatedActor.php';
final class InvoiceTreatmentReview {static function uuid($u):string{if(!is_string($u)||!preg_match('/^[a-f0-9-]{36}$/D',$u))throw new RuntimeException('UUID',422);return $u;}}
final class InvoiceTreatmentReviewRuntime {
 static function authorize(bool $ajax):array{session_start();LegacyInvoiceMutationAuthorization::assertSameOrigin();if(($_SERVER['HTTP_X_TEST_ACTOR']??'')!=='writer')throw new RuntimeException('Denied',403);return ['fixture-writer',['FACTURACIO']];}
 static function view(string $actor,array $roles,string $uuid):array{if(($_SERVER['HTTP_X_TEST_OBJECT']??'')==='denied')return ['ok'=>false,'_http_status'=>403];return ['ok'=>true,'invoice'=>['uuid_factura'=>$uuid]];}
}
''')
   legacy='''<?php
final class FixtureUser {function replaceRols($r):void{}function getUsuari():string{return 'fixture-writer';}function getRols():array{return ['FACTURACIO'];}function tePermisVisualitzacio($r):bool{return ($_SERVER['HTTP_X_TEST_EDIT']??'')==='1';}}
final class FixtureIntranet {function consultaRolsUsuari():string{return 'FACTURACIO';}function consultaRolsEdiicio($p):string{return 'FACTURACIO';}}
final class LegacyInvoiceReadContext {static function open():array{return [new FixtureUser(),new FixtureIntranet(),__DIR__];}static function persist($u,$i):void{}}
'''
   (root/'LegacyInvoiceReadContext.php').write_text(legacy)
   pin=hashlib.sha1(b'blob '+str(len(legacy.encode())).encode()+b'\0'+legacy.encode()).hexdigest()
   with socket.socket() as s:s.bind(('127.0.0.1',0));port=s.getsockname()[1]
   origin=f'http://127.0.0.1:{port}';base=f'http://127.0.0.1:{sif.server_port}'
   settings={'SIF_ENV':'test','SIF_INTERNAL_API_ALLOW_HTTP':'1','SIF_INTERNAL_API_URL':base+'/api/factures/query.php','SIF_RECTIFICATION_API_URL':base+'/api/factures/rectify.php','SIF_INTERNAL_API_KEY_ID':'fixture','SIF_INTERNAL_API_SECRET':SECRET,'INTRANET_ALLOWED_ORIGINS':origin,'SIF_UC001_APPROVED_READ_CONTEXT_BLOB':pin}
   router=root/'router.php';router.write_text('<?php\n'+'\n'.join('putenv('+json.dumps(k+'='+v)+');' for k,v in settings.items())+'''\n
putenv('SIF_UC074_TREATMENT_UI_ENABLED='.($_SERVER['HTTP_X_TEST_ENABLED']??'1'));
putenv('SIF_UC005_RECTIFICATION_UI_ENABLED=1');
if(($_SERVER['HTTP_X_TEST_PIN']??'')==='bad')putenv('SIF_UC001_APPROVED_READ_CONTEXT_BLOB=bad');
return false;
''')
   server=subprocess.Popen([os.environ.get('PHP_BINARY','php'),'-S',f'127.0.0.1:{port}','-t',str(root),str(router)],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
   try:
    for _ in range(100):
     if server.poll() is not None:raise RuntimeError('PHP server exited')
     try:
      with socket.create_connection(('127.0.0.1',port),timeout=.1):break
     except OSError:time.sleep(.1)
    else:raise RuntimeError('PHP server not ready')
    opener=urllib.request.build_opener(urllib.request.ProxyHandler({}),urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    token={'value':None}
    def request(action,expected=200,extra=None,headers=None,method='POST',raw=None):
     global checks
     data={'action':action,'uuid_factura':U}
     if action in ['approve','preview','confirm']:data['view_token']=token['value']
     data.update(extra or {})
     h={'Content-Type':'application/json','Origin':origin,'X-Requested-With':'XMLHttpRequest','X-Test-Actor':'writer','X-Test-Edit':'1'};h.update(headers or {})
     req=urllib.request.Request(origin+'/ajax/alumnes/sifTractamentFacturaAccio.php',data=raw if raw is not None else json.dumps(data).encode(),headers=h,method=method)
     try:response=opener.open(req,timeout=10)
     except urllib.error.HTTPError as e:response=e
     body=response.read().decode();assert response.status==expected,(response.status,expected,body);assert 'synthetic-workflow-only-secret' not in body;checks+=2
     result=json.loads(body)
     if response.status==200 and 'view_token' in result:token['value']=result['view_token']
     return result
    count=len(calls)
    request('context',405,method='GET');request('context',415,headers={'Content-Type':'text/plain'});request('context',413,raw=b'x'*32769)
    request('context',503,headers={'X-Test-Enabled':'0'});request('context',403,headers={'Origin':'http://other.invalid'})
    request('context',403,headers={'X-Test-Actor':'reader'});request('context',403,headers={'X-Test-Edit':'0'});request('context',503,headers={'X-Test-Pin':'bad'})
    assert len(calls)==count;checks+=1
    context=request('context');csrf=context['csrf'];assert len(csrf)==64;checks+=1
    request('propose',403,extra={'billing':{},'facts':'synthetic facts'},headers={'X-CSRF-Token':'b'*64})
    h={'X-CSRF-Token':csrf}
    before=len(calls);request('status',403,headers={**h,'X-Test-Object':'denied'});assert len(calls)==before;checks+=1
    request('propose',422,extra={'billing':{},'facts':'synthetic facts','amount':'1.00'},headers=h)
    result=request('propose',extra={'billing':{'name':'Corrected'},'facts':'Fets documentats de prova.'},headers=h);assert result['state']=='PROPOSED';checks+=1
    previous_token=token['value'];request('status',headers=h);before=len(calls)
    request('approve',409,extra={'confirmed':True,'view_token':previous_token},headers=h);assert len(calls)==before;checks+=1
    request('approve',422,extra={'confirmed':False},headers=h)
    result=request('approve',extra={'confirmed':True},headers=h);assert result['state']=='APPROVED' and 'correction' not in result and 'proposal_uuid' not in result;checks+=1
    request('confirm',409,extra={'confirmed':True},headers=h)
    result=request('preview',headers=h);assert result['state']=='PREVIEWED';checks+=1
    request('confirm',422,extra={'confirmed':True,'expected_fingerprint':'b'*64},headers=h)
    result=request('confirm',extra={'confirmed':True},headers=h);assert result['state']=='COMMITTED';checks+=1
    before=len(calls);request('confirm',extra={'confirmed':True},headers=h);assert len(calls)==before;checks+=1
    assert sum(p['action']=='confirm' for p in calls)==1;checks+=1
    request('load_approved',403,headers={'X-CSRF-Token':'b'*64})
    result=request('load_approved',headers=h);assert result['state']=='APPROVED' and result['context_kind']=='APPROVED_RECTIFICATION' and 'approval_context_uuid' not in result;checks+=1
    request('load_approved',422,extra={'classification_event_uuid':D},headers=h)
    request('status',headers=h);assert calls[-1]['action']=='approved_rectification_context' and calls[-1]['classification_event_uuid']==D;checks+=1
    print(json.dumps({'suite':'actual PHP workflow route + real HMAC transport','checks':checks,'result':'PASS','signed_requests':len(calls),'fiscal_confirm_gateway_calls':1,'scope':'loopback; fixture session/read authority and SIF responses; no DB, bank, AEAT or fiscal issue'}))
   finally:server.terminate();server.wait(timeout=10)
 finally:sif.shutdown();sif.server_close();thread.join(timeout=5)
if __name__=='__main__':main()
