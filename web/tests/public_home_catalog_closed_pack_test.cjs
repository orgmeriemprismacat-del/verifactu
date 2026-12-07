#!/usr/bin/env node
'use strict';

// The home catalog must omit only domain-closed packs (2624), never hide
// infrastructure/other exceptions or loosen checkout eligibility.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { sourcePath } = require('./support/source-tree.cjs');
const root = path.resolve(__dirname, '..');
const read = file => fs.readFileSync(sourcePath(path.join(root, file)), 'utf8');

const catalog = read('app/inc/buscantCursosDisponibles.php');
const home = read('public/ajax/mostrar_bloc_cursos.php');
const pack = read('app/Pack.php');
const checkout = read('public/pagina_inscripcio_pack.php');

assert.match(home, /include PrismaWebLayout::path\('inc\/buscantCursosDisponibles\.php'\)/,
    'home still uses the same catalog query');
assert.match(catalog, /\$llistatCursos\s*=\s*\[\];/,
    'courses list must exist when no course matches');
assert.match(catalog, /\$llistatCursosPacks\s*=\s*\[\];/,
    'packs list must exist when all candidates are closed');

const guard = /\bwhile\s*\(\s*\$stmt->fetch\(\)\s*\)\s*\{\s*\/\/[^\n]*\n[\s\S]*?try\s*\{\s*\$pack\s*=\s*new Pack\(\$idPack,\s*\$dispositiu\);\s*\}\s*catch\s*\(Exception \$exception\)\s*\{([\s\S]*?)\}\s*if\s*\(\s*\$pack->obtenirEstat\(\)/;
const match = catalog.match(guard);
assert.ok(match, 'only the failing pack constructor is isolated in the listing loop');
const body = match[1];
assert.match(body, /get_class\(\$exception\)\s*===\s*Exception::class/,
    'a non-domain exception must not be suppressed');
assert.match(body, /\(int\)\s*\$exception->getCode\(\)\s*===\s*2624/,
    'only a legacy closed-pack code is ignored');
assert.match(body, /\$exception->getMessage\(\)\s*===\s*''/,
    'a meaningful exception message must be preserved');
assert.match(body, /continue;/, 'closed candidate is skipped without aborting course cards');
assert.match(body, /throw\s+\$exception;/, 'all other errors propagate');
assert.match(pack, /throw new Exception\('',2624\);/,
    'the domain code remains the original closed-edition check');
assert.doesNotMatch(checkout, /PublicCatalogPack|continue;\s*\/\/\s*2624/,
    'checkout does not use optional listing policy');

console.log('WEB home catalog closed pack 2624: strict skip and error propagation PASS');
