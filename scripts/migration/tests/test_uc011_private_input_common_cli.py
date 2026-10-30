#!/usr/bin/env python3
"""UC-011: direct import/preview reject source aliases before any DB access.

Pure synthetic files. Copies the real PHP entrypoints, autoload, path guard and
SifException into a disposable checkout; no database services are present.
"""
from __future__ import annotations

import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import unittest

REPO = Path(__file__).resolve().parents[3]
ACK = '--confirm=IMPORT_HISTORICAL_ONLY_TO_SIF_DEV'


class UC011PrivateSourceEntrypointTest(unittest.TestCase):
    def setUp(self) -> None:
        self.php = shutil.which('php')
        if not self.php:
            self.skipTest('PHP unavailable')
        self.work = tempfile.TemporaryDirectory(prefix='uc011_private_cli_')
        self.addCleanup(self.work.cleanup)
        root = Path(self.work.name)
        self.checkout = root / 'checkout'
        self.external = root / 'external'
        self.external.mkdir()
        for path in ('sif/scripts','sif/src/Service','sif/src/Exception','sif/config','sif/public'):
            (self.checkout / path).mkdir(parents=True,exist_ok=True)
        for path in (
            'sif/scripts/process-historical-invoice-migration.php',
            'sif/scripts/preview-historical-invoice-migration.php',
            'sif/src/autoload.php',
            'sif/src/Service/HistoricalInvoicePrivateInputGuard.php',
            'sif/src/Exception/SifException.php',
        ):
            shutil.copyfile(REPO / path, self.checkout / path)
        (self.checkout / 'sif/config/sif.php').write_text(
            "<?php return ['env'=>'development','db'=>['dsn'=>'mysql:host=localhost;dbname=sif_dev']];\n",
            encoding='utf-8')
        self.valid = self.external / 'payload.json'
        self.valid.write_text('{"synthetic":true}',encoding='utf-8')
        self.private_dir = self.external / 'nested'
        self.private_dir.mkdir()
        (self.private_dir / 'payload.json').write_text('{"synthetic":true}',encoding='utf-8')
        self.link = self.external / 'alias-dir'
        self.link.symlink_to(self.private_dir,target_is_directory=True)
        self.check_path = self.checkout / 'payload.json'
        self.check_path.write_text('{"bad":true}', encoding='utf-8')

    def call(self, name: str, source: str) -> tuple[int, dict, str]:
        script = self.checkout / ('sif/scripts/' + name + '-historical-invoice-migration.php')
        args = [self.php,str(script),'--payload-file='+source]
        if name == 'process':
            args.append(ACK)
        response = subprocess.run(args,stdout=subprocess.PIPE,stderr=subprocess.PIPE,
                                  text=True,timeout=10,env=os.environ.copy())
        return response.returncode,json.loads(response.stdout),response.stderr

    def rejected(self,name: str,source: str) -> None:
        rc,payload,stderr = self.call(name,source)
        self.assertNotEqual(rc,0)
        self.assertEqual(payload['error_code'],
                         'UC011_IMPORT_REJECTED' if name=='process' else 'HISTORICAL_PREVIEW_REJECTED')
        if name=='process':
            self.assertEqual(payload['status_code'],422)
        for leak in ('PDOException','SQLSTATE','private/payload','synthetic', 'bad'):
            self.assertNotIn(leak, json.dumps(payload)+stderr)

    def test_preview_parent_alias(self):
        self.rejected('preview',str(self.link / 'payload.json'))

    def test_direct_import_parent_alias(self):
        self.rejected('process',str(self.link / 'payload.json'))

    def test_direct_import_checkout_source(self):
        self.rejected('process',str(self.check_path))

    def test_preview_checkout_source(self):
        self.rejected('preview',str(self.check_path))

    def test_direct_import_dotdot_source(self):
        self.rejected('process',str(self.external / 'nested/../payload.json'))

    def test_direct_import_dot_component(self):
        self.rejected('process',str(self.external) + '/./payload.json')

    def test_direct_import_leaf_symlink(self):
        link=self.external/'leaf-link.json'
        link.symlink_to(self.valid)
        self.rejected('process',str(link))

    def test_direct_import_relative_path(self):
        self.rejected('process','relative/private.json')

    def test_direct_import_oversized_source(self):
        file=self.external/'large.json'
        with file.open('wb') as stream:
            stream.truncate(8*1024*1024+1)
        self.rejected('process',str(file))

    def test_direct_import_valid_file_reaches_later_service_without_db(self):
        # Our disposable fixture intentionally omits ConnectionFactory; a
        # valid path reaches it and fails as 503, never writes a real DB.
        rc,payload,_=self.call('process',str(self.valid))
        self.assertNotEqual(rc,0)
        self.assertEqual(payload['status_code'],503)
        self.assertFalse(payload['production_authorized'])


if __name__=='__main__':
    unittest.main()
