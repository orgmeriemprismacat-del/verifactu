#!/usr/bin/env node
'use strict';
const {sourcePath} = require('./support/source-tree.cjs');

// Read-only audit. Reports the PHP targets of web/.htaccess; no HTTP/DB/FTP.
// Passing this check alone does NOT prove that CSS, images, AJAX or E2E work.
const fs = require('node:fs');
const path = require('node:path');

function phpRewriteTargets(contents) {
    const found = new Set();
    for (const line of contents.split(/\r?\n/)) {
        if (/^\s*#/.test(line)) continue;
        const match = line.match(/^\s*RewriteRule\s+\S+\s+\/([A-Za-z0-9_.-]+\.php)(?=\s|\?|$)/i);
        if (match) found.add(match[1]);
    }
    return [...found].sort();
}

function audit(repositoryRoot = sourcePath(path.resolve(__dirname, '../..'))) {
    const web = path.join(repositoryRoot, 'web');
    const manifest = JSON.parse(fs.readFileSync(
        sourcePath(path.join(repositoryRoot, 'sif/config/pay-domain-deployment.json')), 'utf8'));
    const targets = phpRewriteTargets(fs.readFileSync(sourcePath(path.join(web, '.htaccess')), 'utf8'));
    const packaged = new Set([...(manifest.webFiles || []), ...(manifest.webRuntimeFiles || [])]);
    const existsIn = (directory, file) => {
        const target = sourcePath(path.join(repositoryRoot, directory, file));
        return fs.existsSync(target) && fs.statSync(target).isFile();
    };
    const missingFromWeb = targets.filter(file => !existsIn('web', file));
    const missingFromPackage = targets.filter(file => !packaged.has(file));
    const presentButNotPackaged = targets.filter(file =>
        existsIn('web', file) && !packaged.has(file));
    const referenceAvailable = missingFromWeb.filter(file =>
        existsIn('codi-drive/web-actual', file) || existsIn('original/web', file));
    const withoutReference = missingFromWeb.filter(file =>
        !existsIn('codi-drive/web-actual', file) && !existsIn('original/web', file));
    return {
        scope: 'static_web_htaccess_php_rewrite_targets_only',
        warning: 'No CSS, image, AJAX, dynamic route, runtime, MySQL, or browser validation',
        uniquePhpRewriteTargets: targets.length,
        coveredPhpRewriteTargets: targets.length -
            new Set([...missingFromWeb, ...missingFromPackage]).size,
        missingFromWeb,
        missingFromPackage,
        presentButNotPackaged,
        missingWithReferenceSource: referenceAvailable,
        missingWithoutReferenceSource: withoutReference,
        allPhpRewriteTargetsCovered: missingFromWeb.length === 0 &&
            missingFromPackage.length === 0,
        ftpOrProductionAuthorized: false
    };
}

if (require.main === module) {
    try {
        const result = audit();
        process.stdout.write(JSON.stringify(result, null, 2) + '\n');
        if (process.argv.includes('--require-all-php-rewrite-targets') &&
            !result.allPhpRewriteTargetsCovered) process.exitCode = 1;
    } catch (error) {
        process.stderr.write('WEB_ROUTE_COVERAGE_AUDIT_FAILED: ' +
            String(error && error.message || error) + '\n');
        process.exitCode = 2;
    }
}

module.exports = {phpRewriteTargets, audit};
