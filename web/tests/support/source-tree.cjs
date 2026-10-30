'use strict';
// Test-only source locator. Legacy manifest IDs remain stable for the private
// PAY mirror; tests read the single canonical implementation from public/app/vendor.
// This is a pure path conversion: no fs hooks, fallback copies, or runtime routing.
const path = require('node:path');
const {sourcePath: webSourcePath} = require('../../tools/audit-public-private-layout.cjs');
const web = path.resolve(__dirname, '../..');
function sourcePath(input) {
  if (typeof input !== 'string') return input;
  const absolute = path.resolve(input);
  if (!absolute.startsWith(web + path.sep)) return input;
  const relative = path.relative(web, absolute).split(path.sep).join('/');
  const prefix = relative.split('/')[0];
  if (['ajax', 'css1619773569', 'js1619773569', 'errors'].includes(relative))
    return path.join(web, 'public', relative);
  if (['inc', 'checkout-support', 'templates', 'scripts'].includes(relative))
    return path.join(web, 'app', relative);
  if (['app', 'public', 'vendor', 'config', 'tests', 'tools', 'database'].includes(prefix)
      || relative === '.htaccess' || relative === 'pay-redirects.htaccess'
      || relative === 'README.md') return input;
  try {
    return path.join(web, webSourcePath(relative));
  } catch {
    // Unknown/absent source IDs stay absent: this cannot invent a passing file.
    return input;
  }
}
module.exports = {sourcePath};
