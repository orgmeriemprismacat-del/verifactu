'use strict';
/**
 * WEB-DEV public/private migration inventory. Purely read-only.
 *
 *   node web/tools/audit-public-private-layout.cjs
 *   node web/tools/audit-public-private-layout.cjs --json
 *
 * Targets reflect the approved intended WEB-DEV DocumentRoot and vendor/dompdf;
 * paths remain NOT READY FOR FTP until includes/builders/Apache are tested. This script
 * never creates directories, moves files, rewrites includes, or deploys code.
 * Any HTTP entrypoint is review-required, even when a target is suggested.
 */
const fs = require('node:fs');
const path = require('node:path');

const ASSET_EXTENSIONS = new Set([
  '.css', '.js', '.mjs', '.json', '.map', '.png', '.jpg', '.jpeg',
  '.gif', '.webp', '.avif', '.svg', '.ico', '.woff', '.woff2', '.ttf',
  '.eot', '.otf', '.webmanifest', '.txt'
]);

function classify(relativePath) {
  if (typeof relativePath !== 'string' ||
      relativePath.startsWith('/') ||
      relativePath.includes('\\') ||
      relativePath.split('/').some(part => part === '' || part === '.' || part === '..')) {
    throw new Error('Invalid relative WEB path');
  }

  const prefix = relativePath.split('/')[0];
  const tail = relativePath.slice(prefix.length + 1);
  const result = (kind, target, requiresReview, reason) => ({
    source: 'web/' + relativePath, kind, target, requiresReview, reason
  });

  if (prefix === 'inc' && tail) {
    return result('PRIVATE_APP', 'app/inc/' + tail, false,
      'Private PHP include/service; retain relative references under app root');
  }
  if (prefix === 'checkout-support' && tail) {
    return result('PRIVATE_APP', 'app/checkout-support/' + tail, false,
      'Pack checkout support class; relative calls remain under private app root');
  }
  if (relativePath.startsWith('regal/dompdf/')) {
    return result('PRIVATE_VENDOR', 'vendor/dompdf/' +
      relativePath.slice('regal/dompdf/'.length), false,
      'Bundled Dompdf with its vendor/autoload subtree; audit loader callers');
  }
  if (prefix === 'regal') {
    return result('UNCLASSIFIED', null, true,
      'Regal may also include HTTP pages/assets; inspect before moving');
  }
  if (prefix === 'tools' || prefix === 'config' || prefix === 'database' ||
      prefix === 'tests') {
    return result('REPOSITORY_ONLY', null, false,
      'Developer/audit files, offline SQL, tests or configuration manifests; no FTP');
  }
  if (relativePath === 'errors/404.html') {
    return result('PUBLIC_STATIC_REVIEW', 'public/errors/404.html', true,
      'Static fallback candidate; .htaccess currently routes 404 to /pagina.php');
  }
  if (prefix === 'errors') {
    return result('UNCLASSIFIED', null, true,
      'Error page may expose data or PHP; review intended use');
  }
  if (prefix === 'vendor' && tail) {
    return result('PRIVATE_VENDOR', 'vendor/' + tail, false,
      'Library code must remain outside the web DocumentRoot');
  }
  if (prefix === 'templates' && tail) {
    return result('PRIVATE_APP', 'app/templates/' + tail, false,
      'Server-side view/template partial; audit assets separately');
  }
  if (prefix === 'scripts' && tail) {
    if (tail.endsWith('.php')) {
      return result('PRIVATE_SCRIPT_REVIEW', 'app/scripts/' + tail, true,
        'Operator/CLI PHP: verify no HTTP exposure and whether server deploy is required');
    }
    return result('REPOSITORY_ONLY', null, false,
      'Local Node/release/audit script, not an HTTP endpoint');
  }
  if (relativePath === 'ajax/carnets/.htaccess') {
    return result('PUBLIC_SECURITY_CONFIG', 'public/ajax/carnets/.htaccess', false,
      'Preserve the existing deny-all guard for sensitive discount evidence');
  }
  if (prefix === 'ajax' && tail && relativePath.endsWith('.php')) {
    return result('PUBLIC_HTTP_REVIEW', 'public/ajax/' + tail, true,
      'HTTP adapter only; the PHP implementation runs under private app/ajax');
  }
  if (prefix === 'ajax' && tail) {
    return result('UNCLASSIFIED', null, true,
      'Unexpected non-PHP AJAX artifact; refuse to publish without review');
  }
  if ((prefix === 'css1619773569' || prefix === 'js1619773569') && tail) {
    return ASSET_EXTENSIONS.has(path.posix.extname(relativePath).toLowerCase())
      ? result('PUBLIC_ASSET', 'public/' + relativePath, false,
          'Static browser asset; verify actual URL references and MIME')
      : result('UNCLASSIFIED', null, true,
          'Non-static file under asset directory needs explicit inspection');
  }
  if (relativePath === 'public/_web-entrypoint.php') {
    return result('REPOSITORY_ONLY', null, false,
      'Audited adapter template, copied only to allowlisted public HTTP entrypoint paths');
  }
  if (relativePath === 'public/.htaccess') {
    return result('PUBLIC_SERVER_CONFIG_REVIEW', 'public/.htaccess', true,
      'Future Apache policy for htdocs/public; requires HTTP/route verification');
  }
  if (prefix === '.htaccess') {
    return result('REPOSITORY_ONLY', null, false,
      'Legacy WEB htaccess retained as reference; public/.htaccess replaces it after QA');
  }
  if (/^index\.php$|^pagina(?:_[^/]+)?\.php$|^resposta[A-Za-z0-9_-]*\.php$|^realitzaPagament[A-Za-z0-9_-]*\.php$|^uc116-acceptar-oferta\.php$/.test(relativePath)) {
    return result('PUBLIC_HTTP_REVIEW', 'public/' + relativePath, true,
      'Browser entrypoint; audit old direct paths, includes, route security and activation');
  }
  if (/^[A-Z][A-Za-z0-9_]*\.php$/.test(relativePath) ||
      relativePath === 'class.phpmailer.php' || relativePath === 'class.smtp.php') {
    return result('PRIVATE_APP_REVIEW', 'app/' + relativePath, true,
      'Keep classes at the original relative app root so their legacy includes remain valid');
  }
  if (relativePath === 'README.md' || relativePath.endsWith('.example') ||
      relativePath === 'pay-redirects.htaccess') {
    return result('REPOSITORY_ONLY', null, false,
      'Development documentation or standalone configuration example');
  }
  return result('UNCLASSIFIED', null, true,
    'No safe public/private inference; inspect manually');
}

function inspect(root) {
  const records = [];
  const ignored = new Set(['.git', 'node_modules', '.codex-temp']);
  function scan(directory, prefix) {
    for (const item of fs.readdirSync(directory, { withFileTypes: true })) {
      if (ignored.has(item.name)) continue;
      const relative = prefix ? prefix + '/' + item.name : item.name;
      const full = path.join(directory, item.name);
      if (item.isSymbolicLink()) throw new Error('Symlink in WEB source: ' + relative);
      if (item.isDirectory()) {
        scan(full, relative);
      } else if (item.isFile()) {
        records.push(classify(relative));
      } else {
        throw new Error('Unsupported WEB source entry: ' + relative);
      }
    }
  }
  scan(root, '');
  records.sort((a,b) => a.source < b.source ? -1 : (a.source > b.source ? 1 : 0));
  const targets = new Map();
  for (const item of records) {
    if (item.target !== null) {
      if (targets.has(item.target)) throw new Error('WEB target collision: ' + item.target);
      targets.set(item.target, item.source);
    }
  }
  const counts = Object.create(null);
  for (const item of records) counts[item.kind] = (counts[item.kind] || 0) + 1;
  return {
    scope: 'WEB_DEV_LAYOUT_PROPOSAL_READ_ONLY',
    documentRootProposed: 'htdocs/public',
    decisionApproved: true,
    deploymentAuthorized: false,
    runtimePathsAdapted: false,
    webDocumentRoot: 'htdocs/public',
    dompdfDirectory: 'htdocs/vendor/dompdf',
    totalFiles: records.length,
    reviewRequired: records.filter(x=>x.requiresReview).length,
    counts,
    records
  };
}

if (require.main === module) {
  const args = process.argv.slice(2);
  if (args.length > 1 || (args.length === 1 && args[0] !== '--json')) {
    console.error('Usage: node web/tools/audit-public-private-layout.cjs [--json]');
    process.exit(2);
  }
  const inventory = inspect(path.resolve(__dirname, '..'));
  if (args[0] === '--json') {
    process.stdout.write(JSON.stringify(inventory, null, 2) + '\n');
  } else {
    console.log('WEB-DEV read-only layout proposal; never upload from this inventory.');
    console.log('Source files:', inventory.totalFiles);
    console.log('Manual review required:', inventory.reviewRequired);
    console.log('Kind counts:', JSON.stringify(inventory.counts));
    console.log('Architecture approved / deployment authorized: true/false');
  }
}

module.exports = { classify, inspect };
