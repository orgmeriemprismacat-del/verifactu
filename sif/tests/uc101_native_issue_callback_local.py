#!/usr/bin/env python3
"""UC-101: actual SIF invoice and Redsys HTTP entrypoint Host guard.

Uses exact copied PHP sources and a disposable synthetic config/sif.php which
never touches the checkout. No MySQL, tax, bank or external HTTP requests.
Tests that cross-environment Host requests are denied before business config.
"""
import http.client
import os
from pathlib import Path
import shutil
import socket
import subprocess
import tempfile
import time

REPO=Path(__file__).resolve().parents[2]
FILES=(
    'sif/config/load-runtime-secrets.php',
    'sif/src/Http/PayWebRouter.php',
    'sif/src/autoload.php',
    'sif/public/api/factures/issue.php',
    'sif/public/api/redsys/callback.php',
)
HOSTS={'development':'pay-dev.prisma.cat','test':'pay-test.prisma.cat',
    'preproduction':'pay-pre.prisma.cat','production':'pay.prisma.cat'}
PASSED=0

def verify(condition,label):
    global PASSED
    PASSED+=1
    if not condition: raise AssertionError(f'{label}, check {PASSED}')

def free_port():
    with socket.socket() as s:
        s.bind(('127.0.0.1',0))
        return s.getsockname()[1]

def call(port,host,url,body):
    con=http.client.HTTPConnection('127.0.0.1',port,timeout=4)
    try:
        con.request('POST',url,body,{'Host':host,'Content-Type':'application/x-www-form-urlencoded'})
        response=con.getresponse()
        return (response.status,{k.lower():v for k,v in response.getheaders()},
            response.read().decode('utf-8','replace'))
    finally:con.close()

def run():
    with tempfile.TemporaryDirectory(prefix='uc101-native-pay-') as work:
        tmp=Path(work)
        root=tmp/'copy'
        for source in FILES:
            dst=root/source
            dst.parent.mkdir(parents=True,exist_ok=True)
            shutil.copy2(REPO/source,dst)
        public=root/'sif/public'
        private=root/'sif/config/sif.php'
        private.write_text(
            "<?php\nrequire __DIR__ . '/load-runtime-secrets.php';\n"
            "file_put_contents((string)getenv('UC101_SENTINEL'), 'REACHED');\n"
            "throw new RuntimeException('UC101_SYNTHETIC_NO_DATABASE');\n"
        )
        for env,host in HOSTS.items():
            for use_ini in (False,True):
                ini=tmp/f'{env}.ini'
                if use_ini:ini.write_text(f'SIF_ENV="{env}"\n')
                process_env={**os.environ,
                    'SIF_ENV':'' if use_ini else env,
                    'SIF_RUNTIME_SECRETS_FILE':str(ini if use_ini else tmp/'absent.ini'),
                    'UC101_SENTINEL':str(tmp/'synthetic_business_marker')}
                marker=tmp/'synthetic_business_marker'
                port=free_port()
                server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}',
                    '-t',str(public)],env=process_env,
                    stdout=subprocess.PIPE,stderr=subprocess.PIPE)
                try:
                    for attempt in range(50):
                        try:call(port,host,'/missing','');break
                        except OSError:time.sleep(.06)
                    else: raise RuntimeError('PHP loopback did not start')
                    for url,body in (
                        ('/api/factures/issue.php','synthetic=1'),
                        ('/api/redsys/callback.php',
                          'Ds_SignatureVersion=HMAC_SHA256_V1&'
                          'Ds_MerchantParameters=synthetic&Ds_Signature=synthetic'),
                    ):
                        for wrong in ((
                            'pay-dev.prisma.cat' if env=='production' else 'pay.prisma.cat'),
                            host+':443',host+'.evil.invalid'):
                            marker.unlink(missing_ok=True)
                            status,headers,response=call(port,wrong,url,body)
                            verify(status==421,'exact native PHP wrong Host returns 421')
                            verify(not marker.exists(),'business config never reached')
                            verify('set-cookie' not in headers and 'location' not in headers,
                                'no session cookie or cross-host redirect')
                            verify('SIF_' not in response and 'synthetic' not in response,
                                'no sensitive config or payload reflection')
                        marker.unlink(missing_ok=True)
                        status,headers,response=call(port,host.upper(),url,body)
                        # Synthetic config deliberately raises after a successful
                        # Host guard. This is NOT authorization of a transaction.
                        verify(status==500,'correct Host reaches deliberately disabled config')
                        verify(marker.read_text()=='REACHED',
                            'positive sentinel proves the real endpoint reached config')
                finally:
                    server.terminate()
                    try:server.communicate(timeout=3)
                    except subprocess.TimeoutExpired:
                        server.kill();server.communicate()
        print(f'UC-101 exact native PAY endpoints: {PASSED} PASS, 0 FAIL '
              '(PHP HTTP loopback, synthetic DB-disabled config)')

if __name__=='__main__':run()
