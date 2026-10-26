#!/usr/bin/env node
'use strict';
// Real Node builders + current canonical configs in an isolated synthetic tree.
// PHP inspectors/routes are explicit process doubles. No PHP application,
// Apache, MySQL, bank, SMTP or hosting acceptance is claimed by this suite.
const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {spawnSync, execFileSync} = require('node:child_process');
const root = path.resolve(__dirname, '../..');
const sha256 = bytes => crypto.createHash('sha256').update(bytes).digest('hex');
const read = p => fs.readFileSync(path.join(root, p));
const manifest = JSON.parse(read('sif/config/pay-domain-deployment.json'));
const dependencies = JSON.parse(read('sif/config/pay-web-dependencies.json'));
const results = [];
function check(name, test) {
    try { test(); results.push({name, passed:true}); }
    catch (error) { results.push({name, passed:false, error:error.message.slice(0,2000)}); }
}
function fixture(test) {
    const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'prisma-ftp-preparation-'));
    const source = path.join(temp, 'source');
    const output = path.join(temp, 'output');
    const put = (p, contents) => {
        const full = path.join(source, p);
        fs.mkdirSync(path.dirname(full), {recursive:true});
        fs.writeFileSync(full, contents);
    };
    const get = p => fs.readFileSync(path.join(source, p), 'utf8');
    const json = p => JSON.parse(get(p));
    const change = (p, update) => { const value=json(p); update(value); put(p, JSON.stringify(value)); };
    try {
        for (const p of manifest.sifFiles) put('sif/'+p, '// synthetic fixture, never PHP-executed\n');
        for (const p of new Set([...manifest.webFiles,...manifest.webRuntimeFiles,...dependencies])) {
            put('web/'+p, '// synthetic fixture, never PHP-executed\n');
        }
        put('web/pagina_descompte_grup.php', '<?php // source-present, excluded\n');
        for (const p of [
            'sif/scripts/build-web-pay-ftp.cjs', 'sif/scripts/build-pay-dev-overlay.cjs',
            'sif/config/pay-domain-deployment.json','sif/config/pay-web-dependencies.json',
            'web/tools/prepare-full-web-staging-audit.cjs','web/.htaccess',
            'web/config/full-web-route-dispositions.json','web/config/full-web-remaining-route-blockers.json',
            'documentacio/07-operacio-i-desplegaments/RELEASE-WEB-PAY-DEV-2026-10-12.md',
            'documentacio/07-operacio-i-desplegaments/PAQUET-FTP-WEB-PAY-2026-10-12.md',
            'documentacio/07-operacio-i-desplegaments/WEB-FTP-DB-BROWSER-ACCEPTANCE-2026-10-12.md'
        ]) put(p, read(p));
        put('sif/config/environments/development.runtime-secrets.example.ini', '; synthetic template\n');
        put('web/inc/development-php-process.environment.example.txt', '# synthetic template\n');
        // Deliberately stale: current dependencies.json must never copy this.
        put('sif/config/web-pay-dependency-inventory.json', JSON.stringify({baseline:'old',files:[{target:'obsolete.php'}]}));
        const phpDouble = path.join(temp, 'php-process-double');
        fs.writeFileSync(phpDouble, '#!'+process.execPath+'\n'+
            "const value=process.argv[2]==='-r'?{pages:[],post:[],callbacks:[],returns:[],ajax:[],scripts:[]}:{code_dependencies_complete:true};\n"+
            "process.stdout.write(JSON.stringify(value));\n");
        fs.chmodSync(phpDouble, 0o755);
        const env = {...process.env, PHP_BINARY:phpDouble, GIT_CEILING_DIRECTORIES:temp,
            GIT_CONFIG_NOSYSTEM:'1', GIT_CONFIG_GLOBAL:os.devNull};
        const run = (full=false, extra=[]) => spawnSync(process.execPath,
            [path.join(source, full?'sif/scripts/build-web-pay-ftp.cjs':'web/tools/prepare-full-web-staging-audit.cjs'),
                ...(full?[output]:[]), ...extra], {encoding:'utf8', env, timeout:20000});
        const commit = () => {
            const git = args => execFileSync('git', args, {cwd:source,env,encoding:'utf8'}).trim();
            git(['init','-q']); git(['add','.']);
            git(['-c','user.name=Fixture','-c','user.email=fixture@example.invalid','commit','-qm','synthetic sources']);
            return git(['rev-parse','HEAD']);
        };
        test({source,output,put,get,json,change,run,commit,
            report:r=>JSON.parse(r.stdout),
            outputJson:p=>JSON.parse(fs.readFileSync(path.join(output,p),'utf8'))});
    } finally { fs.rmSync(temp,{recursive:true,force:true}); }
}
const reject = (ctx, full=false, args=[]) => {
    const result=ctx.run(full,args);
    assert.notEqual(result.status,0, 'unsafe input accepted');
    if (full) assert.equal(fs.existsSync(ctx.output),false,'must fail before creating output');
    return result;
};
check('current inventory distinguishes missing code, excluded source and staged pages',()=>fixture(ctx=>{
    const r=ctx.run(); assert.equal(r.status,0,r.stderr || JSON.stringify(ctx.report(r).problems));
    const report=ctx.report(r);
    assert.equal(report.candidates,24); assert.equal(report.unimplementedTransactional,4);
    assert.equal(report.sourcePresentNotPackaged,1); assert.equal(report.trackedRouteDecisions,29);
    assert.deepEqual(report.excludedEntrypoints,['pagina_descompte_grup.php']);
    assert.equal(report.fullWebCodeComplete,false); assert.equal(report.readyToActivate,false);
}));
check('original 24/5 stale inventory is rejected before output',()=>fixture(ctx=>{
    ctx.change('web/config/full-web-route-dispositions.json',d=>{
        d.routes.find(r=>r.file==='pagina_descompte_grup.php').status='PENDING_IMPLEMENTATION_AND_E2E';
    });
    reject(ctx,true);
}));
check('unknown status cannot silently remove a route from counts',()=>fixture(ctx=>{
    ctx.change('web/config/full-web-route-dispositions.json',d=>{d.routes[0].status='READY';});
    reject(ctx,true);
}));
check('source-present route cannot be silently added to release',()=>fixture(ctx=>{
    ctx.change('sif/config/pay-domain-deployment.json',d=>d.webFiles.push('pagina_descompte_grup.php'));
    reject(ctx,true);
}));
check('source-present route cannot disappear unnoticed',()=>fixture(ctx=>{
    fs.unlinkSync(path.join(ctx.source,'web/pagina_descompte_grup.php')); reject(ctx,true);
}));
check('all four absent transactional handlers stay rejected if restored',()=>fixture(ctx=>{
    for(const p of ['pagina_confirmacio_inscripcio.php','pagina_pagament.php','pagina_efectuar_pagament.php','pagina_descompte_amic.php']) {
        ctx.put('web/'+p,'<?php // forbidden fixture\n'); reject(ctx);
        fs.unlinkSync(path.join(ctx.source,'web',p));
    }
}));
check('missing canonical dependency and duplicate manifest entry remain errors',()=>fixture(ctx=>{
    fs.unlinkSync(path.join(ctx.source,'web',manifest.webRuntimeFiles[0])); reject(ctx);
    ctx.put('web/'+manifest.webRuntimeFiles[0],'// synthetic\n');
    ctx.change('sif/config/pay-domain-deployment.json',d=>d.webFiles.push(d.webFiles[0])); reject(ctx);
}));
check('legacy 404 and current separate GRUP boundary are both preserved',()=>fixture(ctx=>{
    const original=ctx.get('web/.htaccess');
    ctx.put('web/.htaccess',original.replace(/^RewriteRule \^\(\?:pagina_confirmacio_inscripcio.*$/m,'')); reject(ctx);
    ctx.put('web/.htaccess',original.replace(/^RewriteCond %\{THE_REQUEST\} .*pagina_descompte_grup.*\nRewriteRule .*\n/m,'')); reject(ctx);
    ctx.put('web/.htaccess',original.replace(/^RewriteRule \^\(\?:confirmacio_antic.*$/m,'')); reject(ctx);
}));
check('current manifest bytes produce current transfer inventory and hashes',()=>fixture(ctx=>{
    const expected=ctx.commit();
    const r=ctx.run(true,['--expect-source-commit='+expected]); assert.equal(r.status,0,r.stderr);
    const transfer=ctx.outputJson('manifest.json'), deps=ctx.outputJson('inventory/dependencies.json');
    assert.equal(deps.sourceCommit,expected); assert.equal(deps.sourceWorkingTreeModified,false);
    assert.deepEqual(deps.files,transfer.files); assert.equal(deps.codeDependenciesComplete,true);
    assert.ok(!deps.files.some(f=>f.target==='obsolete.php'));
    for(const f of transfer.files) assert.equal(sha256(fs.readFileSync(path.join(ctx.output,f.destination))),f.sha256);
    const integrity=ctx.outputJson('bundle-integrity.json');
    assert.equal(integrity.sourceCommit,expected); assert.equal(integrity.sourceWorkingTreeModified,false);
    for(const f of integrity.files) assert.equal(sha256(fs.readFileSync(path.join(ctx.output,f.path))),f.sha256);
    const routes=ctx.outputJson('inventory/full-web-staging.json');
    assert.equal(routes.sourceCommit,expected); assert.equal(routes.fullWebCodeComplete,false);
    assert.equal(fs.existsSync(path.join(ctx.output,'web-dev/htdocs/pagina_descompte_grup.php')),false);
    assert.equal(integrity.readyToActivate,false);
}));
check('old expected commit and malformed SHA are rejected before output',()=>fixture(ctx=>{
    ctx.commit();
    assert.match(reject(ctx,true,['--expect-source-commit='+'0'.repeat(40)]).stderr,/SOURCE_COMMIT_MISMATCH/);
    assert.match(reject(ctx,true,['--expect-source-commit=main']).stderr,/INVALID_EXPECTED_SOURCE_COMMIT/);
    assert.match(reject(ctx,true,['--expect-source-commit='+'a'.repeat(40)+'=extra']).stderr,/INVALID_EXPECTED_SOURCE_COMMIT/);
}));
check('modified sources cannot masquerade as the expected clean commit',()=>fixture(ctx=>{
    const expected=ctx.commit(); ctx.put('web/'+manifest.webRuntimeFiles[0],'// changed\n');
    assert.match(reject(ctx,true,['--expect-source-commit='+expected]).stderr,/SOURCE_WORKING_TREE_MODIFIED/);
}));
check('unknown or repeated CLI options fail before output',()=>fixture(ctx=>{
    reject(ctx,true,['--ignore-errors']);
    reject(ctx,true,['--expect-source-commit='+'a'.repeat(40),'--expect-source-commit='+'a'.repeat(40)]);
}));
console.log(JSON.stringify({scope:'real_node_builders_synthetic_files_explicit_php_doubles',
    passed:results.filter(r=>r.passed).length,total:results.length,results},null,2));
process.exitCode=results.every(r=>r.passed)?0:1;
