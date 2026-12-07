'use strict';
// Read-only source inspection. Literal coverage is separate from database/CMS
// resources, browser execution, external hosts and hosting verification.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const namespaces = '(?:img|fonts|css1619773569|js1619773569|regal/img)';
const extensions = '(?:png|jpe?g|gif|svg|webp|avif|ico|woff2?|ttf|otf|eot|css|js|json|pdf)';
const firstParty = new Set(['prisma.cat', 'www.prisma.cat', 'web-dev.prisma.cat',
  'web-pre.prisma.cat', 'pay-dev.prisma.cat', 'pay-pre.prisma.cat', 'pay.prisma.cat']);
const hash = bytes => crypto.createHash('sha256').update(bytes).digest('hex');

function inspect(webRoot) {
  const root = fs.realpathSync(webRoot);
  const publicRoot = path.join(root, 'public');
  const references = new Map();
  const dynamicPrefixes = [];
  const externalAssets = [];
  const sources = [];
  const issues = [];
  function walk(directory) {
    for (const entry of fs.readdirSync(directory, {withFileTypes:true})) {
      const full = path.join(directory, entry.name);
      if (entry.isSymbolicLink()) throw new Error('Asset source symlink: ' + full);
      if (entry.isDirectory()) walk(full);
      else if (entry.isFile() && /\.(?:php|js|css|html)$/i.test(entry.name)) {
        scan(full);
      }
    }
  }
  function scan(full) {
    const bytes = fs.readFileSync(full);
    const text = bytes.toString('utf8');
    const source = path.relative(root, full).split(path.sep).join('/');
    sources.push({source, sha256:hash(bytes)});
    const literals = new RegExp('(?:' + namespaces + '/[A-Za-z0-9_.%/-]+\\.' +
      extensions + '|favicon\\.ico)(?=[?#\\s\'"<>)\\\\]|$)', 'gi');
    const prefixes = new RegExp(namespaces + '/[A-Za-z0-9_.%/-]*', 'gi');
    const ranges = [];
    for (const match of text.matchAll(literals)) {
      ranges.push([match.index, match.index + match[0].length]);
      const before = /[^\s'"<>()\[\]{}]*$/.exec(text.slice(0, match.index))[0];
      const url = before + match[0];
      let hostname = null;
      if (/^(?:https?:)?\/\//i.test(url)) {
        try { hostname = new URL(url.startsWith('//') ? 'https:' + url : url).hostname; }
        catch { issues.push('Invalid asset URL in ' + source); continue; }
      }
      const reference = {source, line:text.slice(0, match.index).split('\n').length};
      if (hostname && !firstParty.has(hostname.toLowerCase())) {
        externalAssets.push({url, ...reference});
        continue;
      }
      const logical = match[0];
      if (logical.includes('%') || logical.split('/').some(x => x === '.' || x === '..')) {
        issues.push('Noncanonical literal asset path in ' + source + ': ' + logical);
        continue;
      }
      if (!references.has(logical)) references.set(logical, []);
      references.get(logical).push(reference);
    }
    for (const match of text.matchAll(prefixes)) {
      if (ranges.some(([start, end]) => match.index >= start && match.index < end)) continue;
      dynamicPrefixes.push({prefix:match[0], source,
        line:text.slice(0, match.index).split('\n').length});
    }
  }
  for (const dir of ['public', 'app']) {
    const directory = path.join(root, dir);
    const stat = fs.lstatSync(directory);
    if (!stat.isDirectory() || stat.isSymbolicLink()) throw new Error('Asset source root must be a regular directory');
    walk(directory);
  }
  const literalAssets = [...references].sort(([a],[b]) => a.localeCompare(b)).map(([asset, refs]) => {
    const target = path.join(publicRoot, asset);
    let present = false;
    let sha256 = null;
    if (fs.existsSync(target)) {
      const stat = fs.lstatSync(target);
      if (!stat.isFile() || stat.isSymbolicLink() ||
          !fs.realpathSync(target).startsWith(publicRoot + path.sep)) {
        throw new Error('Asset target is not a regular public file: ' + asset);
      }
      present = true;
      sha256 = hash(fs.readFileSync(target));
    }
    return {path:asset, present, sha256, references:refs};
  });
  const missingPaths = literalAssets.filter(x => !x.present).map(x => x.path);
  return {ok:issues.length === 0, scope:'STATIC_PUBLIC_LITERAL_ASSETS_ONLY',
    complete:issues.length === 0 && missingPaths.length === 0,
    dynamicAssetsVerified:false, hostingVerified:false,
    missingPaths, presentPaths:literalAssets.filter(x => x.present).map(x => x.path),
    literalAssets, dynamicPrefixes, externalAssets, sources:sources.sort((a,b) => a.source.localeCompare(b.source)),
    issues, limitations:['Conservative source scan includes conditional, legacy and PAY sources.',
      'Presence and hashes do not validate media content or browser rendering.',
      'Database/CMS images, runtime-generated resources and third-party resources require separate verification.']};
}

if (require.main === module) {
  if (process.argv.slice(2).some(x => x !== '--require-complete')) {
    console.error('Usage: node web/tools/inspect-public-assets.cjs [--require-complete]');
    process.exit(2);
  }
  try {
    const result = inspect(path.resolve(__dirname, '..'));
    console.log(JSON.stringify(result, null, 2));
    process.exitCode = !result.ok || (process.argv.includes('--require-complete') && !result.complete) ? 1 : 0;
  } catch (error) { console.error(error.message); process.exitCode = 1; }
}
module.exports = {inspect};
