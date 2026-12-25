'use strict';
const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm'),assert=require('node:assert/strict');
const read=f=>fs.readFileSync(path.join(__dirname,'..',f),'utf8');
const js=read('public/js/alumnes-mostrar-alumne.js'), page=read('app/pages/alumnes-mostrar-alumne.php'), css=read('public/css/alumnes-mostrar-alumne.css');
const source=js.slice(js.indexOf('function decorateSearch('),js.indexOf('function collectFilters('));
function node(tag,text='') {
    return {tagName:tag.toUpperCase(),textContent:text,children:[],dataset:{},attrs:{},style:{removeProperty(){}},classList:{remove(){}},
      append(...children){this.children.push(...children)},prepend(...children){this.children.unshift(...children)},
      setAttribute(k,v){this.attrs[k]=v},querySelector(){return null},querySelectorAll(){return []}};
}
const card=node('div'), content=node('div'), footer=node('div'), search=node('button','Cerca'), clear=node('button'), advanced=node('button');
const field=node('div'), label=node('label','Curs'), old=node('div');old.id='cursos-dispo';
let current=old;
old.replaceWith=n=>{current=n};
old.querySelector=s=>s==='.element-selected'?node('span','CUR-01'):null;
old.querySelectorAll=()=>['Qualsevol','CUR-01','CUR-02','CUR-02',''].map(x=>node('li',x));
field.querySelector=s=>s==='label'?label:s==='.select[id]'?old:s==='input[id],select[id]'?current:null;
const date=node('input'),email=node('input');
card.querySelector=s=>({'.card-body':content,'.card-footer':footer,'#cercar-alumne':search,'#eliminar-filtres':clear,'#mostra-cerca-avancada':advanced,'#data-baixa':date,'#email':email})[s]||null;
card.querySelectorAll=s=>s==='.field-wrap'?[field]:s==='.card-footer button'?[search,clear,advanced]:[];
const root={querySelector:s=>s==='#mostrar-alumne'?card:null};
vm.runInNewContext(source+'\ndecorateSearch(root);decorateSearch(root);',{document:{createElement:tag=>node(tag)},root});
assert.equal(current.tagName,'SELECT');
assert.equal(current.id,'cursos-dispo');
assert.deepEqual(current.children.map(n=>n.value),['','CUR-01','CUR-02']);
assert.equal(current.value,'CUR-01');
assert.equal(label.htmlFor,'cursos-dispo');
assert.equal(date.type,'date');
assert.equal(email.inputMode,'email');
assert.equal(content.children.length,1);
assert(!page.includes('Històric de descomptes'));
assert.equal(search.textContent,'Cercar');
assert.equal(search.type,'button');
assert.equal(advanced.attrs['aria-expanded'],'false');
assert(js.includes("$('#mostrar-alumne select').val('')"));
assert(js.includes("var groups = []") && js.includes("groups.forEach(function (group)"));
assert(js.includes('v12-action-strip') && js.includes('workspace_premium'));
assert(js.includes('v12-refund-grid') && js.includes("'/gestio/devolucions/#cas/' + item.case_id"));
assert(!js.includes('Disponible per utilitzar'), 'do not invent credit availability from WEB');
assert(page.includes('prisma-academic-context') && page.includes('v12-cerca-provincia'));
for(const token of ['#edf2f6','#145680','#486aa9','#f0f8ff','#fff3dd','v12-field-grid','v12-action-strip','v12-native-filter']) assert((css+js).includes(token),token);
for(const file of ['public/css/baixa-curs.css','public/css/alumnes-canvi-curs.css']) assert(read(file).includes('#prisma-modal-academic-enrollment'));
assert(page.includes('IntranetDevHome::render') && page.includes('intra-dev-shell.js'));
assert(css.includes('grid-template-columns:repeat(4,minmax(0,1fr))') && css.includes('text-align:left!important'));
assert(js.includes("!card.querySelector(\".v12-search-title\")"));
console.log('V12 HTML: native filters, scoped presentation, no invented financial availability PASS');
