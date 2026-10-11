'use strict';
/**
 * Usage:
 *   node web/tests/pay_fontawesome_inventory.cjs
 *
 * Static audit of legacy Font Awesome class names visible in PAY pages,
 * its shared AJAX header/footer, and checkout PHP templates.
 * This is the starting list for a v7 Kit subset, not an E2E inventory.
 */
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const pay = path.join(root, 'sif/checkout-legacy');
const files = fs.readdirSync(pay).filter(n =>
    n.endsWith('.php') && (/^pagina_(confirmacio|pagament|efectuar_pagament)_/.test(n) || /^resposta(Ok|Ko)/.test(n))
).map(n => path.join(pay, n));
for (const n of ['mostrar_header_2.php', 'mostrar_footer_2.php']) {
    files.push(path.join(pay, 'ajax', n));
}
const registry = new Map();
for(const full of files) {
    const code = fs.readFileSync(full,'utf8');
    const tokens = [...code.matchAll(/\bfa-(?!font|weight|family)([a-z][a-z0-9-]+)/gi)].map(m=>m[1]);
    const relative = path.relative(root,full).replaceAll(path.sep,'/');
    for(const icon of new Set(tokens)){
        const usedBy=registry.get(icon)||[];
        usedBy.push(relative);
        registry.set(icon,usedBy);
    }
}
const icons = [...registry.keys()].sort().map(name=>({name,used_by:registry.get(name)}));
const result = {
    scope:'static_legacy_classes_only',
    checked_files:files.length,
    unique_icon_names:icons.length,
    icons,
    warning:'Add dynamic AJAX and public WEB page icons before choosing a By Icon Kit subset',
};
if(process.argv.includes('--json')) console.log(JSON.stringify(result,null,2));
else console.log('PAY Font Awesome icon inventory ('+icons.length+' names):\n'+icons.map(x=>'  '+x.name+' ('+x.used_by.length+' sources)').join('\n'));
