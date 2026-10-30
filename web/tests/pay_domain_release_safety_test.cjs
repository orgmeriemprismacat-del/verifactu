const {sourcePath} = require('./support/source-tree.cjs');
const {sourcePath: webSourcePath} = require('../tools/audit-public-private-layout.cjs');
// Executes the real builder against an isolated synthetic source tree.
// No application/DB/network/SMTP is executed; inspector doubles only exercise
// process-result handling. This is NOT a complete WEB/PAY release acceptance.
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const crypto = require('node:crypto');
const assert = require('node:assert/strict');
const {spawnSync} = require('node:child_process');
const root = path.resolve(__dirname, '../..');
// Optional original builder path allows the same regressions to prove failure.
const builder = path.resolve(process.argv[2] || sourcePath(path.join(root, 'sif/scripts/build-pay-dev-overlay.cjs')));
const guideRelative = 'documentacio/07-operacio-i-desplegaments/RELEASE-WEB-PAY-DEV-2026-10-12.md';
const inspectedRoot = path.resolve(path.dirname(builder), '../..');
const builderBytes = fs.readFileSync(builder);
const guideBytes = fs.readFileSync(path.join(inspectedRoot, guideRelative));
const results = [];
const hash = bytes => crypto.createHash('sha256').update(bytes).digest('hex');
function check(name, test) {
    try { test(); results.push({name, passed:true}); }
    catch (error) { results.push({name, passed:false, error:error.message.split("\n")[0]}); }
}
function fixture(options, test) {
    const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'prisma-release-safety-'));
    const source = path.join(temp, 'source');
    const output = path.join(temp, 'output');
    const put = (name, contents) => {
        if (name.startsWith('web/') && !name.startsWith('web/tools/')) {
            const logical = name.slice(4);
            if (logical !== '.env') name = 'web/' + webSourcePath(logical);
        }
        const target = path.join(source, name);
        fs.mkdirSync(path.dirname(target), {recursive:true});
        fs.writeFileSync(target, contents);
    };
    const inspector = (kind) => {
        const text = options[kind + 'Text'] ?? JSON.stringify({code_dependencies_complete:true});
        const finish = options[kind + 'Signal'] ? "process.kill(process.pid, 'SIGTERM');" :
            `process.exit(${options[kind + 'Exit'] ?? 0});`;
        return `process.stdout.write(${JSON.stringify(text)});\n${finish}\n`;
    };
    try {
        for (const directory of ['sif/src', 'sif/public/api', 'sif/database/migrations']) {
            fs.mkdirSync(path.join(source, directory), {recursive:true});
        }
        put('sif/scripts/build-pay-dev-overlay.cjs', options.builderTransform
            ? options.builderTransform(builderBytes.toString('utf8')) : builderBytes);
        put('web/tools/audit-public-private-layout.cjs', fs.readFileSync(path.join(root, 'web/tools/audit-public-private-layout.cjs')));
        put('web/tools/inspect-public-assets.cjs', fs.readFileSync(path.join(root, 'web/tools/inspect-public-assets.cjs')));
        put('web/tools/inspect-web-runtime-integrations.cjs', fs.readFileSync(path.join(root, 'web/tools/inspect-web-runtime-integrations.cjs')));
        put('sif/config/uc053-runtime-manifest.cjs', 'module.exports={extend:manifest=>manifest};');
        put('sif/config/uc091-runtime-manifest.cjs', 'module.exports={extend:manifest=>manifest};');
        put('sif/src/Fixture.php', '<?php // synthetic, never executed\n');
        put('web/index.php', options.missingPublicAsset
            ? '<?php // synthetic, never executed\n?><link href="/css1619773569/required.css" rel="stylesheet">'
            : '<?php // synthetic, never executed\n');
        if (options.presentPublicAsset) put('web/css1619773569/required.css', '/* synthetic static resource */');
        if (options.confirmationSource) {
            const target=path.join(source,'web/public/mailing/subscripcio.php');
            fs.mkdirSync(path.dirname(target),{recursive:true});
            fs.writeFileSync(target,'<?php // synthetic existing external handler source; never executed\n');
        }
        // Synthetic PAY-private CURS, GRUP and PACK returns: no PHP/JS is executed.
        const returnPaths = [
            'inc/PayCourseReturnContext.php',
            'inc/PayCourseStatusClient.php',
            'ajax/consultar_estat_pagament_curs.php',
            'js1619773569/pay-course-return.js',
            'inc/GroupedPaymentAccessToken.php',
            'inc/GroupedPaymentLegacyCompatibility.php',
            'inc/GroupedPaymentTokenPolicy.php',
            'inc/RedsysGroupIntentSourceIdGuard.php',
            'inc/PayGroupReturnContext.php',
            'inc/PayGroupStatusClient.php',
            'ajax/consultar_estat_pagament_grup.php',
            'js1619773569/pay-group-return.js',
            'inc/PayPackReturnContext.php',
            'inc/PayPackStatusClient.php',
            'ajax/consultar_estat_pagament_pack.php',
            'respostaPagamentPack.php',
            'js1619773569/pay-pack-return.js',
        ];
        for (const file of returnPaths) put('web/' + file, '// synthetic, not executed\n');
        // Extra manifest entries are not implicitly present on disk: a missing
        // source must remain missing in the negative regression.
        for (const file of options.fixtureExtraWebSources || []) {
            put('web/' + file, '// additional broad-manifest fixture, never executed\n');
        }
        // .php doubles are executed by Node, not included by the application.
        put('sif/scripts/inspect-web-pay-release.php', inspector('web'));
        put('sif/scripts/inspect-sif-code-release.php', inspector('sif'));
        put('sif/config/pay-domain.development.runtime-secrets.example.ini', '; synthetic template, no secrets\n');
        put('sif/config/pay-web-dependencies.json', JSON.stringify([...returnPaths, ...(options.dependencies || ['index.php'])]));
        put('sif/config/pay-domain-deployment.json', JSON.stringify({sifFiles:[
            'src/Fixture.php', 'scripts/inspect-web-pay-release.php', 'scripts/inspect-sif-code-release.php',
        ], webFiles:['index.php', ...(options.extraWebFiles || [])],
            webRuntimeFiles:[...(options.extraWebRuntimeFiles || [])]}));
        put(guideRelative, options.guide ?? '# Synthetic release\n\nNot authorized for activation.\n');
        if (options.missingGuide) fs.unlinkSync(path.join(source, guideRelative));
        if (options.guideLink) {
            fs.unlinkSync(path.join(source, guideRelative));
            const outside = path.join(temp, 'outside.md');
            fs.writeFileSync(outside, '# Outside\n');
            fs.symlinkSync(outside, path.join(source, guideRelative));
        }
        if (options.parentEscape) {
            const parent = path.dirname(path.join(source, guideRelative));
            const outside = path.join(temp, 'external-guide');
            fs.mkdirSync(outside);
            fs.writeFileSync(path.join(outside, path.basename(guideRelative)), '# Outside\n');
            fs.rmSync(parent, {recursive:true});
            fs.symlinkSync(outside, parent, process.platform === 'win32' ? 'junction' : 'dir');
        }
        if (options.undeclared) put('sif/src/Unlisted.php', '<?php // not declared\n');
        if (options.forbidden) put('web/.env', 'SYNTHETIC_ONLY=1\n');
        if (options.outputExists) {
            fs.mkdirSync(output);
            fs.writeFileSync(path.join(output, 'sentinel'), 'preserve me');
        }
        const args = [path.join(source, 'sif/scripts/build-pay-dev-overlay.cjs'), output];
        if (options.complete) args.push('--require-complete');
        if (options.requirePublicAssets) args.push('--require-public-assets');
        if (options.requireIntegrationSources) args.push('--require-integration-sources');
        const result = spawnSync(process.execPath, args, {encoding:'utf8', windowsHide:true,
            timeout:15000, env:{PATH:process.env.PATH || '', SystemRoot:process.env.SystemRoot || '',
                PHP_BINARY:options.noInspector ? path.join(temp, 'absent-php') : process.execPath,
                GIT_CONFIG_NOSYSTEM:'1', GIT_CEILING_DIRECTORIES:temp}});
        if (result.error) throw result.error;
        test({source, output, result,
            read: name => JSON.parse(fs.readFileSync(path.join(output, name), 'utf8'))});
    } finally { fs.rmSync(temp, {recursive:true, force:true}); }
}
const rejectsBeforeOutput = ({result, output}) => {
    assert.notEqual(result.status, 0, 'Builder incorrectly accepted unsafe input');
    assert.equal(fs.existsSync(output), false, 'Rejection must happen before output is created');
};
const incomplete = ({result, read}) => {
    assert.notEqual(result.status, 0, '--require-complete must fail');
    assert.equal(read('manifest.json').codeDependenciesComplete, false);
    assert.equal(read('manifest.json').readyToActivate, false);
};
check('code candidate records missing newsletter source without inventing confirmation', () => fixture({}, ({result,output,read}) => {
    assert.equal(result.status,0,result.stderr);
    const manifest=read('manifest.json');
    const report=read('web-runtime-integrations-report.json');
    assert.equal(manifest.webIntegrationSourcesComplete,false);
    assert.deepEqual(manifest.webMissingIntegrationSources,['public/mailing/subscripcio.php']);
    assert.equal(manifest.webIntegrationSourcesReportSha256,
        hash(fs.readFileSync(path.join(output,'web-runtime-integrations-report.json'))));
    assert.equal(report.newsletterConfirmation.subscriptionConfirmed,false);
    assert.equal(report.newsletterConfirmation.handlerSemanticsVerified,false);
    assert.ok(!manifest.files.some(file=>file.destination.endsWith('/mailing/subscripcio.php')));
}));
check('strict integration source gate rejects missing confirmation before output', () =>
    fixture({requireIntegrationSources:true},rejectsBeforeOutput));
check('source presence never proves newsletter consent or hosting', () =>
    fixture({requireIntegrationSources:true,confirmationSource:true},({result,read})=>{
        assert.equal(result.status,0,result.stderr);
        const manifest=read('manifest.json');
        const report=read('web-runtime-integrations-report.json');
        assert.equal(manifest.webIntegrationSourcesComplete,true);
        assert.equal(manifest.webNewsletterConfirmationSemanticsVerified,false);
        assert.equal(report.hostingVerified,false);
        assert.equal(report.newsletterConfirmation.subscriptionConfirmed,false);
    }));
check('real source guide has no unresolved markers', () => {
    assert.doesNotMatch(guideBytes.toString('utf8'), /^(?:<{7,}|\|{7,}|={7,}|>{7,})(?:\s.*)?$/m);
});
check('clean guide copied byte-for-byte with provenance and hash', () => fixture({guide:guideBytes}, ({result, output, read}) => {
    assert.equal(result.status, 0, result.stderr);
    const manifest = read('manifest.json');
    const copied = fs.readFileSync(path.join(output, 'LLEGIU-ABANS-DE-PUJAR.md'));
    assert.ok(copied.equals(guideBytes));
    assert.deepEqual(manifest.releaseGuide, {source:guideRelative, destination:'LLEGIU-ABANS-DE-PUJAR.md', sha256:hash(copied)});
    assert.equal(manifest.readyToActivate, false);
    assert.equal(manifest.codeDependenciesComplete, false);
    assert.deepEqual(manifest.hosts, ['pay-dev.prisma.cat', 'web-dev.prisma.cat']);
    for (const file of manifest.files) {
        assert.match(file.source, /^(web|sif)\//);
        assert.equal(hash(fs.readFileSync(path.join(output, file.destination))), file.sha256);
    }
}));
for (const [name, marker] of [
    ['start', '<<<<<<< HEAD'], ['separator', '======='], ['end', '>>>>>>> branch'],
    ['diff3 ancestor', '||||||| ancestor'], ['extended', '<<<<<<<<<< ours'],
    ['CRLF', '\r\n<<<<<<< HEAD\r\n'], ['BOM', '\uFEFF<<<<<<< HEAD'],
    ['indented', '    <<<<<<< HEAD'],
]) check('reject guide marker: ' + name, () => fixture({guide:marker + '\n'}, rejectsBeforeOutput));
check('reject complete conflicted block', () => fixture({guide:'# Fixture\n<<<<<<< HEAD\none\n=======\ntwo\n>>>>>>> theirs\n'}, rejectsBeforeOutput));
check('reject missing guide before output', () => fixture({missingGuide:true}, rejectsBeforeOutput));
check('reject empty guide before output', () => fixture({guide:' \r\n'}, rejectsBeforeOutput));
check('reject non-UTF8 guide before output', () => fixture({guide:Buffer.from([0xff,0xfe,0xff])}, rejectsBeforeOutput));
check('reject guide symlink before output', () => fixture({guideLink:true}, rejectsBeforeOutput));
check('reject guide directory escape before output', () => fixture({parentEscape:true}, rejectsBeforeOutput));
check('inline marker quotation is not a conflict line', () => fixture({guide:'# Guide\nAn inline `<<<<<<< HEAD` example.\n'}, ({result}) => assert.equal(result.status, 0, result.stderr)));
check('PAY group returns remain outside public WEB and HTTP webroot', () => fixture({}, ({result, output}) => {
    assert.equal(result.status, 0, result.stderr);
    for (const file of [
        'inc/PayGroupReturnContext.php', 'inc/PayGroupStatusClient.php',
        'ajax/consultar_estat_pagament_grup.php', 'js1619773569/pay-group-return.js',
    ]) {
        assert.ok(fs.existsSync(path.join(output, 'pay-dev/htdocs/private/checkout-release', file)), file);
        assert.equal(fs.existsSync(path.join(output, 'web-dev/htdocs', file)), false, file);
        assert.equal(fs.existsSync(path.join(output, 'pay-dev/htdocs/public', file)), false, file);
    }
}));
// These four GRUP read/return handlers must remain PAY-private even if a
// future manifest accidentally includes them in the general WEB inventory.
// Unlike them, enrollment token helpers are required on the WEB producer.
const groupReturnPrivatePaths = [
    'inc/PayGroupReturnContext.php',
    'inc/PayGroupStatusClient.php',
    'ajax/consultar_estat_pagament_grup.php',
    'js1619773569/pay-group-return.js',
];
for (const [catalog, option] of [
    ['broad webFiles', 'extraWebFiles'],
    ['broad webRuntimeFiles', 'extraWebRuntimeFiles'],
]) check('GRUP return never leaks through ' + catalog, () =>
    fixture({[option]:groupReturnPrivatePaths}, ({result, output}) => {
        assert.equal(result.status, 0, result.stderr);
        for (const file of groupReturnPrivatePaths) {
            assert.ok(fs.existsSync(path.join(output,
                'pay-dev/htdocs/private/checkout-release', file)), file);
            assert.equal(fs.existsSync(path.join(output, 'web-dev/htdocs', file)), false, file);
            assert.equal(fs.existsSync(path.join(output, 'pay-dev/htdocs/public', file)), false, file);
        }
    })
);
check('shared GRUP token helpers remain on WEB producer', () => fixture({
    extraWebRuntimeFiles:[
        'inc/GroupedPaymentAccessToken.php',
        'inc/GroupedPaymentLegacyCompatibility.php',
        'inc/GroupedPaymentTokenPolicy.php',
        'inc/RedsysGroupIntentSourceIdGuard.php',
    ],
}, ({result, output}) => {
    assert.equal(result.status, 0, result.stderr);
    for (const file of [
        'inc/GroupedPaymentAccessToken.php',
        'inc/GroupedPaymentLegacyCompatibility.php',
        'inc/GroupedPaymentTokenPolicy.php',
        'inc/RedsysGroupIntentSourceIdGuard.php',
    ]) {
        assert.ok(fs.existsSync(path.join(output, 'web-dev/htdocs', file)), file);
        assert.ok(fs.existsSync(path.join(output,
            'pay-dev/htdocs/private/checkout-release', file)), file);
    }
}));
// Negative mutation controls: deliberately bypass an earlier WEB copy
// filter in an isolated builder fixture. The final PAY-private invariant must
// still fail the release, instead of emitting a misleading successful package.
for (const [catalog, option, original, bypassed] of [
    ['webFiles', 'extraWebFiles',
      '!privatePackReturnDependencies.has(file) && !privateGroupReturnDependencies.has(file)',
      '!privatePackReturnDependencies.has(file)'],
    ['webRuntimeFiles', 'extraWebRuntimeFiles',
      'if (!privateCourseDependencies.has(file) && !privatePackReturnDependencies.has(file)\n        && !privateGroupReturnDependencies.has(file) && !privateRecipientReturnDependencies.has(file)) {',
      'if (!privateCourseDependencies.has(file) && !privatePackReturnDependencies.has(file)\n        && !privateRecipientReturnDependencies.has(file)) {'],
]) check('GRUP last-defense rejects a bypassed ' + catalog + ' filter', () =>
    fixture({
        [option]:groupReturnPrivatePaths,
        builderTransform: source => {
            assert.ok(source.includes(original), 'Original private copy filter missing');
            return source.replace(original, bypassed);
        },
    }, ({result}) => {
        assert.notEqual(result.status, 0, 'Modified builder must not produce an accepted release');
        assert.match(result.stderr, /PAY return was copied outside private checkout/);
    })
);
check('PAY PACK return remains in private checkout, not WEB-DEV or HTTP', () => fixture({}, ({result, output}) => {
    assert.equal(result.status, 0, result.stderr);
    for (const file of [
        'inc/PayPackReturnContext.php', 'inc/PayPackStatusClient.php',
        'ajax/consultar_estat_pagament_pack.php', 'respostaPagamentPack.php',
        'js1619773569/pay-pack-return.js',
    ]) {
        assert.ok(fs.existsSync(path.join(output, 'pay-dev/htdocs/private/checkout-release', file)), file);
        assert.equal(fs.existsSync(path.join(output, 'web-dev/htdocs', file)), false, file);
        assert.equal(fs.existsSync(path.join(output, 'pay-dev/htdocs/public', file)), false, file);
    }
}));
const packReturnPrivatePaths = [
    'inc/PayPackReturnContext.php',
    'inc/PayPackStatusClient.php',
    'ajax/consultar_estat_pagament_pack.php',
    'respostaPagamentPack.php',
    'js1619773569/pay-pack-return.js',
];
for (const [catalog, option] of [
    ['broad webFiles', 'extraWebFiles'],
    ['broad webRuntimeFiles', 'extraWebRuntimeFiles'],
]) check('PACK private return cannot leak through ' + catalog, () =>
    fixture({[option]:packReturnPrivatePaths}, ({result, output}) => {
        assert.equal(result.status, 0, result.stderr);
        for (const file of packReturnPrivatePaths) {
            assert.ok(fs.existsSync(path.join(output, 'pay-dev/htdocs/private/checkout-release', file)), file);
            assert.equal(fs.existsSync(path.join(output, 'web-dev/htdocs', file)), false, file);
        }
    })
);
const recipientReturnPrivatePaths = [
    'ajax/consultar_estat_pagament_receptor.php',
    'respostaPagamentReceptor.php',
    'js1619773569/pay-recipient-return.js',
];
for (const option of ['extraWebFiles', 'extraWebRuntimeFiles']) {
    check('recipient receipt consumers stay private through ' + option, () => fixture({
        [option]:recipientReturnPrivatePaths,
        fixtureExtraWebSources:recipientReturnPrivatePaths,
    }, ({result, output}) => {
        assert.equal(result.status, 0, result.stderr);
        for (const file of recipientReturnPrivatePaths) {
            assert.ok(fs.existsSync(path.join(output, 'pay-dev/htdocs/private/checkout-release', file)), file);
            assert.equal(fs.existsSync(path.join(output, 'web-dev/htdocs', file)), false, file);
            assert.equal(fs.existsSync(path.join(output, 'web-dev/htdocs/public', file)), false, file);
        }
    }));
}
check('missing literal resources are reported without claiming dynamic or hosting proof', () =>
    fixture({missingPublicAsset:true,complete:true}, ({result, output, read}) => {
        assert.equal(result.status, 0, result.stderr);
        const manifest=read('manifest.json');
        assert.equal(manifest.codeDependenciesComplete, true, 'Code gate remains separate');
        assert.equal(manifest.webPublicAssetsComplete, false);
        assert.equal(manifest.webDynamicAssetsVerified, false);
        assert.equal(manifest.webLayoutHostingVerified, false);
        assert.equal(manifest.readyToActivate, false);
        assert.deepEqual(manifest.webMissingPublicAssetPaths, ['css1619773569/required.css']);
        const bytes=fs.readFileSync(path.join(output,'web-public-assets-report.json'));
        assert.equal(hash(bytes),manifest.webPublicAssetsReportSha256);
        assert.equal(read('web-public-assets-report.json').scope,'STATIC_PUBLIC_LITERAL_ASSETS_ONLY');
    }));
check('strict literal-resource gate rejects before creating output', () =>
    fixture({missingPublicAsset:true,requirePublicAssets:true}, data => {
        rejectsBeforeOutput(data);
        assert.match(data.result.stderr,/Missing literal WEB public resources/);
    }));
check('present declared resource passes strict gate without authorizing activation', () =>
    fixture({missingPublicAsset:true,presentPublicAsset:true,requirePublicAssets:true,
        extraWebFiles:['css1619773569/required.css']}, ({result, output, read}) => {
        assert.equal(result.status,0,result.stderr);
        const manifest=read('manifest.json');
        assert.equal(manifest.webPublicAssetsComplete,true);
        assert.equal(manifest.webDynamicAssetsVerified,false);
        assert.equal(manifest.readyToActivate,false);
        assert.ok(fs.existsSync(path.join(output,'web-dev/htdocs/css1619773569/required.css')));
    }));
check('same canonical URL helper in two WEB manifests copies once', () => fixture({
    extraWebFiles:['inc/PrismaPayUrls.php'],
    extraWebRuntimeFiles:['inc/PrismaPayUrls.php'],
    fixtureExtraWebSources:['inc/PrismaPayUrls.php'],
}, ({result, output, read}) => {
    assert.equal(result.status, 0, result.stderr);
    const records = read('manifest.json').files;
    for (const destination of [
        'pay-dev/htdocs/private/checkout-release/inc/PrismaPayUrls.php',
        'web-dev/htdocs/inc/PrismaPayUrls.php',
    ]) {
        assert.equal(records.filter(x => x.destination === destination).length, 1, destination);
        assert.ok(fs.existsSync(path.join(output, destination)), destination);
    }
}));
check('existing output is never overwritten', () => fixture({outputExists:true}, ({result, output}) => {
    assert.notEqual(result.status, 0);
    assert.equal(fs.readFileSync(path.join(output, 'sentinel'), 'utf8'), 'preserve me');
    assert.deepEqual(fs.readdirSync(output), ['sentinel']);
}));
check('undeclared runtime is still rejected before output', () => fixture({undeclared:true}, rejectsBeforeOutput));
check('missing source is still rejected', () => fixture({extraWebFiles:['missing.php']}, ({result}) => assert.notEqual(result.status, 0)));
check('secret source is still rejected', () => fixture({extraWebFiles:['.env'], forbidden:true}, ({result, output}) => {
    assert.notEqual(result.status, 0);
    assert.equal(fs.existsSync(path.join(output, 'web-dev/htdocs/.env')), false);
}));
check('complete requires both successful inspector processes', () => fixture({complete:true}, ({result, read}) => {
    assert.equal(result.status, 0, result.stderr);
    assert.equal(read('manifest.json').codeDependenciesComplete, true);
    assert.equal(read('manifest.json').readyToActivate, false);
}));
check('missing required dependency still prevents completeness', () => fixture({complete:true, dependencies:['absent.php']}, incomplete));
check('invalid WEB JSON prevents completeness', () => fixture({complete:true, webText:'not json'}, incomplete));
check('invalid SIF JSON prevents completeness', () => fixture({complete:true, sifText:'not json'}, incomplete));
check('string true is not boolean proof', () => fixture({complete:true, webText:'{"code_dependencies_complete":"true"}'}, incomplete));
for (const kind of ['web', 'sif']) check(kind + ' JSON true with exit 7 cannot certify completeness', () => fixture({complete:true, [kind + 'Exit']:7}, data => {
    incomplete(data);
    const report = data.read(kind === 'web' ? 'dependency-report.json' : 'sif-code-report.json');
    assert.equal(report.code_dependencies_complete, false);
    assert.equal(report.inspector_exit_code, 7);
}));
check('terminated inspector cannot certify completeness', () => fixture({complete:true, webSignal:true}, incomplete));
check('unavailable PHP inspector cannot certify completeness', () => fixture({complete:true, noInspector:true}, incomplete));
console.log(JSON.stringify({scope:'isolated_builder_regression_not_complete_release', node:process.version,
    builderSha256:hash(builderBytes), passed:results.filter(x => x.passed).length,
    failed:results.filter(x => !x.passed).length, total:results.length, results}, null, 2));
process.exitCode = results.some(x => !x.passed) ? 1 : 0;
