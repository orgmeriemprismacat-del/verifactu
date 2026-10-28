'use strict';
// Node-only, no database, network or hosting. Tests reproducible artifacts.
const fs=require('node:fs'),os=require('node:os'),path=require('node:path');
const assert=require('node:assert/strict');
const {archiveDirectory,verifyArchive}=require('../scripts/reproducible-ftp-zip.cjs');
const root=fs.mkdtempSync(path.join(os.tmpdir(),'ftp-zip-check-')),dir=path.join(root,'web-dev');
try {
  fs.mkdirSync(path.join(dir,'htdocs','private'),{recursive:true});
  fs.writeFileSync(path.join(dir,'htdocs','public.php'),'<?php echo "é";');
  fs.writeFileSync(path.join(dir,'htdocs','private','.htaccess'),'Require all denied\n');
  const a=archiveDirectory(dir,path.join(root,'one.zip'));
  const b=archiveDirectory(dir,path.join(root,'two.zip'));
  assert.equal(a.sha256,b.sha256);
  assert.equal(verifyArchive(dir,a.archive).files,2);
  fs.writeFileSync(path.join(dir,'htdocs','public.php'),'changed');
  assert.throws(()=>verifyArchive(dir,a.archive),/ZIP_CONTENT_MISMATCH/);
  console.log(JSON.stringify({ok:true,scope:'SYNTHETIC_ZIP_ONLY',sha256:a.sha256}));
} finally {
  fs.rmSync(root,{recursive:true,force:true});
}
