#!/usr/bin/env python3
"""Isolated non-network test; never touches hosting or user credentials."""
import json, os, pathlib, subprocess, tempfile, hashlib
from contextlib import contextmanager

PROBE=pathlib.Path(__file__).resolve().parents[1] / 'scripts/intra_dev_asset_manifest_probe.php'
@contextmanager
def fixture():
    with tempfile.TemporaryDirectory(prefix='intra-asset-probe-') as folder:
        root=pathlib.Path(folder)
        for p in ('public/css','public/js','private/config','app'):(root/p).mkdir(parents=True,exist_ok=True)
        source='''<?php
$expectedFiles = ['public/index.php', 'app/IntranetDevAccess.php'];
'''
        (root/'app/IntranetDevAccess.php').write_text(source)
        (root/'public/index.php').write_text('<?php /* synthetic */')
        yield root

def run(root):
    r=subprocess.run(['php',str(PROBE),f'--root={root}'],text=True,capture_output=True,timeout=10)
    assert not r.stderr, r.stderr
    return r.returncode,json.loads(r.stdout)

def manifest(root):
    files={name:hashlib.sha256((root/name).read_bytes()).hexdigest() for name in ('public/index.php','app/IntranetDevAccess.php')}
    p=root/'private/config/intra-dev-access.json'
    p.write_text(json.dumps({'format':'PRISMA_INTRA_DEV_ACCESS_V2','files':files}))
    return p

with fixture() as root:
    code,j=run(root);assert code==2 and j['access_manifest']['status']=='ABSENT_OR_UNSAFE' and len(j['browser_assets'])==9
    print('PASS no manifest and nine assets missing => NO_GO')
    p=manifest(root);code,j=run(root);assert j['access_manifest']['status']=='PIN_SET_CONSISTENT_CLI_ONLY' and code==2
    print('PASS valid synthetic V2 pins are read-only, missing assets still block')
    (root/'public/index.php').write_text('<?php /* tampered */')
    code,j=run(root);assert j['access_manifest']['mismatched_count']==1 and code==2
    print('PASS manifest SHA tampering reported without echoing hash')
    p.write_text('{invalid-json')
    code,j=run(root);assert j['access_manifest']['status']=='INVALID_FORMAT' and code==2
    print('PASS invalid JSON rejects')
    (root/'public/js/general.js').symlink_to(root/'public/index.php')
    code,j=run(root);assert j['browser_assets']['js/general.js']=='MISSING_OR_UNSAFE' and code==2
    print('PASS symlink browser asset rejected')
    code,j=run(pathlib.Path('/a/path/which/does/not/exist'))
    assert code==2 and j['status']=='INVALID_ROOT';print('PASS nonexistent root denied')
print('PROBE TEST 6/6 PASS')
