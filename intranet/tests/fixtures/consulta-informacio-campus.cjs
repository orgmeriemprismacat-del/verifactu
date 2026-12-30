// DOM contract fixtures for the four Moodle slots rendered by the PHP reader.
// This is a node model for the unit test, not a browser or a Moodle service.
const labels = ['Usuaris inscrits al Moodle', 'Qualificacions de l’alumne',
    'Participacions de l’alumne', 'Accés al curs del Moodle'];
const paths = ['/user/index.php?id=17', '/course/user.php?mode=grade&id=17&user=23',
    '/report/outline/user.php?id=23&course=17&mode=complete', '/course/view.php?id=17'];
function element(tagName, attrs = {}, children = []) {
    const el = {tagName, children, disabled: Object.hasOwn(attrs, 'disabled'),
        getAttribute: name => Object.hasOwn(attrs, name) ? attrs[name] : null};
    el.querySelectorAll = selector => {
        const result = [];
        for (const child of children) {
            if (selector === '[data-info-campus-links]' && child.getAttribute('data-info-campus-links') !== null ||
                selector === 'a,button' && ['A','BUTTON'].includes(child.tagName)) result.push(child);
            result.push(...child.querySelectorAll(selector));
        }
        return result;
    };
    return el;
}
function slot(i, enabled = false, overrides = {}) {
    const attrs = enabled ? {'aria-label':labels[i], href:'https://campus.prisma.cat'+paths[i], target:'_blank', rel:'noopener noreferrer'}
        : {'aria-label':labels[i], type:'button', disabled:'', 'aria-disabled':'true'};
    return element(enabled ? 'A' : 'BUTTON', {...attrs,...overrides});
}
function markup(el) {
    const keys=['data-info-campus-links','data-campus-retry','aria-label','href','target','rel','type','disabled','aria-disabled'];
    const attrs=keys.map(k=>[k,el.getAttribute(k)]).filter(([,v])=>v!==null);
    const tag=el.tagName.toLowerCase();
    return '<'+tag+attrs.map(([k,v])=>' '+k+'="'+v.replace(/&/g,'&amp;').replace(/"/g,'&quot;')+'"').join('')+'>'+el.children.map(markup).join('')+'</'+tag+'>';
}
function fixture(controls, {retry=false, extra=[]}={}) {
    const wrapper=element('DIV',{'data-info-campus-links':'1'},controls);
    const children=[wrapper,...(retry?[element('P',{'data-campus-retry':'1'})]:[]),...extra];
    const root=element('#DOCUMENT-FRAGMENT',{},children);
    root.firstElementChild=children[0];
    return {html:children.map(markup).join('')+'<!--info-campus-end-->',root};
}
function documentFor(...fixtures) {
    const map=new Map(fixtures.map(f=>[f.html,f.root]));
    return {createElement(tag){
        if(tag!=='template')throw Error('Expected inert template');
        return {content:null,set innerHTML(value){this.content=map.get(value)||element('#DOCUMENT-FRAGMENT');}};
    }};
}
module.exports={element,slot,fixture,documentFor};
