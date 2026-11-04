#!/usr/bin/env node
'use strict';
const {sourcePath} = require('./support/source-tree.cjs');

// Read-only, deliberately conservative. Never promotes/executes legacy PHP.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const {phpRewriteTargets} = require('./web_release_route_coverage.cjs');

function fileAt(root, rel) {
    const absolute = sourcePath(path.join(root, rel));
    if (!fs.existsSync(absolute)) return null;
    if (!fs.statSync(absolute).isFile() || fs.lstatSync(absolute).isSymbolicLink()) return null;
    return absolute;
}
function unique(values) { return [...new Set(values)].sort(); }
function extract(content, regex) {
    const found = [];
    for (const match of content.matchAll(regex)) found.push(match[1]);
    return unique(found);
}
function sourceInspection(file, text, webRoot) {
    const risk = [];
    const directPayment = /(?:new\s+RedsysAPI\b|sis(?:-t)?\.redsys\.es|apiRedsys\.php|Ds_Merchant_|merchantparameters)/i.test(text);
    const legacyPaymentRoute = /^pagina_(?:efectuar_pagament|pagament|confirmacio_inscripcio)\.php$/.test(file);
    if (directPayment) risk.push('DIRECT_LEGACY_REDSYS_OR_MERCHANT_FLOW');
    if (legacyPaymentRoute) risk.push('LEGACY_PAYMENT_ROUTE_REVIEW');
    const scriptUrls = extract(text, /<script\b[^>]*\bsrc\s*=\s*['"](https?:\/\/[^'"]+)['"]/gi);
    const scriptHosts = unique(scriptUrls.map(uri => {
        try { return new URL(uri).hostname.toLowerCase(); } catch (_) { return 'invalid-url'; }
    }));
    const externalScriptHosts = scriptHosts.filter(host =>
        host !== 'prisma.cat' && !host.endsWith('.prisma.cat'));
    if (externalScriptHosts.length) risk.push('THIRD_PARTY_SCRIPTS');
    const productionUrls = extract(text, /(https?:\/\/(?:www|pay)\.prisma\.cat(?:\/[^\s'"<>]*)?)/gi);
    if (productionUrls.length) risk.push('HARDCODED_PRODUCTION_URLS');
    const phpImports = extract(text, /\b(?:require|include)(?:_once)?\s*(?:\(\s*)?['"]([^'"]+\.php)['"]/gi);
    const unresolvedImports = phpImports.filter(rel => {
        if (rel.includes('..') || path.isAbsolute(rel)) return true;
        return !fileAt(webRoot, path.join(path.dirname(file), rel));
    });
    if (unresolvedImports.length) risk.push('UNRESOLVED_PHP_IMPORTS_IN_WEB');
    const rootAssets = extract(text, /https?:\/\/www\.prisma\.cat\/((?:css|js)\d+\/[A-Za-z0-9_.\/-]+)/gi);
    const missingRootAssets = rootAssets.filter(rel => !fileAt(webRoot, rel));
    if (missingRootAssets.length) risk.push('MISSING_VERSIONED_LOCAL_ASSETS');
    const ajaxRoutes = extract(text, /(?:\/|['"])(ajax\/[A-Za-z0-9_-]+\.php)/gi);
    const missingAjax = ajaxRoutes.filter(rel => !fileAt(webRoot, rel));
    if (missingAjax.length) risk.push('MISSING_AJAX_HANDLERS');
    return {
        sha256: crypto.createHash('sha256').update(text).digest('hex'),
        lineCount: text.split(/\r?\n/).length,
        flags: risk,
        externalScriptHosts,
        hardcodedProductionUrlCount: productionUrls.length,
        phpImports,
        unresolvedImports,
        missingRootAssets,
        missingAjax,
        // An import-free PHP page can still have effects in inline code.
        safeToPromoteAutomatically: false
    };
}
function inspect(repositoryRoot = sourcePath(path.resolve(__dirname, '../..'))) {
    const htaccess = fs.readFileSync(sourcePath(path.join(repositoryRoot, 'web/.htaccess')), 'utf8');
    const targets = phpRewriteTargets(htaccess);
    const candidates = [];
    const missingNoReference = [];
    let covered = 0;
    for (const filename of targets) {
        if (fileAt(repositoryRoot, 'web/' + filename)) { ++covered; continue; }
        const alternatives = ['codi-drive/web-actual/' + filename, 'original/web/' + filename];
        const sources = alternatives.map(x => fileAt(repositoryRoot, x)).filter(Boolean);
        if (!sources.length) { missingNoReference.push(filename); continue; }
        const raw = fs.readFileSync(sources[0]);
        const source = raw.toString('utf8');
        const otherHashes = sources.slice(1).map(x => crypto.createHash('sha256').update(fs.readFileSync(x)).digest('hex'));
        const detail = sourceInspection(filename, source, sourcePath(path.join(repositoryRoot, 'web')));
        // Trust file bytes for evidence, not an UTF-8 decoded/re-encoded representation.
        detail.sha256 = crypto.createHash('sha256').update(raw).digest('hex');
        const consistentSources = otherHashes.every(sha => sha === detail.sha256);
        if (!consistentSources) detail.flags.push('REFERENCE_SOURCE_DRIFT');
        candidates.push({
            filename,
            sources: sources.map(x => path.relative(repositoryRoot, x).replace(/\\/g, '/')),
            referencesIdentical: consistentSources,
            ...detail
        });
    }
    const paymentRisk = candidates.filter(x => x.flags.some(f => /REDSYS|PAYMENT/.test(f))).map(x => x.filename);
    const thirdPartyRisk = candidates.filter(x => x.flags.includes('THIRD_PARTY_SCRIPTS')).map(x => x.filename);
    return {
        scope: 'read_only_missing_php_rewrite_reference_audit',
        releaseCodeIsNotDeploymentApproval: true,
        totalPhpRewriteTargets: targets.length,
        coveredInWeb: covered,
        recoverableFromReferences: candidates.length,
        missingWithoutReference: missingNoReference,
        directOrLegacyPaymentReview: paymentRisk,
        pagesWithExternalScripts: thirdPartyRisk,
        candidates,
        fullWebReady: false,
        explanations: [
            'All promotions require adapted WEB/PAY origins, dependency tests, privacy approval and runtime checks',
            'Never copy a legacy payment PHP handler or execute it as part of an inventory',
            'Passing source inventory cannot validate FTP/TLS/DB, HTTP E2E or production readiness'
        ]
    };
}

if (require.main === module) {
    try {
        const result = inspect();
        process.stdout.write(JSON.stringify(result, null, 2) + '\n');
        if (process.argv.includes('--require-full-web-ready') && !result.fullWebReady)
            process.exitCode = 1;
    } catch (error) {
        process.stderr.write('WEB_LEGACY_PAGE_AUDIT_ERROR: ' + String(error.message || error) + '\n');
        process.exitCode = 2;
    }
}
module.exports = {inspect, sourceInspection};
