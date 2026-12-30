'use strict';
// Regress the canonical release assembly without a PHP runtime or a server.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const os=require('node:os');
const path=require('node:path');
const crypto=require('node:crypto');
const {spawnSync}=require('node:child_process');
const root=path.resolve(__dirname,'../..');
const manifest=JSON.parse(fs.readFileSync(path.join(root,'sif/config/course-change-notice-release.json'),'utf8'));
const temp=fs.mkdtempSync(path.join(os.tmpdir(),'uc071-notice-regression-'));
const dest=path.join(temp,'release');
const sha=bytes=>crypto.createHash('sha256').update(bytes).digest('hex');
try {
    const run=spawnSync(process.execPath,[path.join(root,'sif/scripts/build-course-change-notice-release.cjs'),dest],{encoding:'utf8'});
    assert.equal(run.status,0,run.stderr);
    assert.equal(Object.keys(manifest.files).length,18);
    for(const [rel,hash] of Object.entries(manifest.files)) {
        const original=path.join(root,'intranet',rel);
        const installed=path.join(dest,rel);
        assert.equal(sha(fs.readFileSync(original)),hash,rel);
        assert.equal(sha(fs.readFileSync(installed)),hash,rel);
        assert.equal(fs.statSync(installed).mode&0o077,0,rel);
    }
    assert.ok(Object.hasOwn(manifest.files,'app/IntranetCourseChangeWebScope.php'),'UC071 notice SQL guard missing');
    const notice=fs.readFileSync(path.join(dest,'app/IntranetCourseChangeNotice.php'),'utf8');
    assert.match(notice,/require_once __DIR__\.'\/IntranetCourseChangeWebScope\.php'/);
    const runtime=fs.readFileSync(path.join(root,'sif/src/Service/TransitionalCourseChangePaidNoticeRuntime.php'),'utf8');
    assert.match(runtime,/'app\/IntranetCourseChangeWebScope\.php'/);
    assert.match(runtime,/'IntranetCourseChangeWebScope'/);
    const replay=spawnSync(process.execPath,[path.join(root,'sif/scripts/build-course-change-notice-release.cjs'),dest],{encoding:'utf8'});
    assert.notEqual(replay.status,0,'must not overwrite an existing release');
    console.log('PASS 18 canonical private notice files and non-overwrite guard');
} finally {fs.rmSync(temp,{recursive:true,force:true});}
