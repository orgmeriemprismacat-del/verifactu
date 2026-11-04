'use strict';
// Presence of reviewed integration source is separate from include closure,
// business semantics, remote configuration and permission to activate a flow.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const SCOPE = 'LOCAL_INTEGRATION_SOURCE_PRESENCE_ONLY';

function inspect(webRoot) {
  const root = fs.realpathSync(webRoot);
  const publicPath = path.join(root, 'public');
  let publicRoot = null;
  try {
    const resolved = fs.realpathSync(publicPath);
    if (resolved === publicPath && !fs.lstatSync(publicPath).isSymbolicLink()
        && fs.statSync(publicPath).isDirectory()) publicRoot = resolved;
  } catch (error) { if (error.code !== 'ENOENT') throw error; }
  const logicalHandler = 'mailing/subscripcio.php';
  const expected = publicRoot && path.join(publicRoot, logicalHandler);
  let available = false;
  let sha256 = null;
  if (expected) {
    try {
      const actual = fs.realpathSync(expected);
      const stat = fs.lstatSync(expected);
      fs.accessSync(actual, fs.constants.R_OK);
      available = actual === expected && stat.isFile() && !stat.isSymbolicLink()
        && stat.size > 0;
      if (available) sha256 = crypto.createHash('sha256').update(fs.readFileSync(actual)).digest('hex');
    } catch (error) {
      if (!['ENOENT', 'EACCES', 'ENOTDIR', 'ELOOP'].includes(error.code)) throw error;
    }
  }
  return {ok:true, scope:SCOPE, complete:available,
    missingSources:available ? [] : ['public/' + logicalHandler],
    newsletterConfirmation:{logicalHandler, source:'public/' + logicalHandler,
      available, sha256, handlerSemanticsVerified:false, subscriptionConfirmed:false},
    hostingVerified:false, activationAuthorized:false,
    limitations:[
      'Local regular readable source presence only; no handler is executed.',
      'Presence does not verify consent, suppression, database schema or deployed publication.',
      'No confirmation placeholder or second newsletter master is generated.'
    ]};
}

if (require.main === module) {
  if (process.argv.slice(2).some(arg => arg !== '--require-complete')) {
    console.error('Usage: node web/tools/inspect-web-runtime-integrations.cjs [--require-complete]');
    process.exit(2);
  }
  try {
    const result = inspect(path.resolve(__dirname, '..'));
    console.log(JSON.stringify(result, null, 2));
    process.exitCode = process.argv.includes('--require-complete') && !result.complete ? 1 : 0;
  } catch (error) { console.error(error.message); process.exitCode = 1; }
}
module.exports = {inspect};
