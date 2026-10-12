'use strict';
/**
 * Inventory Font Awesome icons before selecting a tiny v7 Kit.
 * No network/DB needed. Includes PHP/JS/HTML under WWW legacy, canonical WEB,
 * and PAY; reports old CSS pseudo-element classes separately.
 *
 * node web/tests/www_fontawesome_inventory.cjs --json
 */
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const scanRoots = [
  ['www-canonical',path.join(root,'web')],
  ['www-legacy',path.join(root,'codi-drive','web-actual')],
  ['pay',path.join(root,'sif','checkout-legacy')]
];
const ignore = new Set(['node_modules','.git','vendor','tests','sql','tools','templates','database','checkout-support']);
const iconRE = /\bfa-([a-z][a-z0-9-]{1,60})\b/gi;
const utility = /^(?:1x|2x|3x|4x|5x|6x|7x|8x|9x|10x|fw|ul|li|border|pull-left|pull-right|spin|pulse|rotate-\d+|flip-[a-z-]+|stack(?:-[0-9]x)?|inverse|lg|xs|sm|xl|[2-9]xl|solid|regular|light|thin|duotone|brands|sharp|classic|kit|beat|fade|bounce|beat-fade|flip|shake|spin-reverse|font|weight|family|style|primary|secondary|fixed-width)$/;
const registry = new Map();
const add = (name, category, source) => {
  if (utility.test(name)) return;
  if (!registry.has(name)) registry.set(name,{name,usedBy:new Set(),type:new Set()});
  registry.get(name).usedBy.add(source);
  registry.get(name).type.add(category);
};
let scanned = 0;
function walk(base,label) {
  if (!fs.existsSync(base)) return;
  for(const ent of fs.readdirSync(base,{withFileTypes:true})) {
    if(ent.isDirectory()) {if(!ignore.has(ent.name)) walk(path.join(base,ent.name),label);continue;}
    if(!ent.isFile()||!/\.(?:php|js|html)$/i.test(ent.name)) continue;
    const full=path.join(base,ent.name),text=fs.readFileSync(full,'utf8');
    const source=label+':'+path.relative(baseRoots[label],full).replaceAll(path.sep,'/');
    scanned++;
    for(const name of new Set([...text.matchAll(iconRE)].map(m=>m[1].toLowerCase())))
      add(name,'reference',source);
  }
}
const baseRoots=Object.fromEntries(scanRoots);
for(const [label,folder] of scanRoots) walk(folder,label);
const oldCSS = path.join(root,'codi-drive/web-actual/css1619773569/font-awesome-prisma.min.css');
if(fs.existsSync(oldCSS)){
  const s=fs.readFileSync(oldCSS,'utf8');
  for(const m of s.matchAll(/\.fa-([a-z][a-z0-9-]+)\s*:(?::)?before\s*\{/gi))
    add(m[1].toLowerCase(),'legacy-pseudo-selector','legacy-css:font-awesome-prisma.min.css');
}
const icons=[...registry.values()].sort((a,b)=>a.name.localeCompare(b.name)).map(x=>({
  name:x.name,used_by:[...x.usedBy].sort(),types:[...x.type].sort()
}));
const report={scope:'static_web_pay_php_js_html_and_legacy_css_pseudo',
  scanned_files:scanned,unique_names:icons.length,icons,
  warning:'This is a conservative static list; PHP/JS-generated classes and third-party template CSS need browser validation before By Icon subsetting.'};
if(process.argv.includes('--json')) console.log(JSON.stringify(report,null,2));
else console.log('Font Awesome WWW/PAY inventory: '+report.unique_names+' names / '+report.scanned_files+' files. Use --json for sources.');
