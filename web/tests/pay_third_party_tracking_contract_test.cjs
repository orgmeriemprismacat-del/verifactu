const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const policy = fs.readFileSync(path.join(root, 'inc/PayTrackingPolicy.php'), 'utf8');
assert.match(policy, /marketingAnalyticsAllowed/);
assert.match(policy, /in_array\(\$host, \$webHosts\[\$environment\], true\)/);
const manifest = require('../../sif/config/pay-domain-deployment.json');
assert.ok(manifest.webFiles.includes('inc/PayTrackingPolicy.php'), 'PAY runtime package must contain the policy');
const dependencies = fs.readFileSync(path.join(root, '../sif/config/pay-web-dependencies.php'), 'utf8');
assert.ok(dependencies.includes("'inc/PayTrackingPolicy.php'"));
const files = fs.readdirSync(root).filter(f => /^(?:pagina_.*|resposta(?:Ok|Ko).*?)\.php$/i.test(f));
let guarded = 0;
for (const file of files) {
    const html = fs.readFileSync(path.join(root, file), 'utf8');
    if (!/googletagmanager\.com|G-DD77YFRVS0|AW-10936157157/.test(html)) continue;
    const include = "require_once __DIR__ . '/inc/PayTrackingPolicy.php'";
    assert.ok(html.includes(include), file + ': missing PAY tracking gate');
    const start = html.indexOf('<?php if (PayTrackingPolicy::marketingAnalyticsAllowed()): ?>');
    const loader = html.indexOf('googletagmanager.com');
    const endif = html.indexOf('<?php endif; ?>', start);
    assert.ok(start >= 0 && start < loader && loader < endif, file + ': GA must be gated to WEB');
    if (html.includes('function consentGrantedAnalyticsStorage')) {
        const noop = html.indexOf('function consentGrantedAnalyticsStorage() {}');
        assert.ok(noop > loader && noop < endif, file + ': PAY compatibility callbacks must be no-op');
    }
    if (html.includes("inc/analitics.html")) {
        assert.match(html, /PayTrackingPolicy::marketingAnalyticsAllowed\(\): include\('inc\/analitics.html'\); endif;/);
    }
    guarded++;
}
assert.ok(guarded >= 24, 'All known PAY-facing analytics templates must be guarded');
const htaccess = fs.readFileSync(path.join(root, '../sif/public/.htaccess'), 'utf8');
assert.match(htaccess, /PAY_PRIVACY_HEADERS/);
assert.match(htaccess, /Header always set Referrer-Policy "no-referrer"/);
assert.match(htaccess, /Header always set X-Robots-Tag "noindex, nofollow, noarchive"/);
const activeCsp = htaccess.match(/Header always set Content-Security-Policy "([^"]+)"/);
assert.ok(activeCsp, 'Missing active PAY CSP');
for (const disallowed of ['googletagmanager.com', 'google-analytics.com', 'googleadservices.com','kit.fontawesome.com']) {
    assert.ok(!activeCsp[1].includes(disallowed), 'PAY must not allow ' + disallowed);
}
assert.match(activeCsp[1], /script-src/);
assert.match(activeCsp[1], /connect-src/);
console.log('PAY: guarded canonical tracking pages=' + guarded + ', active CSP excluding marketing vendors');
