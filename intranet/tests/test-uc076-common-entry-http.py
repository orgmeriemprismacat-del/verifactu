#!/usr/bin/env python3
"""Actual PHP pages/adapters, file session, origin/CSRF/roles; synthetic auth and SIF view. No DB/fiscal writes."""
import http.cookiejar
import json
import os
from pathlib import Path
import re
import shutil
import socket
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
COMMON = Path(os.environ.get('UC076_COMMON_ROOT', str(ROOT)))
UUID = '11111111-1111-4111-8111-111111111111'
OTHER = '22222222-2222-4222-8222-222222222222'

def main():
    checks = 0
    def check(ok, label):
        nonlocal checks
        assert ok, label
        checks += 1
        print('[PASS] ' + label)
    with tempfile.TemporaryDirectory(prefix='uc076-common-http-') as directory:
        fixture = Path(directory)
        files = ['Uc076SubsanationConfig.php', 'Uc076SubsanationAccess.php', 'Uc076SubsanationWorkflow.php',
            'Uc076SubsanationSessionTransport.php', 'Uc076InvoiceSelection.php', 'IntranetMutationCsrf.php',
            'LegacyInvoiceMutationAuthorization.php', 'SifAuthenticatedActor.php', 'uc076-registre-subsanacio.php',
            'ajax/alumnes/uc076-invoice-selection.php', 'ajax/alumnes/uc076-registre-subsanacio.php',
            'js/uc076-invoice-selection.js', 'js/uc076-registre-subsanacio.js', 'css/uc076-registre-subsanacio.css']
        for name in files:
            target = fixture / name
            target.parent.mkdir(parents=True, exist_ok=True)
            browser_asset = name.startswith(('js/', 'css/'))
            source_file = ROOT / ('public/' + name if browser_asset else name)
            shutil.copy2(source_file, target)
            if browser_asset:
                canonical = fixture / 'public' / name
                canonical.parent.mkdir(parents=True, exist_ok=True)
                shutil.copy2(source_file, canonical)
        for name in ['factura-tractament.php', 'js/invoice-treatment-review.js', 'js/invoice-treatment-workflow.js', 'css/invoice-treatment-review.css']:
            target = fixture / name
            target.parent.mkdir(parents=True, exist_ok=True)
            browser_asset = name.startswith(('js/', 'css/'))
            source_file = COMMON / ('public/' + name if browser_asset else name)
            shutil.copy2(source_file, target)
            if browser_asset:
                canonical = fixture / 'public' / name
                canonical.parent.mkdir(parents=True, exist_ok=True)
                shutil.copy2(source_file, canonical)
        (fixture / 'sessions').mkdir()
        (fixture / 'LegacyInvoiceReadAuthorization.php').write_text('''<?php
final class LegacyInvoiceReadAuthorization { static function assertCanView($user,$page):void {
 if ($page!=='/alumnes/factura/') throw new RuntimeException('read denied',403);
} }
''')
        (fixture / 'LegacyInvoiceReadContext.php').write_text('''<?php
final class SelectionFixtureUser {
 function getUsuari():string { return 'fixture-'.($_SERVER['HTTP_X_TEST_ACTOR']??'approver'); }
 function getRols():array { return match($_SERVER['HTTP_X_TEST_ACTOR']??'approver') {
  'reader'=>['READER'],'executor'=>['EXECUTOR'],default=>['APPROVER','EXECUTOR']}; }
 function tePermisVisualitzacio($roles):bool { return $roles==='EDIT' && ($_SERVER['HTTP_X_TEST_ACTOR']??'')!=='noedit'; }
}
final class SelectionFixtureMenu { function consultaRolsEdiicio($page):string { return $page==='/alumnes/factura/'?'EDIT':''; } }
final class LegacyInvoiceReadContext {
 static function open($page):array { if(session_status()!==PHP_SESSION_ACTIVE)session_start();
  $user=new SelectionFixtureUser(); $_SESSION['usuari']=$user->getUsuari(); return [$user,new SelectionFixtureMenu()]; }
 static function persist($u,$i):void {}
}
''')
        (fixture / 'InvoiceTreatmentReviewRuntime.php').write_text('''<?php
require_once __DIR__.'/LegacyInvoiceReadContext.php';
final class InvoiceTreatmentReviewRuntime {
 static function authorize($ajax):array {[$u]=LegacyInvoiceReadContext::open('/alumnes/factura/');return [$u->getUsuari(),$u->getRols()];}
 static function error($e):array {return [in_array($e->getCode(),[401,403,405,422,503])?$e->getCode():503,['ok'=>false,'error'=>'Fixture gate']];}
}
''')
        (fixture / 'SifInternalApiClient.php').write_text('''<?php
final class SifInternalApiClient {
 function viewInvoice($id,$roles,$uuid):array {
  file_put_contents(__DIR__.'/views.log',json_encode([$id,$roles,$uuid])."\\n",FILE_APPEND);
  if(($_SERVER['HTTP_X_TEST_VIEW']??'')==='denied')return ['ok'=>false,'_http_status'=>403];
  return ['ok'=>true,'_http_status'=>200,'invoice'=>['uuid_factura'=>(($_SERVER['HTTP_X_TEST_VIEW']??'')==='mismatch'?'foreign':$uuid),'num_visible'=>'TEST/76 <script>']];
 }
 function manageFiscalRecordCorrection($id,$roles,$body):array {
  file_put_contents(__DIR__.'/fiscal-call.log','UNEXPECTED',FILE_APPEND);throw new RuntimeException('NO FISCAL WRITE EXPECTED',503);
 }
}
''')
        (fixture / 'router.php').write_text('''<?php
putenv('SIF_UC076_INTRANET_ENABLED='.(($_SERVER['HTTP_X_TEST_UC076']??'')==='off'?'0':'1'));
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($path==='/fixture/pending') {session_start();$_SESSION['_uc076_subsanation']=['actor_id'=>'fixture-approver','uuid_factura'=>'11111111-1111-4111-8111-111111111111','state'=>'EXECUTION_UNKNOWN'];echo 'ok';return;}
if($path==='/fixture/common-pending') {session_start();$_SESSION['invoice_treatment_workflow']['fixture-approver']['11111111-1111-4111-8111-111111111111']=['phase'=>'UNKNOWN'];echo 'ok';return;}
if(is_file(__DIR__.$path)){require __DIR__.$path;return;}
http_response_code(404);
''')
        sock = socket.socket(); sock.bind(('127.0.0.1', 0)); port = sock.getsockname()[1]; sock.close()
        origin = f'http://127.0.0.1:{port}'
        env = dict(os.environ, SIF_UC076_APPROVAL_ROLES='APPROVER', SIF_UC076_EXECUTION_ROLES='EXECUTOR',
            SIF_UC076_SUBSANACIO_REASON_CODES='SYNTHETIC_TEST', INTRANET_ALLOWED_ORIGINS=origin)
        log = open(fixture / 'server.log', 'w')
        server = subprocess.Popen([os.environ.get('PHP_BINARY', 'php'), '-d', f'session.save_path={fixture / "sessions"}',
            '-S', f'127.0.0.1:{port}', str(fixture / 'router.php')], cwd=fixture, env=env, stdout=log, stderr=log)
        def browser():
            return urllib.request.build_opener(urllib.request.ProxyHandler({}), urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        client = browser()
        def request(path, method='GET', data=None, headers=None, opener=None):
            req = urllib.request.Request(origin+path, data=data, method=method, headers=headers or {})
            try:
                with (opener or client).open(req, timeout=5) as response: return response.status, dict(response.headers), response.read().decode()
            except urllib.error.HTTPError as error: return error.code, dict(error.headers), error.read().decode()
        def token(html, name):
            result = re.search(name+r'="([a-f0-9]{64})"', html)
            assert result, name
            return result.group(1)
        try:
            for _ in range(100):
                try: status, headers, page = request('/factura-tractament.php'); break
                except (OSError, urllib.error.URLError): time.sleep(.02)
            else: raise RuntimeError('Fixture server unavailable')
            entry_token = token(page, 'data-uc076-entry-csrf')
            check(status==200 and 'uc076-invoice-selection.js' in page and "form-action 'self'" in headers.get('Content-Security-Policy',''), 'actual common page exposes protected entry and permits same-origin navigation POST')
            status, _, off = request('/factura-tractament.php', headers={'X-Test-Uc076':'off'})
            check(status==200 and 'uc076-invoice-selection.js' not in off, 'OFF keeps common read/UC005 independent')
            base_headers={'Content-Type':'application/json','Origin':origin,'X-Requested-With':'XMLHttpRequest','X-CSRF-Token':entry_token}
            target='/ajax/alumnes/uc076-invoice-selection.php';body=json.dumps({'uuid_factura':UUID}).encode()
            check(request(target)[0]==405, 'selection route rejects GET')
            bad=dict(base_headers);bad['Origin']='https://foreign.test'
            check(request(target,'POST',body,bad)[0]==403, 'foreign origin rejected before selection')
            bad=dict(base_headers);bad['X-CSRF-Token']='0'*64
            check(request(target,'POST',body,bad)[0]==403, 'forged entry CSRF rejected')
            bad=dict(base_headers);bad['X-Test-Actor']='reader'
            check(request(target,'POST',body,bad)[0]==403, 'invoice reader has no fiscal approval scope')
            bad=dict(base_headers);bad['X-Test-Actor']='executor'
            check(request(target,'POST',body,bad)[0]==403, 'execution-only role cannot initiate proposal selection')
            bad=dict(base_headers);bad['X-Test-Actor']='noedit'
            check(request(target,'POST',body,bad)[0]==403, 'menu edit permission rechecked by actual helper')
            check(request(target,'POST',json.dumps({'uuid_factura':UUID,'aeat':{}}).encode(),base_headers)[0]==422, 'extra fiscal fields rejected at HTTP boundary')
            bad=dict(base_headers);bad['X-Test-View']='mismatch'
            check(request(target,'POST',body,bad)[0]==503, 'mismatched authoritative invoice rejected')
            status, headers, response=request(target,'POST',body,base_headers); selected=json.loads(response)
            check(status==200 and selected['uuid_factura']==UUID and re.fullmatch('[a-f0-9]{32}',selected['selection_id']) and 'no-store' in headers.get('Cache-Control',''), 'successful selection is session-bound and no-store')
            post=urllib.parse.urlencode({'selection_id':selected['selection_id'],'entry_csrf':entry_token}).encode()
            status, _, page=request('/uc076-registre-subsanacio.php','POST',post,{'Content-Type':'application/x-www-form-urlencoded'})
            check(status==200 and f'data-selected-uuid="{UUID}"' in page and 'TEST/76 &lt;script&gt;' in page and ' readonly' in page, 'actual navigation POST prefills verified invoice with escaped display text')
            modes = re.search(r'<select name="subsanation_kind" required>(.*?)</select>', page, re.S)
            check(modes is not None and re.findall(r'<option value="([A-Z_]+)"', modes.group(1)) ==
                  ['SUBSANACION', 'SIN_REGISTRO_PREVIO', 'SUBSANACION_RECHAZADA'] and
                  'Rebuig confirmat sense registre admès a l’AEAT' in modes.group(1) and
                  'Correcció abans de cap intent' not in page,
                  'new proposals offer evidence-backed modes without pre-delivery correction or the historical rejection alias')
            mutation_token=token(page,'data-csrf')
            check(request('/uc076-registre-subsanacio.php?uuid_factura='+UUID)[0]==422, 'invoice identity remains forbidden in navigation query')
            badpost=urllib.parse.urlencode({'selection_id':selected['selection_id'],'entry_csrf':'0'*64}).encode()
            check(request('/uc076-registre-subsanacio.php','POST',badpost,{'Content-Type':'application/x-www-form-urlencoded'})[0]==403, 'navigation POST validates purpose CSRF')
            badpost=urllib.parse.urlencode({'selection_id':'0'*32,'entry_csrf':entry_token}).encode()
            check(request('/uc076-registre-subsanacio.php','POST',badpost,{'Content-Type':'application/x-www-form-urlencoded'})[0]==403, 'unissued context cannot render a selected invoice')
            other=browser();_,_,otherpage=request('/factura-tractament.php',opener=other);other_token=token(otherpage,'data-uc076-entry-csrf')
            cross=urllib.parse.urlencode({'selection_id':selected['selection_id'],'entry_csrf':other_token}).encode()
            check(request('/uc076-registre-subsanacio.php','POST',cross,{'Content-Type':'application/x-www-form-urlencoded'},opener=other)[0]==403, 'opaque context cannot cross PHP sessions')
            payload={'action':'prepare','uuid_factura':OTHER,'selection_id':selected['selection_id'],'reason':'SYNTHETIC_TEST','subsanation_kind':'SIN_REGISTRO_PREVIO','legal_basis':'Synthetic legal basis','business_facts':'Synthetic business facts'}
            h=dict(base_headers);h['X-CSRF-Token']=mutation_token
            check(request('/ajax/alumnes/uc076-registre-subsanacio.php','POST',json.dumps(payload).encode(),h)[0]==409, 'actual prepare adapter rejects switching selected invoice')
            request('/fixture/common-pending')
            check(request(target,'POST',body,base_headers)[0]==409, 'direct HTTP selection cannot bypass common-screen uncertain execution')
            request('/fixture/pending')
            check(request(target,'POST',json.dumps({'uuid_factura':OTHER}).encode(),base_headers)[0]==409, 'uncertain existing operation blocks different invoice handoff')
            check(not (fixture/'fiscal-call.log').exists(), 'entire entry/render/refusal path performs no fiscal mutation call')
            print(f'UC076 common entry HTTP: {checks} PASS / 0 FAIL; real loopback PHP/session/CSRF, auth and SIF doubles, no DB')
        finally:
            server.terminate()
            try: server.wait(timeout=5)
            except subprocess.TimeoutExpired: server.kill(); server.wait()
            log.close()

if __name__=='__main__': main()
