#!/usr/bin/env python3
"""UC-101: CLI preflight handles bad private secrets without stack traces.
Runs in a disposable copy of just the read-only code, no MySQL/HTTP.
"""
from pathlib import Path
import tempfile, shutil, subprocess, os, json
ROOT=Path(__file__).resolve().parents[1]
PASSED=0

def check(ok,desc):
    global PASSED
    PASSED+=1
    if not ok:
        raise AssertionError(f'{desc} failed at assertion {PASSED}')

def run():
    with tempfile.TemporaryDirectory(prefix='uc101-preflight-') as temp:
        tmp=Path(temp)
        root=tmp/'app'/'sif'
        for name in ['config/load-runtime-secrets.php','scripts/preflight-pay-domain.php',
                     'config/pay-web-routes.php','src/autoload.php','src/Http/PayWebRouter.php',
                     'src/Service/PayReleaseIntegrity.php']:
            destination=root/name;destination.parent.mkdir(parents=True,exist_ok=True)
            shutil.copyfile(ROOT/name,destination)
        pub=root/'public';pub.mkdir()
        priv=root/'private'/'config';priv.mkdir(parents=True)
        sample='SIF_ENV="development"\nSIF_REDSYS_EXPECTED_PAY_HOST="pay-dev.prisma.cat"\nSIF_REDSYS_RETURN_BASE_URL="https://pay-dev.prisma.cat"\nSIF_REDSYS_CALLBACK_URL="https://pay-dev.prisma.cat/api/redsys/callback.php"\nSIF_UC101_MARKER="SENTINEL_DO_NOT_EXPOSE"\n'
        good=priv/'config.ini';good.write_text(sample)
        public=pub/'leak.ini';public.write_text(sample)
        link=priv/'link.ini';link.symlink_to(public)
        bad=priv/'bad.ini';bad.write_text('"garbage text without equals"\n')
        missing=priv/'absent.ini'
        def invoke(file):
            env=dict(os.environ,SIF_ENV='',SIF_RUNTIME_SECRETS_FILE=str(file),SIF_PAY_WEB_ROOT='')
            x=subprocess.run(['php',str(root/'scripts/preflight-pay-domain.php')],env=env,capture_output=True,text=True)
            check(not x.stderr,'No PHP stack traces/warnings')
            check(x.returncode==1,'preflight returns nonzero, no GO')
            try: data=json.loads(x.stdout)
            except Exception as e:raise AssertionError(f'Not JSON! {x.stdout[:250]}: {e}')
            check(data.get('ok') is False,'never GO')
            check(data.get('production_authorized') is False,'never production GO')
            check('SENTINEL_DO_NOT_EXPOSE' not in x.stdout,'never prints secret value')
            check(str(tmp) not in x.stdout,'never prints private paths')
            return data
        for case,path,error in [
            ('correct',good,None),('missing',missing,None),
            ('public',public,'SIF_RUNTIME_SECRETS_LOCATION_UNSAFE'),
            ('symlink-public',link,'SIF_RUNTIME_SECRETS_LOCATION_UNSAFE'),
            ('invalid-ini',bad,'SIF_RUNTIME_SECRETS_INVALID'),
        ]:
            result=invoke(path)
            check(result.get('configuration_error_code')==error,case+' error classification')
            if error:
                check(result.get('checks',{}).get('runtime_secrets_loadable') is False,case+' load fails')
            if case=='correct':
                check(result.get('checks',{}).get('pay_host_matches_environment') is True,case+' host valid')
                check(result.get('checks',{}).get('redsys_callback_origin_matches_environment') is True,case+' callback valid')
        # Presence of both documented candidates with no explicit override is an error.
        (tmp/'app/private/config').mkdir(parents=True)
        (tmp/'app/private/config/runtime-secrets.ini').write_text(sample)
        (priv/'runtime-secrets.ini').write_text(sample)
        z=subprocess.run(['php',str(root/'scripts/preflight-pay-domain.php')],capture_output=True,text=True,
              env={**os.environ, 'SIF_RUNTIME_SECRETS_FILE':'', 'SIF_ENV':'development'})
        check(z.returncode==1,'ambiguous locations blocked')
        check(z.stderr=='','ambiguous path not logged as PHP warning')
        check(json.loads(z.stdout).get('configuration_error_code')=='SIF_RUNTIME_SECRETS_AMBIGUOUS', 'ambiguous safe code')
    print(f'UC-101 preflight configuration safety: {PASSED} PASS, 0 FAIL (local CLI, no DB/HTTP)')
if __name__=='__main__':run()
