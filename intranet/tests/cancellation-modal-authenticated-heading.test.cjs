'use strict';
const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const src=fs.readFileSync(path.join(__dirname,'../public/js/alumnes-mostrar-alumne.js'),'utf8');
const php=fs.readFileSync(path.join(__dirname,'../app/IntranetCancellationModal.php'),'utf8');
test('cancellation loading has no stale identity and authenticated fragment owns the heading',()=>{
    assert.match(src,/if \(cancellationOnly\) \$\('#prisma-academic-context'\)\.text\('Matrícula '\+id\)/);
    assert.match(src,/heading=\$body\.find\('\.pr-baixa\[data-baixa-heading\]'\)/);
    assert.match(src,/\.text\(heading\.attr\('data-baixa-heading'\)\|\|'Matrícula '\+id\)/);
    assert.match(php,/data-baixa-heading=".*self::h\(\$context\)/);
    assert.match(php,/\$name=trim\(\(\$e\['NOM'\]\?\?''\)\.' '\.\(\$e\['COGNOMS'\]\?\?''\)\)/);
});
