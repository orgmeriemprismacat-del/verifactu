/* Fiscal draft province proposal. Generated catalog parity is tested against
 * intranet/app/FiscalProvinceProposal.php; exact INTRA/WEB/PAY copies.
 * Never mutate a stored or manually declared province. */
(function(root,factory){
    'use strict';
    const api=factory();
    if(typeof module==='object'&&module.exports)module.exports=api;
    if(root){
        root.PrismaFiscalProvince=api;
        if(root.document&&typeof root.document.querySelectorAll==='function'){
            // Legacy PACK/GRUP editors use the same three fiscal field names.
            for(const form of root.document.querySelectorAll('form[data-fiscal-province-auto]'))api.bindDraftForm(form);
        }
    }
})(typeof window!=='undefined'?window:null,function(){
    'use strict';
    const prefixes=Object.freeze({"10":"Càceres","11":"Cadis","12":"Castelló","13":"Ciudad Real","14":"Còrdova","15":"La Corunya","16":"Conca","17":"Girona","18":"Granada","19":"Guadalajara","20":"Guipúscoa","21":"Huelva","22":"Osca","23":"Jaén","24":"Lleó","25":"Lleida","26":"La Rioja","27":"Lugo","28":"Madrid","29":"Màlaga","30":"Múrcia","31":"Navarra","32":"Ourense","33":"Astúries","34":"Palència","35":"Las Palmas","36":"Pontevedra","37":"Salamanca","38":"Santa Cruz de Tenerife","39":"Cantàbria","40":"Segòvia","41":"Sevilla","42":"Sòria","43":"Tarragona","44":"Terol","45":"Toledo","46":"València","47":"Valladolid","48":"Biscaia","49":"Zamora","50":"Saragossa","51":"Ceuta","52":"Melilla","01":"Àlaba","02":"Albacete","03":"Alacant","04":"Almeria","05":"Àvila","06":"Badajoz","07":"Illes Balears","08":"Barcelona","09":"Burgos"});
    const trimSpaces=value=>value.replace(/^ +| +$/g,'');
    function suggest(country,postal){
        if(typeof country!=='string'||typeof postal!=='string'||trimSpaces(country).toUpperCase()!=='ES'
            ||!/^[0-9]{5}$/.test(trimSpaces(postal))||trimSpaces(postal).length!==5)return '';
        return prefixes[trimSpaces(postal).slice(0,2)]||'';
    }
    function bind(postal,country,province,reflect=()=>{},automatic=''){
        let last=automatic;
        function update(){
            const current=trimSpaces(String(province.value||''));
            if(current===''||(last!==''&&current===last)){
                last=suggest(country.value,postal.value);
                province.value=last;
            }else last='';
            reflect();
        }
        function reset(initial=''){last=initial;update();}
        function manual(){last='';reflect();}
        for(const field of [postal,country]){
            if(typeof field.addEventListener==='function'){
                field.addEventListener('input',update);field.addEventListener('change',update);
            }
        }
        province.addEventListener('input',manual);province.addEventListener('change',manual);
        update();
        return Object.freeze({update,reset,manual,automatic:()=>province.value===last?last:''});
    }
    // Checkout forms require the province for Spain, not for foreign
    // addresses. Keep native validity in sync with the same draft proposal.
    function bindCheckout(postal,country,province,reflect=()=>{},automatic=''){
        return bind(postal,country,province,()=>{
            province.required=trimSpaces(String(country.value||'')).toUpperCase()==='ES';
            reflect();
        },automatic);
    }
    function bindDraftForm(form,reflect=()=>{}){
        const field=key=>form.elements.namedItem('billing_'+key);
        const postal=field('cp'),country=field('country'),province=field('province');
        if(!postal||!country||!province)return null;
        return bindCheckout(postal,country,province,reflect,form.getAttribute('data-province-suggested')||'');
    }
    return Object.freeze({suggest,bind,bindCheckout,bindDraftForm});
});
