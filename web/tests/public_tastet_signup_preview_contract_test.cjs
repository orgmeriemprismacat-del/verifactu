#!/usr/bin/env node
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const read = logical => fs.readFileSync(path.join(root, logical), 'utf8');
const page = read('public/pagina_inscripcions_tastets.php');
const meta = read('app/inc/PublicTastetSignupMeta.php');
const signup = read('app/InscripcioTastet.php');
const code = read('public/ajax/obtenirCodiTastet.php');
const writer = read('public/ajax/enviarInscripcioTastet.php');
const summary = read('app/inc/PublicPrismaSummary.php');
const js = read('public/js1619773569/prisma-resum.js');
const layout = read('app/inc/PublicTastetsOriginalLayout.php');
const manifest = JSON.parse(fs.readFileSync(path.resolve(root, '../sif/config/pay-domain-deployment.json'), 'utf8'));

assert(page.includes('PublicTastetSignupMeta::render'), 'DEV signup uses robust metadata');
assert(page.includes("getenv('SIF_ENV') === 'development'"), 'DEV-only metadata routing');
assert(page.includes("include PrismaWebLayout::path('inc/buscarMetaTags.php')"),
  'other environments retain original metadata');
assert(meta.includes('WHERE r.ESTAT = 1 AND a.URL = ? LIMIT 2'), 'active public tastet lookup');
assert(meta.includes("bind_param('s', $tastetPath)"), 'no concatenated untrusted SQL');
assert(meta.includes("catch (Throwable $error)"), 'optional SEO cannot crash signup page');
assert(meta.includes('htmlspecialchars('), 'escape meta title');
assert(!signup.includes('$stm->num_rows()'), 'mysqli_stmt uses num_rows property');
assert(signup.includes('$stm->num_rows > 0'), 'valid signup reader');
assert(!code.includes('$stmt->num_rows()'), 'code endpoint uses num_rows property');
assert(code.includes('$stmt->num_rows !== 1'), 'unique active tastet code');
assert(writer.includes('http_response_code(503)') &&
  writer.includes('UC108_BACKEND_NOT_RELEASED'), 'no accidental enrollment writes');
assert(manifest.webRuntimeFiles.includes('inc/PublicTastetSignupMeta.php'),
  'signup dependency included in canonical FTP release');

assert(summary.includes("['catalog', 'cdd', 'profile', 'tastet']"), 'tastet summary scope exists');
assert(summary.includes('WEB_TASTETS_READ_ONLY_ENABLED'), 'tastet uses own gate');
assert(summary.includes('r.CURS_ORIG=i.CODI_CURS AND r.ESTAT=1'), 'only active tastets');
assert(summary.includes("c.PUBLIC=1 AND c.ESTAT!='0'"), 'public non-cancelled linked course');
assert(js.includes("open(courseCode, '0', 'tastet', tastetPreview)"),
  'preview uses tastet scope');
assert(layout.includes('prisma-resum.js?ver=6'), 'cache bust deployed to tastet page');
new Function(js);
console.log('Tastet signup meta, mysqli, summary, gate and FTP contracts PASS');
