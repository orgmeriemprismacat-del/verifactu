const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const vm=require('node:vm');
const root=path.resolve(__dirname,'..');
const read=p=>fs.readFileSync(path.join(root,p),'utf8');

function shell({workspace=true,mobile=false,opened=false}={}) {
  const handlers={}, keyHandlers={}, classes=new Set(opened?['active']:[]);
  const attrs={}, sideAttrs={};
  let focusCount=0;
  let activeElement={};
  const sidebar={inert:false,closest:()=>workspace?{}:null,contains:el=>el===sidebar,
    classList:{contains:x=>classes.has(x),toggle:(x,on)=>on?classes.add(x):classes.delete(x)},
    setAttribute:(k,v)=>sideAttrs[k]=v,removeAttribute:k=>delete sideAttrs[k]};
  const button={focus:()=>{focusCount++;activeElement=button;},
    setAttribute:(k,v)=>attrs[k]=v,addEventListener:(k,fn)=>handlers[k]=fn};
  const media={matches:mobile,addEventListener:(k,fn)=>handlers[k]=fn};
  const document={getElementById:id=>id==='dev-menu-toggle'?button:sidebar,
    get activeElement(){return activeElement;},addEventListener:(k,fn)=>keyHandlers[k]=fn};
  vm.runInNewContext(read('public/js/intra-dev-shell.js'),{document,window:{matchMedia:()=>media}});
  return {sidebar,button,attrs,sideAttrs,classes,click:()=>handlers.click(),
    escape:()=>keyHandlers.keydown({key:'Escape'}),focusSidebar:()=>activeElement=sidebar,
    focusCount:()=>focusCount,resize:()=>handlers.change()};
}

test('workspace opens and closes real menu with synchronized accessibility state',()=>{
  const s=shell();
  assert.equal(s.attrs['aria-expanded'],'false');assert.equal(s.sidebar.inert,true);
  assert.equal(s.sideAttrs['aria-hidden'],'true');
  s.click();assert.equal(s.attrs['aria-expanded'],'true');assert.equal(s.sidebar.inert,false);
  s.focusSidebar();s.escape();assert.equal(s.attrs['aria-expanded'],'false');
  assert.equal(s.sideAttrs['aria-hidden'],'true');assert.ok(s.focusCount()>0);
});
test('mobile starts closed even with old preference and resize closes menu',()=>{
  const s=shell({mobile:true,opened:true});
  assert.equal(s.classes.has('active'),false);s.click();s.resize();assert.equal(s.sidebar.inert,true);
});
test('home retains desktop compact rail and existing preference',()=>{
  const s=shell({workspace:false,opened:true});
  assert.equal(s.classes.has('active'),true);s.click();assert.equal(s.sidebar.inert,false);
  assert.equal(s.sideAttrs['aria-hidden'],undefined);
});
test('controller shell uses unique title, real logout and a fixed menu target',()=>{
  const x=read('app/IntranetDevHome.php');
  assert.match(x,/aria-controls="dev-sidebar"/);
  assert.match(x,/intra-workspace/);
  assert.match(x,/name="action" value="logout"/);
  assert.match(read('public/css/intra-dev-access.css'),/intra-workspace>#dev-sidebar:not\(\.active\)~\.mainpanel\{width:100%\}/);
});
test('migrated legacy entries authorize fixed routes first and retain edit affordance',()=>{
  const names=["alumnes-genera-entitat.php","comunicat-a-punt-comencar.php","comunicat-ia.php","comunicat-tancament-curs.php","comunicat-presentacio-secretaria.php","comunicat-certificat.php","comunicat-aules-obertes.php","comunicat-servei-atencio.php","cursos-fi-cursos-correu-comunicat-certificat.php","cursos-fi-cursos-canviar-forums-debat-simple.php","cursos-cursos-oberts.php","cursos-inici-cursos-foto-perfil.php","cursos-fi-cursos-curs-superat-no-superat-curs-aula.php","cursos-fi-cursos-pujar-gtaf.php","cursos-fi-cursos-pujar-aules-obertes.php","cursos-afegir-edicions.php","cursos-inici-cursos-comprovar-correus-diferents.php","cursos-inici-cursos-pujar-alumnes.php","cursos-ultimes-tasques-fer-informes-fiss.php","cursos-nous.php","cursos-ultimes-tasques-curs-superat.php","cursos-previ-inici-cursos-avisar-inici-cursos-pendents.php","cursos-ultimes-tasques-bloquejar-cursos.php","cursos-previ-inici-cursos-avisar-inici-cursos-pendents-tots.php","tutors-confirmacio-tutoritzacio.php","tutors-proposta-tutoritzacio.php"];
  const titles=read('app/IntranetDevHome.php');
  for(const name of names){
    const x=read('app/pages/'+name);
    const route=x.match(/\$route = '([^']+)'/)[1];
    assert.ok(titles.includes("'"+route+"' =>"),name);
    assert.ok(x.indexOf('IntranetSectionAccess::authorize')<x.indexOf('IntranetDevSectionLayout::render'),name);
    assert.match(x,/IntranetSectionAccess::WRITE/);
    assert.match(x,/prisma-student-edit/);
    assert.match(x,/IntranetDevSectionLayout::assets/);
  }
  assert.equal(names.length,26);
});
test('gift POST gate and student historical permission remain independent',()=>{
  const gift=read('app/pages/regals-gestio.php');
  assert.ok(gift.indexOf('IntranetGiftCardAccess::assertPost()')<gift.indexOf('IntranetDevSectionLayout::render'));
  assert.ok(gift.includes("form-action 'none'"));
  const student=read('app/pages/alumnes-mostrar-alumne.php');
  assert.doesNotMatch(student,/v12-breadcrumb|consulta-alumne-heading/);
  assert.match(student,/if \(\$uc116DiscountSummaryAuthorized\)/);
});
